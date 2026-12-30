<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\AppInfo;

use OCA\Dossiq\Listener\CaseLegalHoldListener;
use OCA\Dossiq\Listener\RecordLifecycleObserver;
use OCA\Dossiq\Listener\RoleHandoverListener;
use OCA\Dossiq\Listener\Registrar\NarrowedSubscriptionRegistrar;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The bezwaar lifecycle and legal hold listeners subscribe narrowed to the
 * dossiq register and their own schemas when OpenRegister offers a filtered
 * subscription, and fall back to an unfiltered listener with a warning when
 * it does not.
 *
 * Both paths define stand-ins for classes the test bootstrap does not load
 * (OpenRegister's ObjectEventSubscription, Nextcloud's server), so each runs
 * in its own process and leaks nothing into other tests.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\AppInfo
 */
#[UsesClass(\OCA\Dossiq\Listener\Registrar\FilteredSubscription::class)]
#[CoversClass(\OCA\Dossiq\Listener\Registrar\NarrowedSubscriptionRegistrar::class)]
class NarrowedSubscriptionRegistrarTest extends TestCase {

	private const LIFECYCLE = ['objectionProceeding', 'objection', 'hearingSession', 'advisoryReport', 'decision'];
	private const LEGAL_HOLD = ['objection', 'objectionProceeding', 'appeal', 'objectionDecision', 'appealDecision'];

	#[RunInSeparateProcess]
	public function testEachListenerSubscribesNarrowedToItsSchemas(): void {
		eval(<<<'PHP'
			namespace OCA\OpenRegister\Event;
			final class ObjectEventSubscription {
				public static array $calls = [];
				public static function subscribe(\OCP\EventDispatcher\IEventDispatcher $dispatcher, string $event, string $listener, array $registers, array $schemas): void {
					self::$calls[] = [$event, $listener, $registers, $schemas];
				}
			}
			PHP);

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->never())->method('addServiceListener');

		(new NarrowedSubscriptionRegistrar())->subscribe(dispatcher: $dispatcher);

		self::assertSame(
			[
				[ObjectCreatedEvent::class, RecordLifecycleObserver::class, ['dossiq'], self::LIFECYCLE],
				[ObjectUpdatedEvent::class, RecordLifecycleObserver::class, ['dossiq'], self::LIFECYCLE],
				[ObjectCreatedEvent::class, CaseLegalHoldListener::class, ['dossiq'], self::LEGAL_HOLD],
				[ObjectUpdatedEvent::class, CaseLegalHoldListener::class, ['dossiq'], self::LEGAL_HOLD],
				[ObjectCreatedEvent::class, RoleHandoverListener::class, ['dossiq'], ['medewerkerRolToewijzing']],
				[ObjectUpdatedEvent::class, RoleHandoverListener::class, ['dossiq'], ['medewerkerRolToewijzing']],
				[ObjectDeletedEvent::class, RoleHandoverListener::class, ['dossiq'], ['medewerkerRolToewijzing']],
			],
			\OCA\OpenRegister\Event\ObjectEventSubscription::$calls
		);
	}//end testEachListenerSubscribesNarrowedToItsSchemas()

	#[RunInSeparateProcess]
	public function testWithoutAFilteredSubscriptionEachListenerFallsBackLoudly(): void {
		self::assertFalse(class_exists('\\OCA\\OpenRegister\\Event\\ObjectEventSubscription'), 'the fallback path needs OpenRegister without filtered subscriptions');

		$warnings = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message, array $context=[]) use (&$warnings): void {
				$warnings[] = [$message, $context];
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $name): mixed => $name === LoggerInterface::class ? $logger : null
		);

		$added = [];
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('addServiceListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$added): void {
				$added[] = [$event, $listener];
			}
		);

		(new NarrowedSubscriptionRegistrar(container: $container))->subscribe(dispatcher: $dispatcher);

		self::assertSame(
			[
				[ObjectCreatedEvent::class, RecordLifecycleObserver::class],
				[ObjectUpdatedEvent::class, RecordLifecycleObserver::class],
				[ObjectCreatedEvent::class, CaseLegalHoldListener::class],
				[ObjectUpdatedEvent::class, CaseLegalHoldListener::class],
				[ObjectCreatedEvent::class, RoleHandoverListener::class],
				[ObjectUpdatedEvent::class, RoleHandoverListener::class],
				[ObjectDeletedEvent::class, RoleHandoverListener::class],
			],
			$added
		);
		self::assertCount(expectedCount: 7, haystack: $warnings);
		self::assertSame(
			'OpenRegister ObjectEventSubscription unavailable: ' . CaseLegalHoldListener::class
			. ' fell back to an UNFILTERED registration for ' . ObjectCreatedEvent::class
			. ' and will be invoked on every object write instance-wide.',
			$warnings[2][0]
		);
		self::assertSame(['app' => 'dossiq'], $warnings[0][1]);
	}//end testWithoutAFilteredSubscriptionEachListenerFallsBackLoudly()
}//end class
