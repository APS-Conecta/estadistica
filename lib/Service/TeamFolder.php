<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Service;

use OCA\Estadistica\Exception\RefusedException;
use OCP\App\IAppManager;
use OCP\Constants;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\Events\InvalidateMountCacheEvent;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Mount\IMountManager;
use OCP\IGroupManager;
use Psr\Container\ContainerInterface;

/**
 * The team folder «REM» the suite's Provisionador creates at the root of the team folders
 * (docs/adr/0013), reached as no person: it is mounted outside every user's Files, so it is
 * read whoever is disabled or leaves. The app creates no team folder; it keeps the groups of
 * this one, which are the only record of who fills the planillas.
 *
 * Nextcloud 34 has no public interface for team folders, so it is reached through the Team
 * folders app's own classes: its FolderManager, as recursos-humanos does, and its MountProvider.
 */
class TeamFolder {
	public const MOUNT_POINT = 'REM';
	private const PATH = '/__estadistica/' . self::MOUNT_POINT;
	/** Every staff account, which reads the folder (the suite's group). */
	public const STAFF = 'all-staff';
	/** Who always fills: the jefaturas and «Encargado/a de Estadística (REM)», the suite's groups, and the administrators. */
	public const ALWAYS = ['cat-jefaturas', 'role-estadistica-rem', 'admin'];
	/** Read, create, change and delete, without sharing. */
	private const FILLS = Constants::PERMISSION_ALL & ~Constants::PERMISSION_SHARE;
	private const WRITES = Constants::PERMISSION_CREATE | Constants::PERMISSION_UPDATE | Constants::PERMISSION_DELETE;

	public function __construct(
		private IAppManager $apps,
		private ContainerInterface $container,
		private IRootFolder $rootFolder,
		private IMountManager $mounts,
		private IGroupManager $groups,
		private IEventDispatcher $events,
	) {
	}

	/** Null without the Team folders app, or without a team folder «REM». */
	public function find(): ?Folder {
		$found = $this->folder();
		if ($found === null) {
			return null;
		}
		[$manager, $id] = [$this->manager(), $found->id];
		$folder = $manager->getFolder($id);
		$definition = 'OCA\GroupFolders\Folder\FolderDefinitionWithPermissions';
		$this->mounts->addMount($this->container->get('OCA\GroupFolders\Mount\MountProvider')->getMount(
			$definition::fromFolder($folder, $folder->rootCacheEntry, Constants::PERMISSION_ALL),
			self::PATH,
		));
		$root = $this->rootFolder->get(self::PATH);

		return $root instanceof Folder ? $root : null;
	}

	/**
	 * Every Nextcloud group that can be chosen to fill the planillas, by name, with whether it writes in the folder
	 * now; STAFF and ALWAYS are not chosen. Null without the folder.
	 *
	 * @return ?list<array{id: string, name: string, fills: bool}>
	 */
	public function choices(): ?array {
		$folder = $this->folder();
		if ($folder === null) {
			return null;
		}
		$choices = [];
		foreach ($this->groups->search('') as $group) {
			$id = $group->getGID();
			if (!in_array($id, [self::STAFF, ...self::ALWAYS], true)) {
				$choices[] = [
					'id' => $id,
					'name' => $group->getDisplayName(),
					'fills' => (($folder->groups[$id]['permissions'] ?? 0) & self::WRITES) !== 0,
				];
			}
		}
		usort($choices, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

		return $choices;
	}

	/**
	 * The groups $chosen and ALWAYS fill the planillas and STAFF reads them. A group taken out, and one added by hand
	 * that writes or shares and is not chosen, is left reading; no grant is removed.
	 *
	 * @param list<string> $chosen
	 * @throws RefusedException
	 */
	public function choose(array $chosen): void {
		$folder = $this->folder() ?? throw new RefusedException('No hay una carpeta de equipo «REM» en esta instalación.');
		foreach ($chosen as $id) {
			if (!$this->groups->groupExists($id)) {
				throw new RefusedException("No existe el grupo «{$id}»: recarga la página y elige de nuevo.");
			}
		}

		$wanted = [];
		foreach (array_column($this->choices() ?? [], 'id') as $id) {
			// Team folders ORs a person's groups, so a share bit left here would add to a chosen group's grant.
			if ((($folder->groups[$id]['permissions'] ?? 0) & (self::WRITES | Constants::PERMISSION_SHARE)) !== 0) {
				$wanted[$id] = Constants::PERMISSION_READ;
			}
		}
		$wanted = array_replace($wanted, array_fill_keys([...$chosen, ...self::ALWAYS], self::FILLS));
		$wanted[self::STAFF] = Constants::PERMISSION_READ;

		$manager = $this->manager();
		foreach ($wanted as $group => $permissions) {
			$group = (string)$group;
			if (!isset($folder->groups[$group])) {
				// An install outside the suite may lack its groups: none is granted by a name nobody holds.
				if (!$this->groups->groupExists($group)) {
					continue;
				}
				$manager->addApplicableGroup($folder->id, $group);
			}
			$manager->setGroupPermissions($folder->id, $group, $permissions);
		}
		// Nextcloud keeps each person's mounts for a while; this makes their next request read them again.
		$this->events->dispatchTyped(new InvalidateMountCacheEvent(null));
	}

	private function manager(): object {
		return $this->container->get('OCA\GroupFolders\Folder\FolderManager');
	}

	/** The team folder «REM» as FolderManager lists it, with its groups; null without it. */
	private function folder(): ?object {
		if (!$this->apps->isEnabledForAnyone('groupfolders')) {
			return null;
		}
		foreach ($this->manager()->getAllFolders() as $candidate) {
			if ($candidate->mountPoint === self::MOUNT_POINT) {
				return $candidate;
			}
		}

		return null;
	}
}
