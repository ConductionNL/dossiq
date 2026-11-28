<?php

/**
 * Dossiq TermExtensionActs
 *
 * Extends a case's term once and says whether the requester was told.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-5
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\ExtensionNoticeInterface;
use OCA\Dossiq\Kernel\Contracts\WOODeadlineServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The term extension and the notice to the requester.
 *
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-5
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 */
class TermExtensionActs {

	/**
	 * Constructor.
	 *
	 * @param WOODeadlineServiceInterface   $deadlineService Deadline service.
	 * @param ExtensionNoticeInterface|null $extensionNotice Tells the requester about an extension, with the
	 *        reason and the new end. Absent, the answer says the requester was not told.
	 *
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly WOODeadlineServiceInterface $deadlineService,
		private readonly ?ExtensionNoticeInterface $extensionNotice = null,
	) {
	}//end __construct()

	/**
	 * Extend the term; a second extension answers 409 with the rule, a bad reason 400, a failure 500.
	 *
	 * @param string $caseId The case.
	 * @param mixed  $reason The posted reason.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-5
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
	 */
	public function extend(string $caseId, mixed $reason): JSONResponse {
		try {
			$result = $this->deadlineService->extendDeadline(caseId: $caseId, reason: $reason);
			// The extension stands whatever becomes of the notice: the answer and
			// the case say whether the requester was told (REQ-WRN-005).
			return new JSONResponse($result + $this->tellRequester(extended: $result));
		} catch (RefusedException $e) {
			// A second extension answers 409 with the rule, not a 500.
			return new JSONResponse(['error' => $e->getRule(), 'message' => $e->getSentence()], $e->getStatus());
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (\RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end extend()

	/**
	 * Tell the requester about the extension, or say why nobody did.
	 *
	 * @param array<string, mixed> $extended The extension WOODeadlineService answered.
	 *
	 * @return array{noticeStatus: string, noticeChannel: string, noticeReasonCode: string, noticeReason: string}
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-an-extension-reaches-the-requester-with-its-reason-req-wrn-005
	 */
	private function tellRequester(array $extended): array {
		// The term engine already told the requester: every statutory
		// extension does, in DeadlineExtensionService (decision 166). Its
		// answer is passed on, and the requester is not told twice.
		if (isset($extended['noticeStatus']) === true) {
			return [
				'noticeStatus' => (string)$extended['noticeStatus'],
				'noticeChannel' => (string)($extended['noticeChannel'] ?? ''),
				'noticeReasonCode' => (string)($extended['noticeReasonCode'] ?? ''),
				'noticeReason' => (string)($extended['noticeReason'] ?? ''),
			];
		}

		if ($this->extensionNotice === null) {
			return [
				'noticeStatus' => 'not-sent',
				'noticeChannel' => '',
				'noticeReasonCode' => 'notice-not-wired',
				'noticeReason' => 'No sender is wired, so the requester was not told.',
			];
		}

		return $this->extensionNotice->tell(
			caseId: (string)($extended['caseId'] ?? ''),
			instanceId: (string)($extended['termInstanceId'] ?? ''),
			reason: (string)($extended['extensionReason'] ?? ''),
			newEnd: (string)($extended['deadline'] ?? ''),
		);
	}//end tellRequester()
}//end class
