<?php

/**
 * The cross-app listeners are registered, and the composite still runs them.
 *
 * Both registrations moved out of `ListenerRegistrar` to get that class under
 * phpmd's coupling ceiling. A registrar that is written but never called looks
 * exactly like one that registered nothing: the flow nodes simply do not
 * appear, integriq's delivery is never projected onto the case, and no error is
 * raised at boot. That is the failure this test exists to make loud.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec exclude No canonical spec covers registrar composition. This pins a
 *  wiring fact a refactor can silently drop, not a stated requirement.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\AppInfo;

use OCA\Dossiq\Listener\Registrar\CrossAppListenerRegistrar;
use OCA\Dossiq\Listener\Registrar\ListenerRegistrar;
use OCA\Dossiq\Tests\Support\InMemoryEventDispatcher;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Listener\Registrar\CrossAppListenerRegistrar::class)]
class CrossAppListenerRegistrarTest extends TestCase {

	/**
	 * The flow node listener is registered when OpenRegister is installed.
	 *
	 * Guarded on the event class existing, so the assertion only holds where
	 * that class is loadable. Where it is not, the registrar must register
	 * nothing rather than fail, which the second assertion states.
	 *
	 * @return void
	 */
	public function testTheFlowNodeListenerIsRegisteredWhereOpenRegisterIsPresent(): void {
		$event = 'OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent';
		$registered = $this->registrations(registrar: new CrossAppListenerRegistrar());

		if (class_exists($event) === false) {
			$this->assertArrayNotHasKey(
				key: $event,
				array: $registered,
				message: 'without OpenRegister the registrar must register nothing, not fail',
			);
			return;
		}

		$this->assertContains(
			needle: \OCA\Dossiq\Flow\DossiqFlowNodeListener::class,
			haystack: ($registered[$event] ?? []),
			message: 'the flow nodes are contributed by this listener, or the case can DO nothing',
		);
	}//end testTheFlowNodeListenerIsRegisteredWhereOpenRegisterIsPresent()

	/**
	 * The integriq delivery seam is registered when integriq is installed.
	 *
	 * @return void
	 */
	public function testTheDeliverySeamIsRegisteredWhereIntegriqIsPresent(): void {
		$event = 'OCA\Integriq\Event\DeliveryConcludedEvent';
		$registered = $this->registrations(registrar: new CrossAppListenerRegistrar());

		if (class_exists($event) === false) {
			$this->assertArrayNotHasKey(
				key: $event,
				array: $registered,
				message: 'without integriq the registrar must register nothing, not fail',
			);
			return;
		}

		$this->assertContains(
			needle: \OCA\Dossiq\Listener\DeliveryConcludedListener::class,
			haystack: ($registered[$event] ?? []),
			message: 'without this the delivery outcome never reaches the case publication record',
		);
	}//end testTheDeliverySeamIsRegisteredWhereIntegriqIsPresent()

	/**
	 * The digital post status listener is registered even when integriq's classes are not loaded yet.
	 *
	 * Nextcloud runs dossiq's register() before integriq's autoloader exists
	 * (apps register in order), so a class_exists() guard on integriq's event
	 * read false on every live instance and dossiq never heard that a letter
	 * was delivered, read or failed (measured on idp-live, 2026-10-07).
	 * Registering by name autoloads nothing and costs nothing without integriq.
	 *
	 * @return void
	 */
	public function testTheDigitalPostStatusListenerIsRegisteredByName(): void {
		// Source-read for the guard, because the stub makes the class loadable
		// here and a run cannot take the false branch a live instance takes.
		$this->assertStringNotContainsString(
			needle: 'class_exists(\\OCA\\Dossiq\\Listener\\DigitalPostDeliveredListener::EVENT)',
			haystack: $this->source(class: CrossAppListenerRegistrar::class),
			message: 'a class_exists() guard on an integriq event is false when dossiq registers',
		);

		$event = \OCA\Dossiq\Listener\DigitalPostDeliveredListener::EVENT;
		$registered = $this->registrations(registrar: new CrossAppListenerRegistrar());

		$this->assertContains(
			needle: \OCA\Dossiq\Listener\DigitalPostDeliveredListener::class,
			haystack: ($registered[$event] ?? []),
			message: 'without this a case keeps showing "sent" for a letter that was delivered, read or failed',
		);
	}//end testTheDigitalPostStatusListenerIsRegisteredByName()

	/**
	 * Integriq's two StUF write events reach the write listener, and its two questions the query listener.
	 *
	 * Decision 206: a write over StUF is carried out only through integriq's
	 * events. A write event bound to no listener would be answered by integriq
	 * as "nobody answered" on every instance, with every unit test green.
	 *
	 * @return void
	 */
	public function testTheStufWriteEventsReachTheWriteListener(): void {
		$registered = $this->registrations(registrar: new CrossAppListenerRegistrar());

		foreach (['StufCaseMutationEvent', 'StufDocumentMutationEvent'] as $event) {
			$this->assertSame(
				expected: [\OCA\Dossiq\Listener\StufProviderWriteListener::class],
				actual: ($registered['OCA\\Integriq\\Event\\' . $event] ?? []),
				message: $event . ' is carried out by the write listener and by nothing else',
			);
		}

		foreach (['StufCaseQueryEvent', 'StufPersonQueryEvent'] as $event) {
			$this->assertSame(
				expected: [\OCA\Dossiq\Listener\StufProviderQueryListener::class],
				actual: ($registered['OCA\\Integriq\\Event\\' . $event] ?? []),
			);
		}
	}//end testTheStufWriteEventsReachTheWriteListener()

	/**
	 * The integriq channel intake is answered when integriq is installed.
	 *
	 * integriq dispatches this and reads the result slot back. Registered by
	 * nobody, every channel message it routes is held with "No app opened a
	 * case for this message", which is what this seam ends.
	 *
	 * @return void
	 */
	public function testTheChannelIntakeSeamIsRegisteredWhereIntegriqIsPresent(): void {
		$event = \OCA\Dossiq\Listener\IntakeMessageRoutedListener::EVENT;
		$registered = $this->registrations(registrar: new CrossAppListenerRegistrar());

		if (class_exists($event) === false) {
			$this->assertArrayNotHasKey(
				key: $event,
				array: $registered,
				message: 'without integriq the registrar must register nothing, not fail',
			);
			return;
		}

		$this->assertContains(
			needle: \OCA\Dossiq\Listener\IntakeMessageRoutedListener::class,
			haystack: ($registered[$event] ?? []),
			message: 'without this every channel message integriq routes at a case is held unanswered',
		);
	}//end testTheChannelIntakeSeamIsRegisteredWhereIntegriqIsPresent()

	/**
	 * Both portaliq citizen facts are bound when portaliq is installed.
	 *
	 * The stubs in tests/bootstrap.php make both classes loadable here, so the
	 * guard takes its true branch and the binding itself is asserted, not only
	 * its absence. Without these two a resident's write or withdrawal lands on
	 * the case and the handler is told nothing (dossiq#3142).
	 *
	 * @param string $event    The portaliq event class.
	 * @param string $listener The dossiq listener class.
	 *
	 * @return void
	 */
	#[DataProvider('portalFacts')]
	public function testBothPortalFactsAreBoundWherePortaliqIsPresent(string $event, string $listener): void {
		$this->assertTrue(class_exists($event), $event . ' must be loadable in the test env for this to prove anything');

		$registered = $this->registrations(registrar: new CrossAppListenerRegistrar());

		$this->assertSame(
			expected: [$listener],
			actual: ($registered[$event] ?? []),
			message: 'without this binding the handler is never told what the resident did in the portal',
		);
	}//end testBothPortalFactsAreBoundWherePortaliqIsPresent()

	/**
	 * The two portaliq facts and the listener each one is bound to.
	 *
	 * @return array<string, array<int, string>> The cases.
	 */
	public static function portalFacts(): array {
		return [
			'write' => ['OCA\Portaliq\Event\PortalClientWriteEvent', 'OCA\Dossiq\Listener\PortalClientWriteListener'],
			'withdrawal' => ['OCA\Portaliq\Event\PortalClientWithdrawalEvent', 'OCA\Dossiq\Listener\PortalClientWithdrawalListener'],
		];
	}//end portalFacts()

	/**
	 * The contact channel a resident picks in the portal is heard
	 * (portal-contact-channel-follows-the-resident), under the listener's own
	 * EVENT name, which the registrar spells as a string.
	 *
	 * @return void
	 */
	public function testTheContactChannelFactIsBound(): void {
		$registered = $this->registrations(registrar: new CrossAppListenerRegistrar());

		$this->assertSame(
			expected: [\OCA\Dossiq\Listener\PortalContactDetailsChangedListener::class],
			actual: ($registered[\OCA\Dossiq\Listener\PortalContactDetailsChangedListener::EVENT] ?? []),
		);
	}//end testTheContactChannelFactIsBound()

	/**
	 * The listeners on another app's event are registered by name, unguarded.
	 *
	 * Source-read, because the stub makes the class loadable here and a run
	 * cannot take the false branch a live instance takes. Nextcloud runs
	 * dossiq's register() before the autoloader of an app that registers
	 * after it exists, so a `class_exists` guard read false and the listener
	 * never registered (measured on djb-live, 2026-10-07: integriq installed,
	 * no dossiq listener on DeliveryConcludedEvent, IntakeMessageRoutedEvent
	 * or MessageReceivedEvent).
	 *
	 * @param string $listener The dossiq listener.
	 * @param string $event    The other app's event class.
	 *
	 * @return void
	 */
	#[DataProvider('crossAppEvents')]
	public function testTheListenerIsRegisteredByNameWithoutAGuard(string $listener, string $event): void {
		$source = $this->source(class: CrossAppListenerRegistrar::class);
		$short = substr($listener, (strrpos($listener, '\\') + 1));

		$this->assertStringNotContainsString(
			needle: 'class_exists(\\OCA\\Dossiq\\Listener\\' . $short . '::EVENT)',
			haystack: $source,
			message: $short . ' is guarded on a class that does not exist yet when dossiq registers',
		);
		$this->assertStringNotContainsString(
			needle: 'class_exists(\'\\\\' . str_replace('\\', '\\\\', $event) . '\')',
			haystack: $source,
			message: $short . ' is guarded on a class that does not exist yet when dossiq registers',
		);
		$this->assertStringNotContainsString(
			needle: $event . '::class',
			haystack: $source,
			message: 'the other app\'s event class must be named by string, never by ::class',
		);
	}//end testTheListenerIsRegisteredByNameWithoutAGuard()

	/**
	 * The real event class reaches its listener through the dispatcher.
	 *
	 * `dispatchTyped()` dispatches on the event's own class name, so the name
	 * the registrar registers has to be exactly that class, spelled the way
	 * PHP reports it. The event is the stub of the other app's class, which
	 * tests/Support/StubDrift holds to the real one.
	 *
	 * @param string $listener The dossiq listener.
	 * @param string $event    The other app's event class.
	 *
	 * @return void
	 */
	#[DataProvider('crossAppEvents')]
	public function testTheRealEventReachesItsListener(string $listener, string $event): void {
		$this->assertTrue(class_exists($event), $event . ' needs a contract-exact stub in tests/Stubs, loaded by tests/bootstrap.php');

		$dispatcher = new InMemoryEventDispatcher();
		$received = [];
		foreach ($this->registrations(registrar: new CrossAppListenerRegistrar()) as $name => $listeners) {
			foreach ($listeners as $registered) {
				$dispatcher->addListener(
					$name,
					static function (Event $fired) use (&$received, $registered): void {
						$received[] = [$registered, get_class($fired)];
					}
				);
			}
		}

		/** @var Event $instance */
		$instance = (new \ReflectionClass($event))->newInstanceWithoutConstructor();
		$dispatcher->dispatchTyped($instance);

		$this->assertContains([$listener, $event], $received, $listener . ' never heard ' . $event);
	}//end testTheRealEventReachesItsListener()

	/**
	 * Every listener on an app that registers after dossiq, with its event.
	 *
	 * @return array<string, array{0: string, 1: string}> The pairs.
	 */
	public static function crossAppEvents(): array {
		return [
			'delivery concluded' => ['OCA\Dossiq\Listener\DeliveryConcludedListener', 'OCA\Integriq\Event\DeliveryConcludedEvent'],
			'digital post status' => ['OCA\Dossiq\Listener\DigitalPostDeliveredListener', 'OCA\Integriq\Event\DigitalPostDeliveredEvent'],
			'intake routed' => ['OCA\Dossiq\Listener\IntakeMessageRoutedListener', 'OCA\Integriq\Event\IntakeMessageRoutedEvent'],
			'message received' => ['OCA\Dossiq\Listener\MessageReceivedListener', 'OCA\Integriq\Event\MessageReceivedEvent'],
			'portal write' => ['OCA\Dossiq\Listener\PortalClientWriteListener', 'OCA\Portaliq\Event\PortalClientWriteEvent'],
			'portal withdrawal' => ['OCA\Dossiq\Listener\PortalClientWithdrawalListener', 'OCA\Portaliq\Event\PortalClientWithdrawalEvent'],
			'portal contact channel' => ['OCA\Dossiq\Listener\PortalContactDetailsChangedListener', 'OCA\Portaliq\Event\PortalContactDetailsChangedEvent'],
			'portal report revealed' => ['OCA\Dossiq\Listener\PortalReportRevealedListener', 'OCA\Portaliq\Event\PortalReportRevealedEvent'],
			'document generated' => ['OCA\Dossiq\Listener\DocumentGeneratedListener', 'OCA\Filinq\Event\DocumentGeneratedEvent'],
			'signing concluded' => ['OCA\Dossiq\Listener\SigningConcludedListener', 'OCA\Filinq\Event\SigningConcludedEvent'],
			'form submitted' => ['OCA\Dossiq\Listener\FormSubmittedListener', 'OCA\Forms\Events\FormSubmittedEvent'],
		];
	}//end crossAppEvents()

	/**
	 * The composite still delegates to the cross-app registrar.
	 *
	 * This is the assertion that catches the move itself, and it reads the
	 * SOURCE rather than the registrations. Neither cross-app event class is
	 * loadable in a unit test, so both guards take their false branch and a
	 * registrar run here registers nothing at all: comparing the two runs would
	 * compare two empty arrays and pass whatever ListenerRegistrar did. The
	 * delegation is the fact worth pinning, so it is asserted directly.
	 *
	 * @return void
	 */
	public function testTheCompositeStillRunsTheCrossAppRegistrar(): void {
		$this->assertStringContainsString(
			needle: '(new CrossAppListenerRegistrar())->register(',
			haystack: $this->source(class: ListenerRegistrar::class),
			message: 'ListenerRegistrar no longer runs CrossAppListenerRegistrar, so the flow nodes '
			. 'and the integriq delivery seam are registered by nobody and fail silently',
		);
	}//end testTheCompositeStillRunsTheCrossAppRegistrar()

	/**
	 * The move carried both registrations across, guard and listener each.
	 *
	 * Also source-read, for the same reason: a guard whose event class cannot
	 * load registers nothing, so only the text says whether the block survived.
	 *
	 * @param string $needle The spelling that must still appear.
	 *
	 * @return void
	 */
	#[DataProvider('crossAppSpellings')]
	public function testBothCrossAppRegistrationsSurvivedTheMove(string $needle): void {
		$this->assertStringContainsString(
			needle: $needle,
			haystack: $this->source(class: CrossAppListenerRegistrar::class),
			message: $needle . ' is gone from the registrar, so that surface is dark',
		);
	}//end testBothCrossAppRegistrationsSurvivedTheMove()

	/**
	 * The four spellings the two guarded blocks are built from.
	 *
	 * The integriq event is a FQN STRING and not `::class`, because the class
	 * is not loadable here. That spelling is load-bearing and is pinned as
	 * written.
	 *
	 * @return array<int, array<int, string>> The cases.
	 */
	public static function crossAppSpellings(): array {
		return [
			['OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent'],
			['OCA\Dossiq\Flow\DossiqFlowNodeListener'],
			['OCA\Integriq\Event\DeliveryConcludedEvent'],
			['OCA\Dossiq\Listener\DeliveryConcludedListener'],
			['OCA\Dossiq\Listener\IntakeMessageRoutedListener::EVENT'],
			['OCA\Dossiq\Listener\IntakeMessageRoutedListener::class'],
		];
	}//end crossAppSpellings()

	/**
	 * Read a class's own source file.
	 *
	 * @param string $class The class name.
	 *
	 * @return string The file contents.
	 */
	private function source(string $class): string {
		$file = (new \ReflectionClass($class))->getFileName();
		$this->assertIsString(actual: $file);

		return (string)file_get_contents($file);
	}//end source()

	/**
	 * Every portal and OpenRegister seam reaches its dossiq listener, on the
	 * event it names and by name: the pairs the registrar registers from its
	 * table, one per row.
	 *
	 * @param string $event    The event class, by name.
	 * @param string $listener The dossiq listener, by name.
	 *
	 * @return void
	 */
	#[DataProvider('portalSeams')]
	public function testEveryPortalSeamReachesItsListener(string $event, string $listener): void {
		$registered = $this->registrations(registrar: new CrossAppListenerRegistrar());

		$this->assertContains(
			needle: $listener,
			haystack: ($registered[$event] ?? []),
			message: $listener . ' is not registered on ' . $event
		);
	}//end testEveryPortalSeamReachesItsListener()

	/**
	 * The portal and OpenRegister seams, as event and listener names.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function portalSeams(): array {
		return [
			'portal write' => ['OCA\Portaliq\Event\PortalClientWriteEvent', 'OCA\Dossiq\Listener\PortalClientWriteListener'],
			'contact details' => ['OCA\Portaliq\Event\PortalContactDetailsChangedEvent', 'OCA\Dossiq\Listener\PortalContactDetailsChangedListener'],
			'withdrawal' => ['OCA\Portaliq\Event\PortalClientWithdrawalEvent', 'OCA\Dossiq\Listener\PortalClientWithdrawalListener'],
			'reporter revealed' => ['OCA\Portaliq\Event\PortalReportRevealedEvent', 'OCA\Dossiq\Listener\PortalReportRevealedListener'],
			'satisfaction' => ['OCA\OpenRegister\Event\ObjectUpdatedEvent', 'OCA\Dossiq\Listener\CaseCompletedSatisfactionListener'],
			'message moment' => ['OCA\OpenRegister\Event\ObjectUpdatedEvent', 'OCA\Dossiq\Listener\MessageTemplateMomentListener'],
			'requester created' => ['OCA\OpenRegister\Event\ObjectCreatedEvent', 'OCA\Dossiq\Listener\RequesterRegistrySubscriptionListener'],
			'requester updated' => ['OCA\OpenRegister\Event\ObjectUpdatedEvent', 'OCA\Dossiq\Listener\RequesterRegistrySubscriptionListener'],
			'report received' => ['OCA\OpenRegister\Event\ObjectCreatedEvent', 'OCA\Dossiq\Listener\PortalReportReceivedListener'],
			'example set' => ['OCA\OpenRegister\Event\ExampleSetInstalledEvent', 'OCA\Dossiq\Listener\ExampleSetInstalledListener'],
		];
	}//end portalSeams()

	/**
	 * Run a registrar over a recording context.
	 *
	 * @param object $registrar The registrar to run.
	 *
	 * @return array<string, array<int, string>> Listener classes per event class.
	 */
	private function registrations(object $registrar): array {
		$registered = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$registered): void {
				$registered[ltrim($event, '\\')][] = $listener;
			}
		);

		$registrar->register(context: $context);

		return $registered;
	}//end registrations()
}//end class
