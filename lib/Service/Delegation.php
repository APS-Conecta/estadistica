<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Service;

use OCA\Estadistica\Settings\AdminSettings;
use OCP\IGroupManager;
use OCP\IUserSession;
use OCP\Settings\IManager;

/** Who administers Estadística, by core's own answer, which is slow: ask once per request (docs/adr/0003). */
class Delegation {
	public function __construct(
		private IUserSession $userSession,
		private IGroupManager $groups,
		private IManager $settings,
	) {
	}

	/** Whether the person asking is a Nextcloud admin, or in a group the section is delegated to. */
	public function administers(): bool {
		$user = $this->userSession->getUser();

		return $user !== null && ($this->groups->isAdmin($user->getUID())
			|| array_filter($this->settings->getAllAllowedAdminSettings($user), static fn (object $setting): bool => $setting instanceof AdminSettings) !== []);
	}
}
