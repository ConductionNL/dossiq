<?php

/**
 * Dossiq Mail Intake Controller
 *
 * The intake log as a surface: what the mailbox processed, why, and the two
 * acts a handler can perform on a message that should not have come to us.
 *
 * 🔴 EVERY METHOD HERE IS GATED ON THE INTAKE ROLE, NOT ON BEING LOGGED IN. The
 * log holds the original source of every message the mailbox received, which is
 * personal data about people who never agreed to it being readable by the whole
 * instance. `#[NoAdminRequired]` opens an endpoint to every authenticated user,
 * so each method calls {@see self::requireIntakeRole()} first and answers 403
 * when the caller is neither an administrator nor in the configured group. An
 * instance that has configured no group has not said "anyone may read it".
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
 * @spec openspec/specs/inbound-mail-filters/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\FilingChoices;
use OCA\Dossiq\Controller\Support\ForwardActs;
use OCA\Dossiq\Controller\Support\IntakeEntries;
use OCA\Dossiq\Controller\Support\IntakeFilingActs;
use OCA\Dossiq\Controller\Support\IntakeLogView;
use OCA\Dossiq\Kernel\AppIdentity;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Reads the intake log and performs the two named acts on a message.
 *
 * The log page is IntakeLogView, an entry IntakeEntries, the release, the junk
 * corrections and the filing by hand IntakeFilingActs, and forward and move
 * ForwardActs; each is injected, so a test can replace exactly one.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 *
 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) — `junk` is one endpoint because a
 *  correction is one act in both directions, and the request body carries the
 *  direction. Two endpoints would let a caller mark a message junk and not junk at
 *  once, and the log would carry both.
 */
class MailIntakeController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest         $request    Inbound request.
	 * @param IntakeEntries    $entries    The log entries, gated on the intake role.
	 * @param IntakeLogView    $logView    One page of the intake log.
	 * @param IntakeFilingActs $filing     Release, the junk corrections, and the filing by hand.
	 * @param ForwardActs      $forward    Forward and move.
	 * @param FilingChoices    $choices    The Link to case dialog's choices, run after a filing by hand.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		IRequest $request,
		private readonly IntakeEntries $entries,
		private readonly IntakeLogView $logView,
		private readonly IntakeFilingActs $filing,
		private readonly ForwardActs $forward,
		private readonly FilingChoices $choices,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The intake log, optionally narrowed by sender or outcome.
	 *
	 * @param string $sender  Narrow to one sender address.
	 * @param string $outcome Narrow to one outcome.
	 *
	 * @return JSONResponse The entries, or 403 when the caller lacks the intake role.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[NoAdminRequired]
	public function index(string $sender = '', string $outcome = ''): JSONResponse {
		$refusal = $this->requireIntakeRole();
		if ($refusal !== null) {
			return $refusal;
		}

		return new JSONResponse($this->logView->page(sender: $sender, outcome: $outcome));
	}//end index()

	/**
	 * One entry, original included.
	 *
	 * @param string $entryId The entry.
	 *
	 * @return JSONResponse The entry, 403 without the intake role, 404 when it is gone.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[NoAdminRequired]
	public function show(string $entryId): JSONResponse {
		$entry = $this->entries->requireWorkable(entryId: $entryId);
		if ($entry instanceof JSONResponse) {
			return $entry;
		}

		return new JSONResponse($entry);
	}//end show()

	/**
	 * Release a quarantined message into a case.
	 *
	 * The release is recorded with the person who made it, because a message
	 * that became a case after a human overruled a failing verdict is a
	 * different fact from one that was accepted outright.
	 *
	 * @param string $entryId The entry.
	 *
	 * @return JSONResponse What the released message became.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[NoAdminRequired]
	public function release(string $entryId): JSONResponse {
		$entry = $this->entries->requireWorkable(entryId: $entryId);
		if ($entry instanceof JSONResponse) {
			return $entry;
		}

		return $this->filing->release(entryId: $entryId, entry: $entry);
	}//end release()

	/**
	 * Correct a junk verdict, in either direction.
	 *
	 * A message marked not junk re-enters the pipeline, because the point of a
	 * correction is that the message gets the handling it should have had. The
	 * correction itself is recorded either way.
	 *
	 * @param string  $entryId The entry.
	 * @param boolean $junk    True to mark it junk, false to mark it not junk.
	 *
	 * @return JSONResponse What the corrected message became.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[NoAdminRequired]
	public function junk(string $entryId, bool $junk = false): JSONResponse {
		$entry = $this->entries->requireWorkable(entryId: $entryId);
		if ($entry instanceof JSONResponse) {
			return $entry;
		}

		if ($junk === true) {
			return $this->filing->markJunk(entryId: $entryId);
		}

		return $this->filing->markNotJunk(entryId: $entryId, entry: $entry);
	}//end junk()

	/**
	 * Send a misdirected message on to the body it was meant for.
	 *
	 * @param string $entryId The entry.
	 * @param string $address The address it goes to.
	 * @param string $reason  Why.
	 *
	 * @return JSONResponse Whether it was sent.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[NoAdminRequired]
	public function bounce(string $entryId, string $address = '', string $reason = ''): JSONResponse {
		$entry = $this->entries->requireWorkable(entryId: $entryId);
		if ($entry instanceof JSONResponse) {
			return $entry;
		}

		return $this->forward->bounceEntry(entry: $entry, forward: ['entryId' => $entryId, 'address' => $address, 'reason' => $reason]);
	}//end bounce()

	/**
	 * File a message in another folder of the same account.
	 *
	 * @param string $entryId The entry.
	 * @param string $target  The folder it goes to.
	 * @param string $note    Why.
	 *
	 * @return JSONResponse Whether the mail server confirmed it.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[NoAdminRequired]
	public function move(string $entryId, string $target = '', string $note = ''): JSONResponse {
		$entry = $this->entries->requireWorkable(entryId: $entryId);
		if ($entry instanceof JSONResponse) {
			return $entry;
		}

		return $this->forward->moveEntry(entry: $entry, filing: ['entryId' => $entryId, 'target' => $target, 'note' => $note]);
	}//end move()

	/**
	 * File a logged message on a case a handler picked.
	 *
	 * THE AUTOMATIC MATCH KEEPS DECIDING FIRST. This is not a second matcher
	 * and it changes no rule: it records that ONE person overrode the match on
	 * ONE message, which is a log line rather than a new rule, so the
	 * matcher's behaviour does not drift silently per message.
	 *
	 * Offered on an entry that became NO case and on one that became the WRONG
	 * case, because a wrong match is the common reason somebody reaches for
	 * this. `MailIntakeController::release()` files a message on
	 * `$entry['case']`, the case the matcher already chose, so a handler who
	 * knew the message belonged on 2026-114 could do nothing with that
	 * knowledge before this act existed.
	 *
	 * TWO GUARDS, not one. The intake role says who may work the log at all;
	 * `CaseAccessQuestion` says whether THIS caller may see THIS case. Without
	 * the second, anyone with the intake role could file a message onto any
	 * case id they cared to guess, and the case would then show a message from
	 * a citizen to a handler who may not read it.
	 *
	 * The two choices of the Link to case dialog (DqLinkToCase) run after
	 * the filing and never undo it: the sender put on the case as a party,
	 * and the case's handler told.
	 *
	 * @param string $entryId       The log entry.
	 * @param string $caseId        The case the handler picked.
	 * @param string $reason        Why they overrode the match.
	 * @param bool   $addSender     Put the sender on the case as a party.
	 * @param bool   $notifyHandler Tell the case's handler.
	 *
	 * @return JSONResponse What happened.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[NoAdminRequired]
	public function fileOnCase(
		string $entryId,
		string $caseId = '',
		string $reason = '',
		bool $addSender = false,
		bool $notifyHandler = false,
	): JSONResponse {
		$refusal = $this->filing->requireFiling(caseId: $caseId, reason: $reason);
		if ($refusal !== null) {
			return $refusal;
		}

		$entry = $this->entries->entryOrNull(entryId: $entryId);
		if ($entry === null) {
			return new JSONResponse(['message' => 'not_found'], Http::STATUS_NOT_FOUND);
		}

		$filing = new ManualFiling();
		$filing->entryId = $entryId;
		$filing->entry = $entry;
		$filing->caseId = trim($caseId);
		$filing->reason = $reason;

		return $this->fileWithChoices(filing: $filing, choices: ['addSender' => $addSender, 'notifyHandler' => $notifyHandler]);
	}//end fileOnCase()

	/**
	 * File the message by hand, then run the dialog's choices and add what they did to the answer.
	 *
	 * @param ManualFiling        $filing  The filing.
	 * @param array<string, bool> $choices addSender and notifyHandler.
	 *
	 * @return JSONResponse The filing's answer with the choices' outcome merged in.
	 */
	private function fileWithChoices(ManualFiling $filing, array $choices): JSONResponse {
		$response = $this->filing->fileByHand(filing: $filing);
		$response->setData(
			array_merge(
				(array)$response->getData(),
				$this->choices->run(filing: $filing, choices: $choices, callerId: $this->callerId())
			)
		);

		return $response;
	}//end fileWithChoices()

	/**
	 * Refuse a caller who is not the intake role.
	 *
	 * @return JSONResponse|null A refusal, or null when the caller may proceed.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function requireIntakeRole(): ?JSONResponse {
		return $this->entries->refusal();
	}//end requireIntakeRole()

	/**
	 * The caller's user id.
	 *
	 * Always the uid, never the display name: a display name is mutable and
	 * spoofable, and this string goes into an audit record.
	 *
	 * @return string The uid, or '' when there is no session.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function callerId(): string {
		return $this->entries->callerId();
	}//end callerId()
}//end class
