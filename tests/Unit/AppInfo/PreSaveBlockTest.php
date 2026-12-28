<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\AppInfo;

use OCA\Dossiq\Listener\CaseRequesterProjectionListener;
use OCA\Dossiq\Listener\QuotaConsumptionListener;
use OCA\Dossiq\Listener\Registrar\PreSaveBlock;
use OCA\Dossiq\Listener\Registrar\PrioritisedSubscription;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Dossiq's priority-0 pre-save listeners are one block, subscribed at boot in
 * the order the registrars used to register them: into OpenRegister's
 * priority-0 slot when that slot stops on propagation, else as plain
 * listeners. The register phase no longer registers them on the pre-save
 * events, and keeps every other registration.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\AppInfo
 */
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PrioritisedSubscription::class)]
#[CoversClass(\OCA\Dossiq\Listener\Registrar\PreSaveBlock::class)]
class PreSaveBlockTest extends TestCase {
	/**
	 * The creating-event order the registrars registered at priority 0
	 * (recorded from PlatformHookRegistrar + WiringRegistrar before the move).
	 *
	 * @var array<int,string>
	 */
	private const CREATING = [
		'QuotaConsumptionListener', 'EmailTemplateVersionListener', 'SubmissionClosingDateMarker',
		'PublishedTenderFactsRecorder', 'LocationBagValidationListener', 'IntakeRequirementsListener',
		'IntakeFormBindingListener', 'CaseTypeBoundFormsListener', 'CaseTypeIntakeListener', 'PagesSeenGuard',
		'RoleGenericRoleStampListener', 'RoleHolderUidStampListener', 'CaseRequesterProjectionListener',
		'CaseCreationActivityStampListener', 'CaseTypeParentCycleListener', 'StatusTypeUniqueNameListener',
		'CaseTypeValidityWindowListener', 'CaseTypePortalWithdrawalListener', 'CaseTypePortalJointFilingListener',
		'CaseTypeStatusActionKeysListener', 'CaseTypeDefaultGuard', 'MilestoneDependencyCycleListener',
		'CasePortalThemeListener', 'CasePortalFactsListener', 'CaseGovernanceBodyListener',
		'CaseTypeExtensionStampListener', 'CaseTypeIdentifierListener', 'CaseTypeValidityGuard',
		'CaseOpeningDefaultsListener', 'CaseFlowPinListener', 'RequestCaseFactsListener',
	];

	/**
	 * The updating-event order the registrars registered at priority 0.
	 *
	 * @var array<int,string>
	 */
	private const UPDATING = [
		'EmailTemplateVersionListener', 'LateSubmissionAdmissionGuard', 'PublishedTenderFactsRecorder',
		'LocationBagValidationListener', 'IntakeRequirementsListener', 'IntakeFormBindingListener',
		'CaseTypeBoundFormsListener', 'CaseTypeIntakeListener', 'PagesSeenGuard', 'StoppingRuleGuard',
		'RoleGenericRoleStampListener', 'RoleHolderUidStampListener', 'CaseRequesterProjectionListener',
		'CaseReassignGuardListener', 'FrozenRecordListener', 'BewijsstukImmutabilityListener',
		'ChecklistRunImmutabilityListener', 'DisclosureDeliveredSetGuard', 'CaseTypeParentCycleListener',
		'StatusTypeUniqueNameListener', 'CaseTypeValidityWindowListener', 'CaseTypePortalWithdrawalListener',
		'CaseTypePortalJointFilingListener', 'CaseTypeStatusActionKeysListener', 'CaseTypeDefaultGuard',
		'MilestoneDependencyCycleListener', 'CasePortalThemeListener', 'CasePortalFactsListener',
		'CaseGovernanceBodyListener', 'CaseTypeExtensionStampListener',
	];

	/**
	 * Listeners added to the dispatcher, as [event, short listener name, priority].
	 *
	 * @var array<int,array{0:string,1:string,2:int}>
	 */
	private array $added = [];

	/**
	 * A dispatcher that records addServiceListener calls.
	 *
	 * @return IEventDispatcher
	 */
	private function recordingDispatcher(): IEventDispatcher {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('addServiceListener')->willReturnCallback(
			function (string $event, string $listener, int $priority = 0): void {
				$this->added[] = [$event, self::shortName(class: $listener), $priority];
			}
		);

		return $dispatcher;
	}//end recordingDispatcher()

	/**
	 * A container whose app config answers numeric ids for the narrowed schemas.
	 *
	 * @return ContainerInterface
	 */
	private function container(): ContainerInterface {
		$ids    = ['case_schema' => '42', 'case_type_schema' => '43', 'role_schema' => '44'];
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($ids[$key] ?? $default)
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $name): mixed => $name === IAppConfig::class ? $config : null
		);

		return $container;
	}//end container()

	/**
	 * The class name without its namespace.
	 *
	 * @param string $class A class name.
	 *
	 * @return string
	 */
	private static function shortName(string $class): string {
		$parts = explode('\\', $class);

		return (string)end($parts);
	}//end shortName()

	/**
	 * The short listener names the block holds on one event, in order.
	 *
	 * @param string $event Event class name.
	 *
	 * @return array<int,string>
	 */
	private static function blockOn(string $event): array {
		$names = [];
		foreach (PreSaveBlock::ENTRIES as [$listener, $events]) {
			if (in_array($event, $events, true) === true) {
				$names[] = self::shortName(class: $listener);
			}
		}

		return $names;
	}//end blockOn()

	public function testTheBlockKeepsTheRecordedOrderOnEachEvent(): void {
		self::assertSame(self::CREATING, self::blockOn(event: ObjectCreatingEvent::class));
		self::assertSame(self::UPDATING, self::blockOn(event: ObjectUpdatingEvent::class));
	}//end testTheBlockKeepsTheRecordedOrderOnEachEvent()

	public function testEveryBlockListenerExists(): void {
		foreach (PreSaveBlock::ENTRIES as [$listener]) {
			self::assertTrue(class_exists($listener), $listener);
		}
	}//end testEveryBlockListenerExists()

	public function testTheRegisterPhaseSkipsOnlyTheBlocksPreSaveRegistrations(): void {
		$registered = [];
		$context    = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener, int $priority = 0) use (&$registered): void {
				$registered[] = [$event, $listener, $priority];
			}
		);

		$block = new PreSaveBlock();
		$block->register(context: $context, event: ObjectCreatingEvent::class, listener: QuotaConsumptionListener::class);
		$block->register(context: $context, event: ObjectCreatedEvent::class, listener: QuotaConsumptionListener::class);
		$block->register(context: $context, event: ObjectUpdatingEvent::class, listener: '\\' . CaseRequesterProjectionListener::class);
		$block->register(context: $context, event: ObjectCreatingEvent::class, listener: CaseRequesterProjectionListener::class, priority: 10);

		self::assertSame(
			[
				[ObjectCreatedEvent::class, QuotaConsumptionListener::class, 0],
				[ObjectCreatingEvent::class, CaseRequesterProjectionListener::class, 10],
			],
			$registered
		);
	}//end testTheRegisterPhaseSkipsOnlyTheBlocksPreSaveRegistrations()

	public function testWithoutTheStopMarkerTheBlockIsAddedAsPlainListenersInOrder(): void {
		(new PreSaveBlock())->subscribe(
			dispatcher: $this->recordingDispatcher(),
			via: new PrioritisedSubscription(container: $this->container())
		);

		$creating = array_values(array_map(static fn (array $row): string => $row[1], array_filter($this->added, static fn (array $row): bool => $row[0] === ObjectCreatingEvent::class)));
		$updating = array_values(array_map(static fn (array $row): string => $row[1], array_filter($this->added, static fn (array $row): bool => $row[0] === ObjectUpdatingEvent::class)));
		self::assertSame(self::CREATING, $creating);
		self::assertSame(self::UPDATING, $updating);
		self::assertSame([0], array_values(array_unique(array_column($this->added, 2))));
	}//end testWithoutTheStopMarkerTheBlockIsAddedAsPlainListenersInOrder()

	#[RunInSeparateProcess]
	public function testWithTheStopMarkerTheBlockGoesIntoTheSlotNarrowedWhereSafe(): void {
		eval(<<<'PHP'
			namespace OCA\OpenRegister\Event;
			final class ObjectEventSubscription {
				public const STOPS_ON_PROPAGATION = true;
				public static array $calls = [];
				public static function subscribe(\OCP\EventDispatcher\IEventDispatcher $dispatcher, string $event, string $listener, ?array $registers = null, ?array $schemas = null, ?int $priority = null): void {
					self::$calls[] = [$event, $listener, $schemas, $priority];
				}
			}
			PHP);

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->never())->method('addServiceListener');
		(new PreSaveBlock())->subscribe(dispatcher: $dispatcher, via: new PrioritisedSubscription(container: $this->container()));

		$calls    = \OCA\OpenRegister\Event\ObjectEventSubscription::$calls;
		$creating = [];
		$schemas  = [];
		foreach ($calls as [$event, $listener, $tokens, $priority]) {
			self::assertSame(0, $priority);
			if ($event === ObjectCreatingEvent::class) {
				$creating[] = self::shortName(class: $listener);
			}

			$schemas[self::shortName(class: $listener)] = $tokens;
		}

		self::assertSame(self::CREATING, $creating);
		self::assertSame(['case', '42'], $schemas['CaseFlowPinListener']);
		self::assertSame(['caseType', '43'], $schemas['CaseTypeIdentifierListener']);
		self::assertSame(['role', '44'], $schemas['RoleHolderUidStampListener']);
		self::assertNull($schemas['FrozenRecordListener']);
		self::assertNull($schemas['CaseTypeDefaultGuard']);
		self::assertNull($schemas['QuotaConsumptionListener']);
	}//end testWithTheStopMarkerTheBlockGoesIntoTheSlotNarrowedWhereSafe()
}//end class
