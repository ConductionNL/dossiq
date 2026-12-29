<?php

/**
 * Dossiq Milestone Service
 *
 * Service for managing milestones: configurable progress markers on cases
 * that translate technical workflow states into business-friendly indicators.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/milestone-tracking/spec.md
 * @spec openspec/specs/milestone-tracking/spec.md
 * @spec openspec/specs/milestone-tracking/spec.md
 * @spec openspec/specs/milestone-tracking/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Service\Milestone\MilestoneDurations;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\MilestoneServiceInterface;
use OCA\Dossiq\Service\Milestone\MilestoneRepository;
use OCA\Dossiq\Service\Milestone\StalledCaseDetector;
use OCA\Dossiq\Service\Support\RequiresObjectService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Override;

/**
 * Service for milestone tracking and progress calculation.
 *
 * Reads go through {@see MilestoneRepository} and the stalled-case report is
 * owned by {@see StalledCaseDetector}; what stays here is milestone mutation
 * (mark/reverse) and per-case progress.
 *
 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
 */
class MilestoneService implements MilestoneServiceInterface {

	use SearchesObjects;
	use RequiresObjectService;

	/**
	 * The progress of a case without milestones, or without a resolvable type.
	 *
	 * @var array{milestones: array<int, mixed>, reached: int, total: int, percentage: int, durations: array<int, mixed>}
	 */
	private const NO_PROGRESS = [
		'milestones' => [],
		'reached' => 0,
		'total' => 0,
		'percentage' => 0,
		'durations' => [],
	];

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Settings service
	 * @param MilestoneRepository $repository Milestone definitions/records reader
	 * @param StalledCaseDetector $stalledDetector Stalled-case report
	 * @param LoggerInterface $logger Logger
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly MilestoneRepository $repository,
		private readonly StalledCaseDetector $stalledDetector,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Get milestone definitions for a case type.
	 *
	 * @param string $caseTypeId The case type UUID
	 *
	 * @return array<int, array<string, mixed>> Ordered milestone definitions
	 *
	 * @throws \RuntimeException If OpenRegister unavailable
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function getMilestones(string $caseTypeId): array {
		return $this->repository->findDefinitions(caseTypeId: $caseTypeId);
	}//end getMilestones()

	/**
	 * The group allowed to reverse milestones on a case, as its type names it.
	 *
	 * @param string $caseId The case UUID
	 *
	 * @return string|null The group, an empty string when anyone with write access may reverse, or null when the case type cannot be read
	 *
	 * @spec openspec/specs/milestone-tracking/spec.md
	 */
	#[Override]
	public function reversalGroupOnCase(string $caseId): ?string {
		return $this->repository->findReversalGroup(caseId: $caseId);
	}//end reversalGroupOnCase()

	/**
	 * Get milestone progress for a specific case.
	 *
	 * @param string $caseId The case UUID
	 * @param string $caseTypeId The case type UUID
	 *
	 * @return array<string, mixed> Progress data with milestones, reached count, total, percentage
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	/**
	 * Progress for a case whose type the caller does not know.
	 *
	 * Resolves the case's own type, then delegates. This exists so a client does
	 * not have to pass a value the server can read for itself: requiring it made
	 * the caller's first render, before its record has loaded, send an empty
	 * path segment and 404.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<string, mixed> Progress data, or an empty shape when the
	 *                              case has no resolvable type.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[Override]
	public function getCaseProgressForCase(string $caseId): array {
		$caseTypeId = $this->repository->findCaseTypeId(caseId: $caseId);
		if ($caseTypeId === null) {
			return self::NO_PROGRESS;
		}

		return $this->getCaseProgress(caseId: $caseId, caseTypeId: $caseTypeId);
	}//end getCaseProgressForCase()

	/**
	 * Whether a milestone definition belongs to the case's own type.
	 *
	 * @param string $caseId       The case UUID.
	 * @param string $definitionId The milestone definition UUID.
	 *
	 * @return bool|null Null when the case (or its type) is unknown, else whether the definition is on that type.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	#[Override]
	public function definitionOnCase(string $caseId, string $definitionId): ?bool {
		$caseTypeId = $this->repository->findCaseTypeId(caseId: $caseId);
		if ($caseTypeId === null) {
			return null;
		}

		// An empty id names no definition; without this a definition lacking both id and uuid matched it.
		if ($definitionId === '') {
			return false;
		}

		foreach ($this->getMilestones(caseTypeId: $caseTypeId) as $def) {
			if (($def['id'] ?? $def['uuid'] ?? '') === $definitionId) {
				return true;
			}
		}

		return false;
	}//end definitionOnCase()

	/**
	 * Get milestone progress for a specific case.
	 *
	 * @param string $caseId The case UUID
	 * @param string $caseTypeId The case type UUID
	 *
	 * @return array<string, mixed> Progress data with milestones, reached count, total, percentage
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[Override]
	public function getCaseProgress(string $caseId, string $caseTypeId): array {
		$definitions = $this->getMilestones(caseTypeId: $caseTypeId);
		if (count($definitions) === 0) {
			return self::NO_PROGRESS;
		}

		$recordMap = $this->recordMapFor(caseId: $caseId);
		$milestones = $this->milestoneRows(definitions: $definitions, recordMap: $recordMap);

		// $definitions is guaranteed non-empty here (early return above when count === 0).
		return $this->progressOf(milestones: $milestones, total: count($definitions));
	}//end getCaseProgress()

	/**
	 * The progress row of every milestone definition, in definition order.
	 *
	 * @param array<int, array<string, mixed>> $definitions The milestone definitions
	 * @param array<string, array<string, mixed>> $recordMap The records by milestone definition id
	 *
	 * @return array<int, array<string, mixed>> The milestone rows
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function milestoneRows(array $definitions, array $recordMap): array {
		$milestones = [];
		foreach ($definitions as $def) {
			$defId = $def['id'] ?? $def['uuid'] ?? '';
			$milestones[] = $this->milestoneRow(def: $def, record: ($recordMap[$defId] ?? null));
		}

		return $milestones;
	}//end milestoneRows()

	/**
	 * The progress summary over the milestone rows.
	 *
	 * @param array<int, array<string, mixed>> $milestones The milestone rows
	 * @param int $total How many milestones are defined, never zero
	 *
	 * @return array<string, mixed> Progress data with milestones, reached count, total, percentage
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function progressOf(array $milestones, int $total): array {
		$reached = count(array_filter($milestones, static fn (array $milestone): bool => $milestone['reached'] === true));

		$percentage = (int)round(((float)$reached / (float)$total) * 100.0);

		return [
			'milestones' => $milestones,
			'reached' => $reached,
			'total' => $total,
			'percentage' => $percentage,
			'durations' => (new MilestoneDurations())->between(milestones: $milestones),
		];
	}//end progressOf()

	/**
	 * The milestone records of a case, by the definition they reach.
	 *
	 * @param string $caseId The case UUID
	 *
	 * @return array<string, array<string, mixed>> The records by milestone definition id
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function recordMapFor(string $caseId): array {
		$records = $this->repository->findRecords(caseId: $caseId);
		$recordMap = [];
		foreach ($records as $record) {
			$recordMap[$record['milestoneDefinition'] ?? ''] = $record;
		}

		return $recordMap;
	}//end recordMapFor()

	/**
	 * One milestone's progress row.
	 *
	 * @param array<string, mixed>      $def    The milestone definition
	 * @param array<string, mixed>|null $record The record that reached it, or null
	 *
	 * @return array<string, mixed> The milestone with whether, when and by whom it was reached
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function milestoneRow(array $def, ?array $record): array {
		$reached = $this->reachedFields(record: $record);

		return [
			'identifier' => $def['identifier'] ?? '',
			'label' => $def['label'] ?? $def['name'] ?? '',
			'order' => $def['order'] ?? 0,
			'description' => $def['description'] ?? '',
			'reached' => $record !== null,
			'reachedAt' => $reached['reachedAt'],
			'reachedBy' => $reached['reachedBy'],
			'triggerSource' => $reached['triggerSource'],
			'triggeredBy' => $reached['reachedBy'],
		];
	}//end milestoneRow()

	/**
	 * When, by whom and how a record reached its milestone; all null without a record.
	 *
	 * @param array<string, mixed>|null $record The record that reached it, or null
	 *
	 * @return array{reachedAt: mixed, reachedBy: mixed, triggerSource: mixed}
	 */
	private function reachedFields(?array $record): array {
		return [
			'reachedAt' => ($record['reachedAt'] ?? null),
			'reachedBy' => ($record['reachedBy'] ?? null),
			'triggerSource' => ($record['trigger'] ?? null),
		];
	}//end reachedFields()

	/**
	 * Mark a milestone as reached for a case.
	 *
	 * @param string $caseId The case UUID
	 * @param string $definitionId The milestone definition UUID
	 * @param string $userId The user marking the milestone
	 * @param string $trigger How it was triggered (manual, workflow, auto)
	 *
	 * @return array<string, mixed> The created milestone record, or the one already there
	 *
	 * @throws \RuntimeException If OpenRegister unavailable
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[Override]
	public function markMilestone(
		string $caseId,
		string $definitionId,
		string $userId,
		string $trigger = 'manual',
	): array {
		$store = $this->milestoneRecordStore();

		// A milestone is reached once. Marking it again answers the record
		// that is already there, so a repeated click or a second trigger does
		// not write a duplicate that a later reverse would have to delete too.
		$reached = $this->reachedRecord(store: $store, filters: ['case' => $caseId, 'milestoneDefinition' => $definitionId]);
		if ($reached !== null) {
			return $reached;
		}

		$recordData = $this->milestoneRecord(caseId: $caseId, definitionId: $definitionId, userId: $userId, trigger: $trigger);

		return ['id' => $this->saveMilestone(store: $store, record: $recordData), 'reachedAt' => $recordData['reachedAt'], 'reachedBy' => $userId];
	}//end markMilestone()

	/**
	 * The record of a milestone already reached on the case, if any.
	 *
	 * @param array{0: object, 1: mixed, 2: mixed} $store   The object service, register and milestone record schema.
	 * @param array<string, string>                $filters The case and the milestone definition.
	 *
	 * @return array{id: string, reachedAt: string, reachedBy: string}|null The reached record, or null.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function reachedRecord(array $store, array $filters): ?array {
		[$objectService, $register, $schema] = $store;
		$existing = $this->searchObjectsAsArrays(objectService: $objectService, register: $register, schema: $schema, filters: $filters);
		if (empty($existing) === true) {
			return null;
		}

		$first = reset($existing);
		return [
			'id' => (string) ($first['id'] ?? $first['uuid'] ?? ''),
			'reachedAt' => (string) ($first['reachedAt'] ?? ''),
			'reachedBy' => (string) ($first['reachedBy'] ?? ''),
		];
	}//end reachedRecord()

	/**
	 * Save a milestone record and log it, and answer its uuid.
	 *
	 * @param array{0: object, 1: mixed, 2: mixed} $store  The object service, register and milestone record schema.
	 * @param array<string, string>                $record The milestone record.
	 *
	 * @return string The saved record's uuid.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function saveMilestone(array $store, array $record): string {
		[$objectService, $register, $schema] = $store;
		$saved = $objectService->saveObject(
			object: $record,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
		);

		$this->logger->info(
			'Milestone marked: ' . $record['milestoneDefinition'] . ' on case ' . $record['case'],
			['app' => AppIdentity::APP_ID],
		);

		return $saved->getUuid();
	}//end saveMilestone()

	/**
	 * The object service, register and milestone record schema a milestone is written to.
	 *
	 * @return array{0: object, 1: string, 2: string} The object service, register and schema
	 *
	 * @throws \RuntimeException If OpenRegister unavailable or the schema is not configured
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function milestoneRecordStore(): array {
		$objectService = $this->requireObjectService();

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('milestone_record_schema');

		if (empty($register) === true || empty($schema) === true) {
			throw new RuntimeException('Milestone record schema not configured');
		}

		return [$objectService, $register, $schema];
	}//end milestoneRecordStore()

	/**
	 * The milestone record to write, stamped now.
	 *
	 * @param string $caseId The case UUID
	 * @param string $definitionId The milestone definition UUID
	 * @param string $userId The user marking the milestone
	 * @param string $trigger How it was triggered (manual, workflow, auto)
	 *
	 * @return array<string, string> The record data
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function milestoneRecord(string $caseId, string $definitionId, string $userId, string $trigger): array {
		return [
			'case' => $caseId,
			'milestoneDefinition' => $definitionId,
			'reachedAt' => date('Y-m-d\TH:i:s'),
			'reachedBy' => $userId,
			'trigger' => $trigger,
		];
	}//end milestoneRecord()

	/**
	 * Reverse a milestone (with reason for audit trail).
	 *
	 * @param string $caseId The case UUID
	 * @param string $definitionId The milestone definition UUID
	 * @param string $userId The user reversing
	 * @param string $reason Reason for reversal
	 *
	 * @return bool True if reversed
	 *
	 * @throws \RuntimeException If OpenRegister unavailable
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[Override]
	public function reverseMilestone(string $caseId, string $definitionId, string $userId, string $reason): bool {
		$objectService = $this->requireObjectService();

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('milestone_record_schema');

		$filters = ['case' => $caseId, 'milestoneDefinition' => $definitionId];
		$records = $this->searchObjectsAsArrays(objectService: $objectService, register: $register, schema: $schema, filters: $filters);

		if (empty($records) === true) {
			return false;
		}

		$this->deleteRecords(store: [$objectService, $register, $schema], records: $records);

		$message = 'Milestone reversed: ' . $definitionId . ' on case ' . $caseId . ' by ' . $userId . ' reason: ' . $reason;
		$this->logger->info($message, ['app' => AppIdentity::APP_ID]);

		return true;
	}//end reverseMilestone()

	/**
	 * Delete the given milestone records.
	 *
	 * @param array{0: object, 1: string, 2: string} $store   The OpenRegister ObjectService, the register id and the milestone record schema id
	 * @param array<int, array<string, mixed>>      $records The milestone records to delete
	 *
	 * @return void
	 */
	private function deleteRecords(array $store, array $records): void {
		[$objectService, $register, $schema] = $store;
		// Delete the milestone record.
		foreach ($records as $record) {
			$recordId = $record['id'] ?? $record['uuid'] ?? '';
			if ($recordId !== '') {
				$objectService->deleteObject(new ObjectDeletion(uuid: $recordId, target: new ObjectFindTarget(register: $register, schema: $schema)));
			}
		}
	}//end deleteRecords()

	/**
	 * Calculate average duration between milestones for a case type.
	 *
	 * @param string $caseTypeId The case type UUID
	 *
	 * @return array<string, mixed> Duration analytics per milestone pair
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function getDurationAnalytics(string $caseTypeId): array {
		// Placeholder: in production, this would aggregate milestone records
		// across all cases of this type and calculate averages.
		$this->logger->debug(
			'Duration analytics requested for case type: ' . $caseTypeId,
			['app' => AppIdentity::APP_ID],
		);

		return [
			'caseTypeId' => $caseTypeId,
			'phases' => [],
			'message' => 'Duration analytics requires sufficient historical data',
		];
	}//end getDurationAnalytics()

	/**
	 * Find active cases that have stalled past a milestone deadline.
	 *
	 * A case is considered stalled when its earliest unreached milestone has
	 * an expected deadline (case start + cumulative expectedDurationWorkingDays)
	 * that lies more than `$thresholdDays` calendar days in the past. Closed
	 * cases (status containing "closed"/"handled"/"refused") are
	 * skipped. The earliest unreached milestone — ordered by `order` — is the
	 * one a case is "waiting on", so it is the one reported.
	 *
	 * @param int $thresholdDays Grace days past the computed deadline before a
	 *                           case is flagged (default 0 = flag on overdue).
	 *
	 * @return array<int, array<string, mixed>> One entry per stalled case:
	 *                                          caseId, caseTitle, caseType,
	 *                                          assignee, milestoneIdentifier,
	 *                                          milestoneLabel, deadline,
	 *                                          daysOverdue.
	 *
	 * @spec openspec/specs/milestone-tracking/spec.md
	 */
	public function findStalledCases(int $thresholdDays = 0): array {
		return $this->stalledDetector->findStalledCases(thresholdDays: $thresholdDays);
	}//end findStalledCases()
}//end class
