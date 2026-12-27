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
use OCA\Dossiq\Portal\PortalTaskSeam;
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
	 * The longest explanation accepted.
	 *
	 * @var integer
	 */
	private const MAX_COMMENT = 4000;

	/**
	 * OpenRegister's portal task seam.
	 *
	 * @var PortalTaskSeam
	 */
	private PortalTaskSeam $seam;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Bridge to OpenRegister.
	 * @param LoggerInterface $logger          Logger.
	 */
	public function __construct(
		SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {
		$this->seam = new PortalTaskSeam(settingsService: $settingsService);
	}//end __construct()

	/**
	 * Complete the subject's own advice task with their conclusion and document.
	 *
	 * Order, fail-closed: the subject from the claims (401), the task id
	 * (400), the answer (422), the seam (503), the task as the seam shows it
	 * to that subject and dossiq's own check that it is an external advice
	 * task stored for this party (404, the same answer as a task that does not
	 * exist), then the completion. Nothing is written before the last step.
	 *
	 * @param array<string, mixed> $claims  The verified assertion claims.
	 * @param array<string, mixed> $request The task id (`taskId`), the conclusion, the explanation and the document (`files`).
	 *
	 * @return array{status: int, body: array<string, mixed>} The HTTP status and body.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-an-advisory-body-with-a-portal-account-answers-through-the-portal-task-req-adv-task-08
	 */
	public function complete(array $claims, array $request): array {
		$call    = $this->call(claims: $claims, request: $request);
		$refusal = self::refusal(call: $call);
		if ($refusal !== null) {
			return $refusal;
		}

		$call['subject'] = $this->seam->subject(ref: (string)$call['ref'], claims: $claims);
		try {
			$call['taskId'] = $this->ownTask(call: $call);
		} catch (RefusedException $e) {
			return ['status' => $e->getStatus(), 'body' => ['error' => 'not_found']];
		}

		return $this->completeOwnTask(call: $call);
	}//end complete()

	/**
	 * What the request asks: the subject reference, the task id, the answer and the seam.
	 *
	 * @param array<string, mixed> $claims  The verified assertion claims.
	 * @param array<string, mixed> $request The request.
	 *
	 * @return array<string, mixed> The call.
	 */
	private function call(array $claims, array $request): array {
		return [
			'ref' => $this->seam->subjectRef(value: (string)($claims['sub'] ?? '')),
			'taskId' => self::taskId(value: $request['taskId'] ?? ''),
			'answer' => self::answer(request: $request),
			'portal' => $this->seam->tasks(),
		];
	}//end call()

	/**
	 * The trimmed task id, or '' when it is not a string.
	 *
	 * @param mixed $value The task id the request carried.
	 *
	 * @return string The task id.
	 */
	private static function taskId(mixed $value): string {
		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end taskId()

	/**
	 * The refusal of a call that cannot go on, or null.
	 *
	 * @param array<string, mixed> $call The call.
	 *
	 * @return array{status: int, body: array<string, mixed>}|null The refusal.
	 */
	private static function refusal(array $call): ?array {
		return match (true) {
			$call['ref'] === null => ['status' => 401, 'body' => ['error' => 'unauthorized']],
			$call['taskId'] === '' => ['status' => 400, 'body' => ['error' => 'invalid', 'message' => 'taskId is required']],
			is_string($call['answer']) => ['status' => 422, 'body' => ['error' => 'invalid', 'message' => $call['answer']]],
			$call['portal'] === null => ['status' => 503, 'body' => ['error' => 'unavailable']],
			default => null,
		};
	}//end refusal()

	/**
	 * The conclusion, explanation and document of an answer, or the sentence that refuses it.
	 *
	 * More than one document, or one over the limit, is refused here too:
	 * portaliq checks both, and this route trusts the assertion, not the
	 * forwarder's checks. Whether it is a PDF is OpenRegister's check, on the
	 * task's `metadata.upload`.
	 *
	 * @param array<string, mixed> $request The request.
	 *
	 * @return array{conclusion: string, comment: string|null, files: list<array<string, mixed>>}|string The answer or the refusal.
	 */
	private static function answer(array $request): array|string {
		$conclusion = $request['conclusion'] ?? null;
		if (is_string($conclusion) === false || in_array($conclusion, self::CONCLUSIONS, true) === false) {
			return 'Choose one of the listed conclusions.';
		}

		$files = self::documents(files: $request['files'] ?? []);
		if ($files === null) {
			return 'Add at most one PDF of up to 10 MB.';
		}

		return ['conclusion' => $conclusion, 'comment' => self::comment(value: $request['comment'] ?? null), 'files' => $files];
	}//end answer()

	/**
	 * The trimmed explanation, at most MAX_COMMENT characters, or null when there is none.
	 *
	 * @param mixed $value The explanation.
	 *
	 * @return string|null The explanation.
	 */
	private static function comment(mixed $value): ?string {
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return mb_substr(trim($value), 0, self::MAX_COMMENT);
	}//end comment()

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
	 * @param array<string, mixed> $call The call, with the subject and the task uuid.
	 *
	 * @return array{status: int, body: array<string, mixed>} The HTTP status and body.
	 */
	private function completeOwnTask(array $call): array {
		try {
			$completion = self::completion(answer: $call['answer']);
			$call['portal']->complete(subject: $call['subject'], uuid: $call['taskId'], completion: $completion, viaApp: 'dossiq');
		} catch (Throwable $e) {
			return $this->refused(taskId: $call['taskId'], exception: $e);
		}

		return ['status' => 200, 'body' => ['task' => $call['taskId'], 'conclusion' => $call['answer']['conclusion']]];
	}//end completeOwnTask()

	/**
	 * OpenRegister's completion for the answer: the conclusion as its outcome, the document as its upload.
	 *
	 * @param array{conclusion: string, comment: string|null, files: list<array<string, mixed>>} $answer The answer.
	 *
	 * @return object The completion.
	 */
	private static function completion(array $answer): object {
		$completionClass = ExternalInspectionRunService::COMPLETION;

		return new $completionClass(
			answers: ['conclusion' => $answer['conclusion']],
			comment: $answer['comment'],
			files: $answer['files'],
			outcome: $answer['conclusion']
		);
	}//end completion()

	/**
	 * The answer to a completion OpenRegister refused.
	 *
	 * @param string    $taskId    The task uuid.
	 * @param Throwable $exception What OpenRegister threw.
	 *
	 * @return array{status: int, body: array<string, mixed>} The HTTP status and body.
	 */
	private function refused(string $taskId, Throwable $exception): array {
		if ($exception instanceof TaskConflictException) {
			return ['status' => 409, 'body' => ['error' => 'conflict', 'message' => 'This advice was already given.']];
		}

		if ($exception instanceof TaskValidationException) {
			return ['status' => 422, 'body' => ['error' => 'invalid', 'message' => $exception->getMessage()]];
		}

		$this->logger->warning('Dossiq: an external advice task could not be completed', ['task' => $taskId, 'error' => $exception->getMessage()]);
		return ['status' => 503, 'body' => ['error' => 'unavailable']];
	}//end refused()

	/**
	 * The task's uuid, when it is an external advice task stored for this party.
	 *
	 * The seam already refuses a task that is not the subject's; the check is
	 * made again on the stored values, because this endpoint is the one that
	 * decides, and a task of another kind is not an advice to give.
	 *
	 * @param array<string, mixed> $call The call, with the subject.
	 *
	 * @return string The task uuid.
	 *
	 * @throws RefusedException A 404 when the task is absent or not the party's to answer.
	 */
	private function ownTask(array $call): string {
		try {
			$task = $call['portal']->show(subject: $call['subject'], uuid: $call['taskId'])->jsonSerialize();
		} catch (Throwable $e) {
			// Absent, not this subject's, or held back: all read as absent.
			throw new RefusedException(rule: 'advice-task-not-found', sentence: self::NOT_FOUND, status: 404, previous: $e);
		}

		if (self::isAdviceTaskOf(task: $task, party: AdvicePortalParty::PARTY_PREFIX . (string)$call['ref']) === false) {
			throw new RefusedException(rule: 'advice-task-not-found', sentence: self::NOT_FOUND, status: 404);
		}

		return (string)($task['uuid'] ?? $call['taskId']);
	}//end ownTask()

	/**
	 * Whether a serialised task is an external advice task assigned to this party.
	 *
	 * @param mixed  $task  The serialised task.
	 * @param string $party The subject's party reference.
	 *
	 * @return boolean True when it is.
	 */
	private static function isAdviceTaskOf(mixed $task, string $party): bool {
		return is_array($task) === true
			&& (string)($task['kind'] ?? '') === AdviceTaskStore::KIND
			&& (string)($task['performerType'] ?? '') === 'external'
			&& hash_equals($party, (string)($task['assignee'] ?? '')) === true;
	}//end isAdviceTaskOf()
}//end class
