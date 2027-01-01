<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Integration;

use OCA\Estadistica\Catalog\Catalog;
use OCA\Estadistica\Consult\RemForm;
use OCA\Estadistica\Consult\RemSearch;
use OCA\Estadistica\Consult\RemWorkbook;
use OCA\Estadistica\Controller\RemController;
use OCA\Estadistica\Service\EstablishmentConfig;
use OCA\Estadistica\Tests\Unit\Rem\ZipFixture;
use OCA\Estadistica\Tests\Unit\Xlsx\XlsxFixture;
use OCP\App\IAppManager;
use OCP\AppFramework\Http;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IRequest;
use OCP\Server;
use RuntimeException;
use SensitiveParameterValue;

/** «Consultar el REM» at POST rem/buscar: a question in plain words, with our centre's figures beside what it finds. */
final class RemSearchTest extends RemTestCase {
	private static function answer(string $question, ?RemController $controller = null): array {
		$response = ($controller ?? Server::get(RemController::class))->buscar($question);
		self::assertSame(Http::STATUS_OK, $response->getStatus(), json_encode($response->getData()) ?: '');

		return $response->getData();
	}

	/** The controller over another cache: the server's own keeps nothing in PHP's command line. */
	private static function over(ICacheFactory $caches): RemController {
		return new RemController(Server::get(IRequest::class), Server::get(RemForm::class), new RemSearch(Server::get(RemForm::class), Server::get(Catalog::class), $caches, Server::get(IAppManager::class)), Server::get(RemWorkbook::class));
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
				self::assertSame([null, true, $trial['abre'], $trial['junto'] ?? $rows[1] ?? null], [$lugar, $opens, $rows[0], $rows[1] ?? null], $trial['pregunta']);
				self::assertSame([$trial['pedidas'] ?? [], $trial['pide'] ?? []], [$filas[0]['pedidas'], array_intersect_key($answers[0]['pide'], $trial['pide'] ?? [])], $trial['pregunta']);
				self::assertSame($rows, array_unique($rows), 'no row is twice');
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

	/** «PAP» left Serie P with the form of 2025: its main row is the one of the form in use, and the rows of 2024 go with it. */
	public function testARowOnlyAnEarlierFormHadSaysItsLastYear(): void {
		self::junes([2023 => [], 2024 => []]);
		$dictionary = (string)file_get_contents(XlsxFixture::official('P', 2027));
		self::load(2027, 'P', $dictionary);

		$filas = self::answer('pap vigente')['filas'];

		self::assertSame(['P12 A1 24', 2027, null], [self::rowName($filas[0]), $filas[0]['anio'], $filas[0]['hasta']]);
		$filas = array_slice($filas, 1);
		self::assertNotSame([], $filas);
		foreach ($filas as $fila) {
			self::assertSame(['P12', 2024, 2024], [$fila['hoja'], $fila['anio'], $fila['hasta']]);
		}
		self::assertNull(self::answer('personas mayores en control')['filas'][0]['hasta']);
	}

	/** What is kept of the forms is of the ones there are, not of the ones there were. */
	public function testAFormLoadedAfterAQuestionIsSearchedToo(): void {
		$kept = [];
		$writes = 0;
		$cache = $this->createStub(ICache::class);
		$cache->method('get')->willReturnCallback(static function (string $key) use (&$kept): mixed {
			return $kept[$key] ?? null;
		});
		$cache->method('set')->willReturnCallback(static function (string $key, mixed $value) use (&$kept, &$writes): bool {
			$kept[$key] = $value;
			$writes++;

			return true;
		});
		$caches = $this->createStub(ICacheFactory::class);
		$caches->method('createDistributed')->willReturn($cache);
		$controller = self::over($caches);

		self::load(2025, 'D', self::yearForm('Hombres', 'Leche purita'));
		self::assertSame([2025], array_column(self::answer('leche purita', $controller)['filas'], 'anio'));
		self::assertSame([], self::answer('leche cereal', $controller)['filas']);
		self::assertSame(1, $writes, 'the second question reads what the first kept');

		self::load(2026, 'D', self::yearForm('Hombres', 'Leche cereal'));

		self::assertSame([2026], array_column(self::answer('leche cereal', $controller)['filas'], 'anio'));
		self::assertSame(2, $writes);
	}

	/** The year whose form the page opens a row in depends on antes: with the figures ending in 2026, a row new in 2027, or with another text, is not in the form of 2026. */
	public function testARowOfANewerFormSaysWhereItStopsBeingTheSame(): void {
		self::load(2026, 'A', (string)file_get_contents(XlsxFixture::official('A', 2026)), self::deis(3, '06020201', [4 => '5']));
		self::load(2027, 'A', (string)file_get_contents(XlsxFixture::official('A', 2027)));
		$place = static function (string $question): array {
			['abre' => $opens, 'filas' => [$fila]] = self::answer($question);

			return [$opens, $fila['anio'], $fila['codigo'], $fila['niveles'], $fila['mes'], $fila['fechas'], $fila['antes']];
		};

		self::assertSame(
			[true, 2027, '05992016', ['Total Ingresos'], null, ['2026-03'], ['anio' => 2026, 'motivo' => 'sin_fila', 'niveles' => []]],
			$place('ingresos a cesación tabáquica'),
		);
		self::assertSame(
			[true, 2027, '26300110', ['Familia con niños/as de 0 a 9 años con problemas y/o trastornos de salud mental'], null, ['2026-03'], ['anio' => 2026, 'motivo' => 'otro_texto', 'niveles' => ['Familia con niños/as de 5 a 9 años con problemas y/o trastornos de salud mental']]],
			$place('26300110'),
		);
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

	/** An exception's trace, which the server logs, has no question in it: here, of a cache that fails. */
	public function testNoTraceOfAnExceptionHasTheQuestion(): void {
		$question = 'pregunta ' . bin2hex(random_bytes(6));
		$caches = $this->createStub(ICacheFactory::class);
		$caches->method('createDistributed')->willReturnCallback(static fn (): never => throw new RuntimeException('no cache'));
		$controller = self::over($caches);
		$ignored = (string)ini_set('zend.exception_ignore_args', '0');
		try {
			$controller->buscar($question);
			self::fail('the cache did not fail');
		} catch (RuntimeException $e) {
			$thrown = $e;
		} finally {
			ini_set('zend.exception_ignore_args', $ignored);
		}

		$args = array_column($thrown->getTrace(), 'args', 'function');
		foreach (['answer', 'buscar'] as $function) {
			self::assertCount(1, $args[$function] ?? [], "the arguments of $function() are in the trace");
			self::assertInstanceOf(SensitiveParameterValue::class, $args[$function][0]);
		}
		$texts = [$thrown->getMessage()];
		$all = array_column($thrown->getTrace(), 'args');
		array_walk_recursive($all, static function (mixed $arg) use (&$texts): void {
			$texts[] = is_string($arg) ? $arg : '';
		});
		self::assertStringNotContainsString($question, implode("\n", $texts));
	}
}
