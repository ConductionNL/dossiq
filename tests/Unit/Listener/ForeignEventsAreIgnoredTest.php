<?php

/**
 * Listeners that are handed an event they do not handle touch nothing.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\AdvisoryCommitteeServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ChannelIntakeInterface;
use OCA\Dossiq\Kernel\Contracts\CaseReviewerAccessInterface;
use OCA\Dossiq\Kernel\Contracts\ForfeitInvoiceRaiserInterface;
use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\BulkActionRegistrationListener;
use OCA\Dossiq\Listener\CaseReassignGuardListener;
use OCA\Dossiq\Listener\DeliberationStartGuard;
use OCA\Dossiq\Listener\DeliveryConcludedListener;
use OCA\Dossiq\Listener\ForfeitInvoiceListener;
use OCA\Dossiq\Listener\IntakeMessageRoutedListener;
use OCA\Dossiq\Listener\PublicRestrictionRegistrationListener;
use OCA\Dossiq\Service\Cases\PublicRestrictionRequests;
use OCA\Dossiq\Service\InternalWriteMarker;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Nextcloud dispatches to a listener by the event name it registered for, but a
 * listener registered for a broad name (or misregistered) can still receive an
 * event of another type that carries an object. Each guard here returns before
 * reading settings, the container, the session or the log.
 */
#[CoversClass(\OCA\Dossiq\Listener\BulkActionRegistrationListener::class)]
#[CoversClass(\OCA\Dossiq\Listener\CaseReassignGuardListener::class)]
#[CoversClass(\OCA\Dossiq\Listener\DeliberationStartGuard::class)]
#[CoversClass(\OCA\Dossiq\Listener\DeliveryConcludedListener::class)]
#[CoversClass(\OCA\Dossiq\Listener\ForfeitInvoiceListener::class)]
#[CoversClass(\OCA\Dossiq\Listener\IntakeMessageRoutedListener::class)]
#[CoversClass(\OCA\Dossiq\Listener\PublicRestrictionRegistrationListener::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\PublicationDeliveryProjection::class)]
class ForeignEventsAreIgnoredTest extends TestCase {

	/**
	 * A collaborator that must not be called at all.
	 *
	 * @param class-string $type The type to double.
	 *
	 * @return MockObject The double.
	 */
	private function untouched(string $type): MockObject {
		$double = $this->createMock(originalClassName: $type);
		$double->expects($this->never())->method($this->anything());

		return $double;
	}//end untouched()

	/**
	 * An event of no type the listeners handle, which still carries an object
	 * before and after: only the type guard keeps a listener from reading it.
	 *
	 * @return Event The event.
	 */
	private function foreignEvent(): Event {
		return new class extends Event {
			/**
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return ['id' => 'obj-1', 'assignee' => 'b.de.vries', 'status' => 'in-deliberation'];
			}

			/**
			 * @return array<string, mixed>
			 */
			public function getOldObject(): array {
				return ['id' => 'obj-1', 'assignee' => 'a.bakker', 'status' => 'requested'];
			}
		};
	}//end foreignEvent()

	/**
	 * An event without registerAction() registers no bulk action.
	 *
	 * @return void
	 */
	public function testTheBulkActionRegistrarIgnoresAnEventItCannotRegisterOn(): void {
		$listener = new BulkActionRegistrationListener(
			container: $this->untouched(type: ContainerInterface::class),
			logger: $this->untouched(type: LoggerInterface::class)
		);

		$listener->handle(event: $this->foreignEvent());
		$this->addToAssertionCount(1);
	}//end testTheBulkActionRegistrarIgnoresAnEventItCannotRegisterOn()

	/**
	 * Only an update can reassign a case; any other event passes the guard untouched.
	 *
	 * @return void
	 */
	public function testTheReassignGuardIgnoresAnythingButAnUpdate(): void {
		$listener = new CaseReassignGuardListener(
			settingsService: $this->untouched(type: SettingsServiceInterface::class),
			access: $this->untouched(type: CaseReviewerAccessInterface::class),
			userSession: $this->untouched(type: IUserSession::class),
			logger: $this->untouched(type: LoggerInterface::class)
		);

		$listener->handle(event: $this->foreignEvent());
		$this->addToAssertionCount(1);
	}//end testTheReassignGuardIgnoresAnythingButAnUpdate()

	/**
	 * Only a create or update can move an advice request into deliberation.
	 *
	 * @return void
	 */
	public function testTheDeliberationGuardIgnoresAnythingButASave(): void {
		$listener = new DeliberationStartGuard(
			settingsService: $this->untouched(type: SettingsServiceInterface::class),
			advisoryCommittee: $this->untouched(type: AdvisoryCommitteeServiceInterface::class),
			logger: $this->untouched(type: LoggerInterface::class),
			internalWrites: $this->untouched(type: InternalWriteMarker::class)
		);

		$listener->handle(event: $this->foreignEvent());
		$this->addToAssertionCount(1);
	}//end testTheDeliberationGuardIgnoresAnythingButASave()

	/**
	 * Only a completed update can forfeit a fee; any other event raises no invoice.
	 *
	 * @return void
	 */
	public function testTheForfeitListenerRaisesNothingOnAnythingButAnUpdate(): void {
		$listener = new ForfeitInvoiceListener(
			settingsService: $this->untouched(type: SettingsServiceInterface::class),
			raiser: $this->untouched(type: ForfeitInvoiceRaiserInterface::class),
			logger: $this->untouched(type: LoggerInterface::class)
		);

		$listener->handle(event: $this->foreignEvent());
		$this->addToAssertionCount(1);
	}//end testTheForfeitListenerRaisesNothingOnAnythingButAnUpdate()

	/**
	 * Only a created object can be a restriction decision to hand to integriq.
	 *
	 * @return void
	 */
	public function testTheRestrictionRegistrarIgnoresAnythingButACreate(): void {
		$listener = new PublicRestrictionRegistrationListener(
			slugResolver: $this->untouched(type: ObjectSchemaSlugResolverInterface::class),
			requests: $this->untouched(type: PublicRestrictionRequests::class),
			dispatcher: $this->untouched(type: IEventDispatcher::class),
			logger: $this->untouched(type: LoggerInterface::class)
		);

		$listener->handle(event: $this->foreignEvent());
		$this->addToAssertionCount(1);
	}//end testTheRestrictionRegistrarIgnoresAnythingButACreate()

	/**
	 * An event that names no target schema is no routed intake message, even run as the service account.
	 *
	 * @return void
	 */
	public function testTheIntakeListenerIgnoresAnEventWithoutATargetSchema(): void {
		$listener = new IntakeMessageRoutedListener(
			intake: $this->untouched(type: ChannelIntakeInterface::class),
			logger: $this->untouched(type: LoggerInterface::class),
			serviceAccount: $this->runningServiceAccount()
		);

		$listener->handle(event: $this->foreignEvent());
		$this->addToAssertionCount(1);
	}//end testTheIntakeListenerIgnoresAnEventWithoutATargetSchema()

	/**
	 * Only integriq's delivery event projects a delivery outcome; nothing is logged for another one.
	 *
	 * @return void
	 */
	public function testTheDeliveryListenerIgnoresAnythingButADeliveryEvent(): void {
		$listener = new DeliveryConcludedListener(
			settingsService: $this->untouched(type: SettingsServiceInterface::class),
			logger: $this->untouched(type: LoggerInterface::class),
			serviceAccount: $this->runningServiceAccount()
		);

		$listener->handle(event: $this->foreignEvent());
		$this->addToAssertionCount(1);
	}//end testTheDeliveryListenerIgnoresAnythingButADeliveryEvent()

	/**
	 * A service account that runs the operation it is handed, once.
	 *
	 * @return BackgroundServiceAccount The double.
	 */
	private function runningServiceAccount(): BackgroundServiceAccount {
		$account = $this->createMock(originalClassName: BackgroundServiceAccount::class);
		$account->expects($this->once())->method('runAsWhenNobodyIsSignedIn')
			->willReturnCallback(static fn (callable $operation): mixed => $operation());

		return $account;
	}//end runningServiceAccount()
}//end class
