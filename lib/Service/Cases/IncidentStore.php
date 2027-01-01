<?php

/**
 * Writing and reading the incidents {@see IncidentRecord} shapes.
 *
 * 🔴 EVERY DECISION IS THE RECORD'S; THIS CLASS ONLY PERSISTS. The order, the
 * recording delay, the open count and the change a hand-off writes all come
 * from `IncidentRecord`, which shipped pure and with no caller: nothing wrote
 * an incident, nothing read one, and the capability was dark. A second opinion
 * here about what "open" means or how a delay is counted would eventually
 * disagree with the first, and the first is the one the tests watch.
 *
 * 🔴 A HAND-OFF TOUCHES THE INCIDENT AND NOTHING ELSE. There is no case writer
 * in this class at all, which is not an oversight but the guarantee: the case
 * sits with the area handler while one report inside it is worked by an
 * inspector, and making that false would mean adding a method rather than
 * changing a condition.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Cases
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Cases;

use DateTimeImmutable;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\IncidentStoreInterface;
use OCA\Dossiq\Service\Custody\DossierRegister;
use OCA\Dossiq\Service\Custody\StoredInstant;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Record, list, hand on and settle the reports inside a case.
 *
 * @spec openspec/specs/case-management/spec.md
 */
class IncidentStore implements IncidentStoreInterface {

	use SearchesObjects;

	/**
	 * The refusal when the incident cannot be found.
	 *
	 * @var string
	 */
	public const UNKNOWN = 'incident-unknown';

	/**
	 * The refusal when a report arrives with no date or no description.
	 *
	 * @var string
	 */
	public const INCOMPLETE = 'incident-incomplete';

	/**
	 * The refusal when the record cannot be written.
	 *
	 * @var string
	 */
	public const UNWRITABLE = 'incident-unwritable';

	/**
	 * The rule that refuses settling an incident twice.
	 *
	 * @var string
	 */
	public const SETTLED = 'incident-already-settled';

	/**
	 * The rule that refuses an incident dated in the future.
	 *
	 * @var string
	 */
	public const FUTURE = 'incident-in-the-future';

	/**
	 * How many incidents one read takes at most.
	 *
	 * @var int
	 */
	public const PAGE_SIZE = 500;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Bridge to OpenRegister and the configured schemas.
	 * @param IncidentRecord  $record          Orders, counts and shapes a hand-off.
	 * @param LoggerInterface $logger          Records every report and every hand-off.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly IncidentRecord $record,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record one report on a case.
	 *
	 * @param string $caseId      The case it happened inside.
	 * @param string $eventDate   When it happened, in ISO 8601.
	 * @param string $description What happened.
	 * @param string $reporter    Who reported it.
	 * @param string $assignee    Who will work it, or an empty string.
	 *
	 * @return array<string, mixed> The stored incident.
	 *
	 * @throws RefusedException When the report is incomplete or cannot be written.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-case-holds-several-dated-incidents-req-cm-53
	 */
	#[Override]
	public function record(
		string $caseId,
		string $eventDate,
		string $description,
		string $reporter = '',
		string $assignee = '',
	): array {
		$report = [
			'case' => trim($caseId),
			'description' => trim($description),
			'happened' => (new StoredInstant())->parse(value: $eventDate),
			'reporter' => $reporter,
			'assignee' => $assignee,
		];

		return $this->recordComplete(report: $report);
	}//end record()

	/**
	 * Record a report that names a case, a parseable date and a description.
	 *
	 * @param array<string, mixed> $report The trimmed case and description, the parsed date as `happened`
	 *                                     (null when it did not parse) and the untrimmed reporter and assignee.
	 *
	 * @return array<string, mixed> The stored incident.
	 *
	 * @throws RefusedException When the report is incomplete, dated in the future, or cannot be written.
	 */
	private function recordComplete(array $report): array {
		$happened = $this->happenedOf(report: $report);
		return $this->write(
			incident: [
				'case' => $report['case'],
				'eventDate' => $happened->format('c'),
				'recordedAt' => (new DateTimeImmutable())->format('c'),
				'reporter' => trim($report['reporter']),
				'description' => $report['description'],
				'assignee' => trim($report['assignee']),
				'state' => 'open',
				'outcome' => '',
			],
			uuid: null,
		);
	}//end recordComplete()

	/**
	 * The date the incident happened, once the report is complete and not dated ahead.
	 *
	 * @param array<string, mixed> $report The trimmed case and description, the parsed date as `happened`.
	 *
	 * @return DateTimeImmutable The date it happened.
	 *
	 * @throws RefusedException When the report is incomplete or dated in the future.
	 */
	private function happenedOf(array $report): DateTimeImmutable {
		$happened = $report['happened'];
		if ($report['case'] === '' || $report['description'] === '' || $happened === null) {
			throw new RefusedException(
				rule: self::INCOMPLETE,
				sentence: 'A report needs a case, a date and a description, so nothing was recorded.',
				status: RefusedException::STATUS_UNPROCESSABLE,
			);
		}

		if ($happened > new DateTimeImmutable()) {
			throw new RefusedException(rule: self::FUTURE, sentence: 'An incident cannot have happened in the future.', status: 400);
		}

		return $happened;
	}//end happenedOf()

	/**
	 * The incidents on a case, in the order the record puts them.
	 *
	 * @param string $caseId The case.
	 *
	 * @return array<int, array<string, mixed>> The incidents.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-case-holds-several-dated-incidents-req-cm-53
	 */
	#[Override]
	public function onCase(string $caseId): array {
		$caseId = trim($caseId);
		if ($caseId === '') {
			return [];
		}

		return $this->record->inEventOrder(
			incidents: $this->rows(filters: ['case' => $caseId, '_limit' => self::PAGE_SIZE]),
		);
	}//end onCase()

	/**
	 * The open incidents one person is working.
	 *
	 * The filter is the ASSIGNEE and not the case's owner, which is the whole
	 * point of the requirement: an inspector sees the one report they were
	 * handed without the case it sits in moving to them.
	 *
	 * @param string $userId The person.
	 *
	 * @return array<int, array<string, mixed>> The incidents, in event order.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-an-incident-carries-its-own-hand-off-req-cm-54
	 */
	public function ownedBy(string $userId): array {
		$userId = trim($userId);
		if ($userId === '') {
			return [];
		}

		$mine = [];
		foreach ($this->rows(filters: ['assignee' => $userId, '_limit' => self::PAGE_SIZE]) as $row) {
			// ONE ROW AT A TIME THROUGH THE RECORD'S OWN COUNT, so "open" means
			// here exactly what it means on a work list. An absent state counts
			// as open there, and a filter written here would have to remember
			// that separately.
			if ($this->record->openCount(incidents: [$row]) === 1) {
				$mine[] = $row;
			}
		}

		return $this->record->inEventOrder(incidents: $mine);
	}//end ownedBy()

	/**
	 * How many open incidents each of these cases holds.
	 *
	 * Per case rather than a total, because a work list has to answer both
	 * "which cases have open reports" and "how many are there", and a total
	 * cannot be taken apart again. A case with none is left OUT rather than
	 * given a zero: a zero in the answer puts an idle case on a work list.
	 *
	 * @param array<int, string> $caseIds The cases.
	 *
	 * @return array<string, int> The counts, keyed by case.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-an-incident-carries-its-own-hand-off-req-cm-54
	 */
	public function openCountsFor(array $caseIds): array {
		$wanted = $this->trimmedIds(caseIds: $caseIds);

		if ($wanted === []) {
			return [];
		}

		$byCase = $this->incidentsByCase(wanted: $wanted);

		return $this->openCounts(byCase: $byCase);
	}//end openCountsFor()

	/**
	 * The non-empty case ids, trimmed.
	 *
	 * @param array<int, string> $caseIds The cases.
	 *
	 * @return array<int, string> The case ids asked about.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-an-incident-carries-its-own-hand-off-req-cm-54
	 */
	private function trimmedIds(array $caseIds): array {
		$wanted = [];
		foreach ($caseIds as $caseId) {
			$caseId = trim((string)$caseId);
			if ($caseId !== '') {
				$wanted[] = $caseId;
			}
		}

		return $wanted;
	}//end trimmedIds()

	/**
	 * The incidents of the wanted cases, grouped by case.
	 *
	 * @param array<int, string> $wanted The case ids asked about.
	 *
	 * @return array<string, array<int, array<string, mixed>>> The incidents, keyed by case.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-an-incident-carries-its-own-hand-off-req-cm-54
	 */
	private function incidentsByCase(array $wanted): array {
		$byCase = [];
		foreach ($this->rows(filters: ['_limit' => self::PAGE_SIZE]) as $row) {
			$caseId = trim((string)($row['case'] ?? ''));
			if ($caseId !== '' && in_array($caseId, $wanted, true) === true) {
				$byCase[$caseId][] = $row;
			}
		}

		return $byCase;
	}//end incidentsByCase()

	/**
	 * The open count per case, leaving out cases with none open.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $byCase The incidents, keyed by case.
	 *
	 * @return array<string, int> The counts, keyed by case.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-an-incident-carries-its-own-hand-off-req-cm-54
	 */
	private function openCounts(array $byCase): array {
		$counts = [];
		foreach ($byCase as $caseId => $incidents) {
			$open = $this->record->openCount(incidents: $incidents);
			if ($open > 0) {
				$counts[$caseId] = $open;
			}
		}

		return $counts;
	}//end openCounts()

	/**
	 * Hand one incident to somebody, leaving the case where it is.
	 *
	 * @param string $incidentId The incident.
	 * @param string $assignee   Who takes it.
	 *
	 * @return array<string, mixed> The stored incident.
	 *
	 * @throws RefusedException When the incident is unknown or cannot be written.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-an-incident-carries-its-own-hand-off-req-cm-54
	 */
	#[Override]
	public function assign(string $incidentId, string $assignee): array {
		$incident = $this->require(incidentId: $incidentId);

		$this->logger->info(
			'Dossiq incident: a report changed hands, and the case did not',
			['incident' => $incidentId, 'assignee' => $assignee, 'case' => ($incident['case'] ?? '')],
		);

		return $this->write(
			incident: array_merge(
				$incident,
				$this->record->handoverChange(incident: $incident, assignee: $assignee),
			),
			uuid: $this->uuidOf(row: $incident),
		);
	}//end assign()

	/**
	 * Settle one incident with its outcome.
	 *
	 * @param string $incidentId The incident.
	 * @param string $outcome    What came of it.
	 *
	 * @return array<string, mixed> The stored incident.
	 *
	 * @throws RefusedException When the incident is unknown, the outcome is empty, it is already settled, or the write fails.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-case-holds-several-dated-incidents-req-cm-53
	 */
	#[Override]
	public function settle(string $incidentId, string $outcome): array {
		$outcome = trim($outcome);
		if ($outcome === '') {
			throw new RefusedException(
				rule: self::INCOMPLETE,
				sentence: 'Say what came of the report, so a settled incident says something.',
				status: RefusedException::STATUS_UNPROCESSABLE,
			);
		}

		$incident = $this->require(incidentId: $incidentId);
		if (($incident['state'] ?? '') === 'afgehandeld') {
			// The first outcome stays: a second settle would overwrite it unseen.
			throw new RefusedException(
				rule: self::SETTLED,
				sentence: 'This incident is already settled.',
				status: RefusedException::STATUS_REFUSED,
			);
		}

		$incident['state'] = 'afgehandeld';
		$incident['outcome'] = $outcome;

		return $this->write(incident: $incident, uuid: $this->uuidOf(row: $incident));
	}//end settle()

	/**
	 * How many days late one report was written down.
	 *
	 * A pass-through, so a caller holding this store does not also have to hold
	 * the record to print the delay beside a row.
	 *
	 * @param array<string, mixed> $incident The incident.
	 *
	 * @return int|null The delay in days, or null when either moment is missing.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-case-holds-several-dated-incidents-req-cm-53
	 */
	#[Override]
	public function recordingDelayDays(array $incident): ?int {
		return $this->record->recordingDelayDays(incident: $incident);
	}//end recordingDelayDays()

	/**
	 * One stored incident, or a refusal.
	 *
	 * @param string $incidentId The incident uuid.
	 *
	 * @return array<string, mixed> The incident.
	 *
	 * @throws RefusedException When it cannot be read.
	 */
	private function require(string $incidentId): array {
		try {
			[$objectService, $register] = $this->dossierRegister()->context();
			$incident = $this->findObjectAsArray(
				objectService: $objectService,
				register: $register,
				schema: $this->dossierRegister()->schema(key: 'case_incident_schema'),
				id: trim($incidentId),
			);
		} catch (Throwable $e) {
			throw new RefusedException(
				rule: self::UNKNOWN,
				sentence: 'We could not read that report, so nothing was changed.',
				status: RefusedException::STATUS_INDETERMINATE,
				previous: $e,
			);
		}

		if ($incident === null) {
			throw new RefusedException(
				rule: self::UNKNOWN,
				sentence: 'That report could not be found.',
				status: RefusedException::STATUS_UNPROCESSABLE,
			);
		}

		return $incident;
	}//end require()

	/**
	 * Read incident rows under a filter.
	 *
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function rows(array $filters): array {
		try {
			[$objectService, $register] = $this->dossierRegister()->context();

			return $this->searchObjectsAsArrays(
				objectService: $objectService,
				register: $register,
				schema: $this->dossierRegister()->schema(key: 'case_incident_schema'),
				filters: $filters,
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq incident: the reports could not be read',
				['exception' => $e->getMessage()],
			);

			return [];
		}
	}//end rows()

	/**
	 * Store one incident, new or existing.
	 *
	 * @param array<string, mixed> $incident The incident.
	 * @param string|null          $uuid     The uuid to update, or null to create.
	 *
	 * @return array<string, mixed> The stored incident.
	 *
	 * @throws RefusedException When it could not be stored.
	 */
	private function write(array $incident, ?string $uuid): array {
		unset($incident['@self'], $incident['id'], $incident['uuid']);

		try {
			$saved = $this->store(record: $incident, uuid: $uuid);
		} catch (Throwable $e) {
			throw $this->unrecorded(previous: $e);
		}

		if ($saved === null) {
			throw $this->unrecorded(previous: null);
		}

		return $saved;
	}//end write()

	/**
	 * Save the incident in the register.
	 *
	 * @param array<string, mixed> $record The incident, without its metadata.
	 * @param string|null          $uuid   The uuid to update, or null to create.
	 *
	 * @return array<string, mixed>|null The stored row, or null when it could not be read back.
	 *
	 * @throws Throwable When the register is not available or refuses the write.
	 */
	private function store(array $record, ?string $uuid): ?array {
		[$objectService, $register] = $this->dossierRegister()->context();

		return $this->saveObjectAsArray(
			objectService: $objectService,
			register: $register,
			schema: $this->dossierRegister()->schema(key: 'case_incident_schema'),
			object: $record,
			uuid: $uuid,
		);
	}//end store()

	/**
	 * The refusal when the incident could not be recorded.
	 *
	 * @param Throwable|null $previous The cause, if any.
	 *
	 * @return RefusedException The refusal.
	 */
	private function unrecorded(?Throwable $previous): RefusedException {
		return new RefusedException(
			rule: self::UNWRITABLE,
			sentence: 'The report could not be recorded.',
			status: RefusedException::STATUS_INDETERMINATE,
			previous: $previous,
		);
	}//end unrecorded()

	/**
	 * The uuid of a stored row, however the register spelled it.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string The uuid, or an empty string.
	 */
	private function uuidOf(array $row): string {
		return trim((string)($row['id'] ?? ($row['uuid'] ?? '')));
	}//end uuidOf()
	/**
	 * The dossier register and its configured schemas.
	 *
	 * @return DossierRegister The register reader.
	 */
	private function dossierRegister(): DossierRegister {
		return new DossierRegister(settingsService: $this->settingsService);
	}//end dossierRegister()
}//end class
