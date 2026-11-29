<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Listener;

use OCA\Estadistica\BackgroundJob\ArchivoJob;
use OCA\Estadistica\Service\Archivos;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\Events\Node\NodeWrittenEvent;
use OCP\Files\File;

/**
 * A save of an Archivo de la unidad's file queues one read of it
 * (ArchivoJob). Nextcloud keeps one queued copy of a job and its argument,
 * so the saves that arrive before it runs share one read, of the latest
 * version, and a save during a read queues the next.
 *
 * @template-implements IEventListener<Event>
 */
class ArchivoListener implements IEventListener {
	public function __construct(
		private Archivos $archivos,
		private IJobList $jobs,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		$node = $event instanceof NodeWrittenEvent ? $event->getNode() : null;
		if (!$node instanceof File) {
			return;
		}
		$id = Archivos::PREFIX . $node->getId();
		if ($this->archivos->one($id) !== null) {
			$this->jobs->add(ArchivoJob::class, $id);
		}
	}
}
