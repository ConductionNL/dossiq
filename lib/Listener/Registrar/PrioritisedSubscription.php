<?php

/**
 * Dossiq prioritised case subscription (boot-time).
 *
 * Subscribes a pre-persist listener that carries a dispatcher priority
 * through OpenRegister's `ObjectEventSubscription`, in a slot at that same
 * priority, narrowed to the case schema or to the schemas the caller names
 * (or unfiltered, to keep a listener's place in the slot). A write of any other object no longer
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
	 * The case schema: its setting key mapped to its slug, the slug
	 * `SchemaKeyReconciler` resolves the `case_schema` setting from
	 * (SchemaSlugMap), so every schema the listeners' own case guard accepts
	 * carries it. The default narrowing of {@see add()}.
	 *
	 * @var array<string,string>
	 */
	public const CASE = ['case_schema' => 'case'];

	/**
	 * Whether OpenRegister's subscribe() takes a priority (null until asked).
	 *
	 * @var boolean|null
	 */
	private ?bool $prioritySupported = null;

	/**
	 * The configured schema ids already read, by setting key.
	 *
	 * @var array<string,string>
	 */
	private array $configured = [];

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
	 * @param array<string,string>|null $schemas Setting key => slug of each schema the listener's own guard
	 *                                           accepts (default: the case schema); null subscribes it
	 *                                           unfiltered, in the same slot, so a listener that cannot be
	 *                                           narrowed keeps its place among the ones that are.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-priority/spec.md
	 */
	public function add(IEventDispatcher $dispatcher, string $event, string $listener, int $priority, ?array $schemas = self::CASE): void {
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
			schemas: $this->schemaTokens(schemas: $schemas),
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
	 * @param array<string,string>|null $schemas As in {@see add()}.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-priority/spec.md
	 */
	public function addOnSaves(IEventDispatcher $dispatcher, string $listener, int $priority, ?array $schemas = self::CASE): void {
		foreach ([ObjectCreatingEvent::class, ObjectUpdatingEvent::class] as $event) {
			$this->add(dispatcher: $dispatcher, event: $event, listener: $listener, priority: $priority, schemas: $schemas);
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
	 * The schema tokens for a subscription: per schema its slug, plus its
	 * configured id; null (unfiltered) stays null.
	 *
	 * The id is compared directly by OpenRegister, so a schema imported
	 * moments ago is matched before OpenRegister's cached slug map knows it.
	 *
	 * @param array<string,string>|null $schemas Setting key => slug, or null for unfiltered.
	 *
	 * @return array<int,string>|null
	 *
	 * @spec openspec/specs/case-priority/spec.md
	 */
	public function schemaTokens(?array $schemas): ?array {
		if ($schemas === null) {
			return null;
		}

		$tokens = [];
		foreach ($schemas as $key => $slug) {
			$tokens[] = $slug;
			$configured = $this->configuredSchema(key: (string)$key);
			if ($configured !== '' && ctype_digit($configured) === true) {
				$tokens[] = $configured;
			}
		}

		return array_values(array_unique($tokens));
	}//end schemaTokens()

	/**
	 * A configured schema id, or '' when it cannot be read; read once per key.
	 *
	 * @param string $key The setting key, for example `case_schema`.
	 *
	 * @return string
	 */
	private function configuredSchema(string $key): string {
		if (isset($this->configured[$key]) === false) {
			$this->configured[$key] = $this->readSetting(key: $key);
		}

		return $this->configured[$key];
	}//end configuredSchema()

	/**
	 * Read one app setting, or '' when it cannot be read.
	 *
	 * @param string $key The setting key.
	 *
	 * @return string
	 */
	private function readSetting(string $key): string {
		try {
			$config = $this->container?->get(IAppConfig::class);
			if ($config instanceof IAppConfig) {
				return trim($config->getValueString(AppIdentity::APP_ID, $key, ''));
			}
		} catch (Throwable) {
			return '';
		}

		return '';
	}//end readSetting()
}//end class
