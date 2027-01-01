<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Integration;

use OCA\Estadistica\Controller\RemController;
use OCA\Estadistica\Service\EstablishmentConfig;
use OCA\Estadistica\Tests\Unit\Rem\ZipFixture;
use OCA\Estadistica\Tests\Unit\Xlsx\XlsxFixture;
use OCP\AppFramework\Http;
use OCP\Server;
use ReflectionMethod;
use SensitiveParameter;

/** «Consultar el REM» at POST rem/buscar: a question in plain words, with our centre's figures beside what it finds. */
final class RemSearchTest extends RemTestCase {
	private static function answer(string $question): array {
		$response = Server::get(RemController::class)->buscar($question);
		self::assertSame(Http::STATUS_OK, $response->getStatus(), json_encode($response->getData()) ?: '');

		return $response->getData();
	}

	/** «P6 A.1 25» */
	private static function rowName(array $fila): string {
		return "{$fila['hoja']} {$fila['seccion']} {$fila['fila']}";
	}

	/** The five forms of 2027, with the figures of $rows in Serie P. */
	private static function loadForms(string ...$rows): void {
		foreach (['A', 'BM', 'BS', 'D', 'P'] as $serie) {
			self::load(2027, $serie, (string)file_get_contents(XlsxFixture::official($serie, 2027)), ...($serie === 'P' ? $rows : []));
		}
	}

	/** The list of trial questions, each asked twice, and each time in under a second. */
	public function testEachTrialQuestionGivesItsRowOrItsListInUnderASecond(): void {
		self::loadForms(ZipFixture::row(2027, 6, '900001', self::MAIN, [1 => '1004']));
		$trials = json_decode((string)file_get_contents(__DIR__ . '/../fixtures/preguntas-rem.json'), true, flags: JSON_THROW_ON_ERROR);
		self::assertGreaterThan(30, count($trials));
		$slowest = 0.0;
		foreach ($trials as $trial) {
			$answers = [];
			foreach ([0, 1] as $time) {
				$start = hrtime(true);
				$answers[$time] = self::answer($trial['pregunta']);
				$slowest = max($slowest, (hrtime(true) - $start) / 1e9);
			}
			self::assertSame($answers[0], $answers[1], $trial['pregunta']);
			['lugar' => $lugar, 'abre' => $opens, 'filas' => $filas] = $answers[0];
			$rows = array_map(self::rowName(...), $filas);
			if (isset($trial['lugar'])) {
				self::assertSame([$trial['lugar'], 2027, []], ["{$lugar['hoja']} {$lugar['seccion']}", $lugar['anio'], $rows], $trial['pregunta']);
			} elseif (isset($trial['ninguna'])) {
				self::assertSame([null, false, []], [$lugar, $opens, $rows], $trial['pregunta']);
			} elseif (isset($trial['abre'])) {
				self::assertSame([null, true, $trial['abre']], [$lugar, $opens, $rows[0]], $trial['pregunta']);
				self::assertLessThanOrEqual(5, count($rows), $trial['pregunta']);
			} else {
				self::assertSame([null, false, $trial['lista'][0], []], [$lugar, $opens, $rows[0], array_diff($trial['lista'], $rows)], $trial['pregunta']);
				self::assertLessThanOrEqual(10, count($rows), $trial['pregunta']);
			}
		}
		fwrite(STDERR, sprintf("\nThe slowest of %d trial questions took %.3f s\n", count($trials), $slowest));
		self::assertLessThan(1.0, $slowest);
	}

	public function testARowHasItsNewestFigureItsDateItsOriginAndItsEvolution(): void {
		self::junes([2025 => [self::MAIN => [1 => '900']], 2026 => [self::MAIN => [1 => '1004'], 'P6221600' => [1 => '60']]]);

		$main = array_values(array_filter(self::answer('personas en control en el programa de salud mental')['filas'], static fn (array $fila): bool => $fila['codigo'] === self::MAIN))[0];
		self::assertSame([2026, 'P', 'P6', 'A.1', 'A.1', 13, ['Número de personas en control en el programa'], null], [$main['anio'], $main['serie'], $main['hoja'], $main['seccion'], $main['letra'], $main['fila'], $main['niveles'], $main['hasta']]);
		self::assertSame(['2026-06', 1004.0, 'datos públicos DEIS', '2026-06'], [$main['mes'], $main['cifra'], $main['origen'], $main['fecha_corte']]);
		self::assertSame([['2025-06', '2026-06'], [900.0, 1004.0]], [$main['fechas'], $main['cifras']]);
		self::assertStringContainsStringIgnoringCase('ambos sexos', implode(' ', $main['columna']));

		$filas = array_column(self::answer('depresión en control')['filas'], null, 'codigo');
		self::assertSame(['2026-06', 60.0, [null, 60.0]], [$filas['P6221600']['mes'], $filas['P6221600']['cifra'], $filas['P6221600']['cifras']], 'nobody filled it in 2025');
		$blank = array_values(array_filter($filas, static fn (array $fila): bool => $fila['codigo'] !== 'P6221600'))[0];
		self::assertSame([null, null, null, null, []], [$blank['mes'], $blank['cifra'], $blank['origen'], $blank['fecha_corte'], $blank['cifras']], 'a blank is no 0');
	}

	/** «PAP» left Serie P with the form of 2025. */
	public function testARowOnlyAnEarlierFormHadSaysItsLastYear(): void {
		self::junes([2023 => [], 2024 => []]);
		$dictionary = (string)file_get_contents(XlsxFixture::official('P', 2027));
		self::load(2027, 'P', $dictionary);

		$filas = self::answer('pap vigente')['filas'];

		self::assertNotSame([], $filas);
		foreach ($filas as $fila) {
			self::assertSame(['P12', 2024, 2024], [$fila['hoja'], $fila['anio'], $fila['hasta']]);
		}
		self::assertNull(self::answer('personas mayores en control')['filas'][0]['hasta']);
	}

	/** What is kept of the forms is of the ones there are, not of the ones there were. */
	public function testAFormLoadedAfterAQuestionIsSearchedToo(): void {
		self::load(2025, 'D', self::yearForm('Hombres', 'Leche purita'));
		self::assertSame([], self::answer('leche cereal')['filas']);

		self::load(2026, 'D', self::yearForm('Hombres', 'Leche cereal'));

		self::assertSame([2026], array_column(self::answer('leche cereal')['filas'], 'anio'));
	}

	/** The hoja opens where the centre has a figure. */
	public function testAHojaOpensAtItsFirstSeccionWithAFigure(): void {
		self::loadP(self::deis(6, 'P6241010', [1 => '3']), self::deis(6, 'P6221601', [1 => '0']));
		self::assertSame('A.1', self::answer('P6')['lugar']['seccion']);

		self::loadP(self::deis(6, 'P6241060', [1 => '3']));
		self::load(2027, 'P', (string)file_get_contents(XlsxFixture::official('P', 2027)));
		self::assertSame(['anio' => 2026, 'serie' => 'P', 'hoja' => 'P6', 'seccion' => 'B.1'], self::answer('P6')['lugar'], 'the newest form has no figure yet');
	}

	public function testAQuestionTooLongAndAnInstallWithoutItsEstablishmentAreRefused(): void {
		$controller = Server::get(RemController::class);
		self::loadP();
		self::assertSame(Http::STATUS_OK, $controller->buscar(str_repeat('ñ', 200))->getStatus(), '200 letters, not bytes');

		$response = $controller->buscar(str_repeat('ñ', 201));
		self::assertSame([Http::STATUS_UNPROCESSABLE_ENTITY, ['message' => 'Tu pregunta es muy larga: escríbela en 200 caracteres o menos.']], [$response->getStatus(), $response->getData()]);

		$this->provision(EstablishmentConfig::KEY_DEIS, '');
		$response = $controller->buscar('xqzt');
		self::assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		self::assertStringContainsString('establecimiento configurado', $response->getData()['message']);
	}

	/** An exception's trace, which the server logs, has no question in it. */
	public function testNoTraceOfAnExceptionHasTheQuestion(): void {
		foreach ([[RemController::class, 'buscar'], ['OCA\Estadistica\Consult\RemSearch', 'answer'], ['OCA\Estadistica\Consult\Question', '__construct'], ['OCA\Estadistica\Consult\Question', 'words'], ['OCA\Estadistica\Consult\Question', 'name']] as [$class, $method]) {
			self::assertNotSame([], (new ReflectionMethod($class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class), "$class::$method");
		}
	}
}
