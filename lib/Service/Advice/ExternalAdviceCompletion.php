<?php

/**
 * An advisory body answers its advice task through the portal.
 *
 * Change advice-onto-task, task 4.5b (design D7, REQ-ADV-TASK-08). An advice
 * task addressed to an advisory body's portal account names dossiq's portal
 * action in `metadata.completeVia`, so OpenRegister refuses to complete it any
 * other way. That action lands here: the subject comes from the verified
 * assertion only, the task's stored party reference is compared with it
 * before anything is read from the answer, and only then does OpenRegister
 * complete the task with the advisor's conclusion as its outcome. A refused
 * answer writes nothing.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Advice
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
 * @spec openspec/changes/advice-onto-task/design.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Advice;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Inspection\ExternalInspectionRunService;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Exception\TaskConflictException;
use OCA\OpenRegister\Exception\TaskValidationException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Completes an advice task for the portal subject it is addressed to.
 *
 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-an-advisory-body-with-a-portal-account-answers-through-the-portal-task-req-adv-task-08
 */
class ExternalAdviceCompletion {

	/**
	 * The conclusions an advisor can give, as `adviceResponse.advies` knows them.
	 *
	 * @var list<string>
	 */
	public const CONCLUSIONS = ['positive', 'positief_with_terms', 'negative', 'non_from_application'];

	/**
	 * The sentence of a task that is absent or not the subject's to answer.
	 *
	 * @var string
	 */
	private const NOT_FOUND = 'This advice task does not exist.';

	/**
	 * The longest subject reference accepted.
	 *
	 * @var integer
	 */
	private const MAX_REF = 255;

	/**
	 * The longest explanation accepted.
	 *
	 * @var integer
	 */
	private const MAX_COMMENT = 4000;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Bridge to OpenRegister.
	 * @param LoggerInterface $logger          Logger.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Complete the subject's own advice task with their conclusion.
	 *
	 * Order, fail-closed: the subject from the claims (401), the task id
	 * (400), the conclusion (422), the task as the seam shows it to that
	 * subject and dossiq's own check that it is an external advice task stored
	 * for this party (404, the same answer as a task that does not exist),
	 * then the completion. Nothing is written before the last step.
	 *
	 * @param array<string, mixed> $claims  The verified assertion claims.
	 * @param string               $taskId  The task uuid.
	 * @param array<string, mixed> $payload The conclusion and the explanation.
	 *
	 * @return array{status: int, body: array<string, mixed>} The HTTP status and body.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-an-advisory-body-with-a-portal-account-answers-through-the-portal-task-req-adv-task-08
	 */
	public function complete(array $claims, string $taskId, array $payload): array {
		$ref    = self::subjectRef(value: (string)($claims['sub'] ?? ''));
		$taskId = trim($taskId);
		$answer = self::answer(payload: $payload);
		$portal = $this->portalTasks();

		$refusal = match (true) {
			$ref === null => ['status' => 401, 'body' => ['error' => 'unauthorized']],
			$taskId === '' => ['status' => 400, 'body' => ['error' => 'invalid', 'message' => 'taskId is required']],
			$answer === null => ['status' => 422, 'body' => ['error' => 'invalid', 'message' => 'Choose one of the listed conclusions.']],
			$answer['files'] === null => ['status' => 422, 'body' => ['error' => 'invalid', 'message' => 'Add at most one PDF of up to 10 MB.']],
			$portal === null => ['status' => 503, 'body' => ['error' => 'unavailable']],
			default => null,
		};
		if ($refusal !== null) {
			return $refusal;
		}

		$subject = $this->subject(ref: (string)$ref, claims: $claims);
		try {
			$task = $this->ownTask(portal: $portal, subject: $subject, taskId: $taskId, party: AdvicePortalParty::PARTY_PREFIX . $ref);
		} catch (RefusedException $e) {
			return ['status' => $e->getStatus(), 'body' => ['error' => 'not_found']];
		}

		return $this->completeOwnTask(portal: $portal, subject: $subject, taskId: (string)($task['uuid'] ?? $taskId), answer: $answer);
	}//end complete()

	/**
	 * The conclusion, explanation and document of an answer, or null when the conclusion is not one of the listed ones.
	 *
	 * `files` is null when more than one document came, or one over the
	 * limit: portaliq checks both, and they are checked again here because
	 * this route trusts the assertion, not the forwarder's checks. Whether it
	 * is a PDF is OpenRegister's check, on the task's `metadata.upload`.
	 *
	 * @param array<string, mixed> $payload The request body.
	 *
	 * @return array{conclusion: string, comment: string|null, files: list<array<string, mixed>>|null}|null The answer.
	 */
	private static function answer(array $payload): ?array {
		$conclusion = $payload['conclusion'] ?? null;
		if (is_string($conclusion) === false || in_array($conclusion, self::CONCLUSIONS, true) === false) {
			return null;
		}

		$comment = $payload['comment'] ?? null;
		if (is_string($comment) === false || trim($comment) === '') {
			$comment = null;
		}

		if ($comment !== null) {
			$comment = mb_substr(trim($comment), 0, self::MAX_COMMENT);
		}

		return ['conclusion' => $conclusion, 'comment' => $comment, 'files' => self::documents(files: $payload['files'] ?? [])];
	}//end answer()

	/**
	 * The advice document as a list of at most one upload within the limit, or null.
	 *
	 * @param mixed $files The uploads the controller read.
	 *
	 * @return list<array<string, mixed>>|null The uploads.
	 */
	private static function documents(mixed $files): ?array {
		if (is_array($files) === false || count($files) > 1) {
			return null;
		}

		$documents = array_values(array_filter($files, 'is_array'));
		foreach ($documents as $document) {
			if ((int)($document['size'] ?? 0) > AdvicePortalParty::DOCUMENT_MAX_BYTES) {
				return null;
			}
		}

		return $documents;
	}//end documents()

	/**
	 * Complete the task, already proven the subject's, with the answer.
	 *
	 * @param object                                          $portal  OpenRegister's portal task seam.
	 * @param object                                          $subject The portal subject.
	 * @param string                                          $taskId  The task uuid.
	 * @param array{conclusion: string, comment: string|null, files: list<array<string, mixed>>|null} $answer The answer.
	 *
	 * @return array{status: int, body: array<string, mixed>} The HTTP status and body.
	 */
	private function completeOwnTask(object $portal, object $subject, string $taskId, array $answer): array {
		$completionClass = ExternalInspectionRunService::COMPLETION;
		$completion      = new $completionClass(
			answers: ['conclusion' => $answer['conclusion']],
			comment: $answer['comment'],
			files: ($answer['files'] ?? []),
			outcome: $answer['conclusion']
		);

		try {
			$portal->complete(subject: $subject, uuid: $taskId, completion: $completion, viaApp: 'dossiq');
		} catch (Throwable $e) {
			if ($e instanceof TaskConflictException) {
				return ['status' => 409, 'body' => ['error' => 'conflict', 'message' => 'This advice was already given.']];
			}

			if ($e instanceof TaskValidationException) {
				return ['status' => 422, 'body' => ['error' => 'invalid', 'message' => $e->getMessage()]];
			}

			$this->logger->warning('Dossiq: an external advice task could not be completed', ['task' => $taskId, 'error' => $e->getMessage()]);
			return ['status' => 503, 'body' => ['error' => 'unavailable']];
		}

		return ['status' => 200, 'body' => ['task' => $taskId, 'conclusion' => $answer['conclusion']]];
	}//end completeOwnTask()

	/**
	 * The task, when it is an external advice task stored for this party.
	 *
	 * The seam already refuses a task that is not the subject's; the check is
	 * made again on the stored values, because this endpoint is the one that
	 * decides, and a task of another kind is not an advice to give.
	 *
	 * @param object $portal  OpenRegister's portal task seam.
	 * @param object $subject The portal subject.
	 * @param string $taskId  The task uuid.
	 * @param string $party   The subject's party reference.
	 *
	 * @return array<string, mixed> The serialised task.
	 *
	 * @throws RefusedException A 404 when the task is absent or not the party's to answer.
	 */
	private function ownTask(object $portal, object $subject, string $taskId, string $party): array {
		try {
			$task = $portal->show(subject: $subject, uuid: $taskId)->jsonSerialize();
		} catch (Throwable $e) {
			// Absent, not this subject's, or held back: all read as absent.
			throw new RefusedException(rule: 'advice-task-not-found', sentence: self::NOT_FOUND, status: 404, previous: $e);
		}

		if (is_array($task) === false
			|| (string)($task['kind'] ?? '') !== AdviceTaskStore::KIND
			|| (string)($task['performerType'] ?? '') !== 'external'
			|| hash_equals($party, (string)($task['assignee'] ?? '')) === false
		) {
			throw new RefusedException(rule: 'advice-task-not-found', sentence: self::NOT_FOUND, status: 404);
		}

		return $task;
	}//end ownTask()

	/**
	 * OpenRegister's portal task seam, or null when OpenRegister or its portal classes are absent.
	 *
	 * @return object|null The seam.
	 */
	private function portalTasks(): ?object {
		$classes = [ExternalInspectionRunService::SUBJECT, ExternalInspectionRunService::SUBJECT_CLAIMS, ExternalInspectionRunService::COMPLETION];
		foreach ($classes as $class) {
			if (class_exists($class) === false) {
				return null;
			}
		}

		return $this->settingsService->getOpenRegisterClass(class: ExternalInspectionRunService::PORTAL_TASKS);
	}//end portalTasks()

	/**
	 * OpenRegister's portal subject for the verified claims.
	 *
	 * @param string               $ref    The subject reference.
	 * @param array<string, mixed> $claims The verified assertion claims.
	 *
	 * @return object The subject.
	 */
	private function subject(string $ref, array $claims): object {
		$claimsClass  = ExternalInspectionRunService::SUBJECT_CLAIMS;
		$subjectClass = ExternalInspectionRunService::SUBJECT;

		return new $subjectClass(
			subjectRef: $ref,
			claims: new $claimsClass(
				audience: (string)($claims['audience'] ?? ''),
				organisation: (string)($claims['organisation'] ?? ''),
				trust: (string)($claims['trust'] ?? ''),
				jti: (string)($claims['jti'] ?? '')
			)
		);
	}//end subject()

	/**
	 * A usable subject reference, or null: non-empty, no whitespace, not over-long.
	 *
	 * @param string $value The reference.
	 *
	 * @return string|null The trimmed reference.
	 */
	private static function subjectRef(string $value): ?string {
		$ref = trim($value);
		if ($ref === '' || strlen($ref) > self::MAX_REF || preg_match('/\s/', $ref) === 1) {
			return null;
		}

		return $ref;
	}//end subjectRef()
}//end class
