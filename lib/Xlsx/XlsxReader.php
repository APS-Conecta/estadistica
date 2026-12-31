<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Xlsx;

use Generator;
use OCA\Estadistica\Exception\RefusedException;
use XMLReader;
use ZipArchive;

/**
 * The cell values of an Excel workbook (.xlsx or .xlsm), read with PHP's own
 * ZipArchive and XMLReader. The workbooks this app reads: DEIS's, each year's
 * DICCIONARIO CODIGOS (DictionaryParser) and the Base de Establecimientos
 * (RegisterParser); and the establishment's planilla (PlanillaReader).
 *
 * A sheet is streamed row by row, never parsed whole. Shared strings are held,
 * because any cell may point at any of them (the 2025 register: 543 KB of
 * them, beside a 5.5 MB sheet).
 *
 * ponytail: a number is its stored text ('200658', '-20.21915098'), a date is
 * Excel's day count, formulas are read as text by formulas() and never
 * evaluated, and of the styles only a grey fill is read (shaded()), because
 * that is how DEIS closes a row. Merged ranges are, because the dictionaries'
 * headers are merged blocks. The upgrade, when a workbook needs more styles or
 * number formats, is OpenSpout.
 */
final class XlsxReader {
	private const NOT_A_WORKBOOK = 'El archivo no es una planilla Excel (.xlsx).';

	/**
	 * What a workbook may inflate to. The largest DEIS workbook measured
	 * inflates to 6 MB (the 2025 register), so this refuses a zip bomb, not a
	 * workbook.
	 */
	private const MAX_BYTES = 256 * 1024 * 1024;

	/**
	 * A formula's cell or range, with its sheet when it names another, quoted or
	 * not, also before the range's last cell: «F11», «F11:N11», «B!C60»,
	 * «B!AN1459:'B'!AN1460». A range is read on the sheet its first cell names.
	 */
	public const REFERENCE = '/(?:\'?\b([A-Z]\w*)\'?!)?(\$?)\b([A-Z]{1,3})(\$?)(\d+)(?::(?:\'?[A-Z]\w*\'?!)?(\$?)([A-Z]{1,3})(\$?)(\d+))?/';

	/** @var ?array<int, true> greyStyles(), once read */
	private ?array $greyStyles = null;

	/**
	 * @param array<string, string> $sheets sheet name → its part inside the zip, in workbook order
	 * @param list<string> $strings the shared strings
	 */
	private function __construct(
		private string $path,
		private array $sheets,
		private array $strings,
	) {
	}

	/** @throws RefusedException */
	public static function open(string $path): self {
		$zip = new ZipArchive();
		if ($zip->open($path, ZipArchive::RDONLY) !== true) {
			throw new RefusedException(self::NOT_A_WORKBOOK);
		}

		try {
			$inflated = 0;
			for ($i = 0; $i < $zip->numFiles; $i++) {
				$size = (int)($zip->statIndex($i)['size'] ?? 0);
				$inflated += $size;
				if ($inflated > self::MAX_BYTES) {
					throw new RefusedException('La planilla es demasiado grande para leerla (más de 256 MB descomprimida).');
				}
				self::holdToSize($zip, $i, $size);
			}

			$workbook = $zip->getFromName('xl/workbook.xml');
			$relations = $zip->getFromName('xl/_rels/workbook.xml.rels');
			$hasStrings = $zip->locateName('xl/sharedStrings.xml') !== false;
		} finally {
			$zip->close();
		}

		if (!is_string($workbook) || !is_string($relations)) {
			throw new RefusedException(self::NOT_A_WORKBOOK);
		}

		return new self(
			$path,
			self::sheetsOf($workbook, $relations),
			$hasStrings ? self::sharedStrings($path) : [],
		);
	}

	/**
	 * Refuses a part that inflates past $size, the size the zip declares for
	 * it: the zip:// stream xml() reads does not stop there, so MAX_BYTES holds
	 * only if every part keeps to its size. Counted in pieces, never held; a
	 * part that does not open gives xml() nothing either.
	 *
	 * @throws RefusedException
	 */
	private static function holdToSize(ZipArchive $zip, int $index, int $size): void {
		$stream = @$zip->getStreamIndex($index);
		$read = 0;
		while ($stream !== false && $read <= $size && ($piece = (string)@fread($stream, 8192)) !== '') {
			$read += strlen($piece);
		}
		if ($read > $size) {
			throw new RefusedException(self::NOT_A_WORKBOOK);
		}
	}

	/** @return list<string> the sheet names, in workbook order */
	public function sheets(): array {
		return array_keys($this->sheets);
	}

	/**
	 * The sheet's non-empty cells, row by row: row number → [column number
	 * (A = 1) → value]. An error cell (#VALUE!, #REF!…) is left out, as if it
	 * were empty.
	 *
	 * @return Generator<int, array<int, string>>
	 * @throws RefusedException
	 */
	public function rows(string $sheet): Generator {
		foreach ($this->cells($sheet) as $row => $cells) {
			yield $row => array_map(static fn (array $cell): string => $cell[0], $cells);
		}
	}

	/**
	 * The sheet's rows() cells, each as [value, whether it is a saved number]:
	 * a cell with no type or type n, not a shared, inline or formula string.
	 *
	 * @return Generator<int, array<int, array{string, bool}>>
	 * @throws RefusedException
	 */
	public function cells(string $sheet): Generator {
		$reader = $this->part($sheet);
		try {
			$row = 0;
			$cells = [];
			$column = 0;
			$type = '';
			$value = null;

			while ($reader->read()) {
				if ($reader->nodeType === XMLReader::ELEMENT) {
					switch ($reader->localName) {
						case 'row':
							$row = (int)($reader->getAttribute('r') ?? $row + 1);
							$cells = [];
							$column = 0;
							break;
						case 'c':
							$reference = $reader->getAttribute('r');
							$column = $reference === null ? $column + 1 : self::column($reference);
							$type = $reader->getAttribute('t') ?? 'n';
							$value = null;
							break;
						case 'v':
						case 'is':
							// <is> is an inline string: its text is all of its runs.
							$value = $reader->readString();
							break;
					}
				} elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
					if ($reader->localName === 'c' && $value !== null && $type !== 'e') {
						$cells[$column] = [$type === 's' ? ($this->strings[(int)$value] ?? '') : $value, $type === 'n'];
					} elseif ($reader->localName === 'row' && $cells !== []) {
						yield $row => $cells;
					} elseif ($reader->localName === 'sheetData') {
						return;
					}
				}
			}
		} finally {
			$reader->close();
		}
	}

	/**
	 * The sheet's formula cells, row by row: row → column → [formula, rows
	 * down, columns right]. A cell of a shared formula holds its first cell's
	 * text and how far it sits from it.
	 *
	 * @return array<int, array<int, array{string, int, int}>>
	 * @throws RefusedException
	 */
	public function formulas(string $sheet): array {
		$reader = $this->part($sheet);
		$formulas = [];
		$shared = [];
		try {
			$row = 0;
			$column = 0;

			while ($reader->read()) {
				if ($reader->nodeType !== XMLReader::ELEMENT) {
					continue;
				}
				if ($reader->localName === 'row') {
					$row = (int)($reader->getAttribute('r') ?? $row + 1);
					$column = 0;
				} elseif ($reader->localName === 'c') {
					$reference = $reader->getAttribute('r');
					$column = $reference === null ? $column + 1 : self::column($reference);
				} elseif ($reader->localName === 'f') {
					$index = $reader->getAttribute('t') === 'shared' ? $reader->getAttribute('si') : null;
					$text = $reader->readString();
					if ($index === null) {
						$formulas[$row][$column] = [$text, 0, 0];
					} elseif ($text !== '') {
						$shared[$index] = [$text, $row, $column];
						$formulas[$row][$column] = [$text, 0, 0];
					} elseif (isset($shared[$index])) {
						[$first, $firstRow, $firstColumn] = $shared[$index];
						$formulas[$row][$column] = [$first, $row - $firstRow, $column - $firstColumn];
					}
				}
			}
		} finally {
			$reader->close();
		}

		return $formulas;
	}

	/**
	 * The sheet's merged ranges. Only the first cell of a range holds its value.
	 *
	 * @return list<array{int, int, int, int}> [first row, first column, last row, last column]
	 * @throws RefusedException
	 */
	public function merges(string $sheet): array {
		$reader = $this->part($sheet);
		$merges = [];
		try {
			while ($reader->read()) {
				if ($reader->nodeType !== XMLReader::ELEMENT) {
					continue;
				}
				if ($reader->localName === 'sheetData') {
					// The cells are rows() business: step over them whole.
					$reader->next();
					continue;
				}
				if ($reader->localName === 'mergeCell') {
					$range = explode(':', (string)$reader->getAttribute('ref'));
					if (count($range) === 2) {
						$merges[] = [self::row($range[0]), self::column($range[0]), self::row($range[1]), self::column($range[1])];
					}
				}
			}
		} finally {
			$reader->close();
		}

		return $merges;
	}

	/**
	 * The sheet's cells filled with grey, row by row: row → column → true.
	 *
	 * @return array<int, array<int, true>>
	 * @throws RefusedException
	 */
	public function shaded(string $sheet): array {
		$grey = $this->greyStyles();
		$reader = $this->part($sheet);
		$shaded = [];
		try {
			$row = 0;
			$column = 0;
			while ($reader->read()) {
				if ($reader->nodeType !== XMLReader::ELEMENT) {
					continue;
				}
				if ($reader->localName === 'row') {
					$row = (int)($reader->getAttribute('r') ?? $row + 1);
					$column = 0;
				} elseif ($reader->localName === 'c') {
					$reference = $reader->getAttribute('r');
					$column = $reference === null ? $column + 1 : self::column($reference);
					if (isset($grey[(int)$reader->getAttribute('s')])) {
						$shaded[$row][$column] = true;
					}
				}
			}
		} finally {
			$reader->close();
		}

		return $shaded;
	}

	/**
	 * The cell styles whose solid fill is grey: a colour with its three parts
	 * equal, but white, or one of the theme's two background colours (0 and 2)
	 * made darker, which is how Excel's palette writes its greys.
	 *
	 * shortcut: a grey of the old indexed palette is not one, until a DEIS form
	 * closes a row with it (2017 heads a block with it, docs/adr/0015).
	 *
	 * @return array<int, true> by the style's number, a cell's «s»
	 * @throws RefusedException
	 */
	private function greyStyles(): array {
		if ($this->greyStyles !== null) {
			return $this->greyStyles;
		}
		$zip = new ZipArchive();
		$styles = $zip->open($this->path, ZipArchive::RDONLY) === true ? $zip->getFromName('xl/styles.xml') : false;
		if ($styles === false) {
			return $this->greyStyles = [];
		}

		$xpath = new \DOMXPath(self::document($styles));
		$grey = [];
		foreach ($xpath->query('/*/*[local-name()="fills"]/*') as $fill => $element) {
			$color = $xpath->query('*[@patternType="solid"]/*[local-name()="fgColor"]', $element)->item(0);
			$grey[$fill] = $color instanceof \DOMElement && (
				(in_array($color->getAttribute('theme'), ['0', '2'], true) && (float)$color->getAttribute('tint') < 0)
				|| preg_match('/^FF(?!FFFFFF)([0-9A-F]{2})\1\1$/i', $color->getAttribute('rgb')) === 1
			);
		}
		$this->greyStyles = [];
		foreach ($xpath->query('/*/*[local-name()="cellXfs"]/*') as $style => $element) {
			if ($element instanceof \DOMElement && ($grey[(int)$element->getAttribute('fillId')] ?? false)) {
				$this->greyStyles[$style] = true;
			}
		}

		return $this->greyStyles;
	}

	/**
	 * The box of cells one match of REFERENCE names, in a formula written $down
	 * rows and $right columns from the cell that holds it (formulas()).
	 *
	 * @param array<int, string> $reference
	 * @return array{int, int, int, int} [first row, first column, last row, last column]
	 */
	public static function box(array $reference, int $down, int $right): array {
		$first = [(int)$reference[5] + ($reference[4] === '' ? $down : 0), self::column($reference[3]) + ($reference[2] === '' ? $right : 0)];
		$last = isset($reference[9])
			? [(int)$reference[9] + ($reference[8] === '' ? $down : 0), self::column($reference[7]) + ($reference[6] === '' ? $right : 0)]
			: $first;

		return [...$first, ...$last];
	}

	/** 'AB12' → 28. */
	public static function column(string $reference): int {
		$column = 0;
		foreach (str_split(strtoupper((string)preg_replace('/\d+$/', '', $reference))) as $letter) {
			$column = $column * 26 + ord($letter) - 64;
		}

		return $column;
	}

	/** 'AB12' → 12. */
	private static function row(string $reference): int {
		return (int)preg_replace('/^[A-Za-z]+/', '', $reference);
	}

	/**
	 * @return array<string, string>
	 * @throws RefusedException
	 */
	private static function sheetsOf(string $workbook, string $relations): array {
		$targets = [];
		foreach (self::document($relations)->getElementsByTagNameNS('*', 'Relationship') as $relation) {
			$target = $relation->getAttribute('Target');
			// A target is relative to xl/ unless it says otherwise.
			$targets[$relation->getAttribute('Id')] = str_starts_with($target, '/') ? substr($target, 1) : 'xl/' . $target;
		}

		$sheets = [];
		foreach (self::document($workbook)->getElementsByTagNameNS('*', 'sheet') as $sheet) {
			// Transitional OOXML, which is what DEIS writes, or Strict.
			$id = $sheet->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id')
				?: $sheet->getAttributeNS('http://purl.oclc.org/ooxml/officeDocument/relationships', 'id');
			if (isset($targets[$id])) {
				$sheets[$sheet->getAttribute('name')] = $targets[$id];
			}
		}
		if ($sheets === []) {
			throw new RefusedException('La planilla no trae hojas.');
		}

		return $sheets;
	}

	/**
	 * Each <si> is one string: its text, or the text of its runs. Phonetic
	 * guides (<rPh>) are not part of the text.
	 *
	 * @return list<string>
	 * @throws RefusedException
	 */
	private static function sharedStrings(string $path): array {
		$reader = self::xml($path, 'xl/sharedStrings.xml');
		$strings = [];
		$current = null;
		$phonetic = 0;
		try {
			while ($reader->read()) {
				if ($reader->nodeType === XMLReader::ELEMENT) {
					if ($reader->localName === 'si') {
						if ($reader->isEmptyElement) {
							$strings[] = '';
						} else {
							$current = '';
						}
					} elseif ($reader->localName === 'rPh' && !$reader->isEmptyElement) {
						$phonetic++;
					} elseif ($reader->localName === 't' && $current !== null && $phonetic === 0) {
						$current .= $reader->readString();
					}
				} elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
					if ($reader->localName === 'si') {
						$strings[] = (string)$current;
						$current = null;
					} elseif ($reader->localName === 'rPh') {
						$phonetic--;
					}
				}
			}
		} finally {
			$reader->close();
		}

		return $strings;
	}

	/** @throws RefusedException */
	private function part(string $sheet): XMLReader {
		if (!isset($this->sheets[$sheet])) {
			throw new RefusedException(sprintf('La planilla no trae la hoja «%s».', $sheet));
		}

		return self::xml($this->path, $this->sheets[$sheet]);
	}

	/**
	 * A part of the zip, streamed. No network, and entities are left as they
	 * are (no LIBXML_NOENT), so a hostile workbook cannot reach anything.
	 *
	 * @throws RefusedException
	 */
	private static function xml(string $path, string $part): XMLReader {
		$reader = new XMLReader();
		if (@$reader->open('zip://' . $path . '#' . $part, null, LIBXML_NONET | LIBXML_COMPACT) !== true) {
			throw new RefusedException(self::NOT_A_WORKBOOK);
		}

		return $reader;
	}

	/** @throws RefusedException */
	private static function document(string $xml): \DOMDocument {
		$document = new \DOMDocument();
		if (@$document->loadXML($xml, LIBXML_NONET) !== true) {
			throw new RefusedException(self::NOT_A_WORKBOOK);
		}

		return $document;
	}
}
