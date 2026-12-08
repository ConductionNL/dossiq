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
 * @spec openspec/changes/legalised-from-a-linked-permit-case/specs/enforcement-lhs/spec.md#requirement-the-violation-says-whether-it-is-legalised
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Enforcement;

use OCA\Dossiq\Service\Archival\ReadsConfiguredRows;
use OCA\Dossiq\Service\SettingsService;

/**
 * Reads an advice's inspection and the legalisation of its case in one answer.
 *
 * The card is one facts widget over one source, so the answer is the
 * inspection's own fields with `legalisation` (a state of
 * {@see CaseLegalisation::STATES}) and `legalisationCase` (the linked
 * application, or null) beside them.
 *
 * @spec openspec/changes/legalised-from-a-linked-permit-case/specs/enforcement-lhs/spec.md#requirement-the-violation-says-whether-it-is-legalised
 */
class ViolationFacts {

	use ReadsConfiguredRows;

	/**
	 * Constructor.
	 *
	 * @param SettingsService  $settingsService The bridge to OpenRegister plus app config.
	 * @param CaseLegalisation $legalisation    Derives the legalisation from the linked cases.
	 *
	 * @spec openspec/changes/legalised-from-a-linked-permit-case/specs/enforcement-lhs/spec.md#requirement-the-violation-says-whether-it-is-legalised
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly CaseLegalisation $legalisation,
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
	 * @spec openspec/changes/legalised-from-a-linked-permit-case/specs/enforcement-lhs/spec.md#requirement-the-violation-says-whether-it-is-legalised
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
	 * @param string $recommendationId The lhsRecommendation uuid.
	 *
	 * @return array<string, mixed> The inspection's fields plus `legalisation` and `legalisationCase`.
	 *
	 * @spec openspec/changes/legalised-from-a-linked-permit-case/specs/enforcement-lhs/spec.md#requirement-the-violation-says-whether-it-is-legalised
	 */
	public function forRecommendation(string $recommendationId): array {
		$recommendation = $this->recommendation(recommendationId: $recommendationId);
		$inspectionId   = $this->legalisation->referenceId(value: $recommendation['inspection'] ?? null);
		$facts          = [];
		if ($inspectionId !== '') {
			$facts = $this->findRow(schemaKey: 'inspectie_rapport_schema', id: $inspectionId);
		}

		$legalisation = $this->legalisation->forCase(caseId: $this->legalisation->referenceId(value: $recommendation['case'] ?? null));

		return array_merge(
			$facts,
			[
				'legalisation'     => $legalisation['state'],
				'legalisationCase' => $legalisation['case'],
			]
		);
	}//end forRecommendation()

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
