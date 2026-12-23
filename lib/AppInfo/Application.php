<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\AppInfo;

use OCA\Estadistica\Listener\ArchivoListener;
use OCA\Estadistica\Listener\PlanillaListener;
use OCA\Estadistica\Notification\Notifier;
use OCA\Estadistica\Widget\MetasWidget;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Files\Events\Node\NodeWrittenEvent;

class Application extends App implements IBootstrap {
	public const APP_ID = 'estadistica';

	public function __construct(array $urlParams = []) {
		parent::__construct(self::APP_ID, $urlParams);
	}

	public function register(IRegistrationContext $context): void {
		$context->registerEventListener(NodeWrittenEvent::class, ArchivoListener::class);
		$context->registerEventListener(NodeWrittenEvent::class, PlanillaListener::class);
		$context->registerNotifierService(Notifier::class);
		$context->registerDashboardWidget(MetasWidget::class);

		// Everything in this app is autowired, plus one autoload rule: aps-common
		// ships as the committed vendor/aps/common/src subtree (release tarballs
		// are `git archive` of the tracked tree, and vendor/autoload.php is not
		// committed), so its namespace is mapped here. In dev and tests the
		// composer autoloader is registered earlier and wins; this is the
		// production path (farmacia's Application, verbatim).
		$apsSrc = __DIR__ . '/../../vendor/aps/common/src';
		if (is_dir($apsSrc)) {
			spl_autoload_register(static function (string $class) use ($apsSrc): void {
				if (str_starts_with($class, 'APS\\Common\\')) {
					$file = $apsSrc . '/' . str_replace('\\', '/', substr($class, strlen('APS\\Common\\'))) . '.php';
					if (is_file($file)) {
						require_once $file;
					}
				}
			});
		}
	}

	public function boot(IBootContext $context): void {
	}
}
