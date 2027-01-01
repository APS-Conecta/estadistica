<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Form;

use OCA\Estadistica\AppInfo\Application;
use OCA\Estadistica\Catalog\Catalog;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Rem\DeisRepository;
use OCA\Estadistica\Rem\HttpRange;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\ITempManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The daily look for new versiones de formulario on DEIS's REM page, run by
 * RemJob with the DEIS check (docs/adr/0012). For each version the page links
 * that this install does not hold, it takes the form and the diccionario of
 * the same name and folder, and hands both to FormVersions. Then Catalog reads
 * what is held and not read yet, so the search has it.
 *
 * A version already held costs no request. One that cannot be used is
 * remembered with the ETags of its two files and the app version that judged
 * them, and they are downloaded again only when one of the two ETags changes
 * or the app has been updated since; a diccionario DEIS has not published
 * costs one HEAD. A download that fails keeps no ETag, so the next day tries
 * again.
 *
 * An install configured without internet makes no call.
 */
class FormCheck {
	public const PAGE = 'https://deis.minsal.cl/sistemas/';

	/** A link to a form: its folder on DEIS's repository, then its name. No other host is ever asked. */
	private const LINK = '~href="(https://repositoriodeis\.minsal\.cl/[^"<>?#]*/)(' . FormVersions::NAME . ')\.xlsm"~';

	/** The page weighs ≈ 100 KB (2026-12-22). */
	private const PAGE_MAX_BYTES = 4 * 1024 * 1024;

	/** A form or a diccionario weighs under 2 MB (2027 SA). */
	public const FILE_MAX_BYTES = 64 * 1024 * 1024;

	public const TOO_BIG = 'El archivo pesa más de 64 MB: un formulario REM pesa menos de 2 MB.';

	/** name → {reason, form, dictionary, app}: why it is not held, the ETags judged and the app version that judged them. */
	public const KEY_FAILURES = 'form_failures';

	/** When the page was last looked at, a failed look included; 0 before the first. */
	private const KEY_CHECKED = 'form_checked_at';

	/** Why the last look at the page failed, or empty. */
	public const KEY_ERROR = 'form_check_error';

	public function __construct(
		private IClientService $clients,
		private IAppConfig $appConfig,
		private DeisRepository $deis,
		private FormVersions $versions,
		private ITempManager $tempManager,
		private LoggerInterface $logger,
		private IAppManager $appManager,
		private ITimeFactory $time,
		private Catalog $catalog,
	) {
	}

	public function check(): void {
		if (!$this->deis->online()) {
			return;
		}
		$this->appConfig->setValueInt(Application::APP_ID, self::KEY_CHECKED, $this->time->getTime());

		try {
			$links = $this->links();
		} catch (RefusedException $e) {
			$this->appConfig->setValueString(Application::APP_ID, self::KEY_ERROR, $e->getMessage());
			return;
		}

		$kept = $this->appConfig->getValueArray(Application::APP_ID, self::KEY_FAILURES);
		$failures = [];
		foreach ($links as $name => $folder) {
			if (!$this->versions->holds($name)) {
				$failure = $this->take($name, $folder, $kept[$name] ?? []);
				if ($failure !== null) {
					$failures[$name] = $failure;
				}
			}
		}

		$this->appConfig->setValueArray(Application::APP_ID, self::KEY_FAILURES, $failures);
		$this->appConfig->setValueString(Application::APP_ID, self::KEY_ERROR, '');
		$this->catalog->readHeldVersions();
	}

	/**
	 * What the admin section and «Formularios del DEIS» show: the version in use
	 * per serie, what failed among the versions newer than that one, and when
	 * DEIS was last looked at.
	 *
	 * @return array{inUse: list<array{serie: string, name: ?string, since: ?int}>, failures: list<array{name: string, reason: string}>, error: ?string, checked: ?int}
	 */
	public function status(): array {
		$inUse = $this->versions->inUse();
		$names = array_column($inUse, 'name', 'serie');
		$failures = [];
		foreach ($this->appConfig->getValueArray(Application::APP_ID, self::KEY_FAILURES) as $name => $failure) {
			$used = $names[FormVersions::identity((string)$name)['serie']] ?? null;
			if ($used === null || FormVersions::newer((string)$name, $used)) {
				$failures[] = ['name' => (string)$name, 'reason' => (string)$failure['reason']];
			}
		}
		$error = $this->appConfig->getValueString(Application::APP_ID, self::KEY_ERROR);

		$checked = $this->appConfig->getValueInt(Application::APP_ID, self::KEY_CHECKED);

		return ['inUse' => $inUse, 'failures' => $failures, 'error' => $error === '' ? null : $error, 'checked' => $checked === 0 ? null : $checked];
	}

	/**
	 * @return array<string, string> version name → the folder its link points into
	 * @throws RefusedException
	 */
	private function links(): array {
		try {
			$body = $this->clients->newClient()->get(self::PAGE, [
				'timeout' => 30,
				'stream' => true,
				'headers' => ['User-Agent' => DeisRepository::USER_AGENT],
			])->getBody();
			$page = (string)stream_get_contents($body, self::PAGE_MAX_BYTES);
		} catch (Throwable $e) {
			$this->logger->warning('Reading DEIS\'s REM page failed', ['exception' => $e]);
			throw new RefusedException('No se pudo leer la página del REM del DEIS. Se volverá a intentar.', 0, $e);
		}

		if (preg_match_all(self::LINK, $page, $matches, PREG_SET_ORDER) === 0) {
			throw new RefusedException('La página del REM del DEIS no trae enlaces a formularios. Puede que el DEIS la haya cambiado.');
		}

		return array_column($matches, 1, 2);
	}

	/**
	 * @param array{form?: string, dictionary?: string, reason?: string, app?: string} $kept
	 * @return ?array{reason: string, form: string, dictionary: string, app: string} null when it came into use
	 */
	private function take(string $name, string $folder, array $kept): ?array {
		$form = $this->range($folder . rawurlencode(FormVersions::formFile($name)));
		$dictionary = $this->range($folder . rawurlencode(FormVersions::dictionaryFile($name)));
		$paths = [];
		$etags = ['form' => '', 'dictionary' => ''];
		$app = $this->appManager->getAppVersion(Application::APP_ID);
		// Another release may judge the same pair otherwise.
		$judged = ($kept['app'] ?? '') === $app ? $kept : [];

		try {
			// The diccionario first: it is the one DEIS may not have out yet.
			$dictionaryChanged = $dictionary->changedSince($judged['dictionary'] ?? '');
			$formChanged = $form->changedSince($judged['form'] ?? '');
			if (!$dictionaryChanged && !$formChanged) {
				return $kept;
			}
			foreach (['form' => $form, 'dictionary' => $dictionary] as $key => $file) {
				if ($file->size() > self::FILE_MAX_BYTES) {
					throw new RefusedException(self::TOO_BIG);
				}
				$paths[$key] = (string)$this->tempManager->getTemporaryFile('.xlsm');
				$file->copyTo($paths[$key]);
			}
			// Both are here whole: what is refused from now on is their content.
			$etags = ['form' => $form->etag(), 'dictionary' => $dictionary->etag()];
			$this->versions->add($name, $paths['form'], $paths['dictionary']);

			return null;
		} catch (RefusedException $e) {
			if ($e->getMessage() !== ($kept['reason'] ?? null)) {
				$this->logger->warning('The REM form version {name} is not in use', ['name' => $name, 'exception' => $e]);
			}

			return ['reason' => $e->getMessage(), ...$etags, 'app' => $app];
		} finally {
			array_map('unlink', array_filter($paths, 'is_file'));
		}
	}

	private function range(string $url): HttpRange {
		return new HttpRange($this->clients->newClient(), $url, DeisRepository::USER_AGENT, $this->logger);
	}
}
