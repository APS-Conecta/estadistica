<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Notification;

use OCA\Estadistica\AppInfo\Application;
use OCA\Estadistica\Service\Planillas;
use OCP\IURLGenerator;
use OCP\Notification\INotification;
use OCP\Notification\INotifier;
use OCP\Notification\UnknownNotificationException;

/**
 * Estadística's one notification, in Spanish: the planilla a person saved was
 * refused, with the reason and, while they can open the file, a link to it.
 */
class Notifier implements INotifier {
	public function __construct(
		private IURLGenerator $url,
		private Planillas $planillas,
	) {
	}

	#[\Override]
	public function getID(): string {
		return Application::APP_ID;
	}

	#[\Override]
	public function getName(): string {
		return 'Estadística';
	}

	#[\Override]
	public function prepare(INotification $notification, string $languageCode): INotification {
		if ($notification->getApp() !== Application::APP_ID || $notification->getSubject() !== 'planilla_refused') {
			throw new UnknownNotificationException();
		}
		$parameters = $notification->getSubjectParameters();
		$id = (int)$notification->getObjectId();
		if ($this->planillas->reach($notification->getUser(), $id) !== []) {
			$notification->setLink($this->url->linkToRouteAbsolute('files.viewcontroller.showFile', ['fileid' => $id, 'openfile' => 'true']));
		}

		return $notification
			->setParsedSubject('La planilla «' . (string)$parameters['name'] . '» fue rechazada')
			->setParsedMessage((string)$parameters['reason'])
			->setIcon($this->url->getAbsoluteURL($this->url->imagePath(Application::APP_ID, 'app-dark.svg')));
	}
}
