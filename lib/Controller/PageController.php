<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Controller;

use OCA\Estadistica\AppInfo\Application;
use OCA\Estadistica\Register\Register;
use OCA\Estadistica\Service\Delegation;
use OCA\Estadistica\Service\EstablishmentConfig;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IRequest;
use OCP\Util;

class PageController extends Controller {
	public function __construct(
		IRequest $request,
		private IInitialState $initialState,
		private EstablishmentConfig $establishment,
		private Register $register,
		private Delegation $delegation,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	// A top-level navigation carries no request token; without NoCSRFRequired
	// NC 34's CSRF middleware answers 412 (farmacia #1).
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): TemplateResponse {
		$establishment = $this->establishment->get();
		$this->initialState->provideInitialState('establishment', $establishment->jsonSerialize() + ['name' => $this->register->nameOf($establishment->deisCode)]);
		$this->initialState->provideInitialState('administers', $this->delegation->administers());

		Util::addScript(Application::APP_ID, Application::APP_ID . '-main');
		return new TemplateResponse(Application::APP_ID, 'index');
	}
}
