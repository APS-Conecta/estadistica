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
use OCA\Estadistica\Service\EstablishmentConfig;
use OCA\Estadistica\Service\Planillas;
use OCA\Estadistica\Service\YearWindow;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The API at the controller. «Crear»: 403 without write
 * permission and 422 when refused, each with its sentence. GET indicadores (a12, a14):
 * the configured establishment reaches the evaluator, and a question it
 * cannot read is a Spanish 400 before any SQL. And GET resumen
 * (docs/adr/0009): the configured establishment or the one a DEIS code names,
 * and a code that is not one is a Spanish 400.
 */
final class ApiControllerTest extends TestCase {
	private EstablishmentConfig&MockObject $config;

	private GoalEvaluator&MockObject $goals;

	private ResumenStore&MockObject $resumen;

	private Planillas&MockObject $planillas;

	private ApiController $controller;

	protected function setUp(): void {
		$this->config = $this->createMock(EstablishmentConfig::class);
		$this->goals = $this->createMock(GoalEvaluator::class);
		$this->resumen = $this->createMock(ResumenStore::class);
		$this->planillas = $this->createMock(Planillas::class);
		$window = $this->createStub(YearWindow::class);
		$window->method('currentYear')->willReturn(2026);

		$this->controller = new ApiController(
			$this->createStub(IRequest::class),
			$this->config,
			$window,
			$this->goals,
			$this->resumen,
			$this->planillas,
		);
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

	/** #195, suite ADR-0009: neither route answers another establishment's figures, nor any code's while none is configured. */
	public function testTheMetasAndTheResumenRefuseAnotherEstablishment(): void {
		$ours = Establishment::of('900001');
		$this->config->method('get')->willReturnOnConsecutiveCalls($ours, $ours, $ours, Establishment::none());
		$this->goals->expects(self::never())->method('evaluate');
		$this->resumen->expects(self::never())->method('read');

		foreach ([$this->controller->indicadores(2026, 'tipo', '900002'), $this->controller->resumen('900002'), $this->controller->resumen('9001'), $this->controller->resumen('900001')] as $response) {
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
