<?php

/**
 * ScoringRecords
 *
 * Reads the submissions, evaluations and formulas a scoring sheet works on.
 *
 * @category  Service
 * @package   OCA\Dossiq\Service\Scoring
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Scoring;

use OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\ReadsRegisterRows;


/**
 * Reads the submissions, evaluations and formulas a scoring sheet works on.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Scoring
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
 */
class ScoringRecords {
	use ReadsRegisterRows;

	/**
	 * The schema of the submissions that are scored.
	 *
	 * @var string
	 */
	public const SUBMISSION_SCHEMA = 'bid';

	/**
	 * The schema of the evaluations the scores are stored in.
	 *
	 * @var string
	 */
	public const EVALUATION_SCHEMA = 'evaluation';

	/**
	 * The schema of the formulas.
	 *
	 * @var string
	 */
	public const FORMULA_SCHEMA = 'scoringFormula';

	/**
	 * The schema of a tender's award criteria.
	 *
	 * @var string
	 */
	public const CRITERION_SCHEMA = 'awardCriterion';

	/**
	 * The schema of the suppliers a bid names.
	 *
	 * @var string
	 */
	public const SUPPLIER_SCHEMA = 'supplier';

	/**
	 * The schema of the roles held on a case.
	 *
	 * @var string
	 */
	public const ROLE_SCHEMA = 'role';

	/**
	 * The schema of the role types a role names.
	 *
	 * @var string
	 */
	public const ROLE_TYPE_SCHEMA = 'roleType';

	/**
	 * The submission states that can be scored; a bid proposed for the award stays on the sheet.
	 *
	 * @var list<string>
	 */
	public const SCORABLE_STATES = ['admissible', 'evaluated', 'proposed-award'];

	/**
	 * How many rows one read takes (read by ReadsRegisterRows).
	 *
	 * @var int
	 */
	public const LIMIT = 200;

	/**
	 * Constructor.
	 *
	 * @param SettingsService           $settings      The settings, which hand out the ObjectService.
	 * @param OpenRegisterRowNormaliser $rowNormaliser Reads a stored row as an array.
	 * @param ScoringValue              $value         Reads numbers, case answers, ids and prices.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
	 */
	public function __construct(
		private readonly SettingsService $settings,
		private readonly OpenRegisterRowNormaliser $rowNormaliser = new OpenRegisterRowNormaliser(),
		private readonly ScoringValue $value = new ScoringValue(),
	) {
	}//end __construct()

	/**
	 * The case's submissions in a scorable state.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return list<array<string, mixed>> The submissions.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
	 */
	public function scorableSubmissions(string $caseId): array {
		return array_values(
			array_filter(
				$this->submissionsOf(caseId: $caseId),
				static fn (array $row): bool => in_array((string)($row['state'] ?? ''), self::SCORABLE_STATES, true)
			)
		);
	}//end scorableSubmissions()

	/**
	 * Every bid of a tender, whatever its state.
	 *
	 * @param string $caseId The tender case uuid.
	 *
	 * @return list<array<string, mixed>> The bids.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#4.2
	 */
	public function submissionsOf(string $caseId): array {
		return $this->rows(filters: ['schema' => self::SUBMISSION_SCHEMA, 'case' => $caseId]);
	}//end submissionsOf()

	/**
	 * The caller's evaluations of the given submissions, by submission id.
	 *
	 * @param string                     $userId      The evaluator's user id.
	 * @param list<array<string, mixed>> $submissions The submissions.
	 *
	 * @return array<string, array<string, mixed>> The evaluations.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
	 */
	public function evaluationsBy(string $userId, array $submissions): array {
		$found = [];
		foreach ($submissions as $submission) {
			$id = $this->value->idOf(row: $submission);
			foreach ($this->rows(filters: ['schema' => self::EVALUATION_SCHEMA, 'bid' => $id, 'evaluator' => $userId]) as $evaluation) {
				if ((string)($evaluation['bid'] ?? '') === $id && (string)($evaluation['evaluator'] ?? '') === $userId) {
					$found[$id] = $evaluation;
				}
			}
		}

		return $found;
	}//end evaluationsBy()

	/**
	 * The active formula record with the key.
	 *
	 * @param string $key The formula key.
	 *
	 * @return array<string, mixed>|null The record.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
	 */
	public function formulaRecord(string $key): ?array {
		foreach ($this->rows(filters: ['schema' => self::FORMULA_SCHEMA, 'key' => $key]) as $record) {
			if ((string)($record['key'] ?? '') === $key && ($record['active'] ?? true) !== false) {
				return $record;
			}
		}

		return null;
	}//end formulaRecord()

	/**
	 * The award criteria of a tender.
	 *
	 * @param string $caseId The tender case uuid.
	 *
	 * @return array<int, array<string, mixed>> The criterion records, in the register's order.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#4.2
	 */
	public function criteriaOf(string $caseId): array {
		return array_values(
			array_filter(
				$this->rows(filters: ['schema' => self::CRITERION_SCHEMA, 'tender' => $caseId]),
				static fn (array $row): bool => (string)($row['tender'] ?? '') === $caseId && trim((string)($row['key'] ?? '')) !== ''
			)
		);
	}//end criteriaOf()

	/**
	 * Every evaluation of the given submissions, by any evaluator.
	 *
	 * @param string                           $caseId      The tender case uuid.
	 * @param array<int, array<string, mixed>> $submissions The submissions.
	 *
	 * @return array<int, array<string, mixed>> The evaluations whose bid is one of the submissions.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#4.2
	 */
	public function evaluationsOf(string $caseId, array $submissions): array {
		$bids    = [];
		$tenders = [$caseId => true];
		foreach ($submissions as $submission) {
			$bids[$this->value->idOf(row: $submission)] = true;
			$tenders = $this->withTender(tenders: $tenders, submission: $submission);
		}

		$found = [];
		foreach (array_keys($tenders) as $tender) {
			foreach ($this->rows(filters: ['schema' => self::EVALUATION_SCHEMA, 'tender' => (string)$tender]) as $evaluation) {
				$id = $this->value->idOf(row: $evaluation);
				if (isset($bids[(string)($evaluation['bid'] ?? '')]) === true && isset($found[$id]) === false) {
					$found[$id] = $evaluation;
				}
			}
		}

		return array_values($found);
	}//end evaluationsOf()

	/**
	 * The tender set with the submission's own tender added when it names one.
	 *
	 * @param array<string, bool>  $tenders    The tender uuids so far.
	 * @param array<string, mixed> $submission The submission.
	 *
	 * @return array<string, bool> The tender set.
	 */
	private function withTender(array $tenders, array $submission): array {
		$tender = trim((string)($submission['tender'] ?? ''));
		if ($tender !== '') {
			$tenders[$tender] = true;
		}

		return $tenders;
	}//end withTender()

	/**
	 * The people who hold a role on the case whose role type scores submissions
	 * (roleType.scoresSubmissions), each counted once.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<int, string> The participants; empty when no role on the case scores.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#4.2
	 */
	public function scoringParticipants(string $caseId): array {
		$roles = array_values(
			array_filter(
				$this->rows(filters: ['schema' => self::ROLE_SCHEMA, 'case' => $caseId]),
				static fn (array $row): bool => (string)($row['case'] ?? '') === $caseId
			)
		);

		return $this->scoringNames(roles: $roles, scores: $this->scoringRoleTypes(roles: $roles));
	}//end scoringParticipants()

	/**
	 * The names of the roles whose type scores, once each.
	 *
	 * @param array<int, array<string, mixed>> $roles  The case's roles.
	 * @param array<string, bool>              $scores Whether each role type scores.
	 *
	 * @return array<int, string> The participants.
	 */
	private function scoringNames(array $roles, array $scores): array {
		$participants = [];
		foreach ($roles as $role) {
			$who = trim((string)($role['participant'] ?? ($role['name'] ?? '')));
			if ($who !== '' && ($scores[(string)($role['roleType'] ?? '')] ?? false) === true) {
				$participants[$who] = true;
			}
		}

		return array_keys($participants);
	}//end scoringNames()

	/**
	 * Whether each role type the roles use scores submissions.
	 *
	 * @param array<int, array<string, mixed>> $roles The case's roles.
	 *
	 * @return array<string, bool> Whether it scores, by role type id.
	 */
	private function scoringRoleTypes(array $roles): array {
		$scores = [];
		foreach (array_unique(array_map(static fn (array $role): string => (string)($role['roleType'] ?? ''), $roles)) as $roleType) {
			foreach ($this->rows(filters: ['schema' => self::ROLE_TYPE_SCHEMA, 'id' => $roleType]) as $type) {
				if ($this->value->idOf(row: $type) === $roleType) {
					$scores[$roleType] = (($type['scoresSubmissions'] ?? false) === true);
				}
			}
		}

		return $scores;
	}//end scoringRoleTypes()

	/**
	 * The names of the given suppliers.
	 *
	 * @param array<int, string> $ids The supplier uuids.
	 *
	 * @return array<string, string> Name by supplier uuid; a supplier that cannot be read is left out.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#4.2
	 */
	public function supplierNames(array $ids): array {
		$names = [];
		foreach (array_unique(array_filter($ids)) as $id) {
			foreach ($this->rows(filters: ['schema' => self::SUPPLIER_SCHEMA, 'id' => $id]) as $supplier) {
				$name = trim((string)($supplier['legalName'] ?? ($supplier['name'] ?? '')));
				if ($this->value->idOf(row: $supplier) === $id && $name !== '') {
					$names[$id] = $name;
				}
			}
		}

		return $names;
	}//end supplierNames()

	/**
	 * Register rows matching the filters, each read as an array with its id.
	 *
	 * @param array<string, string> $filters The filters, `schema` included.
	 *
	 * @return list<array<string, mixed>> The rows.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
	 */
	private function rows(array $filters): array {
		$found = [];
		foreach ($this->registerRows(id: (string)($filters['schema'] ?? ''), filters: $filters) as $row) {
			$normalised = $this->rowNormaliser->normalise(row: $row);
			$data       = $normalised['data'];
			if ($this->value->idOf(row: $data) === '') {
				$data['id'] = $normalised['uuid'];
			}

			$found[] = $data;
		}

		return $found;
	}//end rows()
}//end class
