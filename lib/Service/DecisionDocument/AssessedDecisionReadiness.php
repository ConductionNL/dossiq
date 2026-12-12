<?php

/**
 * Whether a case can be decided from its document assessments.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\DecisionDocument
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
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T11
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionDocument;

use InvalidArgumentException;
use OCA\Dossiq\Service\DisclosureDocumentAssessmentService;

/**
 * The guards before an assessed decision: every document assessed, and something to decide on.
 *
 * Split from AssessedDecision.
 *
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T11
 */
final class AssessedDecisionReadiness {

	/**
	 * Constructor.
	 *
	 * @param DisclosureDocumentAssessmentService $assessmentService The document assessments.
	 * @param LocalDecisionRecord                 $localRecord       Reads whether the case records that nothing was found.
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T11
	 */
	public function __construct(
		private readonly DisclosureDocumentAssessmentService $assessmentService,
		private readonly LocalDecisionRecord $localRecord,
	) {
	}//end __construct()

	/**
	 * Refuse a decision while a document waits for its assessment, or while there is nothing to decide on.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the case cannot be decided yet.
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T11
	 */
	public function assertDecidable(string $caseId): void {
		$this->assertAllDocumentsAssessed(caseId: $caseId);
		$this->assertSomethingToDecideOn(caseId: $caseId);
	}//end assertDecidable()

	/**
	 * Guard that every document of a case carries an assessment.
	 *
	 * @param string $caseId The case UUID
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException If any document has not been assessed
	 */
	private function assertAllDocumentsAssessed(string $caseId): void {
		$outstanding = $this->assessmentService->getOutstanding(caseId: $caseId);
		if ($outstanding['count'] > 0) {
			throw new InvalidArgumentException(
				'Cannot create besluit: ' . $outstanding['count'] . ' document(s) still need assessment. '
				. 'Document IDs: ' . implode(', ', $outstanding['documents'])
			);
		}
	}//end assertAllDocumentsAssessed()

	/**
	 * Refuse a decision on a case with no document under review, unless the
	 * case records that its search found nothing (board DqVolgendeStap,
	 * dossiq #5389). Without this a case with no documents passed the
	 * "nothing outstanding" guard and was marked ready for publication.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When there is nothing to decide on.
	 *
	 * @spec openspec/specs/document-assessment/spec.md#requirement-a-case-is-decided-from-its-assessments-in-one-dialog-req-das-003
	 */
	private function assertSomethingToDecideOn(string $caseId): void {
		if ($this->assessmentService->getDocumentsUnderReview(caseId: $caseId) !== []) {
			return;
		}

		if ($this->localRecord->recordsNothingFound(caseId: $caseId) === true) {
			return;
		}

		throw new InvalidArgumentException(
			'This case has no documents yet. Gather documents first, or record in the search plan that nothing was found.'
		);
	}//end assertSomethingToDecideOn()
}//end class
