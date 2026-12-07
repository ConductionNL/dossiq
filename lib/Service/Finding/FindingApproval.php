<?php

/**
 * Dossiq: approving a finding.
 *
 * A case type MAY say that a finding waits for approval by whoever holds a
 * generic role on the case (`findingApproval.genericRole`; the complaint type
 * names its `coordinator`, board DqComplaints Oordeel: "Het gaat eerst ter
 * goedkeuring naar de klachtencoördinator"). Only a holder of that role on
 * this case approves, a finding is approved once, and a case type that asks
 * for no approval has nothing to approve.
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
use OCA\Dossiq\Service\People\CaseRoleHolder;
use OCP\AppFramework\Utility\ITimeFactory;
use RuntimeException;

/**
 * Approve a finding, by the role its case type names.
 *
 * @spec openspec/changes/complaint-reply-letter/specs/complaint-reply-letter/spec.md
 */
class FindingApproval {

	/**
	 * Constructor.
	 *
	 * @param FindingOnCase  $findings The finding with its case and case type.
	 * @param CaseRoleHolder $roles    Who holds a generic role on the case.
	 * @param ITimeFactory   $clock    The clock.
	 */
	public function __construct(
		private readonly FindingOnCase $findings,
		private readonly CaseRoleHolder $roles,
		private readonly ITimeFactory $clock,
	) {
	}//end __construct()

	/**
	 * The generic role whose holder approves a finding of this case type, or
	 * '' when its findings need no approval.
	 *
	 * @param array<string, mixed> $caseType The case type.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/complaint-reply-letter/specs/complaint-reply-letter/spec.md
	 */
	public static function approvingRole(array $caseType): string {
		$approval = $caseType['findingApproval'] ?? null;
		if (is_array($approval) === false) {
			return '';
		}

		return trim((string)($approval['genericRole'] ?? ''));
	}//end approvingRole()

	/**
	 * Approve a finding on a case.
	 *
	 * @param string                           $caseId    The case uuid.
	 * @param string                           $findingId The finding uuid.
	 * @param array{uid: string, name: string} $approver  The person approving: user id and display name.
	 *
	 * @return array<string, mixed> The stored finding.
	 *
	 * @throws InvalidArgumentException When there is nothing to approve, or it was approved already.
	 * @throws FindingRefused When the person does not hold the approving role on this case.
	 * @throws RuntimeException When the case cannot be read or the register refuses the write.
	 *
	 * @spec openspec/changes/complaint-reply-letter/specs/complaint-reply-letter/spec.md
	 */
	public function approve(string $caseId, string $findingId, array $approver): array {
		$read = $this->findings->read(caseId: $caseId, findingId: $findingId);
		$role = self::approvingRole(caseType: $read['caseType']);
		if ($role === '') {
			throw new InvalidArgumentException('Findings of this case type need no approval.');
		}

		if (trim((string)($read['finding']['approvedAt'] ?? '')) !== '') {
			throw new InvalidArgumentException('This verdict is approved already.');
		}

		if ($this->roles->holdsAny(case: $read['case'], uid: $approver['uid'], genericRoles: [$role]) === false) {
			throw new FindingRefused('Only the person who holds the approving role on this case may approve the verdict.');
		}

		return $this->findings->write(
			findingId: $findingId,
			changes: [
				'approvedBy'     => $approver['uid'],
				'approvedByName' => ($approver['name'] !== '' ? $approver['name'] : $approver['uid']),
				'approvedAt'     => $this->clock->getDateTime()->format(DATE_ATOM),
			]
		);
	}//end approve()
}//end class
