<?php

/**
 * Dossiq Intake Triage Controller.
 *
 * What a case type asks for before a case exists, who may hold it, and the
 * three acts an intake worker performs: refusing a case to a declared
 * destination, sleeping a triage item until a date, and fanning one submission
 * out into several cases.
 *
 * 🔴 THE THREE ACTS ARE GATED, THE READ IS NOT THE SAME GATE. Refusing a case
 * is a mutation of that case, so it goes through {@see CaseAccessQuestion} like
 * every other case mutation. Sleeping an item and fanning a submission out
 * touch the intake log and the triage queue, which hold the original of
 * everything the mailbox received, so they are gated on the intake role the
 * same way {@see MailIntakeController} is. The declaration read is neither: it
 * answers what a case type asks for, which is what the create form needs to
 * draw itself, and a case type is configuration every handler already reads.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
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
 * @spec openspec/specs/semantic-case-intake/spec.md
 * @spec openspec/specs/kcc-routing/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\CaseHandlerGate;
use OCA\Dossiq\Controller\Support\CaseIntakeActs;
use OCA\Dossiq\Controller\Support\IntakeDeclarationView;
use OCA\Dossiq\Controller\Support\IntakeRoleGate;
use OCA\Dossiq\Controller\Support\TriageItemActs;
use OCA\Dossiq\Controller\Support\TriageQueueView;
use OCA\Dossiq\Kernel\AppIdentity;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * The intake declaration, and the three acts an intake worker performs on it.
 *
 * @psalm-suppress UnusedClass
 *
 * The declaration is IntakeDeclarationView, the queue TriageQueueView, the
 * acts CaseIntakeActs and TriageItemActs, and the admission CaseHandlerGate and
 * IntakeRoleGate; each is injected, so a test can still replace exactly one.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 * @spec openspec/specs/semantic-case-intake/spec.md
 * @spec openspec/specs/kcc-routing/spec.md
 */
class IntakeTriageController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest              $request      Inbound request.
	 * @param IUserSession          $userSession  The caller.
	 * @param IntakeRoleGate        $roleGate     Who may run intake, and who the caller is.
	 * @param CaseHandlerGate       $handlerGate  The caller who may change a case, or the refusal.
	 * @param IntakeDeclarationView $declarations What a case type declares for intake.
	 * @param TriageQueueView       $queueView    One page of the triage queue.
	 * @param CaseIntakeActs        $caseActs     Refuse a case, and judge its admissibility.
	 * @param TriageItemActs        $itemActs     Sleep a triage item, and fan a submission out.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly IntakeRoleGate $roleGate,
		private readonly CaseHandlerGate $handlerGate,
		private readonly IntakeDeclarationView $declarations,
		private readonly TriageQueueView $queueView,
		private readonly CaseIntakeActs $caseActs,
		private readonly TriageItemActs $itemActs,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * What one case type asks for before a case of it can exist.
	 *
	 * The create form draws itself from this: which fields it must ask for,
	 * which facets it must offer and out of which values, which teams and
	 * people the assignee picker may list, and what happens when the case being
	 * filed looks like one that already exists.
	 *
	 * `duplicatePolicy` answers the second question the form has to ask before
	 * it can draw the warning panel. The matches come from OpenRegister and say
	 * what looks the same; only dossiq can say whether THIS account may file the
	 * case anyway, because the override group is a group membership the browser
	 * cannot read.
	 *
	 * @param string $caseTypeId The case type.
	 *
	 * @return JSONResponse The declaration, or 401 without a session.
	 *
	 * @spec openspec/specs/semantic-case-intake/spec.md
	 * @spec openspec/specs/friendly-case-create-form/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[NoAdminRequired]
	public function requirements(string $caseTypeId): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$declaration = $this->declarations->declarationOf(caseTypeId: $caseTypeId, user: $user);
		if ($declaration === null) {
			return new JSONResponse(['message' => 'not_found'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($declaration);
	}//end requirements()

	/**
	 * Refuse a case at intake, to the destination its case type declares.
	 *
	 * @param string $caseId The case.
	 * @param string $reason Why it is refused.
	 *
	 * @return JSONResponse The refusal record, or the refusal of the refusal.
	 *
	 * @spec openspec/specs/kcc-routing/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[NoAdminRequired]
	public function refuse(string $caseId, string $reason = ''): JSONResponse {
		$user = $this->handlerGate->handlerOf(caseId: $caseId);
		if ($user instanceof JSONResponse) {
			return $user;
		}

		return $this->caseActs->refuseCase(caseId: $caseId, reason: $reason, user: $user);
	}//end refuse()

	/**
	 * Record the admissibility verdict at intake (REQ-DEC-02).
	 *
	 * An inadmissible verdict closes the case through the ordinary close act
	 * with the result its case type names, records who judged it, and tells the
	 * applicant through the declared moment. An admissible one is recorded and
	 * the case moves on through the transition its phase already offers: moving
	 * it here would be a second mover of the same case.
	 *
	 * @param string $caseId  The case.
	 * @param string $verdict `admissible` or `inadmissible`.
	 * @param string $reason  Why. The applicant may object to the verdict.
	 *
	 * @return JSONResponse What was recorded, or the refusal.
	 *
	 * @spec openspec/specs/besluitvorming-leaf/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[NoAdminRequired]
	public function judgeAdmissibility(string $caseId, string $verdict = '', string $reason = ''): JSONResponse {
		$user = $this->handlerGate->handlerOf(caseId: $caseId);
		if ($user instanceof JSONResponse) {
			return $user;
		}

		return $this->caseActs->recordAdmissibility(caseId: $caseId, judgement: ['verdict' => $verdict, 'reason' => $reason, 'user' => $user]);
	}//end judgeAdmissibility()

	/**
	 * The triage queue, with its sleeping items taken out and each item's likely case suggested.
	 *
	 * Every item names the channel it came in on (`email` for the mailbox).
	 * `channels` counts the channels within the asked lens before the channel
	 * narrows, so the channel facet keeps offering the others while one is
	 * chosen.
	 *
	 * @param string $suggestion `IS NOT NULL` for the items that look like a case, `IS NULL` for the rest, empty for all.
	 * @param string $channel    One channel, a comma list, or empty or `all` for every channel.
	 *
	 * @return JSONResponse The items a handler should see.
	 *
	 * @spec openspec/specs/kcc-routing/spec.md
	 * @spec openspec/specs/intake-from-a-channel/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[NoAdminRequired]
	public function queue(string $suggestion = '', string $channel = ''): JSONResponse {
		$refusal = $this->requireIntakeRole();
		if ($refusal !== null) {
			return $refusal;
		}

		return new JSONResponse($this->queueView->page(suggestion: $suggestion, channel: $channel));
	}//end queue()

	/**
	 * Put a triage item to sleep until a date.
	 *
	 * @param string $entryId The intake log entry.
	 * @param string $until   The date it comes back.
	 * @param string $reason  Why nothing is done until then.
	 *
	 * @return JSONResponse The sleep record, or the refusal.
	 *
	 * @spec openspec/specs/kcc-routing/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[NoAdminRequired]
	public function sleepItem(string $entryId, string $until = '', string $reason = ''): JSONResponse {
		$refusal = $this->requireIntakeRole();
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->itemActs->sleepUntil(entryId: $entryId, sleep: ['until' => $until, 'reason' => $reason], actorId: $this->callerId());
	}//end sleepItem()

	/**
	 * Open one case per destination an intake form declares.
	 *
	 * @param string               $caseTypeId   The intake case type the form maps to.
	 * @param array<string, mixed> $submission   The submitted values.
	 * @param string               $submissionId The submission's own identifier.
	 *
	 * @return JSONResponse What was created, and what was not.
	 *
	 * @spec openspec/specs/kcc-routing/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[NoAdminRequired]
	public function fanOut(
		string $caseTypeId,
		array $submission = [],
		string $submissionId = '',
	): JSONResponse {
		$refusal = $this->requireIntakeRole();
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->itemActs->submitFanOut(caseTypeId: $caseTypeId, form: ['submission' => $submission, 'submissionId' => $submissionId]);
	}//end fanOut()

	/**
	 * Refuse a caller who is not the intake role.
	 *
	 * @return JSONResponse|null A refusal, or null when the caller may proceed.
	 */
	private function requireIntakeRole(): ?JSONResponse {
		return $this->roleGate->refusal();
	}//end requireIntakeRole()

	/**
	 * The caller's user id.
	 *
	 * Always the uid, never the display name: a display name is mutable and
	 * this string goes into a record somebody reads back later.
	 *
	 * @return string The uid, or '' when there is no session.
	 */
	private function callerId(): string {
		return $this->roleGate->callerId();
	}//end callerId()
}//end class
