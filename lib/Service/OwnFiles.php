<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Service;

use OCA\Estadistica\Exception\RefusedException;
use OCP\Files\File;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Lock\LockedException;

/** A file a person picked, for a class holding the root folder and the session. */
trait OwnFiles {
	/**
	 * The file's name and stream, resolved against the caller's OWN user folder,
	 * which is the entire access rule (territorio's ImportFiles::fileInNextcloud).
	 * A path that is not theirs does not resolve, and Folder::get() normalizes
	 * `..` away rather than climbing out.
	 *
	 * @return array{string, resource}
	 * @throws RefusedException
	 */
	private function openOwn(string $path, int $maxBytes, string $tooBig): array {
		try {
			$node = $this->rootFolder
				->getUserFolder((string)$this->userSession->getUser()?->getUID())
				->get($path);
		} catch (NotFoundException|NotPermittedException) {
			throw new RefusedException('No se encontró ese archivo en tus archivos de Nextcloud.');
		}

		if (!$node instanceof File) {
			throw new RefusedException('Eso es una carpeta, no un archivo.');
		}
		if ($node->getSize() > $maxBytes) {
			throw new RefusedException($tooBig);
		}

		try {
			$stream = $node->fopen('r');
		} catch (NotPermittedException|LockedException) {
			$stream = false;
		}
		if ($stream === false) {
			throw new RefusedException('No se pudo leer ese archivo de Nextcloud.');
		}

		return [$node->getName(), $stream];
	}
}
