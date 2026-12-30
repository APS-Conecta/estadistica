<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Integration;

use OCA\Estadistica\Controller\PageController;
use OCA\Estadistica\Register\Register;
use OCA\Estadistica\Service\Delegation;
use OCA\Estadistica\Service\EstablishmentConfig;
use OCA\Estadistica\Settings\AdminSettings;
use OCP\AppFramework\Services\IInitialState;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserManager;
use OCP\Server;
use OCP\Settings\IManager;

/**
 * Who administers Estadística, on a real instance: its admin, and a member of
 * a group the section is delegated to. The session is the one thing stubbed.
 */
final class DelegationTest extends IntegrationTestCase {
	/** The page's `administers` initial state is core's answer (#193). */
	public function testThePageIsToldWhoAdministersEstadistica(): void {
		$run = bin2hex(random_bytes(3));
		$groups = Server::get(IGroupManager::class);
		$gid = "estadistica-$run";
		try {
			$delegate = self::newUser("delegada-$run");
			$reader = self::newUser("lector-$run");
			$groups->createGroup($gid)->addUser($delegate);
			$this->occ('admin-delegation:add', AdminSettings::class, $gid);
			foreach (['admin' => true, $delegate->getUID() => true, $reader->getUID() => false] as $uid => $administers) {
				$told = [];
				$state = $this->createMock(IInitialState::class);
				$state->method('provideInitialState')->willReturnCallback(static function (string $key, mixed $value) use (&$told): void {
					$told[$key] = $value;
				});
				$delegation = new Delegation($this->sessionOf($uid), $groups, Server::get(IManager::class));
				(new PageController($this->createMock(IRequest::class), $state, Server::get(EstablishmentConfig::class), Server::get(Register::class), $delegation))->index();
				self::assertSame($administers, $told['administers'] ?? null, $uid);
			}
		} finally {
			$this->occ('admin-delegation:remove', AdminSettings::class, $gid);
			$groups->get($gid)?->delete();
			foreach (["delegada-$run", "lector-$run"] as $uid) {
				Server::get(IUserManager::class)->get($uid)?->delete();
			}
		}
	}
}
