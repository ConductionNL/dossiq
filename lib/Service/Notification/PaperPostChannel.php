<?php

/**
 * Dossiq PaperPostChannel.
 *
 * A requester who asked for letters by post (`case.communicationChannel` is
 * `post`, set from the portal by PortalContactDetailsChangedListener) gets
 * their notice on paper. Dossiq has no paper transport and calls no external
 * system for one (decision 28 Nov 2026, 'By post' contact channel, option a):
 * the notice is rendered as a letter PDF through Filinq, filed in the case
 * dossier, and handed to the handler as a print-and-post task on the case.
 *
 * WHAT "SENT" MEANS HERE. The transport this channel calls is the handler's
 * task list, so the message id it answers with is the task's id, prefixed
 * `print-task:`. Nothing pretends a letter was posted: the record on the case
 * names the `post` channel and the task, and the task stays open until the
 * handler has posted it.
 *
 * A letter that cannot be made, or a task that cannot be written, is a
 * refusal with a reason, so the notice falls through to the next channel and
 * the case records why paper did not take it.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Notification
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
 * @spec openspec/changes/archive/2026-11-29-portal-contact-channel-follows-the-resident/specs/portal-contribution/spec.md#requirement-a-notice-to-a-requester-who-asked-for-post-becomes-a-print-and-post-task-req-portal-025
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Notification;

use DateTimeImmutable;
use OCA\Dossiq\Service\AssigneeResolver;
use OCA\Dossiq\Service\Task\EngineTaskGateway;
use OCP\IL10N;
use Throwable;

/**
 * Turns a notice into a letter PDF on the case and a print-and-post task for the handler.
 *
 * @spec openspec/changes/archive/2026-11-29-portal-contact-channel-follows-the-resident/specs/portal-contribution/spec.md#requirement-a-notice-to-a-requester-who-asked-for-post-becomes-a-print-and-post-task-req-portal-025
 */
class PaperPostChannel {

	/**
	 * The case's communication channel that asks for paper.
	 */
	public const CASE_CHANNEL = 'post';

	/**
	 * The prefix of the message id: the task the letter waits in.
	 */
	public const MESSAGE_PREFIX = 'print-task:';

	/**
	 * Constructor.
	 *
	 * The refusals carry their reason, which the sender records on the case
	 * and logs, so this channel logs nothing of its own.
	 *
	 * @param EngineTaskGateway $tasks     Writes the print-and-post task.
	 * @param PaperLetter       $letters   Makes the letter and files it on the case.
	 * @param AssigneeResolver  $assignees Who on the case gets the task.
	 * @param IL10N             $l10n      The task's title and description.
	 */
	public function __construct(
		private readonly EngineTaskGateway $tasks,
		private readonly PaperLetter $letters,
		private readonly AssigneeResolver $assignees,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Whether the requester of this case asked for letters by post.
	 *
	 * @param array<string, mixed> $case The case row.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-contact-channel-follows-the-resident/specs/portal-contribution/spec.md#requirement-a-notice-to-a-requester-who-asked-for-post-becomes-a-print-and-post-task-req-portal-025
	 */
	public function applies(array $case): bool {
		return ($case['communicationChannel'] ?? '') === self::CASE_CHANNEL
			&& trim((string)($case['id'] ?? '')) !== '';
	}//end applies()

	/**
	 * Put the notice on paper: a letter on the case and a task to print and post it.
	 *
	 * @param array<string, mixed>  $case   The case row.
	 * @param array<string, string> $notice The notice: template, subject, body, moment, dedupeKey.
	 *
	 * @return array<string, mixed>|null Null when the requester did not ask for post;
	 *                                   `{sent: true, messageId, sentAt}` or `{sent: false, reasonCode, reason}`.
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-contact-channel-follows-the-resident/specs/portal-contribution/spec.md#requirement-a-notice-to-a-requester-who-asked-for-post-becomes-a-print-and-post-task-req-portal-025
	 */
	public function deliver(array $case, array $notice): ?array {
		if ($this->applies(case: $case) === false) {
			return null;
		}

		$key = $this->onceKey(caseId: trim((string)$case['id']), notice: $notice);
		if ($key !== '' && $this->alreadyHanded(key: $key) === true) {
			return ['sent' => true, 'messageId' => $key, 'sentAt' => $this->now(), 'duplicate' => true];
		}

		try {
			$letter = $this->letters->make(case: $case, notice: $notice, title: $this->title(notice: $notice));
		} catch (Throwable $e) {
			return $this->refused(code: 'paper-post-no-letter', reason: $e->getMessage());
		}

		return $this->handOver(case: $case, handover: ['notice' => $notice, 'letter' => $letter, 'key' => $key]);
	}//end deliver()

	/**
	 * The task key that makes one notice one task, or '' when the caller gave no dedupe key.
	 *
	 * @param string                $caseId The case.
	 * @param array<string, string> $notice The notice.
	 *
	 * @return string
	 */
	private function onceKey(string $caseId, array $notice): string {
		$dedupe = trim((string)($notice['dedupeKey'] ?? ''));
		if ($dedupe === '') {
			return '';
		}

		return 'dossiq:paper-post:' . $caseId . ':' . $dedupe;
	}//end onceKey()

	/**
	 * Whether this notice already waits in a print-and-post task.
	 *
	 * An engine that cannot say is treated as "not yet": a second task is a
	 * letter printed twice, which the handler sees; no task is a letter never
	 * sent, which nobody sees.
	 *
	 * @param string $key The task key.
	 *
	 * @return bool
	 */
	private function alreadyHanded(string $key): bool {
		try {
			return $this->tasks->keyTaken(key: $key) === true;
		} catch (Throwable) {
			return false;
		}
	}//end alreadyHanded()

	/**
	 * Write the print-and-post task for the handler.
	 *
	 * @param array<string, mixed> $case     The case row.
	 * @param array{notice: array<string, string>, letter: array{id: string, fileId: int}, key: string} $handover The notice, its filed letter and the task key, or ''.
	 *
	 * @return array<string, mixed> The sent answer, or the refusal.
	 */
	private function handOver(array $case, array $handover): array {
		$task = $this->printTask(case: $case, handover: $handover);
		$taskId = $this->tasks->mirrorImport(task: $task, caseId: trim((string)$case['id']), actor: null);
		if ($taskId === '') {
			return $this->refused(
				code: 'paper-post-no-task',
				reason: 'The letter is on the case, but no print-and-post task could be written: ' . $this->tasks->lastError()
			);
		}

		return ['sent' => true, 'messageId' => self::MESSAGE_PREFIX . $taskId, 'sentAt' => $this->now()];
	}//end handOver()

	/**
	 * The print-and-post task: what to print, who gets it, and the once-key.
	 *
	 * @param array<string, mixed> $case     The case row.
	 * @param array{notice: array<string, string>, letter: array{id: string, fileId: int}, key: string} $handover The notice, its filed letter and the task key, or ''.
	 *
	 * @return array<string, mixed> The task.
	 */
	private function printTask(array $case, array $handover): array {
		$task = [
			'title' => $this->l10n->t('Print and post: %s', [$this->title(notice: $handover['notice'])]),
			'description' => $this->taskDescription(),
			'status' => 'available',
			'assignee' => $this->assignees->referenceId(value: ($case['assignee'] ?? '')),
			'assigneeGroup' => $this->assignees->resolveTeam(case: $case),
			'metadata' => ['dossiq' => ['paperPost' => $this->paperPostMetadata(handover: $handover)]],
		];
		if ($handover['key'] !== '') {
			$task['onceKey'] = $handover['key'];
		}

		return $task;
	}//end printTask()

	/**
	 * The task text the handler reads.
	 *
	 * @return string
	 */
	private function taskDescription(): string {
		return $this->l10n->t(
			'The applicant asked for letters by post. Print the letter filed on this case and post it, then complete this task.'
		);
	}//end taskDescription()

	/**
	 * The letter's coordinates the task carries.
	 *
	 * @param array{notice: array<string, string>, letter: array{id: string, fileId: int}, key: string} $handover The notice, its filed letter and the task key.
	 *
	 * @return array<string, mixed>
	 */
	private function paperPostMetadata(array $handover): array {
		return [
			'template' => (string)($handover['notice']['template'] ?? ''),
			'moment' => (string)($handover['notice']['moment'] ?? ''),
			'letter' => $handover['letter']['id'],
			'fileId' => $handover['letter']['fileId'],
		];
	}//end paperPostMetadata()

	/**
	 * The letter's title: the notice's subject, or its template.
	 *
	 * @param array<string, string> $notice The notice.
	 *
	 * @return string
	 */
	private function title(array $notice): string {
		$subject = trim((string)($notice['subject'] ?? ''));
		if ($subject !== '') {
			return $subject;
		}

		return (string)($notice['template'] ?? '');
	}//end title()

	/**
	 * Now, as the record writes it.
	 *
	 * @return string
	 */
	private function now(): string {
		return (new DateTimeImmutable())->format('c');
	}//end now()

	/**
	 * A refusal.
	 *
	 * @param string $code   The reason code.
	 * @param string $reason The sentence.
	 *
	 * @return array{sent: false, reasonCode: string, reason: string}
	 */
	private function refused(string $code, string $reason): array {
		return ['sent' => false, 'reasonCode' => $code, 'reason' => $reason];
	}//end refused()
}//end class
