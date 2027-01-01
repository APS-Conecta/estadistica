<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Unit\Consult;

use APS\Common\Text;
use OCA\Estadistica\Catalog\DictionaryParser;
use OCA\Estadistica\Consult\Manual;
use OCA\Estadistica\Consult\RemForm;
use OCA\Estadistica\Tests\Unit\Xlsx\XlsxFixture;
use OCA\Estadistica\Xlsx\XlsxReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What DEIS's manuals say of a sección, beside its ten forms of 2026 and 2027,
 * and what is shown of it in a form of another year.
 */
final class ManualTest extends TestCase {
	/** The secciones of each form its manual says nothing of; «B» is the whole hoja of BS. */
	private const WITHOUT = [
		'A 2026' => ['A03 A', 'A03 B', 'A03 D', 'A11 A', 'A19a A', 'A19a B', 'A21 C', 'A21 C.2', 'A23 M', 'A24 D', 'A24 H', 'A28 A', 'A28 B', 'A28 C', 'A30AR A', 'A30AR F', 'A32 D', 'A32 E1', 'A34 A', 'A34 D'],
		'A 2027' => ['A03 A', 'A03 B', 'A03 D', 'A11 A', 'A19a A', 'A19a B', 'A21 C', 'A21 C.2', 'A23 M', 'A24 D', 'A24 H', 'A28 A', 'A28 B', 'A28 C', 'A30AR A', 'A30AR F', 'A32 D', 'A32 L', 'A32 N', 'A34 A', 'A34 D'],
		'BS 2026' => ['B', 'B17 A', 'B17 D', 'B17 E', 'B17 F', 'B17 H', 'B17 I', 'B17 J', 'B17 K', 'B17 L', 'B17 M', 'B17 N', 'B17 O'],
		'BS 2027' => ['B', 'B17 A', 'B17 B', 'B17 C', 'B17 D', 'B17 E', 'B17 F', 'B17 G', 'B17 H', 'B17 I', 'B17 J', 'B17 K', 'B17 L'],
		'P 2026' => ['P12 A', 'P12 B'],
		'P 2027' => ['P12 A', 'P12 B'],
	];

	/** The ones DEIS itself ends with no full stop, in their last words. */
	private const ENDS = [
		'A 2026' => ['A01 H', 'A03 D.2', 'A04 C', 'A04 R', 'A06 G', 'A08 O', 'A08 Q', 'A09 E', 'A19a A.2', 'A19a A.4', 'A19a D', 'A21 C.1.2', 'A27 J', 'A28 B.6', 'A32 C'],
		'A 2027' => ['A04 C', 'A04 Q', 'A05 U', 'A08 O', 'A08 Q', 'A19a A.4', 'A19a D', 'A27 J', 'A28 A.10', 'A28 B.6', 'A33 C'],
		'BS 2026' => ['B17 S'],
		'BS 2027' => ['B17 O'],
		'P 2027' => ['P5 A.1', 'P7 C'],
	];

	/** The ones with a table, and the page where it starts: their text stops before it. */
	private const CUT = [
		'A 2026' => ['A03 D.1' => 67, 'A03 H' => 85, 'A25 C' => 425, 'A25 G.3' => 440],
		'A 2027' => ['A03 D.1' => 67, 'A03 H' => 85, 'A25 C' => 441, 'A25 G.3' => 456],
	];

	/** @var array<string, array> a form's hojas, parsed once */
	private static array $official = [];

	public static function tearDownAfterClass(): void {
		self::$official = [];
	}

	/** @return array<string, array> DEIS's own hojas; none of a year not in tests/fixtures */
	private static function official(string $serie, int $anio): array {
		return self::$official["$serie $anio"] ??= in_array($anio, [2026, 2027], true)
			? DictionaryParser::parse(XlsxReader::open(XlsxFixture::official($serie, $anio)))['hojas']
			: [];
	}

	private static function seed(string $name): array {
		return json_decode((string)file_get_contents(__DIR__ . "/../../../seeds/$name.json"), true, flags: JSON_THROW_ON_ERROR);
	}

	/** @return iterable<string, array{string, int}> */
	public static function forms(): iterable {
		foreach ([2026, 2027] as $anio) {
			foreach (['A', 'BM', 'BS', 'D', 'P'] as $serie) {
				yield "$serie $anio" => [$serie, $anio];
			}
		}
	}

	/** @return list<string> the words of a title that say something */
	private static function words(string $title): array {
		preg_match_all('/[a-z]{4,}/', Text::fold($title), $words);

		return $words[0];
	}

	/** What is shown of a sección. $extra are forms in the place of DEIS's. */
	private static function of(int $anio, string $serie, string $hoja, string $seccion, array $extra = []): ?array {
		return Manual::of(static fn (int $year): array => $extra[$year] ?? self::official($serie, $year), $anio, $serie, $hoja, $seccion);
	}

	#[DataProvider('forms')]
	public function testEveryTextIsOfASeccionOfItsForm(string $serie, int $anio): void {
		['documentos' => $documents, 'formularios' => $forms] = self::seed('manual-rem');
		$manual = self::seed('lectura-rem')['documentos'][$anio][$serie];
		$texts = $forms[$anio][$serie];
		$hojas = self::official($serie, $anio);

		self::assertSame($manual['titulo'], $documents[$anio][$serie]['titulo']);
		self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $documents[$anio][$serie]['sha256']);
		self::assertSame(array_keys($hojas), array_keys($texts));
		$without = $open = $cut = $rules = [];
		foreach ($hojas as $hoja => $form) {
			$secciones = RemForm::keyed($form);
			self::assertSame(array_keys(array_intersect_key($secciones, $texts[$hoja])), array_keys($texts[$hoja]), "$hoja: its secciones, in its order");
			$missing = array_keys(array_diff_key($secciones, $texts[$hoja]));
			array_push($without, ...(count($missing) === count($secciones) ? [(string)$hoja] : array_map(static fn (string|int $key): string => "$hoja $key", $missing)));
			foreach ($texts[$hoja] as $key => $entry) {
				$name = "$hoja $key";
				self::assertNotSame([], array_intersect(self::words($entry['titulo']), self::words($secciones[$key]['titulo'])), "$name: the manual writes «{$entry['titulo']}»");
				self::assertContains($entry['pagina'], range(1, $manual['paginas']), $name);
				foreach ($entry['texto'] as $paragraph) {
					self::assertDoesNotMatchRegularExpression('/^\s|\s$|\s{2}|[^\S ]|\p{C}|^Secci[oó]n [A-Z][\d.]*:|MANUAL REM 20/u', $paragraph, $name);
					if (preg_match('/Reglas (de )?consistencia:?$|^R\.\d+:/u', $paragraph) === 1) {
						$rules[] = "$name: " . mb_substr($paragraph, -40);
					}
				}
				if (isset($entry['sigue'])) {
					$cut[$name] = $entry['sigue'];
				}
				if (preg_match('/[.!?][)”"»]*$/u', end($entry['texto'])) !== 1) {
					$open[] = $name;
				}
			}
		}
		self::assertSame([], $rules, 'the consistency rules are another part of the manual');
		self::assertSame(self::WITHOUT["$serie $anio"] ?? [], $without);
		self::assertSame(self::ENDS["$serie $anio"] ?? [], $open, 'any other ends at the end of a sentence');
		self::assertSame(self::CUT["$serie $anio"] ?? [], $cut);
	}

	public function testASeccionHasTheTextAndThePageOfTheManualOfItsYear(): void {
		$of2026 = self::of(2026, 'P', 'P6', 'A.1');
		$of2027 = self::of(2027, 'P', 'P6', 'A.1');

		self::assertSame(['Manual Serie REM P 2026, versión 1.1', 2026, 114, null], [$of2026['titulo'], $of2026['anio'], $of2026['pagina'], $of2026['sigue']]);
		self::assertStringStartsWith('En esta sección corresponde registrar el número de población en control en establecimientos que brindan atención primaria de salud, tales como Hospitales de baja complejidad,', $of2026['texto'][1]);
		self::assertSame(['Manual Serie REM P 2027, versión 1.0', 2027, 116], [$of2027['titulo'], $of2027['anio'], $of2027['pagina']]);
		self::assertSame(67, self::of(2026, 'A', 'A03', 'D.1')['sigue']);
	}

	/** The manual of 2026 heads the form's S as «Sección O», and its O is of another thing. */
	public function testALetterTheManualMistakesIsOfTheSeccionWithItsTitle(): void {
		self::assertSame([null, 2026], [self::of(2026, 'BS', 'B17', 'O'), self::of(2026, 'BS', 'B17', 'S')['anio'] ?? null]);
	}

	public function testASeccionTheManualDoesNotDescribeHasNoText(): void {
		self::assertNull(self::of(2026, 'P', 'P12', 'A'));
		self::assertNull(self::of(2026, 'BS', 'B', '11'));
	}

	public function testAYearBeforeTheFirstManualHasNone(): void {
		self::assertNull(self::of(2025, 'P', 'P6', 'A.1', [2025 => self::official('P', 2026)]));
	}

	/** The form of 2027 taken for the one of 2029, as it is and with the sección changed. */
	public function testANewerFormShowsTheLastManualOnlyWithTheSameLetterAndTitle(): void {
		$form = self::official('P', 2027);
		$with = static function (array $change) use ($form): array {
			$form['P6']['secciones'] = array_map(static fn (array $one): array => $one['letra'] === 'A.1' ? $change + $one : $one, $form['P6']['secciones']);

			return [2029 => $form];
		};

		$same = self::of(2029, 'P', 'P6', 'A.1', [2029 => $form]);
		self::assertSame([2027, 116], [$same['anio'], $same['pagina']]);
		self::assertSame(116, self::of(2029, 'P', 'P6', 'A.1', $with(['titulo' => 'Población  en control en APS al corte']))['pagina'] ?? null, 'capitals, accents and spaces are not the title');
		self::assertNull(self::of(2029, 'P', 'P6', 'A.1', $with(['titulo' => 'POBLACIÓN EN CONTROL EN OTRA PARTE'])));
		self::assertNull(self::of(2029, 'P', 'P6', 'Z.9', $with(['letra' => 'Z.9'])));
		self::assertNull(self::of(2029, 'P', 'P6', 'A.1', [2029 => $form, 2027 => []]), 'with no form of 2027 to compare');
		self::assertNull(self::of(2029, 'P', 'P99', 'A.1', [2029 => ['P99' => $form['P6']]]), 'a hoja that is new');
	}
}
