<?php

/**
 * Dossiq: one finding read together with its case and the case's type.
 *
 * Approving a finding and writing the letter that answers it both need the
 * three together: the case type says who approves and which letter follows,
 * the case holds the facts the letter names, and the finding holds the
 * verdict. A finding that is not on the case it is asked for is refused, so
 * a URL that pairs one case with another case's finding reaches nothing.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Finding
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
 * @spec openspec/changes/complaint-reply-letter/specs/complaint-reply-letter/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Finding;

use InvalidArgumentException;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\CaseRegisterReads;
use OCA\Dossiq\Service\Support\SearchesObjects;
use RuntimeException;

/**
 * Reads a finding with its case and case type, and writes fields onto it.
 *
 * @spec openspec/changes/complaint-reply-letter/specs/complaint-reply-letter/spec.md
 */
class FindingOnCase {
	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Register, schema keys and the object service.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
	) {
	}//end __construct()

	/**
	 * The case, its type and the finding.
	 *
	 * @param string $caseId    The case uuid.
	 * @param string $findingId The finding uuid.
	 *
	 * @return array{case: array<string, mixed>, caseType: array<string, mixed>, finding: array<string, mixed>}
	 *
	 * @throws InvalidArgumentException When the finding is not one of this case's.
	 * @throws RuntimeException When the case or its type cannot be read.
	 *
	 * @spec openspec/changes/complaint-reply-letter/specs/complaint-reply-letter/spec.md
	 */
	public function read(string $caseId, string $findingId): array {
		$reads         = new CaseRegisterReads(settingsService: $this->settingsService);
		$objectService = $reads->objectService();

		$case = $this->findObjectAsArray(
			objectService: $objectService,
			register: AppIdentity::REGISTER_SLUG,
			schema: $reads->schemaKey(key: 'case_schema'),
			id: $caseId
		);
		if ($case === null) {
			throw new RuntimeException('Case not found');
		}

		$finding = $this->findObjectAsArray(
			objectService: $objectService,
			register: AppIdentity::REGISTER_SLUG,
			schema: FindingRecorder::SCHEMA,
			id: $findingId
		);
		if ($finding === null || $reads->uuidOf(value: ($finding['case'] ?? '')) !== $caseId) {
			throw new InvalidArgumentException('This finding is not recorded on this case.');
		}

		$caseType = $reads->caseTypeOf(location: [$objectService, AppIdentity::REGISTER_SLUG], caseId: $caseId) ?? [];

		return ['case' => $case, 'caseType' => $caseType, 'finding' => $finding];
	}//end read()

	/**
	 * The generic role whose holder approves a finding of this case type, or
	 * '' when its findings need no approval (`findingApproval.genericRole`).
	 *
	 * @param array<string, mixed> $caseType The case type.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/complaint-reply-letter/specs/complaint-reply-letter/spec.md
	 */
	public function approvingRole(array $caseType): string {
		$approval = $caseType['findingApproval'] ?? null;
		if (is_array($approval) === false) {
			return '';
		}

		return trim((string)($approval['genericRole'] ?? ''));
	}//end approvingRole()

	/**
	 * Write these fields onto the finding, and nothing else.
	 *
	 * @param string               $findingId The finding uuid.
	 * @param array<string, mixed> $changes   The fields to write.
	 *
	 * @return array<string, mixed> The stored finding.
	 *
	 * @throws RuntimeException When the register stores nothing.
	 *
	 * @spec openspec/changes/complaint-reply-letter/specs/complaint-reply-letter/spec.md
	 */
	public function write(string $findingId, array $changes): array {
		$reads  = new CaseRegisterReads(settingsService: $this->settingsService);
		$stored = $this->patchObjectAsArray(
			objectService: $reads->objectService(),
			register: AppIdentity::REGISTER_SLUG,
			schema: FindingRecorder::SCHEMA,
			id: $findingId,
			changes: $changes
		);
		if ($stored === null) {
			throw new RuntimeException('The register stored no finding.');
		}

		return $stored;
	}//end write()
}//end class
