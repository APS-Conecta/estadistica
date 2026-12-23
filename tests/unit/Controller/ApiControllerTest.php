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
use OCA\Estadistica\Service\SavedContent;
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
 * spec, the DEIS code or the executor refuses. And the preguntas and tableros
 * routes (a8): a save answers 201, and SavedContent's three refusals answer
 * 404, 403 and 422, each with its sentence. And GET indicadores (a12, a14):
 * the configured establishment and the peer traits reach the evaluator, and
 * a question it cannot read is a Spanish 400 before any SQL. And GET resumen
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

	private SavedContent&MockObject $saved;

	private GoalEvaluator&MockObject $goals;

	private ResumenStore&MockObject $resumen;

	private ApiController $controller;

	protected function setUp(): void {
		$this->config = $this->createMock(EstablishmentConfig::class);
		$this->executor = $this->createMock(QueryExecutor::class);
		$this->saved = $this->createMock(SavedContent::class);
		$this->goals = $this->createMock(GoalEvaluator::class);
		$this->resumen = $this->createMock(ResumenStore::class);
		$window = $this->createStub(YearWindow::class);
		$window->method('currentYear')->willReturn(2026);

		$this->controller = new ApiController(
			$this->createStub(IRequest::class),
			$this->createStub(Sources::class),
			$this->executor,
			$this->config,
			$window,
			$this->saved,
			$this->goals,
			$this->resumen,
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

	public function testAPreguntaIsSavedWith201(): void {
		$this->saved->expects(self::once())->method('createQuestion')
			->with('Controles de salud', self::SPEC, 'linea')
			->willReturn(['id' => 7]);

		$response = $this->controller->crearPregunta('Controles de salud', self::SPEC, 'linea');

		self::assertSame([Http::STATUS_CREATED, ['id' => 7]], [$response->getStatus(), $response->getData()]);
	}

	public function testAPreguntaSavedWithoutAChartTypeIsDrawnAsBars(): void {
		$this->saved->expects(self::once())->method('createQuestion')->with('Controles', self::SPEC, 'barra')->willReturn([]);

		$this->controller->crearPregunta('Controles', self::SPEC);
	}

	public function testAPreguntaRefusedIsA422InSpanish(): void {
		$this->saved->method('createQuestion')->willThrowException(new RefusedException('Ponle un título: es lo que el resto del personal verá en la lista.'));

		$response = $this->controller->crearPregunta(' ', self::SPEC);

		self::assertSame([Http::STATUS_UNPROCESSABLE_ENTITY, ['message' => 'Ponle un título: es lo que el resto del personal verá en la lista.']], [$response->getStatus(), $response->getData()]);
	}

	public function testCreatingAPreguntaUnauthenticatedIsA403InSpanish(): void {
		$this->saved->method('createQuestion')->willThrowException(new ForbiddenException('Hay que iniciar sesión para guardar preguntas y tableros.'));

		$response = $this->controller->crearPregunta('Controles', self::SPEC);

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertStringContainsString('Hay que iniciar sesión', $response->getData()['message']);
	}

	/** a8: someone else's pregunta is read, never changed. */
	public function testChangingSomeoneElsesPreguntaIsA403InSpanish(): void {
		$this->saved->method('updateQuestion')->willThrowException(new ForbiddenException('Solo quien creó esta pregunta, o quien administra Estadística, puede cambiarla o eliminarla.'));

		$response = $this->controller->editarPregunta(7, 'Otro título');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertStringContainsString('Solo quien creó esta pregunta', $response->getData()['message']);
	}

	/**
	 * A value left out of the body reaches SavedContent as null: left as it
	 * was. isNull(), because with() compares loosely and '' == null.
	 */
	public function testAnEditPassesOnlyWhatWasSent(): void {
		$this->saved->expects(self::once())->method('updateQuestion')->with(7, self::isNull(), self::isNull(), 'tabla')->willReturn(['id' => 7]);

		self::assertSame(Http::STATUS_OK, $this->controller->editarPregunta(7, tipo: 'tabla')->getStatus());
	}

	public function testDeletingAPreguntaThatIsNotThereIs404(): void {
		$this->saved->method('deleteQuestion')->willThrowException(new DoesNotExistException(''));

		$response = $this->controller->eliminarPregunta(99);

		self::assertSame([Http::STATUS_NOT_FOUND, []], [$response->getStatus(), $response->getData()]);
	}

	public function testDeletingYourOwnPreguntaAnswers200(): void {
		$this->saved->expects(self::once())->method('deleteQuestion')->with(7);

		self::assertSame(Http::STATUS_OK, $this->controller->eliminarPregunta(7)->getStatus());
	}

	public function testATableroIsSavedWith201AndItsRefusalsAreAnswered(): void {
		$cards = [['pregunta' => 7, 'ancho' => 2]];
		$this->saved->expects(self::once())->method('createDashboard')->with('Metas', $cards)->willReturn(['id' => 3]);
		self::assertSame(Http::STATUS_CREATED, $this->controller->crearTablero('Metas', $cards)->getStatus());

		$this->saved->method('updateDashboard')->willThrowException(new RefusedException('La pregunta 8 no existe: puede que la hayan eliminado.'));
		$response = $this->controller->editarTablero(3, tarjetas: [['pregunta' => 8]]);
		self::assertSame([Http::STATUS_UNPROCESSABLE_ENTITY, ['message' => 'La pregunta 8 no existe: puede que la hayan eliminado.']], [$response->getStatus(), $response->getData()]);

		$this->saved->method('deleteDashboard')->willThrowException(new ForbiddenException('Solo quien creó este tablero, o quien administra Estadística, puede cambiarlo o eliminarlo.'));
		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller->eliminarTablero(3)->getStatus());
	}

	public function testCreatingATableroUnauthenticatedIsA403InSpanish(): void {
		$this->saved->method('createDashboard')->willThrowException(new ForbiddenException('Hay que iniciar sesión para guardar preguntas y tableros.'));

		$response = $this->controller->crearTablero('Metas', []);

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertStringContainsString('Hay que iniciar sesión', $response->getData()['message']);
	}

	public function testAMissingTableroIs404(): void {
		$this->saved->method('getDashboard')->willThrowException(new DoesNotExistException(''));

		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller->tablero(99)->getStatus());
	}

	/** a12: the metas are this install's establishment's, compared with the peers «like ours» by the traits named. */
	public function testTheMetasAreTheConfiguredEstablishmentsWithThePeersAskedFor(): void {
		$configured = Establishment::of('900001');
		$this->config->method('get')->willReturn($configured);
		$this->goals->expects(self::once())->method('evaluate')
			->with(2026, self::identicalTo($configured), ['tipo', 'servicio'])
			->willReturn(['anio' => 2026]);

		$response = $this->controller->indicadores(2026, ' tipo, servicio ,tipo,');

		self::assertSame([Http::STATUS_OK, ['anio' => 2026]], [$response->getStatus(), $response->getData()]);
	}

	public function testNoYearIsTheEvaluatorsChoiceAndAnEmptyParesIsNoPeers(): void {
		$this->config->method('get')->willReturn(Establishment::none());
		$this->goals->expects(self::once())->method('evaluate')->with(self::isNull(), self::anything(), [])->willReturn([]);

		self::assertSame(Http::STATUS_OK, $this->controller->indicadores(null, '')->getStatus());
	}

	/** Next year's metas may be loaded in October; a year past that cannot hold any. */
	public function testAYearOrATraitItCannotReadIsA400InSpanish(): void {
		$this->goals->expects(self::never())->method('evaluate');

		$late = $this->controller->indicadores(2028);
		self::assertSame([Http::STATUS_BAD_REQUEST, ['message' => 'El año de las metas debe estar entre 2009 y 2027.']], [$late->getStatus(), $late->getData()]);

		$trait = $this->controller->indicadores(2026, 'tipo,rut');
		self::assertSame(Http::STATUS_BAD_REQUEST, $trait->getStatus());
		self::assertSame('Los pares se eligen por tipo, dependencia, nivel, servicio, region, comuna.', $trait->getData()['message']);
	}

	/** #76, suite ADR-0009: a named DEIS code is the metas' local series instead. */
	public function testTheMetasOfANamedDeisCode(): void {
		$this->config->expects(self::never())->method('get');
		$this->goals->expects(self::once())->method('evaluate')
			->with(2026, self::callback(static fn (Establishment $local): bool => $local->deisCode === '900002'), ['tipo'])
			->willReturn(['establecimiento' => '900002']);

		self::assertSame(['establecimiento' => '900002'], $this->controller->indicadores(2026, 'tipo', '900002')->getData());
	}

	public function testTheMetasOfACodeThatIsNotOneAreA400InSpanish(): void {
		$this->goals->expects(self::never())->method('evaluate');

		$response = $this->controller->indicadores(2026, 'tipo', '9001');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame('«9001» no es un código DEIS de establecimiento: se esperan seis dígitos.', $response->getData()['message']);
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

	/** docs/adr/0009, suite ADR-0009: the Resumen is this install's establishment's, or the one a DEIS code names. */
	public function testTheResumenIsTheConfiguredEstablishmentsOrTheOneNamed(): void {
		$configured = Establishment::of('900001');
		$this->config->method('get')->willReturn($configured);
		$built = [];
		$this->resumen->expects(self::exactly(2))->method('read')
			->willReturnCallback(static function (Establishment $local) use (&$built): array {
				$built[] = $local->deisCode;
				return ['anio' => 2026];
			});

		$response = $this->controller->resumen();
		self::assertSame([Http::STATUS_OK, ['anio' => 2026]], [$response->getStatus(), $response->getData()]);
		self::assertSame(Http::STATUS_OK, $this->controller->resumen('900002')->getStatus());
		self::assertSame(['900001', '900002'], $built);
	}

	public function testAResumenForACodeThatIsNotOneIsA400InSpanish(): void {
		$this->resumen->expects(self::never())->method('read');

		$response = $this->controller->resumen('9001');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertStringContainsString('no es un código DEIS de establecimiento', $response->getData()['message']);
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
