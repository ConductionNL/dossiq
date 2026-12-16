<?php

/**
 * Dossiq immutability listener registrar.
 *
 * The pre-persist immutability guards: REQ-SUB-007 (a bewijsstuk linked to a
 * vaststelling is frozen) and REQ-IC-8 (a submitted inspectionChecklistRun is
 * append-only). They live in their own registrar because
 * `ObjectListenerRegistrar` is explicitly the home of the listeners that are
 * NOT scoped to a single subsystem, and because keeping them here holds that
 * class's object coupling inside the phpmd threshold.
 *
 * Both listeners subscribe to OpenRegister's PRE-persist, stoppable events.
 * The post-persist pair cannot be used: OpenRegister dispatches
 * `ObjectUpdatedEvent`/`ObjectDeletedEvent` after the row has already been
 * written, with no surrounding transaction, so a listener there cannot stop
 * the mutation it objects to.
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
 * @spec openspec/specs/subsidieverlening-keten/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Registrar;

use OCA\Dossiq\Listener\BewijsstukImmutabilityListener;
use OCA\Dossiq\Listener\ChecklistRunImmutabilityListener;
use OCA\Dossiq\Listener\DisclosureDeliveredSetGuard;
use OCA\OpenRegister\Event\ObjectDeletingEvent;
use OCA\OpenRegister\Event\ObjectLeavingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the pre-persist immutability guards.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/subsidieverlening-keten/spec.md
 */
class ImmutabilityListenerRegistrar {
	/**
	 * Register the immutability listeners.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/subsidieverlening-keten/spec.md
	 */
	public function register(IRegistrationContext $context): void {
		$this->registerFrozenRecordGuards(context: $context);
		$this->registerBewijsstukGuards(context: $context);
		$this->registerChecklistRunGuards(context: $context);
		// The beschikking's freeze and delete refusal are declared on its schema
		// (x-openregister-lifecycle) and enforced by OpenRegister: no dossiq guard.
		$this->registerWooDeliveredSetGuards(context: $context);
	}//end register()

	/**
	 * Register the generic frozen-record guard.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/subsidieverlening-keten/spec.md
	 */
	private function registerFrozenRecordGuards(IRegistrationContext $context): void {
		// Frozen record (capability C04, decision 182): the generic freeze a
		// package switches on per record kind through `frozen_records`. With
		// nothing configured it guards nothing. Written fully qualified and
		// first, so it does not collide with the build lanes' open additions.
		(new PreSaveBlock())->register(
			context: $context,
			event: ObjectUpdatingEvent::class,
			listener: \OCA\Dossiq\Listener\FrozenRecordListener::class
		);
		(new PreSaveBlock())->register(
			context: $context,
			event: ObjectDeletingEvent::class,
			listener: \OCA\Dossiq\Listener\FrozenRecordListener::class
		);
		(new PreSaveBlock())->register(
			context: $context,
			event: ObjectLeavingEvent::class,
			listener: \OCA\Dossiq\Listener\FrozenRecordListener::class
		);
	}//end registerFrozenRecordGuards()

	/**
	 * Register the bewijsstuk guard (REQ-SUB-007).
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/subsidieverlening-keten/spec.md
	 */
	private function registerBewijsstukGuards(IRegistrationContext $context): void {
		// REQ-SUB-007: a bewijsstuk linked to a vaststelling is immutable.
		// This is the production call site for
		// BewijsstukService::assertMutable(), which previously had none.
		(new PreSaveBlock())->register(
			context: $context,
			event: ObjectUpdatingEvent::class,
			listener: BewijsstukImmutabilityListener::class
		);
		(new PreSaveBlock())->register(
			context: $context,
			event: ObjectDeletingEvent::class,
			listener: BewijsstukImmutabilityListener::class
		);
		(new PreSaveBlock())->register(
			context: $context,
			event: ObjectLeavingEvent::class,
			listener: BewijsstukImmutabilityListener::class
		);
	}//end registerBewijsstukGuards()

	/**
	 * Register the checklist run guard (REQ-IC-8).
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/subsidieverlening-keten/spec.md
	 */
	private function registerChecklistRunGuards(IRegistrationContext $context): void {
		// REQ-IC-8: a submitted inspectionChecklistRun is append-only. The
		// listener existed but was never referenced by any registrar, so the
		// rule was not enforced by anything.
		(new PreSaveBlock())->register(
			context: $context,
			event: ObjectUpdatingEvent::class,
			listener: ChecklistRunImmutabilityListener::class
		);
		(new PreSaveBlock())->register(
			context: $context,
			event: ObjectLeavingEvent::class,
			listener: ChecklistRunImmutabilityListener::class
		);
	}//end registerChecklistRunGuards()

	/**
	 * Register the Woo delivered set guard (REQ-WDS-002).
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/subsidieverlening-keten/spec.md
	 */
	private function registerWooDeliveredSetGuards(IRegistrationContext $context): void {
		// Woo delivered sets (REQ-WDS-002): a frozen delivered set
		// and the assessments it names refuse change, through every writer.
		(new PreSaveBlock())->register(
			context: $context,
			event: ObjectUpdatingEvent::class,
			listener: DisclosureDeliveredSetGuard::class
		);
		(new PreSaveBlock())->register(
			context: $context,
			event: ObjectDeletingEvent::class,
			listener: DisclosureDeliveredSetGuard::class
		);
		(new PreSaveBlock())->register(
			context: $context,
			event: ObjectLeavingEvent::class,
			listener: DisclosureDeliveredSetGuard::class
		);
	}//end registerWooDeliveredSetGuards()
}//end class
