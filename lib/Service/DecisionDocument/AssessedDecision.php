<?php

/**
 * A decision assembled from a case's document assessments
 *
 * Aggregates all document assessments and writes a decision object linked to
 * the case. Guards the decision until every document has a classification with
 * (where needed) a refusal ground, and asks the decision-document core to
 * approve it before it is raised, so a case is decided once. The Woo request
 * package is the procedure that configures it (refusal grounds per Woo Art.
 * 5.1/5.2); the class holds no procedure of its own.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\DecisionDocument
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-7
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T11
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionDocument;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Dossiq\Kernel\Contracts\AssessedDecisionInterface;
use OCA\Dossiq\Kernel\Contracts\PagesSeenInterface;
use OCA\Dossiq\Service\ContractDecisionDelegationService;
use OCA\Dossiq\Service\DisclosureDecisionSubject;
use OCA\Dossiq\Service\DisclosureDocumentAssessmentService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Drafts\CaseDocumentDrafts;
use OCA\Dossiq\Service\Support\NamesTheSessionUser;
use OCA\Dossiq\Disclosure\DisclosurePublicationSummary;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Assembles the decision of a case from its document assessments.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-7
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T11
 */
class AssessedDecision implements AssessedDecisionInterface {

	use NamesTheSessionUser {
		sessionActor as private resolveDecidedBy;
	}

	/**
	 * The seeded WOO-besluit decision type (register.d/81-woo-verzoek.json),
	 * which the Woo request case type lists in its `decisionTypes`.
	 *
	 * 🔴 THE UUID, NOT THE NAME. `decision.decisionType` is a uuid reference
	 * to a decisionType row; the name `WOO-besluit` was refused by
	 * OpenRegister on the first real save (e2e Woo journey, portaliq#1001),
	 * so assembling a decision answered 500.
	 *
	 * @var string
	 */
	public const DECISION_TYPE_ID = LocalDecisionRecord::DECISION_TYPE_ID;

	/**
	 * The `documentDrafts` purpose the decision document is drafted under.
	 */
	public const DRAFT_PURPOSE = 'decision';

	/**
	 * The `documentDrafts` purpose the inventory is drafted under.
	 */
	public const INVENTORY_PURPOSE = 'inventory';


	/**
	 * Composes and saves the decision record on the case.
	 *
	 * @var LocalDecisionRecord
	 */
	private readonly LocalDecisionRecord $localRecord;

	/**
	 * Raises the decision in decidiq.
	 *
	 * @var DecisionRaiser
	 */
	private readonly DecisionRaiser $raiser;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Settings service
	 * @param DisclosureDocumentAssessmentService $assessmentService Document assessment service
	 * @param IUserSession $userSession Current user session
	 * @param LoggerInterface $logger Logger
	 * @param CaseDocumentDrafts|null $drafts Drafts the decision document from the case type's
	 *        `documentDrafts.decision` template through filinq (case-document-drafts).
	 * @param PagesSeenInterface|null $pagesSeen The pages seen per document; the decision waits for the required ones.
	 * @param ContractDecisionDelegationService|null $decisionDelegation Raises the decision in decidiq;
	 *        without it no decision is assembled (fail closed, REQ-DDTD-001).
	 * @param AssessedDecisionStatusMoves|null $statusMoves The decision kind on the decision-document core;
	 *        it approves the decision before it is raised, so a decided case is refused.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		SettingsService $settingsService,
		private readonly DisclosureDocumentAssessmentService $assessmentService,
		private readonly IUserSession $userSession,
		LoggerInterface $logger,
		private readonly ?CaseDocumentDrafts $drafts = null,
		private readonly ?PagesSeenInterface $pagesSeen = null,
		?ContractDecisionDelegationService $decisionDelegation = null,
		private readonly ?AssessedDecisionStatusMoves $statusMoves = null,
	) {
		$this->localRecord = new LocalDecisionRecord(settingsService: $settingsService, logger: $logger);
		$this->raiser      = new DecisionRaiser(settingsService: $settingsService, logger: $logger, decisionDelegation: $decisionDelegation);
	}//end __construct()

	/**
	 * Assemble the decision of a case from its document assessments.
	 *
	 * Validates that all documents are assessed and every required page of an
	 * in-scope document was seen (refused with 409 otherwise, woo-review-triage),
	 * asks the decision-document core to approve the case's decision (refused
	 * with 409 when the case is decided already), then writes a decision object
	 * linked to the case referencing all assessments and weigeringsgronden.
	 *
	 * @param string $caseId The case UUID
	 * @param array<string, mixed> $decisionData Optional override data (besluitdatum, samenvatting)
	 * @param string $letter The letter the caller chose for the decision; empty drafts one
	 *                       from the case type's `documentDrafts.decision`.
	 *
	 * @return array<string, mixed> Created decision with ID and assessment summary
	 *
	 * @throws \RuntimeException If OpenRegister unavailable or case not found
	 * @throws \InvalidArgumentException If any document has not been assessed
	 * @throws \OCA\Dossiq\Exception\RefusedException If a page is unseen or the case is decided already
	 *
	 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-7
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T11
	 * @spec openspec/specs/case-document-drafts/spec.md#requirement-the-draft-is-asked-of-filinq-and-filed-on-the-case-req-cdd-003
	 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function assembleDecision(string $caseId, array $decisionData = [], string $letter = ''): array {
		// Guard: all documents must be assessed before a besluit can be created.
		$this->assertAllDocumentsAssessed(caseId: $caseId);

		// Guard: a case without documents is decided only once it records that the search found nothing.
		$this->assertSomethingToDecideOn(caseId: $caseId);

		// Guard: every required page of every in-scope document has been seen (REQ-WRT-005).
		$this->pagesSeen?->assertAllSeen(caseId: $caseId);

		// The case's title and its assessments, tallied by classification.
		$composed = $this->localRecord->compose(caseId: $caseId);
		$subject  = new DisclosureDecisionSubject(
			caseId: $caseId,
			register: $composed['register'],
			record: $composed['record'],
			label: self::publicationSummary(caseTitle: (string)$composed['record']['caseTitle'])
		);

		$userId = $this->resolveDecidedBy();

		// The core approves the decision first: a case decided already is refused before anything is raised.
		$this->statusMoves?->approve(case: $this->localRecord->caseOf(caseId: $caseId), actor: $userId, now: new DateTimeImmutable());

		// The decision itself is raised in decidiq; nothing is recorded locally when that fails.
		$decisionRef = $this->raiser->raise(subject: $subject, actorId: $userId);

		$decisionId = $this->localRecord->record(subject: $subject, userId: $userId, decisionData: $decisionData, decisionRef: $decisionRef);

		return $this->assembledResult(subject: $subject, decisionRef: $decisionRef, decisionId: $decisionId, letter: $letter);
	}//end assembleDecision()

	/**
	 * The assembled decision as answered to the caller, with the drafts it asked for.
	 *
	 * @param DisclosureDecisionSubject $subject     The case and the composed decision record
	 * @param string             $decisionRef The decidiq decision reference
	 * @param string             $decisionId  The saved decision's uuid
	 * @param string             $letter      The letter the caller chose; empty drafts one
	 *
	 * @return array<string, mixed> Created decision with ID and assessment summary
	 *
	 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-7
	 * @spec openspec/specs/case-document-drafts/spec.md#requirement-the-draft-is-asked-of-filinq-and-filed-on-the-case-req-cdd-003
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function assembledResult(DisclosureDecisionSubject $subject, string $decisionRef, string $decisionId, string $letter): array {
		$caseId = $subject->caseId;
		$record = $subject->record;
		$draft = null;
		if ($letter === '') {
			$draft = $this->drafts?->draft(caseId: $caseId, purpose: self::DRAFT_PURPOSE);
		}

		return [
			'decisionId' => $decisionId,
			'decisionRef' => $decisionRef,
			'caseId' => $caseId,
			'summary' => $record['summary'],
			'weigeringsgronden' => $record['weigeringsgronden'],
			'assessmentCount' => $record['assessmentCount'],
			'draft' => $draft,
			'inventoryDraft' => $this->drafts?->draft(caseId: $caseId, purpose: self::INVENTORY_PURPOSE),
		];
	}//end assembledResult()

	/**
	 * The line a resident reads under the title of the published decision.
	 *
	 * OpenCatalogi shows a publication's `summary` under its title on the
	 * public site and in search results, and the publication takes it from the
	 * decision's `description` (OutcomePublisher::buildPayload()). It
	 * used to read "WOO besluit voor zaak <uuid>", so a resident read a code.
	 * It names the request by the case's title instead, and never prints an id.
	 *
	 * @param string $caseTitle The case's title, or '' when it has none.
	 *
	 * @return string The summary.
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
	 */
	public static function publicationSummary(string $caseTitle): string {
		return (new DisclosurePublicationSummary())->forTitle(caseTitle: $caseTitle);
	}//end publicationSummary()

	/**
	 * The in-scope documents of a case whose required pages are not all seen, with those pages.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<string, list<int>> The unseen pages by document; empty without the review.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
	 */
	public function unseenPages(string $caseId): array {
		return ($this->pagesSeen?->unseenInCase(caseId: $caseId) ?? []);
	}//end unseenPages()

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
