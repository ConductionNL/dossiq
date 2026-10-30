<?php

/**
 * Dossiq Advice Service.
 *
 * Workflow service for advice requests (adviesAanvraag). CRUD is delegated
 * to the manifest renderer (OpenRegister); this service owns the domain
 * operations that require server-side side-effects:
 *   - transitionStatus()    — status transitions with notification dispatch
 *   - dispatchReminder()    — manual + automated reminder notifications
 *   - applyWorkflowGuard()  — block downstream steps while advice pending
 *   - getOpenAdvice()       — used by the deadline cron
 *   - expireAdvice()        — set status=verlopen (cron)
 *   - getAdviceForCase()    — used by the guard + case-detail tab
 *
 * @category Service
 * @package  OCA\Dossiq\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * @spec openspec/specs/advice-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\AppInfo\Application;
use OCA\Dossiq\Service\Advice\AdviceAuthorizationGuard;
use OCA\Dossiq\Service\Advice\AdviceNotifier;
use OCA\Dossiq\Service\Advice\AdviceRepository;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use InvalidArgumentException;
use RuntimeException;

/**
 * Service for advice request (adviesAanvraag) workflow.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The thirteenth type is
 * CaseDateNormaliser, and it replaced inline date handling rather than adding a
 * concern: the two calls here are the received moment and the deadline, both of
 * which used to be formatted in this class. Control: phpmd on this file at
 * 8f9dc479^ is clean at twelve, so dropping the dependency is the only way back
 * under the threshold and it puts a second date write path back.
 *
 * @spec openspec/specs/authz-bypass-fixes/spec.md
 */
class AdviceService {

	/**
	 * Valid advice statuses.
	 */
	private const VALID_STATUSES = [
		'requested',
		'received',
		'expired',
	];

	/**
	 * Who gives the advice: a colleague or an outside party.
	 */
	private const ADVICE_TYPES = [
		'intern',
		'extern',
	];

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService The settings service
	 * @param IUserSession $userSession The current user session
	 * @param LoggerInterface $logger The logger
	 * @param AdviceDelegationService $adviceDelegation Advice delegation to decidesk (ADR-019)
	 * @param AdviceRepository $repository OpenRegister access for adviesAanvraag records
	 * @param AdviceAuthorizationGuard $guard Per-object transition IDOR guard (Wilco #6)
	 * @param AdviceNotifier $notifier Advice notification fan-out
	 * @param CaseDateNormaliser $dates The one date write path.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly AdviceDelegationService $adviceDelegation,
		private readonly AdviceRepository $repository,
		private readonly AdviceAuthorizationGuard $guard,
		private readonly AdviceNotifier $notifier,
		private readonly CaseDateNormaliser $dates,
	) {
	}//end __construct()

	/**
	 * Transition an advice request to a new status and fire notifications.
	 *
	 * Supported transitions:
	 *   - to=aangevraagd: notify the adviseur (used right after manifest create).
	 *   - to=ontvangen:   set receivedAt + optional adviesDocument; notify caller.
	 *   - to=verlopen:    mark expired (cron path).
	 *
	 * @param string $adviceId The advice UUID
	 * @param string $to Target status
	 * @param array<string, mixed> $payload Extra fields (adviesDocument, etc.)
	 *
	 * @return array<string, mixed> Updated advice record
	 *
	 * @throws \RuntimeException When OpenRegister unavailable / invalid status
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-case-management/tasks.md
	 */
	public function transitionStatus(string $adviceId, string $to, array $payload = []): array {
		if (in_array($to, self::VALID_STATUSES, true) === false) {
			throw new RuntimeException('Invalid advice status');
		}

		$current = $this->repository->find(adviceId: $adviceId);
		if ($current === null) {
			// Collapse not-found and access-denied into one "not accessible"
			// error so the endpoint cannot be used as an existence oracle for
			// advice UUIDs (same pattern as docudesk#100 / Wilco #6).
			throw new RuntimeException('Advice request not accessible');
		}

		$this->guard->assertTransitionAuthorized(advice: $current, to: $to);

		return $this->applyTransition(adviceId: $adviceId, to: $to, current: $current, payload: $payload);
	}//end transitionStatus()

	/**
	 * Apply an advice status transition WITHOUT an authorization check.
	 *
	 * TRUST BOUNDARY: this is the system/cron seam. It must only ever be called
	 * from `transitionStatus()` (which authorizes first) or from a code-driven
	 * background job with no user session (`expireAdvice()`). Never call it with
	 * user-supplied intent that has not been through
	 * `assertAdviceTransitionAuthorized()`.
	 *
	 * @param string $adviceId The advice UUID.
	 * @param string $to Target status.
	 * @param array<string, mixed> $current The current advice record (pre-update).
	 * @param array<string, mixed> $payload Extra fields (adviesDocument, etc.).
	 *
	 * @return array<string, mixed> Updated advice record.
	 *
	 * @throws \RuntimeException When OpenRegister is unavailable / not configured.
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 */
	private function applyTransition(string $adviceId, string $to, array $current, array $payload = []): array {
		$update = ['status' => $to];

		if ($to === 'received') {
			$update['receivedAt'] = $this->dates->nowAsMoment();
			$fileId = (string)($payload['adviceDocument'] ?? ($payload['fileId'] ?? ''));
			if ($fileId !== '') {
				$update['adviceDocument'] = $fileId;
			}
		}

		$advice = $this->repository->save(update: $update, adviceId: $adviceId);

		$this->notifier->fireTransitionNotification(
			to: $to,
			current: $current,
			adviceId: $adviceId,
			callerId: $this->getUserId(),
		);

		return $advice;
	}//end applyTransition()

	/**
	 * Dispatch a reminder on behalf of the authenticated caller.
	 *
	 * The HTTP seam. `POST /api/advice/{id}/remind` used to call
	 * {@see self::dispatchReminder()} directly, which has no authorization —
	 * so any authenticated user could make any adviseur receive a reminder for
	 * any advice request, and the endpoint doubled as an existence oracle for
	 * advice UUIDs. This mirrors the split that already exists in this class
	 * between `transitionStatus()` (authorizes, then delegates) and
	 * `applyTransition()` (the system/cron seam).
	 *
	 * @param string $adviceId The advice UUID
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the advice is not accessible to the caller.
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 */
	public function dispatchReminderAsUser(string $adviceId): void {
		$advice = $this->repository->find(adviceId: $adviceId);
		if ($advice === null) {
			// Collapsed with denied, as in transitionStatus(): no existence
			// oracle for advice UUIDs.
			throw new RuntimeException('Advice request not accessible');
		}

		$this->guard->assertReminderAuthorized(advice: $advice);

		$this->dispatchReminder(adviceId: $adviceId);
	}//end dispatchReminderAsUser()

	/**
	 * Dispatch a reminder notification to the adviseur WITHOUT an
	 * authorization check.
	 *
	 * TRUST BOUNDARY: this is the system seam (`AdviceTimerFiredListener`, on the engine timer's fire), which
	 * runs with no user session. It must only be called from
	 * {@see self::dispatchReminderAsUser()} (which authorizes first) or from a
	 * code-driven background job. Never call it with user-supplied intent that
	 * has not been through `assertReminderAuthorized()`.
	 *
	 * @param string $adviceId The advice UUID
	 *
	 * @return void
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 */
	public function dispatchReminder(string $adviceId): void {
		$advice = $this->repository->find(adviceId: $adviceId);
		if ($advice === null) {
			return;
		}

		$advisor = (string)($advice['advisor'] ?? '');
		if ($advisor === '') {
			return;
		}

		$this->notifier->sendUserNotification(
			userId: $advisor,
			subject: 'advies_herinnering',
			objectId: $adviceId
		);
	}//end dispatchReminder()

	/**
	 * Workflow guard — return pending advice (status=aangevraagd) for a case.
	 *
	 * Callers (case-status transitions, parafering routes) use this to block
	 * downstream steps while advice is still outstanding.
	 *
	 * @param string $caseId The case UUID
	 *
	 * @return array<int, array<string, mixed>> Pending advice records
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-case-management/tasks.md
	 */
	public function applyWorkflowGuard(string $caseId): array {
		$all = $this->getAdviceForCase(caseId: $caseId);
		$pending = [];

		foreach ($all as $advice) {
			$status = (string)($advice['status'] ?? '');
			if ($status === 'requested') {
				$pending[] = $advice;
			}
		}

		return $pending;
	}//end applyWorkflowGuard()

	/**
	 * Get all advice requests linked to a case.
	 *
	 * Used by the workflow guard and by the case-detail "Adviezen" tab.
	 *
	 * @param string $caseId The case UUID
	 *
	 * @return array<int, array<string, mixed>> Advice records for the case
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-case-management/tasks.md
	 */
	public function getAdviceForCase(string $caseId): array {
		return $this->repository->findForCase(caseId: $caseId);
	}//end getAdviceForCase()

	/**
	 * Load all open advice requests across the system (for the deadline job).
	 *
	 * @return array<int, array<string, mixed>> Open advice records
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-case-management/tasks.md
	 */
	public function getOpenAdvice(): array {
		return $this->repository->findOpen();
	}//end getOpenAdvice()

	/**
	 * Mark an advice request as expired (status -> verlopen).
	 *
	 * SYSTEM PATH — called by AdviceTimerFiredListener and AdviceTimerListener, which may run with NO user
	 * session. It therefore goes straight to applyTransition() and deliberately
	 * bypasses assertAdviceTransitionAuthorized(): that guard requires a session
	 * and would reject the cron with 'Not authenticated', silently breaking
	 * advice expiry. `verlopen` is unreachable over HTTP for the same reason —
	 * the guard denies it for every caller, so expiry stays a system-owned
	 * transition.
	 *
	 * The advice id originates from getOpenAdvice() (code-driven), never from
	 * user-supplied request data.
	 *
	 * @param string $adviceId The advice UUID
	 *
	 * @return array<string, mixed> Updated advice record
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 */
	public function expireAdvice(string $adviceId): array {
		try {
			$current = $this->repository->find(adviceId: $adviceId);
			if ($current === null) {
				throw new RuntimeException('Advice request not accessible');
			}

			return $this->applyTransition(adviceId: $adviceId, to: 'expired', current: $current);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Dossiq: failed to expire advice: ' . $e->getMessage(),
				['app' => Application::APP_ID]
			);
			return [];
		}
	}//end expireAdvice()

	/**
	 * Resolve the current user id from session (never trust client-supplied user).
	 *
	 * @return string The current user UID or empty string
	 */
	private function getUserId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return '';
		}

		return $user->getUID();
	}//end getUserId()

	/**
	 * Create an advice request on a case.
	 *
	 * Stores an `adviesAanvraag`, the schema every reader of advice uses (the
	 * case card, the queue, the timer and the repository), raises its decidesk
	 * Decision and notifies the adviseur.
	 *
	 * @param string $caseId UUID of the case
	 * @param array<string, mixed> $data Advice request data: advisor, type (intern|extern), subject, questions, deadline
	 * @param string $requestedBy User UID of the requester
	 *
	 * @return array<string, mixed> Saved adviesAanvraag object
	 *
	 * @throws RuntimeException If OpenRegister is unavailable or decidesk fails closed
	 * @throws InvalidArgumentException If the deadline or the type is not one this system can read
	 *
	 * @spec openspec/changes/advice-and-consultation-on-the-case/specs/advice-management/spec.md#requirement-a-handler-asks-for-advice-from-the-case-req-adv-case-01
	 * @spec openspec/specs/remaining-decision-delegation/spec.md
	 * @spec openspec/specs/remaining-decision-delegation/spec.md#requirement-req-pdrd-002-delegation-fails-closed-when-decidesk-is-unavailable
	 */
	public function requestAdvice(string $caseId, array $data, string $requestedBy): array {
		// The deadline used to be stored verbatim, so 31-01-2028 became an
		// advice request nobody could act on and nobody was told about. It is
		// parsed here, and an unreadable value refuses the write.
		$deadline = null;
		if (($data['deadline'] ?? null) !== null && $data['deadline'] !== '') {
			$deadline = $this->dates->toCalendarDate($data['deadline'], 'deadline');
		}

		$type = (string)($data['type'] ?? 'intern');
		if (in_array($type, self::ADVICE_TYPES, true) === false) {
			throw new InvalidArgumentException('type must be intern or extern');
		}

		// `question` is what this endpoint accepted before it wrote adviesAanvraag.
		$questions = (string)($data['questions'] ?? ($data['question'] ?? ''));

		$record = [
			'case' => $caseId,
			'advisor' => (string)($data['advisor'] ?? ''),
			'type' => $type,
			'subject' => (string)($data['subject'] ?? ''),
			'questions' => $questions,
			'deadline' => $deadline,
			'status' => 'requested',
			'requestedAt' => $this->dates->nowAsMoment(),
		];

		$saved = $this->repository->create(record: $record);
		$adviceId = (string)($saved['id'] ?? ($saved['uuid'] ?? ''));

		$decisionRef = $this->delegateAdviceDecision(caseId: $caseId, adviceId: $adviceId, record: $record);
		if ($decisionRef !== '' && $adviceId !== '') {
			$saved = $this->repository->save(update: ['decisionRef' => $decisionRef], adviceId: $adviceId);
		}

		$this->notifier->notifyAdviseur(
			caseId: $caseId,
			payload: $record,
			saved: $saved,
		);

		$this->logger->info(
			'Advice request created for case ' . $caseId . ' by ' . $requestedBy,
			['app' => Application::APP_ID]
		);

		return $saved;
	}//end requestAdvice()

	/**
	 * Raise the decidesk `advice` Decision for a new advice request.
	 *
	 * @param string $caseId UUID of the case
	 * @param string $adviceId UUID of the saved adviesAanvraag
	 * @param array<string, mixed> $record The persisted adviesAanvraag fields
	 *
	 * @return string The decidesk decisionRef
	 *
	 * @throws RuntimeException If decidesk fails closed
	 *
	 * @spec openspec/specs/remaining-decision-delegation/spec.md#requirement-req-pdrd-002-delegation-fails-closed-when-decidesk-is-unavailable
	 */
	private function delegateAdviceDecision(string $caseId, string $adviceId, array $record): string {
		// REQ-PDRD-001 / REQ-PDRD-002: the advice is *made* in decidesk. Fail
		// CLOSED: never author an advice outcome locally as a fallback.
		$subjectId = $caseId;
		if ($adviceId !== '') {
			$subjectId = $adviceId;
		}

		$label = (string)$record['subject'];
		if ($label === '') {
			$label = 'Adviesaanvraag';
		}

		try {
			return $this->adviceDelegation->raiseAdviceDecision(
				subjectSchema: 'adviesAanvraag',
				subjectId: $subjectId,
				payload: [
					'subjectRegister' => (string)$this->settingsService->getConfigValue('register'),
					'externalReference' => $caseId,
					'subjectLabel' => $label,
					'question' => (string)$record['questions'],
					'adviceType' => (string)$record['type'],
					'advisor' => (string)$record['advisor'],
				],
			);
		} catch (RuntimeException $e) {
			$this->logger->error(
				'Dossiq: requestAdvice: decidesk advice Decision raise failed, failing closed: ' . $e->getMessage(),
				['app' => Application::APP_ID]
			);
			throw new RuntimeException('Decision service unavailable: ' . $e->getMessage(), 0, $e);
		}
	}//end delegateAdviceDecision()
}//end class
