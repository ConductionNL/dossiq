<?php

/**
 * Dossiq pre-save block (boot-time).
 *
 * Dossiq's priority-0 listeners on ObjectCreatingEvent and ObjectUpdatingEvent,
 * as one ordered block subscribed at boot. On an OpenRegister whose
 * subscription slot stops at the first listener that stops propagation
 * (`ObjectEventSubscription::STOPS_ON_PROPAGATION`) the block goes into the
 * priority-0 slot, each listener narrowed to the schemas its own guard
 * accepts where that is safe, so a write of another object no longer builds
 * those listeners. On any other OpenRegister the block is registered on the
 * dispatcher as plain listeners, in the same order.
 *
 * The order is the order the registrars registered these listeners in
 * (pinned by PreSaveBlockTest). Refusing guards stay unfiltered: a schema
 * setting that is not a numeric id would narrow them to the slug only, and a
 * guard that silently skips is a behaviour change. DeliberationStartGuard
 * stays a plain registration in UnnarrowedListenerRegistrar.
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

use OCA\Dossiq\Listener\BewijsstukImmutabilityListener;
use OCA\Dossiq\Listener\CaseCreationActivityStampListener;
use OCA\Dossiq\Listener\CaseFlowPinListener;
use OCA\Dossiq\Listener\CaseGovernanceBodyListener;
use OCA\Dossiq\Listener\CaseOpeningDefaultsListener;
use OCA\Dossiq\Listener\CasePortalFactsListener;
use OCA\Dossiq\Listener\CasePortalThemeListener;
use OCA\Dossiq\Listener\CaseReassignGuardListener;
use OCA\Dossiq\Listener\CaseRequesterProjectionListener;
use OCA\Dossiq\Listener\CaseTypeBoundFormsListener;
use OCA\Dossiq\Listener\CaseTypeDefaultGuard;
use OCA\Dossiq\Listener\CaseTypeExtensionStampListener;
use OCA\Dossiq\Listener\CaseTypeIdentifierListener;
use OCA\Dossiq\Listener\CaseTypeIntakeListener;
use OCA\Dossiq\Listener\CaseTypeParentCycleListener;
use OCA\Dossiq\Listener\CaseTypePortalJointFilingListener;
use OCA\Dossiq\Listener\CaseTypePortalWithdrawalListener;
use OCA\Dossiq\Listener\CaseTypeStatusActionKeysListener;
use OCA\Dossiq\Listener\CaseTypeValidityGuard;
use OCA\Dossiq\Listener\CaseTypeValidityWindowListener;
use OCA\Dossiq\Listener\ChecklistRunImmutabilityListener;
use OCA\Dossiq\Listener\DisclosureDeliveredSetGuard;
use OCA\Dossiq\Listener\EmailTemplateVersionListener;
use OCA\Dossiq\Listener\FrozenRecordListener;
use OCA\Dossiq\Listener\IntakeFormBindingListener;
use OCA\Dossiq\Listener\IntakeRequirementsListener;
use OCA\Dossiq\Listener\LateSubmissionAdmissionGuard;
use OCA\Dossiq\Listener\LocationBagValidationListener;
use OCA\Dossiq\Listener\MilestoneDependencyCycleListener;
use OCA\Dossiq\Listener\PagesSeenGuard;
use OCA\Dossiq\Listener\PublishedTenderFactsRecorder;
use OCA\Dossiq\Listener\QuotaConsumptionListener;
use OCA\Dossiq\Listener\RequestCaseFactsListener;
use OCA\Dossiq\Listener\RoleGenericRoleStampListener;
use OCA\Dossiq\Listener\RoleHolderUidStampListener;
use OCA\Dossiq\Listener\StatusTypeUniqueNameListener;
use OCA\Dossiq\Listener\StoppingRuleGuard;
use OCA\Dossiq\Listener\SubmissionClosingDateMarker;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * Subscribes dossiq's priority-0 pre-save listeners as one ordered block.
 *
 * @spec openspec/specs/case-priority/spec.md
 */
class PreSaveBlock {
	/**
	 * OpenRegister's subscription entry point, reached by name so dossiq keeps
	 * no compile-time dependency on the optional app.
	 *
	 * @var string
	 */
	private const SUBSCRIPTION = 'OCA\\OpenRegister\\Event\\ObjectEventSubscription';

	/**
	 * Create only.
	 *
	 * @var array<int,string>
	 */
	private const C = [ObjectCreatingEvent::class];

	/**
	 * Update only.
	 *
	 * @var array<int,string>
	 */
	private const U = [ObjectUpdatingEvent::class];

	/**
	 * Create, then update.
	 *
	 * @var array<int,string>
	 */
	private const CU = [ObjectCreatingEvent::class, ObjectUpdatingEvent::class];

	/**
	 * The role schema: setting key => slug.
	 *
	 * @var array<string,string>
	 */
	private const ROLE = ['role_schema' => 'role'];

	/**
	 * The case type schema: setting key => slug.
	 *
	 * @var array<string,string>
	 */
	private const CASE_TYPE = ['case_type_schema' => 'caseType'];

	/**
	 * The block, in registration order: listener, its pre-save events, and the
	 * schemas its guard accepts (setting key => slug) or null for unfiltered.
	 *
	 * @var array<int,array{0:string,1:array<int,string>,2:array<string,string>|null}>
	 */
	public const ENTRIES = [
		[QuotaConsumptionListener::class, self::C, null],
		[EmailTemplateVersionListener::class, self::CU, null],
		[SubmissionClosingDateMarker::class, self::C, null],
		[LateSubmissionAdmissionGuard::class, self::U, null],
		[PublishedTenderFactsRecorder::class, self::CU, null],
		[LocationBagValidationListener::class, self::CU, null],
		[IntakeRequirementsListener::class, self::CU, null],
		[IntakeFormBindingListener::class, self::CU, null],
		[CaseTypeBoundFormsListener::class, self::CU, null],
		[CaseTypeIntakeListener::class, self::CU, null],
		[PagesSeenGuard::class, self::CU, null],
		[StoppingRuleGuard::class, self::U, null],
		[RoleGenericRoleStampListener::class, self::CU, self::ROLE],
		[RoleHolderUidStampListener::class, self::CU, self::ROLE],
		[CaseRequesterProjectionListener::class, self::CU, PrioritisedSubscription::CASE],
		[CaseReassignGuardListener::class, self::U, null],
		[CaseCreationActivityStampListener::class, self::C, PrioritisedSubscription::CASE],
		[FrozenRecordListener::class, self::U, null],
		[BewijsstukImmutabilityListener::class, self::U, null],
		[ChecklistRunImmutabilityListener::class, self::U, null],
		[DisclosureDeliveredSetGuard::class, self::U, null],
		[CaseTypeParentCycleListener::class, self::CU, null],
		[StatusTypeUniqueNameListener::class, self::CU, null],
		[CaseTypeValidityWindowListener::class, self::CU, null],
		[CaseTypePortalWithdrawalListener::class, self::CU, null],
		[CaseTypePortalJointFilingListener::class, self::CU, null],
		[CaseTypeStatusActionKeysListener::class, self::CU, self::CASE_TYPE],
		[CaseTypeDefaultGuard::class, self::CU, null],
		[MilestoneDependencyCycleListener::class, self::CU, null],
		[CasePortalThemeListener::class, self::CU, PrioritisedSubscription::CASE],
		[CasePortalFactsListener::class, self::CU, null],
		[CaseGovernanceBodyListener::class, self::CU, PrioritisedSubscription::CASE],
		[CaseTypeExtensionStampListener::class, self::CU, PrioritisedSubscription::CASE],
		[CaseTypeIdentifierListener::class, self::C, self::CASE_TYPE],
		[CaseTypeValidityGuard::class, self::C, null],
		[CaseOpeningDefaultsListener::class, self::C, PrioritisedSubscription::CASE],
		[CaseFlowPinListener::class, self::C, PrioritisedSubscription::CASE],
		[RequestCaseFactsListener::class, self::C, null],
	];

	/**
	 * Register a listener in the register phase, unless the block subscribes
	 * it on this event at boot.
	 *
	 * @param IRegistrationContext $context  The registration context.
	 * @param string               $event    Event class name.
	 * @param string               $listener Listener class name.
	 * @param int                  $priority Dispatcher priority.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-priority/spec.md
	 */
	public function register(IRegistrationContext $context, string $event, string $listener, int $priority=0): void {
		if ($priority === 0 && self::holds(event: $event, listener: $listener) === true) {
			return;
		}

		$context->registerEventListener($event, $listener, $priority);
	}//end register()

	/**
	 * Subscribe the block at boot, in order: into OpenRegister's priority-0
	 * slot when that slot stops on propagation, else as plain listeners.
	 *
	 * @param IEventDispatcher        $dispatcher The live event dispatcher.
	 * @param PrioritisedSubscription $via        The prioritised subscription.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-priority/spec.md
	 */
	public function subscribe(IEventDispatcher $dispatcher, PrioritisedSubscription $via): void {
		$slot = self::slotStopsOnPropagation();
		foreach (self::ENTRIES as [$listener, $events, $schemas]) {
			foreach ($events as $event) {
				if ($slot === false) {
					$dispatcher->addServiceListener($event, $listener, 0);
					continue;
				}

				$via->add(
					dispatcher: $dispatcher,
					event: $event,
					listener: $listener,
					priority: 0,
					schemas: $schemas
				);
			}
		}
	}//end subscribe()

	/**
	 * Whether the block holds this listener on this event.
	 *
	 * @param string $event    Event class name.
	 * @param string $listener Listener class name.
	 *
	 * @return boolean
	 *
	 * @spec openspec/specs/case-priority/spec.md
	 */
	public static function holds(string $event, string $listener): bool {
		$listener = ltrim($listener, '\\');
		foreach (self::ENTRIES as [$held, $events]) {
			if ($held === $listener) {
				return in_array($event, $events, true);
			}
		}

		return false;
	}//end holds()

	/**
	 * Whether OpenRegister's subscription slot stops at the first listener
	 * that stops propagation, which a block of refusing guards needs.
	 *
	 * @return boolean
	 */
	private static function slotStopsOnPropagation(): bool {
		return class_exists(self::SUBSCRIPTION) === true
			&& defined(self::SUBSCRIPTION . '::STOPS_ON_PROPAGATION') === true
			&& constant(self::SUBSCRIPTION . '::STOPS_ON_PROPAGATION') === true;
	}//end slotStopsOnPropagation()
}//end class
