<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Consult;

use APS\Common\Text;
use Closure;
use OCA\Estadistica\Catalog\FormStructure;

/**
 * What DEIS's manual says of a sección, in its own words (docs/adr/0016). The
 * texts are seeds/manual-rem.json, which tools/manual-rem.py writes.
 *
 * @psalm-import-type Hoja from FormStructure
 * @psalm-type TextoDelManual = array{titulo: string, anio: int, pagina: int, texto: list<string>, sigue: ?int}
 */
final class Manual {
	private const TEXTS = __DIR__ . '/../../seeds/manual-rem.json';

	/**
	 * The text of the manual of the form's own year or, for a form newer than the
	 * last manual, that one's when its form had the sección with the same letter
	 * and title. Null when there is none.
	 *
	 * @param Closure(int): array<array-key, Hoja> $forms a year's hojas of $serie; none when it has no form
	 * @param string $seccion its name in the form of $anio (RemForm::keyed())
	 * @return ?TextoDelManual
	 */
	public static function of(Closure $forms, int $anio, string $serie, string $hoja, string $seccion): ?array {
		['documentos' => $documents, 'formularios' => $texts] = json_decode((string)file_get_contents(self::TEXTS), true, flags: JSON_THROW_ON_ERROR);
		$last = max(array_keys($texts));
		if ($anio > $last) {
			$seccion = self::sameIn($forms($last)[$hoja] ?? null, RemForm::keyed($forms($anio)[$hoja])[$seccion]);
			$anio = $last;
		}
		$text = $texts[$anio][$serie][$hoja][$seccion] ?? null;

		return $text === null ? null : [
			'titulo' => $documents[$anio][$serie]['titulo'],
			'anio' => $anio,
			'pagina' => $text['pagina'],
			'texto' => $text['texto'],
			'sigue' => $text['sigue'] ?? null,
		];
	}

	/**
	 * The name in $form of the sección with the letter and the title of $seccion; '' when it has none.
	 *
	 * @param ?Hoja $form
	 * @param array{letra: string, titulo: string, ...} $seccion
	 */
	private static function sameIn(?array $form, array $seccion): string {
		$named = static fn (array $one): array => [$one['letra'], preg_replace('/\s+/', ' ', trim(Text::fold($one['titulo'])))];

		return (string)array_key_first(array_filter($form === null ? [] : RemForm::keyed($form), static fn (array $one): bool => $named($one) === $named($seccion)));
	}
}
