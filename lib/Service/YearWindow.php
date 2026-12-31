<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Service;

use OCA\Estadistica\AppInfo\Application;
use OCA\Estadistica\Exception\RefusedException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;

/**
 * Which years of REM history this install keeps: from first_year to the
 * current year, the configured establishment's rows alone (docs/adr/0014).
 * By default from 2017 (the owner's decision, 2026-12-31); a delegated admin
 * chooses another first year, down to 2009.
 *
 * The metas count over fewer years while none is chosen: metasFirstYear().
 */
class YearWindow {
	public const KEY = 'first_year';

	/** The first year DEIS publishes Serie A and P for (SERIE_REM_2009.zip). */
	public const EARLIEST = 2009;

	/** The first year kept while none is chosen. */
	public const DEFAULT_FIRST_YEAR = 2017;

	/** The metas' years while none is chosen: the current year and this many before it. */
	public const METAS_SPAN = 3;

	public function __construct(
		private IAppConfig $appConfig,
		private ITimeFactory $time,
	) {
	}

	public function currentYear(): int {
		return (int)gmdate('Y', $this->time->getTime());
	}

	/** The admin's choice, or null without one. */
	public function chosen(): ?int {
		$stored = $this->appConfig->getValueInt(Application::APP_ID, self::KEY);
		return $stored === 0 ? null : $stored;
	}

	public function firstYear(): int {
		return $this->clamp($this->chosen() ?? self::DEFAULT_FIRST_YEAR);
	}

	/** The first year the Resumen, the metas and Configuración count over (docs/adr/0009). */
	public function metasFirstYear(): int {
		return $this->clamp($this->chosen() ?? $this->currentYear() - self::METAS_SPAN);
	}

	private function clamp(int $year): int {
		return max(self::EARLIEST, min($year, $this->currentYear()));
	}

	/** @return list<int> */
	public function years(): array {
		return range($this->firstYear(), $this->currentYear());
	}

	/** @throws RefusedException */
	public function choose(int $firstYear): void {
		$current = $this->currentYear();
		if ($firstYear < self::EARLIEST || $firstYear > $current) {
			throw new RefusedException(sprintf(
				'El primer año debe estar entre %d y %d.',
				self::EARLIEST,
				$current,
			));
		}

		$this->appConfig->setValueInt(Application::APP_ID, self::KEY, $firstYear);
	}

	/** @return array{firstYear: int, chosen: ?int, earliest: int, currentYear: int, defaultFirstYear: int, metasSpan: int} */
	public function toArray(): array {
		return [
			'firstYear' => $this->firstYear(),
			'chosen' => $this->chosen(),
			'earliest' => self::EARLIEST,
			'currentYear' => $this->currentYear(),
			'defaultFirstYear' => self::DEFAULT_FIRST_YEAR,
			'metasSpan' => self::METAS_SPAN,
		];
	}
}
