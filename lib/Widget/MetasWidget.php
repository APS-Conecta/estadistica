<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Widget;

use OCA\Estadistica\AppInfo\Application;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Goals\Resumen;
use OCA\Estadistica\Goals\ResumenStore;
use OCA\Estadistica\Service\EstablishmentConfig;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Dashboard\IAPIWidgetV2;
use OCP\Dashboard\IIconWidget;
use OCP\Dashboard\Model\WidgetItem;
use OCP\Dashboard\Model\WidgetItems;
use OCP\IURLGenerator;

/**
 * «Metas sanitarias», Nextcloud's standard dashboard widget: the Resumen's
 * metas for this install's establishment, furthest from cumple first. The
 * figures are the stored Resumen's (ResumenStore::read, what GET resumen
 * serves), never counted here. Who may see it is who may use the app: core
 * drops the widget for anyone the app is not enabled for.
 *
 * @psalm-import-type Tarjeta from Resumen
 */
class MetasWidget implements IAPIWidgetV2, IIconWidget {
	public function __construct(
		private ResumenStore $resumen,
		private EstablishmentConfig $establishment,
		private IURLGenerator $url,
	) {
	}

	public function getId(): string {
		return Application::APP_ID . '-metas';
	}

	public function getTitle(): string {
		return 'Metas sanitarias';
	}

	public function getOrder(): int {
		return 50;
	}

	public function getIconClass(): string {
		return 'icon-category-monitoring';
	}

	public function getIconUrl(): string {
		return $this->url->getAbsoluteURL($this->url->imagePath(Application::APP_ID, 'app-dark.svg'));
	}

	public function getUrl(): string {
		return $this->url->linkToRouteAbsolute(Application::APP_ID . '.page.index') . '#/resumen';
	}

	public function load(): void {
	}

	public function getItemsV2(string $userId, ?string $since = null, int $limit = 7): WidgetItems {
		try {
			$metas = $this->resumen->read($this->establishment->get())['metas'];
		} catch (DoesNotExistException|RefusedException $e) {
			return new WidgetItems([], $e->getMessage());
		}
		// The points a meta is short of cumple; none without a figure, so those
		// sort last, in the resolución's order (usort is stable).
		$short = static fn (array $meta): float => $meta['porcentaje'] === null ? -INF : ($meta['meta_comprometida'] ?? $meta['meta_nacional']) - $meta['porcentaje'];
		usort($metas, static fn (array $a, array $b): int => $short($b) <=> $short($a));

		return new WidgetItems(array_map($this->item(...), array_slice($metas, 0, $limit)));
	}

	/** @param Tarjeta $meta */
	private function item(array $meta): WidgetItem {
		// As the Resumen writes a figure: es-CL, at most one decimal.
		$percent = static fn (float $value): string => preg_replace('/,0$/', '', number_format($value, 1, ',', '.')) . ' %';
		$figure = match (true) {
			$meta['porcentaje'] !== null => $percent($meta['porcentaje']),
			$meta['estado'] !== null => ucfirst($meta['estado']),
			default => 'Sin informar',
		};
		$target = $meta['meta_comprometida'] === null
			? 'meta nacional ' . $percent($meta['meta_nacional'])
			: 'meta comprometida ' . $percent($meta['meta_comprometida']);

		return new WidgetItem(
			sprintf('Meta %s · %s', $meta['codigo'], $meta['nombre']),
			"$figure · $target",
			$this->getUrl(),
			$this->getIconUrl(),
		);
	}
}
