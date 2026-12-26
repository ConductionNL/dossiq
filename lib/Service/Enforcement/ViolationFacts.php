<?php

/**
 * What an enforcement advice's violation card shows: the inspection behind the
 * advice and whether the violation is legalised.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Enforcement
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
 * @spec openspec/specs/enforcement-lhs/spec.md#requirement-the-violation-says-whether-it-is-legalised
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Enforcement;

use OCA\Dossiq\Service\Archival\ReadsConfiguredRows;
use OCA\Dossiq\Service\Inspection\InspectionRunService;
use OCA\Dossiq\Service\SettingsService;
use Override;

/**
 * Reads an advice's inspection and the legalisation of its case in one answer.
 *
 * The card is one facts widget over one source, so the answer is the
 * inspection's own fields with `legalisation` (a state of
 * {@see CaseLegalisation::STATES}) and `legalisationCase` (the linked
 * application, or null) beside them.
 *
 * @spec openspec/specs/enforcement-lhs/spec.md#requirement-the-violation-says-whether-it-is-legalised
 */
class ViolationFacts {

	use ReadsConfiguredRows;

	/**
	 * Constructor.
	 *
	 * @param SettingsService  $settingsService The bridge to OpenRegister plus app config.
	 * @param CaseLegalisation $legalisation    Derives the legalisation from the linked cases.
	 * @param InspectionRunService|null $runs   Reads the inspection run (an OpenRegister task) the advice names.
	 *
	 * @spec openspec/specs/enforcement-lhs/spec.md#requirement-the-violation-says-whether-it-is-legalised
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly CaseLegalisation $legalisation,
		private readonly ?InspectionRunService $runs = null,
	) {
	}//end __construct()

	/**
	 * The settings bridge, for {@see ReadsConfiguredRows}.
	 *
	 * @return SettingsService The bridge to OpenRegister plus app config.
	 *
	 * @spec exclude infrastructure plumbing with no requirement of its own; it is
	 *   exercised through the violation read that calls it
	 */
	#[Override]
	protected function settings(): SettingsService {
		return $this->settingsService;
	}//end settings()

	/**
	 * The case an advice belongs to, so the caller can be checked against it first.
	 *
	 * @param string $recommendationId The lhsRecommendation uuid.
	 *
	 * @return string|null The case uuid, or null when the advice or its case is unknown.
	 *
	 * @spec openspec/specs/enforcement-lhs/spec.md#requirement-the-violation-says-whether-it-is-legalised
	 */
	public function caseOf(string $recommendationId): ?string {
		$caseId = $this->legalisation->referenceId(value: $this->recommendation(recommendationId: $recommendationId)['case'] ?? null);
		if ($caseId === '') {
			return null;
		}

		return $caseId;
	}//end caseOf()

	/**
	 * The card's facts for an advice.
	 *
	 * The inspection is the run the advice names (inspection-checklists-onto-task:
	 * a run is an OpenRegister task, named by its uuid or by the older report it
	 * was carried over from); while the older report schema is still declared, a
	 * report that was never carried is read as before.
	 *
	 * @param string $recommendationId The lhsRecommendation uuid.
	 * @param string $actor            The reader's uid, for the task inbox.
	 *
	 * @return array<string, mixed> The inspection's fields plus `legalisation` and `legalisationCase`.
	 *
	 * @spec openspec/specs/enforcement-lhs/spec.md#requirement-the-violation-says-whether-it-is-legalised
	 * @spec openspec/changes/inspection-checklists-onto-task/tasks.md
	 */
	public function forRecommendation(string $recommendationId, string $actor = ''): array {
		$recommendation = $this->recommendation(recommendationId: $recommendationId);
		$inspectionId   = $this->legalisation->referenceId(value: $recommendation['inspection'] ?? null);
		$caseId         = $this->legalisation->referenceId(value: $recommendation['case'] ?? null);
		$facts          = $this->inspectionFactsFor(caseId: $caseId, inspectionId: $inspectionId, actor: $actor);

		$legalisation = $this->legalisation->forCase(caseId: $caseId);

		return array_merge(
			$facts,
			[
				'legalisation'     => $legalisation['state'],
				'legalisationCase' => $legalisation['case'],
			]
		);
	}//end forRecommendation()

	/**
	 * What the inspection established: the named one, else the latest run of the case.
	 *
	 * @param string $caseId       The advice's case uuid.
	 * @param string $inspectionId The inspection the advice names, or ''.
	 * @param string $actor        The reader's uid.
	 *
	 * @return array<string, mixed> The card's inspection fields.
	 */
	private function inspectionFactsFor(string $caseId, string $inspectionId, string $actor): array {
		if ($inspectionId !== '') {
			return $this->inspectionFacts(caseId: $caseId, inspectionId: $inspectionId, actor: $actor);
		}

		if ($this->runs === null || $caseId === '' || $actor === '') {
			return [];
		}

		$latest = array_values($this->runs->runsForCase(caseId: $caseId, actor: $actor));

		if ($latest === []) {
			return [];
		}

		return $this->runFacts(run: $latest[(count($latest) - 1)]);
	}//end inspectionFactsFor()

	/**
	 * What the inspection established: the run, else the older report.
	 *
	 * @param string $caseId       The advice's case uuid.
	 * @param string $inspectionId The run's task uuid, or the older report's uuid.
	 * @param string $actor        The reader's uid.
	 *
	 * @return array<string, mixed> The card's inspection fields.
	 */
	private function inspectionFacts(string $caseId, string $inspectionId, string $actor): array {
		$run = null;
		if ($this->runs !== null && $caseId !== '' && $actor !== '') {
			$run = $this->runs->runOfCase(caseId: $caseId, runId: $inspectionId, actor: $actor);
		}

		if ($run === null) {
			return $this->findRow(schemaKey: 'inspectie_rapport_schema', id: $inspectionId);
		}

		return $this->runFacts(run: $run);
	}//end inspectionFacts()

	/**
	 * The card's inspection fields from one inspection run.
	 *
	 * @param array<string, mixed> $run The run, as the run service answers it.
	 *
	 * @return array<string, mixed> The card's inspection fields.
	 */
	private function runFacts(array $run): array {
		$location = ($run['location'] ?? null);
		if (is_array($location) === true) {
			$location = ($location['address'] ?? null);
		}

		return [
			'id'             => $run['id'] ?? null,
			'remarks'        => $run['remarks'] ?? '',
			'location'       => $location,
			'inspectionDate' => $run['inspectionDate'] ?? null,
			'inspector'      => $run['inspector'] ?? '',
			'result'         => $run['result'] ?? '',
		];
	}//end inspectionFacts()

	/**
	 * The stored advice, or an empty array.
	 *
	 * @param string $recommendationId The lhsRecommendation uuid.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function recommendation(string $recommendationId): array {
		return $this->findRow(schemaKey: 'lhs_recommendation_schema', id: $recommendationId);
	}//end recommendation()
}//end class
