<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Integration;

use OCA\Estadistica\BackgroundJob\ResumenJob;
use OCA\Estadistica\Goals\Goals;
use OCA\Estadistica\Migration\EnsureSeedData;
use OCA\Estadistica\Service\EstablishmentConfig;
use OCA\Estadistica\Service\YearWindow;
use OCP\BackgroundJob\IJobList;
use OCP\Migration\IOutput;
use OCP\Server;

/**
 * The «Metas sanitarias» dashboard widget (#171), asked over HTTP through
 * core's widget-items API as IntraVox's app block and the dashboard ask it.
 * The sample metas are this year's and the only ones loaded; every figure is a
 * manual meta's cumplimiento informado, so no REM rows are needed.
 */
class MetasWidgetTest extends IntegrationTestCase {
	private const WIDGET = 'estadistica-metas';

	private const ESTAB = 900001;

	protected function setUp(): void {
		parent::setUp();
		$this->provision(EstablishmentConfig::KEY_DEIS, (string)self::ESTAB);
		$this->awaitEstablishment();
	}

	protected function tearDown(): void {
		foreach (['estadistica_commitment', 'estadistica_resumen'] as $table) {
			$this->db()->executeStatement("DELETE FROM *PREFIX*$table WHERE estab = ?", [self::ESTAB]);
		}
		Server::get(IJobList::class)->remove(ResumenJob::class);
		// The metas the app ships, back.
		$this->db()->executeStatement('DELETE FROM *PREFIX*estadistica_goal');
		Server::get(EnsureSeedData::class)->run($this->createStub(IOutput::class));
		parent::tearDown();
	}

	/**
	 * P is 60 points short of its nacional 100. Q is 5 short of its
	 * comprometida 25 (against the nacional it would be 80, and first). R
	 * cumple. S has no cumplimiento, and C no denominador, so neither has a
	 * distance: they close the list in the resolución's order.
	 */
	public function testTheMetasComeFurthestFromCumpleFirst(): void {
		$year = $this->sample();

		$items = $this->widget()['items'];

		self::assertSame(['Meta P · Nombre P', 'Meta Q · Nombre Q', 'Meta R · Nombre R', 'Meta S · Nombre S', 'Meta C · Nombre C'], array_column($items, 'title'));
		self::assertSame([
			'40 % · meta nacional 100 %',
			'20 % · meta comprometida 25 %',
			'90,5 % · meta nacional 80 %',
			'Sin informar · meta nacional 100 %',
			"Falta el denominador oficial de $year · meta nacional 50 %",
		], array_column($items, 'subtitle'));
		foreach ($items as $item) {
			self::assertStringEndsWith('/apps/estadistica/#/resumen', $item['link']);
			self::assertStringEndsWith('/estadistica/img/app-dark.svg', $item['iconUrl']);
		}
		self::assertSame(['Meta P · Nombre P', 'Meta Q · Nombre Q', 'Meta R · Nombre R'], array_column($this->widget(3)['items'], 'title'), 'a limit keeps the furthest');
	}

	public function testTheWidgetLinksToTheResumen(): void {
		$widget = $this->get('/apps/dashboard/api/v1/widgets')[self::WIDGET];

		self::assertSame('Metas sanitarias', $widget['title']);
		self::assertStringEndsWith('/apps/estadistica/#/resumen', $widget['widget_url']);
	}

	public function testWithNoMetasLoadedItSaysSo(): void {
		$this->db()->executeStatement('DELETE FROM *PREFIX*estadistica_goal');

		$answer = $this->widget();

		self::assertSame([], $answer['items']);
		self::assertSame('No hay Metas Sanitarias cargadas.', $answer['emptyContentMessage']);
	}

	/** Loads the sample metas in place of the shipped ones, their figures typed; returns their year. */
	private function sample(): int {
		$year = Server::get(YearWindow::class)->currentYear();
		$goals = Server::get(Goals::class);
		$this->db()->executeStatement('DELETE FROM *PREFIX*estadistica_goal');
		$meta = static fn (string $codigo, int $nacional, array $rest = ['manual' => true]): array => ['codigo' => $codigo, 'nombre' => "Nombre $codigo", 'indicador' => "Indicador $codigo", 'meta_nacional' => $nacional] + $rest;
		$goals->store([
			'anio' => $year,
			'version' => 1,
			'nombre' => 'Metas de prueba',
			'referencia' => 'MetasWidgetTest',
			'diccionarios' => ['rem-a' => 'SA_99_V1.0'],
			'indicadores' => [
				$meta('R', 80),
				$meta('S', 100),
				$meta('C', 50, [
					'numerador' => ['fuente' => 'rem-a', 'periodo' => ['desde' => "$year-01", 'hasta' => "$year-12"], 'sumar' => [['codigos' => ['02010420'], 'columnas' => ['col08']]]],
					'denominador' => ['comprometido' => true],
				]),
				$meta('Q', 100),
				$meta('P', 100),
			],
		]);
		$goals->commit($year, [
			['codigo' => 'P', 'cumplimiento' => 40],
			['codigo' => 'Q', 'cumplimiento' => 20, 'meta' => 25],
			['codigo' => 'R', 'cumplimiento' => 90.5],
		]);

		return $year;
	}

	/** The web server caches app config for a few seconds, and occ cannot clear it: waits until it answers for the sample establishment. */
	private function awaitEstablishment(): void {
		$deadline = microtime(true) + 30;
		while ($this->get('/apps/estadistica/api/v1/resumen')['establecimiento'] !== (string)self::ESTAB) {
			self::assertLessThan($deadline, microtime(true), 'the web server never saw the sample establishment');
			usleep(200_000);
		}
	}

	/** @return array{items: list<array<string, string>>, emptyContentMessage: string} */
	private function widget(int $limit = 7): array {
		return $this->get('/apps/dashboard/api/v2/widget-items?widgets%5B%5D=' . self::WIDGET . "&limit=$limit")[self::WIDGET];
	}

	/** An OCS GET as admin against the instance's own web server, from inside its container. */
	private function get(string $path): array {
		$curl = curl_init('http://localhost/ocs/v2.php' . $path);
		curl_setopt_array($curl, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_USERPWD => 'admin:admin',
			CURLOPT_HTTPHEADER => ['OCS-APIRequest: true', 'Accept: application/json'],
			CURLOPT_TIMEOUT => 60,
		]);
		$body = curl_exec($curl);
		self::assertSame(200, curl_getinfo($curl, CURLINFO_RESPONSE_CODE), "GET $path");

		return json_decode((string)$body, true, 64, JSON_THROW_ON_ERROR)['ocs']['data'];
	}
}
