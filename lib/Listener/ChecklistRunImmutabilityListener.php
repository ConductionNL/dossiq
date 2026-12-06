<?php

/**
 * Dossiq Inspection Checklist Run Immutability Listener
 *
 * Enforces REQ-IC-8: once a `inspectionChecklistRun` reaches
 * status = ingediend (or gearchiveerd), the object becomes append-only.
 * Any UPDATE that mutates protected fields after submit is rejected, with
 * the canonical spec error string ("Checklist run is append-only")
 * surfaced via REQ-IC-4 / REQ-IC-8 scenarios.
 *
 * The listener never blocks the initial create and lets a status transition
 * from `in_uitvoering → ingediend` through; only subsequent edits to a
 * submitted run trigger the rejection.
 *
 * It hooks OpenRegister's PRE-persist `ObjectUpdatingEvent`, which
 * implements `StoppableEventInterface`: `stopPropagation()` makes
 * MagicMapper raise `HookStoppedException` BEFORE the row is written. The
 * post-persist `ObjectUpdatedEvent` this listener previously declared is
 * dispatched AFTER `updateObjectEntity()` has already committed the row and
 * OpenRegister opens no transaction around it, so throwing from there could
 * not undo anything — the mutation landed and the caller merely saw an
 * error. That, combined with the class never having been registered in
 * `ObjectListenerRegistrar`, meant REQ-IC-8 was not enforced at all.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\SchemaMembership;
use OCA\Dossiq\Listener\Support\SerialisedObject;
use OCA\OpenRegister\Event\ObjectLeavingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Reject mutations on submitted inspectionChecklistRun objects.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-05-11-inspection-checklists/tasks.md#T03
 */
class ChecklistRunImmutabilityListener implements IEventListener {
	/**
	 * Statuses past which a run is append-only.
	 *
	 * @var string[]
	 */
	private const FROZEN_STATUSES = ['submitted', 'archived'];

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Schema slug bridge
	 * @param LoggerInterface $logger Logger
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Inspect ObjectUpdatingEvent and ObjectLeavingEvent and reject illegal
	 * mutations or moves before the row is written.
	 *
	 * @param Event $event The dispatched event
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectUpdatingEvent === false && $event instanceof ObjectLeavingEvent === false) {
			return;
		}

		try {
			if ($this->isFrozenRunMutation(event: $event) === false) {
				return;
			}
		} catch (Throwable $e) {
			$this->logger->debug(
				'Dossiq: checklist immutability listener swallowed exception: ' . $e->getMessage(),
			);
			return;
		}//end try

		$event->setErrors(
			[
				'message' => 'Checklist run is append-only',
				'code' => 'inspectionChecklistRun.appendOnly',
			]
		);
		$event->stopPropagation();
	}//end handle()

	/**
	 * Whether the update, or a move, touches a checklist run that is already frozen.
	 *
	 * @param Event $event The dispatched update or move event
	 *
	 * @return bool True when the mutation must be rejected.
	 */
	private function isFrozenRunMutation(Event $event): bool {
		if ($event instanceof ObjectLeavingEvent === true) {
			return $this->isFrozenRunLeaving(event: $event);
		}

		$pair = $this->updatedRun(event: $event);
		if ($pair === null) {
			return false;
		}

		return $this->isFrozenRunChange(old: $pair[0], new: $pair[1]);
	}//end isFrozenRunMutation()

	/**
	 * Whether a move takes away a checklist run that is already frozen.
	 *
	 * @param Event $event The move event
	 *
	 * @return bool True when the move must be rejected.
	 */
	private function isFrozenRunLeaving(Event $event): bool {
		$stored = $this->extractObject(event: $event, method: 'getObject');

		return $stored !== null
			&& $this->isChecklistRunSchema(object: $stored) === true
			&& in_array((string)($stored['status'] ?? ''), self::FROZEN_STATUSES, true) === true;
	}//end isFrozenRunLeaving()

	/**
	 * The old and new payloads of an updated checklist run, or null when the update is not one.
	 *
	 * @param Event $event The dispatched update event
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>}|null The old and new payloads.
	 */
	private function updatedRun(Event $event): ?array {
		$new = $this->extractObject(event: $event, method: 'getNewObject');
		if ($new === null) {
			return null;
		}

		if ($this->isChecklistRunSchema(object: $new) === false) {
			return null;
		}

		$old = $this->extractObject(event: $event, method: 'getOldObject');
		if ($old === null) {
			return null;
		}

		return [$old, $new];
	}//end updatedRun()

	/**
	 * Whether an update changes a checklist run that was already frozen.
	 *
	 * @param array<string, mixed> $old The stored payload
	 * @param array<string, mixed> $new The updated payload
	 *
	 * @return bool True when the update must be rejected.
	 */
	private function isFrozenRunChange(array $old, array $new): bool {
		$oldStatus = (string)($old['status'] ?? '');
		$newStatus = (string)($new['status'] ?? '');

		// Allow first-time transition to ingediend.
		if (in_array($oldStatus, self::FROZEN_STATUSES, true) === false) {
			return false;
		}

		// Same frozen status: any change to other fields is rejected.
		if ($oldStatus === $newStatus && $this->isMaterialChange(old: $old, new: $new) === false) {
			return false;
		}

		return true;
	}//end isFrozenRunChange()

	/**
	 * Whether the supplied object belongs to the inspectionChecklistRun schema.
	 *
	 * @param array<string, mixed> $object Object payload
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function isChecklistRunSchema(array $object): bool {
		return (new SchemaMembership())->belongsTo(object: $object, expected: $this->settingsService->getConfigValue('inspection_checklist_run_schema'));
	}//end isChecklistRunSchema()

	/**
	 * Compare old/new payloads for material differences.
	 *
	 * Metadata-only refreshes (updatedAt etc.) are ignored; substantive
	 * field mutations are rejected.
	 *
	 * @param array<string, mixed> $old Previous version
	 * @param array<string, mixed> $new New version
	 *
	 * @return bool
	 */
	private function isMaterialChange(array $old, array $new): bool {
		$protected = [
			'responses',
			'overallResult',
			'inspector',
			'templateSnapshot',
			'templateVersion',
			'template',
			'case',
			'submittedAt',
			'completedAt',
			'photos',
			'followUpType',
		];

		foreach ($protected as $field) {
			$oldVal = $old[$field] ?? null;
			$newVal = $new[$field] ?? null;
			if ($oldVal !== $newVal) {
				return true;
			}
		}

		return false;
	}//end isMaterialChange()

	/**
	 * Extract a payload from an event by accessor method.
	 *
	 * @param Event $event Source event
	 * @param string $method Accessor name (getNewObject / getOldObject)
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function extractObject(Event $event, string $method): ?array {
		return (new SerialisedObject())->fromEvent(event: $event, methods: [$method]);
	}//end extractObject()
}//end class
