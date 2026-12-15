<?php

/**
 * Dossiq prioritised case subscription (boot-time).
 *
 * Subscribes a pre-persist case listener that carries a dispatcher priority
 * through OpenRegister's `ObjectEventSubscription`, in a slot at that same
 * priority, narrowed to the case schema. A write of any other object no longer
 * builds the listener from the container nor calls it, while its position
 * against the other listeners on the event stays what it was.
 *
 * @category AppInfo
 * @package  OCA\Dossiq\Listener\Registrar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/case-priority/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Registrar;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use ReflectionException;
use ReflectionMethod;
use Throwable;

/**
 * Subscribes prioritised case listeners, narrowed to the case schema.
 *
 * @spec openspec/specs/case-priority/spec.md
 */
class PrioritisedSubscription {
	/**
	 * OpenRegister's subscription entry point, reached by name so dossiq keeps
	 * no compile-time dependency on the optional app.
	 *
	 * @var string
	 */
	private const SUBSCRIPTION = '\\OCA\\OpenRegister\\Event\\ObjectEventSubscription';

	/**
	 * The case schema's slug: the slug `SchemaKeyReconciler` resolves the
	 * `case_schema` setting from (SchemaSlugMap), so every schema the listeners'
	 * own case guard accepts carries it.
	 *
	 * @var string
	 */
	private const CASE_SLUG = 'case';

	/**
	 * Whether OpenRegister's subscribe() takes a priority (null until asked).
	 *
	 * @var boolean|null
	 */
	private ?bool $prioritySupported = null;

	/**
	 * The schema tokens the subscriptions are narrowed to (null until built).
	 *
	 * @var array<int,string>|null
	 */
	private ?array $schemas = null;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface|null $container The container the app config comes from.
	 */
	public function __construct(
		private readonly ?ContainerInterface $container = null,
	) {
	}//end __construct()

	/**
	 * Subscribe one prioritised case listener.
	 *
	 * Without an OpenRegister that takes a priority this is exactly the plain
	 * registration it replaced: unfiltered, at the same priority.
	 *
	 * `ObjectEventSubscription::subscribe()` is OpenRegister's published static
	 * entry point, reached through a variable class name so dossiq keeps no
	 * compile-time dependency on it.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 * @param string           $event      OpenRegister event class name.
	 * @param string           $listener   Listener class name.
	 * @param int              $priority   Dispatcher priority, as the listener had before.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-priority/spec.md
	 */
	public function add(IEventDispatcher $dispatcher, string $event, string $listener, int $priority): void {
		if ($this->prioritySupported() === false) {
			$dispatcher->addServiceListener($event, $listener, $priority);
			return;
		}

		$subscription = self::SUBSCRIPTION;
		$subscription::subscribe(
			dispatcher: $dispatcher,
			event: $event,
			listener: $listener,
			registers: null,
			schemas: $this->caseSchemas(),
			priority: $priority
		);
	}//end add()

	/**
	 * Subscribe one prioritised case listener on both pre-persist events,
	 * create then update, at the same priority.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 * @param string           $listener   Listener class name.
	 * @param int              $priority   Dispatcher priority, as the listener had before.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-priority/spec.md
	 */
	public function addOnSaves(IEventDispatcher $dispatcher, string $listener, int $priority): void {
		foreach ([ObjectCreatingEvent::class, ObjectUpdatingEvent::class] as $event) {
			$this->add(dispatcher: $dispatcher, event: $event, listener: $listener, priority: $priority);
		}
	}//end addOnSaves()

	/**
	 * Whether OpenRegister is present and its subscribe() takes a priority.
	 *
	 * @return boolean
	 */
	private function prioritySupported(): bool {
		if ($this->prioritySupported !== null) {
			return $this->prioritySupported;
		}

		$this->prioritySupported = false;
		if (class_exists(self::SUBSCRIPTION) === false) {
			return false;
		}

		try {
			$parameters = (new ReflectionMethod(self::SUBSCRIPTION, 'subscribe'))->getParameters();
		} catch (ReflectionException) {
			return false;
		}

		foreach ($parameters as $parameter) {
			if ($parameter->getName() === 'priority') {
				$this->prioritySupported = true;
			}
		}

		return $this->prioritySupported;
	}//end prioritySupported()

	/**
	 * The schema tokens: the case slug, plus the configured case schema id.
	 *
	 * The id is compared directly by OpenRegister, so a case schema imported
	 * moments ago is matched before OpenRegister's cached slug map knows it.
	 *
	 * @return array<int,string>
	 */
	private function caseSchemas(): array {
		if ($this->schemas !== null) {
			return $this->schemas;
		}

		$this->schemas = [self::CASE_SLUG];
		$configured = $this->configuredCaseSchema();
		if ($configured !== '' && ctype_digit($configured) === true) {
			$this->schemas[] = $configured;
		}

		return $this->schemas;
	}//end caseSchemas()

	/**
	 * The configured `case_schema` id, or '' when it cannot be read.
	 *
	 * @return string
	 */
	private function configuredCaseSchema(): string {
		try {
			$config = $this->container?->get(IAppConfig::class);
			if ($config instanceof IAppConfig) {
				return trim($config->getValueString(AppIdentity::APP_ID, 'case_schema', ''));
			}
		} catch (Throwable) {
			return '';
		}

		return '';
	}//end configuredCaseSchema()
}//end class
