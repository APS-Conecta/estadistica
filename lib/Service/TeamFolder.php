<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Service;

use OCP\App\IAppManager;
use OCP\Constants;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Mount\IMountManager;
use Psr\Container\ContainerInterface;

/**
 * The team folder «REM» the suite's Provisionador creates at the root of the team folders
 * (docs/adr/0013), reached as no person: it is mounted outside every user's Files, so it is
 * read whoever is disabled or leaves. The app creates no team folder and changes no grant.
 *
 * Nextcloud 34 has no public interface for team folders, so it is reached through the Team
 * folders app's own classes: its FolderManager, as recursos-humanos does, and its MountProvider.
 */
class TeamFolder {
	public const MOUNT_POINT = 'REM';
	private const PATH = '/__estadistica/' . self::MOUNT_POINT;

	public function __construct(
		private IAppManager $apps,
		private ContainerInterface $container,
		private IRootFolder $rootFolder,
		private IMountManager $mounts,
	) {
	}

	/** Null without the Team folders app, or without a team folder «REM». */
	public function find(): ?Folder {
		if (!$this->apps->isEnabledForAnyone('groupfolders')) {
			return null;
		}
		$manager = $this->container->get('OCA\GroupFolders\Folder\FolderManager');
		foreach ($manager->getAllFolders() as $candidate) {
			if ($candidate->mountPoint !== self::MOUNT_POINT) {
				continue;
			}
			$folder = $manager->getFolder($candidate->id);
			$definition = 'OCA\GroupFolders\Folder\FolderDefinitionWithPermissions';
			$this->mounts->addMount($this->container->get('OCA\GroupFolders\Mount\MountProvider')->getMount(
				$definition::fromFolder($folder, $folder->rootCacheEntry, Constants::PERMISSION_ALL),
				self::PATH,
			));
			$root = $this->rootFolder->get(self::PATH);

			return $root instanceof Folder ? $root : null;
		}

		return null;
	}
}
