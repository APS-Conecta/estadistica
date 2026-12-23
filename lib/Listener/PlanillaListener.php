<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Listener;

use OCA\Estadistica\Service\Planillas;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\Events\Node\NodeWrittenEvent;
use OCP\Files\File;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * A save of a planilla queues its reading (Planillas::saved). A failure here
 * never fails the person's save: the hourly job reads the file anyway.
 *
 * @template-implements IEventListener<Event>
 */
class PlanillaListener implements IEventListener {
	public function __construct(
		private Planillas $planillas,
		private LoggerInterface $logger,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		$node = $event instanceof NodeWrittenEvent ? $event->getNode() : null;
		if (!$node instanceof File) {
			return;
		}
		try {
			$this->planillas->saved($node);
		} catch (Throwable $e) {
			$this->logger->warning('Queuing the reading of a planilla failed', ['exception' => $e]);
		}
	}
}
