<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\AppInfo;

use OCA\Dossiq\Listener\CasePriorityDerivationListener;
use OCA\Dossiq\Listener\Registrar\ListenerSlot;
use OCA\Dossiq\Listener\Registrar\PrioritisedSubscription;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * A prioritised case listener subscribes through OpenRegister's
 * ObjectEventSubscription at its own priority, narrowed to the case schema
 * (the slug, plus the configured id), and falls back to the plain service
 * listener at the same priority when OpenRegister takes no priority.
 *
 * The OpenRegister class is stubbed with eval, so each test runs in its own
 * process and leaks nothing into other tests.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\AppInfo
 *
 * @covers \OCA\Dossiq\Listener\Registrar\PrioritisedSubscription
 */
class PrioritisedSubscriptionTest extends TestCase {
	use RecordsRegistrations;

	/**
	 * A container whose app config answers the given case schema.
	 *
	 * @param string $caseSchema The configured `case_schema`.
	 *
	 * @return ContainerInterface
	 */
	private function containerWith(string $caseSchema): ContainerInterface {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($app === 'dossiq' && $key === 'case_schema') ? $caseSchema : $default
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $name): mixed => $name === IAppConfig::class ? $config : null
		);

		return $container;
	}//end containerWith()

	#[RunInSeparateProcess]
	public function testSubscribesAtItsPriorityNarrowedToTheCaseSchema(): void {
		eval(<<<'PHP'
			namespace OCA\OpenRegister\Event;
			final class ObjectEventSubscription {
				public static array $calls = [];
				public static function subscribe(\OCP\EventDispatcher\IEventDispatcher $dispatcher, string $event, string $listener, ?array $registers = null, ?array $schemas = null, ?int $priority = null): void {
					self::$calls[] = [$event, $listener, $registers, $schemas, $priority];
				}
			}
			PHP);

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->never())->method('addServiceListener');

		(new PrioritisedSubscription(container: $this->containerWith(caseSchema: '42')))->add(
			dispatcher: $dispatcher,
			slot: new ListenerSlot(
				event: ObjectUpdatingEvent::class,
				listener: CasePriorityDerivationListener::class,
				priority: -200
			)
		);

		self::assertSame(
			[[ObjectUpdatingEvent::class, CasePriorityDerivationListener::class, null, ['case', '42'], -200]],
			\OCA\OpenRegister\Event\ObjectEventSubscription::$calls
		);
	}//end testSubscribesAtItsPriorityNarrowedToTheCaseSchema()

	#[RunInSeparateProcess]
	public function testANonIdCaseSchemaSettingNarrowsToTheSlugOnly(): void {
		eval(<<<'PHP'
			namespace OCA\OpenRegister\Event;
			final class ObjectEventSubscription {
				public static array $calls = [];
				public static function subscribe(\OCP\EventDispatcher\IEventDispatcher $dispatcher, string $event, string $listener, ?array $registers = null, ?array $schemas = null, ?int $priority = null): void {
					self::$calls[] = $schemas;
				}
			}
			PHP);

		(new PrioritisedSubscription(container: $this->containerWith(caseSchema: '')))->add(
			dispatcher: $this->createMock(IEventDispatcher::class),
			slot: new ListenerSlot(
				event: ObjectUpdatingEvent::class,
				listener: CasePriorityDerivationListener::class,
				priority: -200
			)
		);

		self::assertSame([['case']], \OCA\OpenRegister\Event\ObjectEventSubscription::$calls);
	}//end testANonIdCaseSchemaSettingNarrowsToTheSlugOnly()

	#[RunInSeparateProcess]
	public function testAnOpenRegisterWithoutPriorityKeepsThePlainRegistration(): void {
		eval(<<<'PHP'
			namespace OCA\OpenRegister\Event;
			final class ObjectEventSubscription {
				public static array $calls = [];
				public static function subscribe(\OCP\EventDispatcher\IEventDispatcher $dispatcher, string $event, string $listener, ?array $registers = null, ?array $schemas = null): void {
					self::$calls[] = [$event, $listener];
				}
			}
			PHP);

		(new PrioritisedSubscription(container: $this->containerWith(caseSchema: '42')))->add(
			dispatcher: $this->recordingDispatcher(),
			slot: new ListenerSlot(
				event: ObjectUpdatingEvent::class,
				listener: CasePriorityDerivationListener::class,
				priority: -200
			)
		);

		self::assertSame([[ObjectUpdatingEvent::class, CasePriorityDerivationListener::class, -200]], $this->listeners);
		self::assertSame([], \OCA\OpenRegister\Event\ObjectEventSubscription::$calls);
	}//end testAnOpenRegisterWithoutPriorityKeepsThePlainRegistration()
}//end class
