<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Form;

use OCA\Estadistica\Exception\RefusedException;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\ITempManager;
use OCP\IUserSession;
use OCP\Lock\LockedException;

/**
 * A version de formulario loaded by hand (docs/adr/0012): the form and its
 * diccionario, picked in the caller's own Files, handed to FormVersions under
 * the name the form's file carries, so it is checked as the daily look's pair
 * is. An install without internet has no other way to get one.
 */
class HandLoad {
	public function __construct(
		private IRootFolder $rootFolder,
		private IUserSession $userSession,
		private ITempManager $tempManager,
		private FormVersions $versions,
	) {
	}

	/**
	 * @return array{nombre: string, added: bool} the version, and false when it was already held
	 * @throws RefusedException with the Spanish reason; nothing is stored
	 */
	public function load(string $form, string $dictionary): array {
		$formFile = $this->file($form);
		$dictionaryFile = $this->file($dictionary);
		if (preg_match('/^(' . FormVersions::NAME . ')\.xlsm$/', $formFile->getName(), $name) !== 1) {
			throw new RefusedException('El formulario debe conservar el nombre con que lo publica el DEIS, como «SA_27_V1.0.xlsm».');
		}

		$paths = [];
		try {
			foreach ([$formFile, $dictionaryFile] as $file) {
				$paths[] = $path = (string)$this->tempManager->getTemporaryFile('.xlsm');
				$this->copy($file, $path);
			}

			return ['nombre' => $name[1], 'added' => $this->versions->add($name[1], ...$paths)];
		} finally {
			array_map('unlink', array_filter($paths, 'is_file'));
		}
	}

	/** The file at $path in the caller's own Files: a path that is not theirs does not resolve. */
	private function file(string $path): File {
		try {
			$node = $this->rootFolder->getUserFolder((string)$this->userSession->getUser()?->getUID())->get($path);
		} catch (NotFoundException|NotPermittedException) {
			throw new RefusedException('No se encontró ese archivo en tus archivos de Nextcloud.');
		}
		if (!$node instanceof File) {
			throw new RefusedException('Eso es una carpeta, no un archivo.');
		}
		if ($node->getSize() > FormCheck::FILE_MAX_BYTES) {
			throw new RefusedException(FormCheck::TOO_BIG);
		}

		return $node;
	}

	private function copy(File $file, string $path): void {
		try {
			$source = $file->fopen('r');
		} catch (NotPermittedException|LockedException) {
			$source = false;
		}
		$target = fopen($path, 'wb');
		$copied = $source !== false && $target !== false && stream_copy_to_stream($source, $target) !== false;
		array_map('fclose', array_filter([$source, $target], 'is_resource'));
		if (!$copied) {
			throw new RefusedException('No se pudo leer ese archivo de Nextcloud.');
		}
	}
}
