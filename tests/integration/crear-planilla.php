<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

/**
 * «Crear» as one request of its own, for PlanillasTest's two people pressing at once: who presses, the time the
 * app reads and the month, then `<files it wrote> <enlace>` on stdout.
 */

use OC\AppFramework\Utility\TimeFactory;
use OCA\Estadistica\Service\Planillas;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\Events\Node\NodeWrittenEvent;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Server;

require __DIR__ . '/bootstrap.php';

[, $uid, $now, $anio, $serie, $mes] = $argv;

$clock = new class((int)$now) extends TimeFactory {
	public function __construct(
		private int $now,
	) {
		parent::__construct();
	}

	#[\Override]
	public function getTime(): int {
		return $this->now;
	}
};
\OC::$server->registerService(ITimeFactory::class, static fn (): ITimeFactory => $clock);
Server::get(IUserSession::class)->setUser(Server::get(IUserManager::class)->get($uid));

$written = 0;
Server::get(IEventDispatcher::class)->addListener(NodeWrittenEvent::class, static function () use (&$written): void {
	$written++;
});
$planilla = Server::get(Planillas::class)->create((int)$anio, $serie, (int)$mes);
echo $written, ' ', $planilla['enlace'];
