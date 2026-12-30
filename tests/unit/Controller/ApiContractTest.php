<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Unit\Controller;

use OCA\Estadistica\Controller\ApiController;
use OCA\Estadistica\Db\IngestState;
use OCA\Estadistica\Goals\GoalEvaluator;
use OCA\Estadistica\Goals\GoalSeed;
use OCA\Estadistica\Goals\Resumen;
use OCA\Estadistica\Goals\ResumenStore;
use OCA\Estadistica\Query\QueryExecutor;
use OCA\Estadistica\Query\QuerySpec;
use OCA\Estadistica\Service\Sources;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionParameter;

/**
 * The schema↔served-payload drift test (farmacia's L2-10), for the indicadores
 * (acceptance a14) and the resumen: openapi.json names exactly the keys the routes serve. The spec is
 * generated from ApiController's @return docblocks and the served shape is
 * read from the shapers that build it (Sources, QueryExecutor::label,
 * GoalEvaluator::response, ::indicator and ::month, Resumen::response and
 * ::card, and ResumenStore::served), so this test holds the two together
 * without either copying the other.
 */
final class ApiContractTest extends TestCase {
	private const FUENTE = ['id', 'nombre', 'origen', 'fecha_corte', 'filas', 'estado', 'anios'];

	private const ANIO = ['anio', 'fecha_corte', 'filas', 'estado', 'sin_descripcion', 'etiquetas_de'];

	private const ETIQUETA = ['codigo', 'hoja', 'seccion', 'prestacion', 'columnas', 'nota'];

	private const METAS = ['anios', 'anio', 'nombre', 'referencia', 'nota', 'diccionarios', 'version', 'establecimiento', 'pares', 'aviso', 'fuentes', 'fecha_corte_local', 'indicadores'];

	private const META = ['codigo', 'nombre', 'indicador', 'resolucion', 'meta_nacional', 'meta_comprometida', 'peso', 'nota', 'numerador', 'denominador', 'manual', 'cumplimiento', 'denominador_comprometido', 'poblacion', 'meses'];

	private const MES = ['mes', 'numerador', 'denominador', 'porcentaje', 'brecha_comprometida', 'brecha_nacional', 'nacional', 'pares'];

	private const POBLACION = ['comprometida', 'corte', 'factor', 'falta_oficial'];

	private const RESUMEN = ['anio', 'nombre', 'referencia', 'establecimiento', 'metas', 'nota'];

	private const TARJETA_META = ['codigo', 'nombre', 'indicador', 'resolucion', 'meta_nacional', 'meta_comprometida', 'manual', 'estado', 'mes', 'datos_al', 'numerador', 'denominador', 'porcentaje', 'cumple', 'historico', 'origen', 'fecha_corte', 'meta_minima'];

	private const MINIMA = ['porcentaje', 'base', 'motivo'];

	private const HISTORICO = ['anio', 'estado', 'cierre', 'meses', 'ruta'];

	private const CIFRA = ['mes', 'numerador', 'denominador', 'porcentaje', 'origen', 'fecha_corte'];

	private const RUTA = ['fuente', 'nombre', 'desde', 'hasta', 'sumar', 'restar'];

	private const INDICADORES = '/ocs/v2.php/apps/estadistica/api/v1/indicadores';

	private const RESUMEN_PATH = '/ocs/v2.php/apps/estadistica/api/v1/resumen';

	/** @return array<string, mixed> */
	private static function spec(): array {
		$spec = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/openapi.json'), true);
		self::assertIsArray($spec, 'openapi.json is missing or unparseable — it is generated: run scripts/openapi.sh');

		return $spec;
	}

	/** @return array<string, mixed> the ocs.data schema of a route's success response */
	private static function data(string $path, string $verb = 'get', string $status = '200'): array {
		$data = self::spec()['paths'][$path][$verb]['responses'][$status]['content']['application/json']['schema']['properties']['ocs']['properties']['data'] ?? null;
		self::assertIsArray($data, "the $path " . strtoupper($verb) . " $status response is gone from the spec");

		return $data;
	}

	/** @return list<string> a controller method's parameters */
	private static function parameters(string $method): array {
		return array_map(
			static fn (ReflectionParameter $parameter): string => $parameter->getName(),
			(new ReflectionMethod(ApiController::class, $method))->getParameters(),
		);
	}

	public function testEveryFuenteServesTheSameKeys(): void {
		$state = new IngestState();
		$state->setAnio(2099);
		$state->setSerie('A');
		$state->setRowCount(12);
		$state->setFechaCorte('2099-02');
		$dictionary = ['anio' => 2099, 'serie' => 'A', 'file' => null, 'codes' => 3, 'unmapped' => 1, 'labelsFrom' => 2099, 'error' => null, 'checkedAt' => 1];

		$rem = Sources::rem('rem-a', [$state], [$dictionary]);
		$piv = Sources::piv([['corte' => '2098-12-31', 'rows' => 3, 'establishments' => 2, 'inscritos' => 9, 'loadedAt' => 1]]);

		self::assertSame(self::FUENTE, array_keys($rem), 'the served key set moved — update the @return docblock and regenerate the spec');
		self::assertSame(self::ANIO, array_keys($rem['anios'][0]));
		self::assertSame(self::FUENTE, array_keys($piv), 'every fuente has one shape');
	}

	/** a14: each fuente names its publisher, and says up to when. */
	public function testEachFuenteNamesItsPublisher(): void {
		$piv = Sources::piv([
			['corte' => '2098-12-31', 'rows' => 3, 'establishments' => 2, 'inscritos' => 9, 'loadedAt' => 1],
			['corte' => '2097-12-31', 'rows' => 4, 'establishments' => 2, 'inscritos' => 8, 'loadedAt' => 1],
		]);

		self::assertSame('datos públicos DEIS', Sources::rem('rem-p', [], [])['origen']);
		self::assertSame(['FONASA', '2098-12-31', 7, 'ok'], [$piv['origen'], $piv['fecha_corte'], $piv['filas'], $piv['estado']]);
		self::assertSame([null, 0, 'sin datos'], array_values(array_intersect_key(Sources::piv([]), array_flip(['fecha_corte', 'filas', 'estado']))));
	}

	public function testTheMetasServeTheSameKeys(): void {
		$metas = GoalSeed::parse(json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/seeds/metas-2026.json'), true, 64, JSON_THROW_ON_ERROR), 2026);
		$ii = array_column($metas['indicadores'], null, 'codigo')['II'];
		$inscritos = ['corte' => '2025-12-31', 'factor' => 1.0, 'manual' => false, 'bands' => [20 => ['M' => 100]]];
		$commitment = ['meta' => 70.0, 'denominador' => null, 'cumplimiento' => null];

		$indicator = GoalEvaluator::indicator($ii, $commitment, [], $inscritos, true, 2026, 6, 202606);
		$answer = GoalEvaluator::response([2026], $metas, '900001', [Sources::rem('rem-a', [], []), Sources::piv([])], ['rem-a' => '2026-06', 'rem-p' => null], [$indicator]);

		self::assertSame(self::METAS, array_keys($answer), 'the served key set moved — update the @return docblock and regenerate the spec');
		self::assertSame(self::META, array_keys($indicator));
		self::assertCount(6, $indicator['meses']);
		self::assertSame(self::MES, array_keys($indicator['meses'][0]));
		self::assertSame(self::MES, array_keys(GoalEvaluator::month('2026-01', null, null, null, 90.0)));
		self::assertSame(self::POBLACION, array_keys($indicator['poblacion']));
		self::assertSame(self::FUENTE, array_keys($answer['fuentes'][0]), 'the metas carry their fuentes as Sources gives them');
	}

	public function testTheSpecNamesExactlyTheKeysTheMetasServe(): void {
		$data = self::data(self::INDICADORES);
		self::assertSame(self::METAS, array_keys($data['properties']));
		$fuente = $data['properties']['fuentes']['items']['properties'];
		self::assertSame(self::FUENTE, array_keys($fuente));
		self::assertSame(self::ANIO, array_keys($fuente['anios']['items']['properties']));

		$meta = $data['properties']['indicadores']['items']['properties'];
		self::assertSame(self::META, array_keys($meta));
		self::assertSame(self::MES, array_keys($meta['meses']['items']['properties']));
		self::assertSame(self::POBLACION, array_keys($meta['poblacion']['properties']));
		self::assertTrue($meta['poblacion']['nullable'] ?? false, 'poblacion is null for a meta not counted over people');
	}

	/** The query a consumer sends is exactly the controller's parameters. */
	public function testTheIndicadoresQueryIsTheControllersParameters(): void {
		self::assertSame(['anio', 'pares', 'establecimiento'], self::query(self::INDICADORES));
		self::assertSame(self::parameters('indicadores'), self::query(self::INDICADORES));
	}

	public function testTheResumenServesTheSameKeys(): void {
		$metas = GoalSeed::parse(json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/seeds/metas-2026.json'), true, 64, JSON_THROW_ON_ERROR), 2026);
		$i = array_column($metas['indicadores'], null, 'codigo')['I'];
		$indicator = GoalEvaluator::indicator($i, ['meta' => null, 'denominador' => null, 'cumplimiento' => null], [], null, true, 2026, 6, 202606);

		$label = static fn (QuerySpec $spec): array => [QueryExecutor::label(
			['codigo' => $spec->codigos[0], 'hoja' => 'A03', 'seccion' => 'SECCIÓN C', 'prestacion' => 'Evaluación', 'columnas' => [8 => 'Total'], 'de' => 2026],
			2026,
			$spec->columnas,
		)];
		$fuente = Sources::rem('rem-a', [], []);
		$ruta = ['numerador' => Resumen::ruta($i['numerador'], ['rem-a' => $fuente], $label), 'denominador' => Resumen::ruta($i['denominador'], ['rem-a' => $fuente], $label)];

		$historico = [Resumen::year($indicator, ['numerador' => [], 'denominador' => []], 2026, true, false, $fuente, $ruta, [])];
		$minima = Resumen::minimum(['brecha' => 30, 'brecha_si_cumplio' => null, 'piso' => 60, 'piso_hasta' => null, 'fija' => null], $indicator['meta_nacional'], 62.5, 2027, false);
		$answer = ResumenStore::served(Resumen::response(2026, $metas['nombre'], $metas['referencia'], '900001', [Resumen::card($indicator, 2026, ['rem-a' => '2026-06', 'rem-p' => '2026-06'], $historico, $fuente, [], $minima)]));

		self::assertSame(self::RESUMEN, array_keys($answer), 'the served key set moved — update the @return docblock and regenerate the spec');
		self::assertSame(self::TARJETA_META, array_keys($answer['metas'][0]));
		self::assertSame(self::MINIMA, array_keys($answer['metas'][0]['meta_minima']));
		self::assertSame(self::HISTORICO, array_keys($answer['metas'][0]['historico'][0]));
		self::assertSame(self::CIFRA, array_keys($answer['metas'][0]['historico'][0]['meses'][0]));
		self::assertSame(['numerador', 'denominador'], array_keys($answer['metas'][0]['historico'][0]['ruta']));
		self::assertSame(self::RUTA, array_keys($answer['metas'][0]['historico'][0]['ruta']['denominador']));
		self::assertSame(self::ETIQUETA, array_keys($answer['metas'][0]['historico'][0]['ruta']['denominador']['restar'][0][0]), 'a ruta labels each of its códigos');
	}

	public function testTheSpecNamesExactlyTheKeysTheResumenServes(): void {
		$data = self::data(self::RESUMEN_PATH);
		self::assertSame(self::RESUMEN, array_keys($data['properties']));
		self::assertTrue($data['properties']['nota']['nullable'] ?? false, 'always null');
		$tarjeta = $data['properties']['metas']['items']['properties'];
		self::assertSame(self::TARJETA_META, array_keys($tarjeta));
		self::assertSame(self::MINIMA, array_keys($tarjeta['meta_minima']['properties']));
		self::assertTrue($tarjeta['meta_minima']['nullable'] ?? false, 'a seed without the rule shows no meta mínima');
		self::assertSame(self::HISTORICO, array_keys($tarjeta['historico']['items']['properties']));
		self::assertSame(self::CIFRA, array_keys($tarjeta['historico']['items']['properties']['meses']['items']['properties']));
		$ruta = $tarjeta['historico']['items']['properties']['ruta'];
		self::assertSame(['numerador', 'denominador'], array_keys($ruta['properties']));
		self::assertTrue($ruta['properties']['denominador']['nullable'] ?? false, 'a denominador only a commitment gives has no ruta');
		self::assertSame(self::RUTA, array_keys($ruta['properties']['numerador']['properties']));
		self::assertSame(self::ETIQUETA, array_keys($ruta['properties']['numerador']['properties']['sumar']['items']['items']['properties']));
	}

	public function testTheResumenQueryIsTheControllersParameters(): void {
		self::assertSame(['establecimiento'], self::query(self::RESUMEN_PATH));
		self::assertSame(self::parameters('resumen'), self::query(self::RESUMEN_PATH));
	}

	/** @return list<string> the query parameters a GET route's spec names, in order */
	private static function query(string $path): array {
		return array_column(array_values(array_filter(
			self::spec()['paths'][$path]['get']['parameters'] ?? [],
			static fn (array $parameter): bool => ($parameter['in'] ?? null) === 'query',
		)), 'name');
	}
}
