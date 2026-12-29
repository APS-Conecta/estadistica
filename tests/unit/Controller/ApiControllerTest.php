<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Unit\Controller;

use OCA\Estadistica\Controller\ApiController;
use OCA\Estadistica\Domain\Establishment;
use OCA\Estadistica\Exception\ForbiddenException;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Goals\GoalEvaluator;
use OCA\Estadistica\Goals\ResumenStore;
use OCA\Estadistica\Query\QueryExecutor;
use OCA\Estadistica\Query\QuerySpec;
use OCA\Estadistica\Service\EstablishmentConfig;
use OCA\Estadistica\Service\Planillas;
use OCA\Estadistica\Service\Sources;
use OCA\Estadistica\Service\YearWindow;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * POST consultas at the controller (acceptance a14, a16): which establishment
 * the local series is, and a refusal answered as a Spanish 422 whether the
 * spec, the DEIS code or the executor refuses. And «Crear»: 403 without write
 * permission and 422 when refused, each with its sentence. And GET indicadores (a12, a14):
 * the configured establishment reaches the evaluator, and a question it
 * cannot read is a Spanish 400 before any SQL. And GET resumen
 * (docs/adr/0009): the configured establishment or the one a DEIS code names,
 * and a code that is not one is a Spanish 400.
 */
final class ApiControllerTest extends TestCase {
	private const SPEC = [
		'fuente' => 'rem-a',
		'periodo' => ['desde' => '2026-01', 'hasta' => '2026-03'],
		'filtros' => ['codigos' => ['02010420'], 'columnas' => ['col01']],
		'comparar' => ['nacional' => true],
	];

	private EstablishmentConfig&MockObject $config;

	private QueryExecutor&MockObject $executor;

	private GoalEvaluator&MockObject $goals;

	private ResumenStore&MockObject $resumen;

	private Planillas&MockObject $planillas;

	private ApiController $controller;

	protected function setUp(): void {
		$this->config = $this->createMock(EstablishmentConfig::class);
		$this->executor = $this->createMock(QueryExecutor::class);
		$this->goals = $this->createMock(GoalEvaluator::class);
		$this->resumen = $this->createMock(ResumenStore::class);
		$this->planillas = $this->createMock(Planillas::class);
		$window = $this->createStub(YearWindow::class);
		$window->method('currentYear')->willReturn(2026);

		$this->controller = new ApiController(
			$this->createStub(IRequest::class),
			$this->createStub(Sources::class),
			$this->executor,
			$this->config,
			$window,
			$this->goals,
			$this->resumen,
			$this->planillas,
		);
	}

	/** a14: a consulta without a DEIS code binds the one app config holds. */
	public function testAConsultaWithoutADeisCodeBindsTheConfiguredOne(): void {
		$configured = Establishment::of('900001');
		$this->config->expects(self::once())->method('get')->willReturn($configured);
		$this->executor->expects(self::once())->method('answer')
			->with(self::isInstanceOf(QuerySpec::class), self::identicalTo($configured))
			->willReturn(['series' => []]);

		$response = $this->controller->consultas(self::SPEC);

		self::assertSame([Http::STATUS_OK, ['series' => []]], [$response->getStatus(), $response->getData()]);
	}

	public function testTheConfiguredDeisCodeNamedIsAnswered(): void {
		$this->config->method('get')->willReturn(Establishment::of('900001'));
		$this->executor->expects(self::once())->method('answer')->willReturn([]);

		self::assertSame(Http::STATUS_OK, $this->controller->consultas(self::SPEC, '900001')->getStatus());
	}

	/** Our centre's figures alone: another establishment's code, or any with none configured, is refused. */
	public function testAnotherEstablishmentIsA422InSpanishAndNeverReachesTheExecutor(): void {
		$this->executor->expects(self::never())->method('answer');
		$this->config->method('get')->willReturnOnConsecutiveCalls(Establishment::of('900001'), Establishment::of('900001'), Establishment::none());

		foreach (['900002', '9001', '900001'] as $code) {
			$response = $this->controller->consultas(self::SPEC, $code);

			self::assertSame(
				[Http::STATUS_UNPROCESSABLE_ENTITY, ['message' => 'Solo se muestran las cifras de tu establecimiento: no puedes pedir las de otro.']],
				[$response->getStatus(), $response->getData()],
				$code,
			);
		}
	}

	/** a16: a tampered spec is refused before it reaches the database. */
	public function testATamperedSpecIsA422InSpanishAndNeverReachesTheExecutor(): void {
		$this->config->method('get')->willReturn(Establishment::none());
		$this->executor->expects(self::never())->method('answer');

		$response = $this->controller->consultas(['metrica' => 'max'] + self::SPEC);

		self::assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		self::assertSame(['message' => 'La métrica «max» no existe: es suma o promedio_establecimiento.'], $response->getData());
	}

	public function testWhatTheExecutorRefusesIsA422Too(): void {
		$this->config->method('get')->willReturn(Establishment::none());
		$this->executor->method('answer')->willThrowException(new RefusedException('Ningún diccionario del periodo tiene la hoja «A99».'));

		$response = $this->controller->consultas(self::SPEC);

		self::assertSame([Http::STATUS_UNPROCESSABLE_ENTITY, ['message' => 'Ningún diccionario del periodo tiene la hoja «A99».']], [$response->getStatus(), $response->getData()]);
	}

	/** @return array<string, array{\RuntimeException, int}> */
	public static function refusals(): array {
		return [
			'no write permission' => [new ForbiddenException('No puedes.'), Http::STATUS_FORBIDDEN],
			'understood and refused' => [new RefusedException('Aún no.'), Http::STATUS_UNPROCESSABLE_ENTITY],
		];
	}

	/** @dataProvider refusals */
	public function testCrearAnswersEachRefusalWithItsSentence(\RuntimeException $refusal, int $status): void {
		$this->planillas->method('create')->willThrowException($refusal);

		$response = $this->controller->crearPlanilla(2026, 'A', 1);

		self::assertSame([$status, ['message' => $refusal->getMessage()]], [$response->getStatus(), $response->getData()]);
	}

	/** a12, #195: the metas are this install's establishment's; pares are accepted and ignored. */
	public function testTheMetasAreTheConfiguredEstablishments(): void {
		$configured = Establishment::of('900001');
		$this->config->method('get')->willReturn($configured);
		$this->goals->expects(self::exactly(2))->method('evaluate')
			->with(2026, self::identicalTo($configured))
			->willReturn(['anio' => 2026]);

		$response = $this->controller->indicadores(2026, 'tipo,rut');

		self::assertSame([Http::STATUS_OK, ['anio' => 2026]], [$response->getStatus(), $response->getData()]);
		self::assertSame(Http::STATUS_OK, $this->controller->indicadores(2026, '', '900001')->getStatus());
	}

	public function testNoYearIsTheEvaluatorsChoice(): void {
		$this->config->method('get')->willReturn(Establishment::none());
		$this->goals->expects(self::once())->method('evaluate')->with(self::isNull(), self::anything())->willReturn([]);

		self::assertSame(Http::STATUS_OK, $this->controller->indicadores()->getStatus());
	}

	/** Next year's metas may be loaded in October; a year past that cannot hold any. */
	public function testAYearItCannotReadIsA400InSpanish(): void {
		$this->goals->expects(self::never())->method('evaluate');

		$late = $this->controller->indicadores(2028);
		self::assertSame([Http::STATUS_BAD_REQUEST, ['message' => 'El año de las metas debe estar entre 2009 y 2027.']], [$late->getStatus(), $late->getData()]);
	}

	/** #195, suite ADR-0009: neither route answers another establishment's figures. */
	public function testTheMetasAndTheResumenRefuseAnotherEstablishment(): void {
		$this->config->method('get')->willReturn(Establishment::of('900001'));
		$this->goals->expects(self::never())->method('evaluate');
		$this->resumen->expects(self::never())->method('read');

		foreach ([$this->controller->indicadores(2026, 'tipo', '900002'), $this->controller->resumen('900002'), $this->controller->resumen('9001')] as $response) {
			self::assertSame(
				[Http::STATUS_UNPROCESSABLE_ENTITY, ['message' => 'Solo se muestran las cifras de tu establecimiento: no puedes pedir las de otro.']],
				[$response->getStatus(), $response->getData()],
			);
		}
	}

	public function testAYearWithoutMetasIs404AndARefusalIs422(): void {
		$this->config->method('get')->willReturn(Establishment::none());
		$this->goals->method('evaluate')->willReturnOnConsecutiveCalls(
			self::throwException(new DoesNotExistException('')),
			self::throwException(new RefusedException('La consulta tardó más de 10 s y se canceló: acota el periodo, las prestaciones o la comparación.')),
		);

		$missing = $this->controller->indicadores(2025);
		self::assertSame([Http::STATUS_NOT_FOUND, []], [$missing->getStatus(), $missing->getData()]);
		$refused = $this->controller->indicadores(2026);
		self::assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $refused->getStatus());
		self::assertStringContainsString('se canceló', $refused->getData()['message']);
	}

	/** docs/adr/0009: the Resumen is this install's establishment's. */
	public function testTheResumenIsTheConfiguredEstablishments(): void {
		$this->config->method('get')->willReturn(Establishment::of('900001'));
		$this->resumen->expects(self::exactly(2))->method('read')->willReturn(['anio' => 2026]);

		$response = $this->controller->resumen();
		self::assertSame([Http::STATUS_OK, ['anio' => 2026]], [$response->getStatus(), $response->getData()]);
		self::assertSame(Http::STATUS_OK, $this->controller->resumen('900001')->getStatus());
	}

	public function testAResumenWithoutMetasIs404AndARefusalIs422(): void {
		$this->config->method('get')->willReturn(Establishment::none());
		$this->resumen->method('read')->willReturnOnConsecutiveCalls(
			self::throwException(new DoesNotExistException('')),
			self::throwException(new RefusedException('La consulta tardó más de 10 s y se canceló: acota el periodo, las prestaciones o la comparación.')),
		);

		$missing = $this->controller->resumen();
		self::assertSame([Http::STATUS_NOT_FOUND, []], [$missing->getStatus(), $missing->getData()]);
		$refused = $this->controller->resumen();
		self::assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $refused->getStatus());
		self::assertStringContainsString('se canceló', $refused->getData()['message']);
	}
}
