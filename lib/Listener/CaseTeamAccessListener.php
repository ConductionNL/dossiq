<?php

/**
 * A saved case type writes its handling teams onto the case schema's rules.
 *
 * The handling teams of a case type read and update its cases (REQ-ACC-10 as
 * amended on 2026-10-11). An administrator changes them on the case type form,
 * and a publish writes the case type row as well, so the save of a case type
 * row is the one moment every change passes through. This listener hands that
 * moment to {@see CaseTeamAccessProjector}, which computes the rules from every
 * case type and writes them only when they changed.
 *
 * After the save, not before: the projector reads the case types from the
 * store, and a rule computed from the row as it was before the save would be
 * one save behind.
 *
 * Only a save that can change the rules projects. The projection reads every
 * case type, so running it on each save made a case type create cost more
 * the more case types there were. What a row adds is its id, its handling
 * teams, its team-only switch and whether it is deleted: an update that
 * leaves those as they were changes nothing, and a new case type without
 * teams or the switch changes nothing unless the team-only scale is on,
 * because the scale lists every case type id.
 * {@see \OCA\Dossiq\BackgroundJob\CaseTeamAccessProjectionJob} still
 * projects every quarter of an hour.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-access-control/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\CaseTeamAccessProjectorInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeHandlingInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\ReadsSavedEntity;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;

/**
 * Re-projects the handling team rules when a case type row is saved.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/case-access-control/spec.md
 */
class CaseTeamAccessListener implements IEventListener {
	use ReadsSavedEntity;

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface         $settingsService Knows which schema holds the case types.
	 * @param CaseTeamAccessProjectorInterface $projector       Writes the rules onto the case schema.
	 * @param CaseTypeHandlingInterface        $handling        Reads a case type's handling teams.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly CaseTeamAccessProjectorInterface $projector,
		private readonly CaseTypeHandlingInterface $handling,
	) {
	}//end __construct()

	/**
	 * Re-project when the saved object is a case type.
	 *
	 * @param Event $event The OpenRegister event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-access-control/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		$entity = $this->savedEntity(event: $event);
		if ($entity === null || $this->isCaseType(entity: $entity) === false) {
			return;
		}

		if ($this->canChangeTheRules(event: $event, saved: $entity) === false) {
			return;
		}

		$this->projector->reapply();
	}//end handle()

	/**
	 * Whether this save can change the rules the projector writes.
	 *
	 * An update whose state before the save is unknown, or is the saved
	 * object itself, projects: nothing can be compared.
	 *
	 * @param Event        $event The OpenRegister event.
	 * @param ObjectEntity $saved The saved case type.
	 *
	 * @return bool True when the rules must be projected again.
	 *
	 * @spec openspec/specs/case-access-control/spec.md
	 */
	private function canChangeTheRules(Event $event, ObjectEntity $saved): bool {
		$facts = $this->accessFacts(caseType: $saved);
		if ($event instanceof ObjectUpdatedEvent === true) {
			$before = $event->getOldObject();
			if ($before === null || $before === $saved) {
				return true;
			}

			return ($this->accessFacts(caseType: $before) !== $facts);
		}

		if ($facts['teams'] !== [] || $facts['teamOnly'] === true) {
			return true;
		}

		return $this->projector->hasTeamOnlyScale();
	}//end canChangeTheRules()

	/**
	 * What a case type adds to the rules: its handling teams, its team-only switch and whether it is deleted.
	 *
	 * @param ObjectEntity $caseType The case type row.
	 *
	 * @return array{teams: array<int, string>, teamOnly: bool, deleted: bool} The facts.
	 */
	private function accessFacts(ObjectEntity $caseType): array {
		$row = $caseType->getObject();

		return [
			'teams' => $this->handling->block(caseType: $row)['teams'],
			'teamOnly' => (($row['handlingTeamOnly'] ?? false) === true),
			'deleted' => $caseType->isSoftDeleted(),
		];
	}//end accessFacts()

	/**
	 * Whether the entity is a row of the configured case type schema.
	 *
	 * @param ObjectEntity $entity The saved object.
	 *
	 * @return bool True for a case type.
	 */
	private function isCaseType(ObjectEntity $entity): bool {
		$expected = $this->settingsService->getConfigValue(key: 'case_type_schema');
		if ($expected === '') {
			return false;
		}

		return (string)$entity->getSchema() === $expected;
	}//end isCaseType()
}//end class
