<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Form;

use OCA\Estadistica\Catalog\Catalog;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Service\OwnFiles;
use OCP\Files\IRootFolder;
use OCP\ITempManager;
use OCP\IUserSession;

/**
 * A versión de formulario loaded by hand (docs/adr/0012): the form and its
 * diccionario, picked in the caller's own Files, handed to FormVersions under
 * the name the form's file carries, so it is checked as the daily look's pair
 * is, and then read as that one is. An install without internet has no other
 * way to get one.
 */
class HandLoad {
	use OwnFiles;

	public function __construct(
		private IRootFolder $rootFolder,
		private IUserSession $userSession,
		private ITempManager $tempManager,
		private FormVersions $versions,
		private Catalog $catalog,
	) {
	}

	/**
	 * @return array{name: string, added: bool} the version, and false when it was already held
	 * @throws RefusedException with the Spanish reason; nothing is stored
	 */
	public function load(string $form, string $dictionary): array {
		[$fileName, $formStream] = $this->openOwn($form, FormCheck::FILE_MAX_BYTES, FormCheck::TOO_BIG);
		[, $dictionaryStream] = $this->openOwn($dictionary, FormCheck::FILE_MAX_BYTES, FormCheck::TOO_BIG);
		if (preg_match('/^(' . FormVersions::NAME . ')\.xlsm$/', $fileName, $name) !== 1) {
			throw new RefusedException('El formulario debe conservar el nombre con que lo publica el DEIS, como «SA_27_V1.0.xlsm».');
		}

		$paths = [];
		try {
			foreach ([$formStream, $dictionaryStream] as $source) {
				$paths[] = $path = (string)$this->tempManager->getTemporaryFile('.xlsm');
				$this->copy($source, $path);
			}

			$added = $this->versions->add($name[1], ...$paths);
			$this->catalog->readHeldVersions();

			return ['name' => $name[1], 'added' => $added];
		} finally {
			array_map('unlink', array_filter($paths, 'is_file'));
		}
	}

	/**
	 * @param resource $source
	 * @throws RefusedException
	 */
	private function copy($source, string $path): void {
		$target = fopen($path, 'wb');
		$copied = $target !== false && stream_copy_to_stream($source, $target) !== false;
		array_map('fclose', array_filter([$source, $target], 'is_resource'));
		if (!$copied) {
			throw new RefusedException('No se pudo leer ese archivo de Nextcloud.');
		}
	}
}
