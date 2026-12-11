<?php

/**
 * The public-law restriction requests a decision asks for.
 *
 * A case type may declare `publicRestrictionType`: its decisions register a
 * public-law restriction (WKPB) on the property the case is about. This reads
 * the decision's case, its case type and the case's locations, and answers the
 * gateway requests integriq's `wkpb` gateway takes, one per distinct BAG
 * address. It sends nothing; PublicRestrictionRegistrationListener hands the
 * requests over.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Cases
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/public-restriction-registration/spec.md#requirement-req-prr-001-a-decision-on-a-case-type-that-declares-a-restriction-is-handed-to-integriqs-gateway
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Cases;

use OCA\Dossiq\Kernel\Contracts\CaseObjectReaderInterface;
use OCA\Dossiq\Kernel\Contracts\ConfiguredRegistryServiceInterface;

/**
 * Builds the wkpb gateway requests for one decision.
 *
 * @spec openspec/specs/public-restriction-registration/spec.md#requirement-req-prr-001-a-decision-on-a-case-type-that-declares-a-restriction-is-handed-to-integriqs-gateway
 */
class PublicRestrictionRequests {

	/**
	 * Constructor.
	 *
	 * @param CaseObjectReaderInterface          $cases    Reads the case and its case type.
	 * @param ConfiguredRegistryServiceInterface $registry Lists the case's locations.
	 */
	public function __construct(
		private readonly CaseObjectReaderInterface $cases,
		private readonly ConfiguredRegistryServiceInterface $registry,
	) {
	}//end __construct()

	/**
	 * The requests a decision asks for, or null when its case type declares no restriction.
	 *
	 * An empty list means a restriction is declared but the case has no BAG address.
	 *
	 * @param array<string, mixed> $decision The saved decision.
	 *
	 * @return array<int, array{propertyReference: string, restriction: array<string, string>}>|null
	 *
	 * @spec openspec/specs/public-restriction-registration/spec.md#requirement-req-prr-001-a-decision-on-a-case-type-that-declares-a-restriction-is-handed-to-integriqs-gateway
	 */
	public function forDecision(array $decision): ?array {
		$caseId = trim((string)($decision['case'] ?? ''));
		$restrictionType = $this->declaredRestriction(caseId: $caseId);
		if ($restrictionType === '') {
			return null;
		}

		$restriction = [
			'restrictionType'   => $restrictionType,
			'decisionDate'      => trim((string)($decision['decisionDate'] ?? '')),
			'decisionReference' => trim((string)($decision['id'] ?? '')),
		];

		$requests = [];
		foreach ($this->propertyReferences(caseId: $caseId) as $reference) {
			$requests[] = ['propertyReference' => $reference, 'restriction' => $restriction];
		}

		return $requests;
	}//end forDecision()

	/**
	 * The restriction type the case's case type declares, or ''.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return string
	 */
	private function declaredRestriction(string $caseId): string {
		if ($caseId === '') {
			return '';
		}

		$case = $this->cases->fetchCaseById(caseUuid: $caseId);
		$caseTypeId = trim((string)(($case ?? [])['caseType'] ?? ''));
		if ($caseTypeId === '') {
			return '';
		}

		$caseType = $this->cases->loadCaseType(caseTypeId: $caseTypeId);
		return trim((string)(($caseType ?? [])['publicRestrictionType'] ?? ''));
	}//end declaredRestriction()

	/**
	 * The distinct BAG addresses among the case's locations.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<int, string>
	 */
	private function propertyReferences(string $caseId): array {
		$references = [];
		foreach ($this->registry->list(schemaConfigKey: 'location_schema', filters: ['case' => $caseId]) as $location) {
			$reference = trim((string)($location['addressDesignationId'] ?? ''));
			if ($reference !== '' && in_array($reference, $references, true) === false) {
				$references[] = $reference;
			}
		}

		return $references;
	}//end propertyReferences()
}//end class
