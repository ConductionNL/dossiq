<?php

/**
 * The readers the portal asks about one case, one message or one report.
 *
 * Split from PortalContributionProvider, which hands each of these calls
 * here, so the provider keeps one collaborator for them instead of five.
 *
 * @category Portal
 * @package  OCA\Dossiq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Portal;

/**
 * Asks the reader of each portal read, and answers empty without one.
 *
 * Every reader is optional for the reason the provider's are: portaliq may
 * build the provider with `new`, and a read without its reader answers what
 * a read that found nothing answers.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
final class PortalCaseReaders {

	/**
	 * Constructor.
	 *
	 * @param PortalCaseDocuments|null       $documents   The documents a resident may see on a case, or null.
	 * @param PortalMessageBoxRecipient|null $messageBox  Who a portal letter goes to in the message box, or null.
	 * @param PortalCaseSteps|null           $steps       Where a case stands in its type's public steps, or null.
	 * @param PortalCaseMessages|null        $messages    The resident's messages on a case, or null.
	 * @param PortalReportFacts|null         $reportFacts What a reporter sees about the case of a report, or null.
	 * @param PortalCaseAppointments|null    $appointments The appointments marked for the resident on a case, or null.
	 */
	public function __construct(
		private readonly ?PortalCaseDocuments $documents = null,
		private readonly ?PortalMessageBoxRecipient $messageBox = null,
		private readonly ?PortalCaseSteps $steps = null,
		private readonly ?PortalCaseMessages $messages = null,
		private readonly ?PortalReportFacts $reportFacts = null,
		private readonly ?PortalCaseAppointments $appointments = null,
	) {
	}//end __construct()

	/**
	 * The identity a portal letter goes to in the message box, or null.
	 *
	 * @param string $messageId The portaalBericht uuid.
	 *
	 * @return string|null The applicant's BSN, or null.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function messageBoxRecipient(string $messageId): ?string {
		return $this->messageBox?->forMessage(messageId: $messageId);
	}//end messageBoxRecipient()

	/**
	 * The documents a resident may see on one case.
	 *
	 * @param string $caseId The case.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function caseDocuments(string $caseId): array {
		return ($this->documents?->forCase(caseId: $caseId) ?? []);
	}//end caseDocuments()

	/**
	 * What the reporter of a report sees about its case.
	 *
	 * @param string $reportId The report.
	 *
	 * @return array<int, array{key: string, label: string, value: string, kind: string}>
	 *
	 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
	 */
	public function reportThreadFacts(string $reportId): array {
		return ($this->reportFacts?->forReport(reportId: $reportId) ?? []);
	}//end reportThreadFacts()

	/**
	 * The resident's messages about one case.
	 *
	 * @param string $caseId The case.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function caseMessages(string $caseId): array {
		return ($this->messages?->forCase(caseId: $caseId) ?? []);
	}//end caseMessages()

	/**
	 * Where the case stands in the public steps of its type.
	 *
	 * @param string $caseId The case.
	 *
	 * @return array<int, array<string, string>>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-case-hands-the-portal-its-steps-req-srpd-003
	 */
	public function caseSteps(string $caseId): array {
		return ($this->steps?->forCase(caseId: $caseId) ?? []);
	}//end caseSteps()

	/**
	 * The appointments marked for the resident on one case, earliest first.
	 *
	 * @param string $caseId The case.
	 *
	 * @return array<int, array{title: string, location: string, start: string, end: string}>
	 *
	 * @spec openspec/changes/case-appointments-for-the-resident/specs/portal-contribution/spec.md#requirement-a-case-hands-the-portal-the-appointments-marked-for-the-resident
	 */
	public function caseAppointments(string $caseId): array {
		return ($this->appointments?->forCase(caseId: $caseId) ?? []);
	}//end caseAppointments()
}//end class
