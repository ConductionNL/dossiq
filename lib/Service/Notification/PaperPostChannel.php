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
 * @spec openspec/changes/portal-contact-channel-follows-the-resident/specs/portal-contribution/spec.md#requirement-a-notice-to-a-requester-who-asked-for-post-becomes-a-print-and-post-task-req-portal-018
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Notification;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\GeneratedDocumentFilerInterface;
use OCA\Dossiq\Service\AssigneeResolver;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Task\EngineTaskGateway;
use OCA\Filinq\Event\DocumentGenerationRequestedEvent;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IL10N;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Turns a notice into a letter PDF on the case and a print-and-post task for the handler.
 *
 * @spec openspec/changes/portal-contact-channel-follows-the-resident/specs/portal-contribution/spec.md#requirement-a-notice-to-a-requester-who-asked-for-post-becomes-a-print-and-post-task-req-portal-018
 */
class PaperPostChannel {

	/**
	 * The case's communication channel that asks for paper.
	 */
	public const CASE_CHANNEL = 'post';

	/**
	 * The Filinq event that renders the letter.
	 */
	public const REQUEST_EVENT = 'OCA\\Filinq\\Event\\DocumentGenerationRequestedEvent';

	/**
	 * The document type the letter is filed under.
	 */
	public const DOCUMENT_TYPE = 'Brief';

	/**
	 * The prefix of the message id: the task the letter waits in.
	 */
	public const MESSAGE_PREFIX = 'print-task:';

	/**
	 * Constructor.
	 *
	 * @param EngineTaskGateway               $tasks     Writes the print-and-post task.
	 * @param IEventDispatcher                $events    Asks Filinq for the letter.
	 * @param GeneratedDocumentFilerInterface $filer     Files the letter in the case dossier.
	 * @param SettingsService                 $settings  The register and the case schema.
	 * @param AssigneeResolver                $assignees Who on the case gets the task.
	 * @param IL10N                           $l10n      The task's title and description.
	 * @param LoggerInterface                 $logger    Logger.
	 */
	public function __construct(
		private readonly EngineTaskGateway $tasks,
		private readonly IEventDispatcher $events,
		private readonly GeneratedDocumentFilerInterface $filer,
		private readonly SettingsService $settings,
		private readonly AssigneeResolver $assignees,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the requester of this case asked for letters by post.
	 *
	 * @param array<string, mixed> $case The case row.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/portal-contact-channel-follows-the-resident/specs/portal-contribution/spec.md#requirement-a-notice-to-a-requester-who-asked-for-post-becomes-a-print-and-post-task-req-portal-018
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
	 * @spec openspec/changes/portal-contact-channel-follows-the-resident/specs/portal-contribution/spec.md#requirement-a-notice-to-a-requester-who-asked-for-post-becomes-a-print-and-post-task-req-portal-018
	 */
	public function deliver(array $case, array $notice): ?array {
		if ($this->applies(case: $case) === false) {
			return null;
		}

		$caseId = trim((string)$case['id']);
		$key = $this->onceKey(caseId: $caseId, notice: $notice);
		if ($key !== '' && $this->alreadyHanded(key: $key) === true) {
			return ['sent' => true, 'messageId' => $key, 'sentAt' => $this->now(), 'duplicate' => true];
		}

		try {
			$letter = $this->letter(caseId: $caseId, case: $case, notice: $notice);
		} catch (Throwable $e) {
			$this->logger->error('Dossiq requester notice: the letter for post could not be made', ['exception' => $e, 'case' => $caseId]);
			return $this->refused(code: 'paper-post-no-letter', reason: 'The letter for post could not be made: ' . $e->getMessage());
		}

		if (isset($letter['sent']) === true) {
			return $letter;
		}

		return $this->handOver(case: $case, notice: $notice, letter: $letter, key: $key);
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
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq requester notice: could not look up the print-and-post task', ['exception' => $e->getMessage(), 'key' => $key]);
			return false;
		}
	}//end alreadyHanded()

	/**
	 * Render the notice as a letter PDF through Filinq and file it on the case.
	 *
	 * @param string                $caseId The case.
	 * @param array<string, mixed>  $case   The case row.
	 * @param array<string, string> $notice The notice.
	 *
	 * @return array{id: string, fileId: int}|array{sent: false, reasonCode: string, reason: string}
	 *         The filed letter, or the refusal.
	 */
	private function letter(string $caseId, array $case, array $notice): array {
		if (class_exists(self::REQUEST_EVENT) === false) {
			return $this->refused(code: 'paper-post-no-letter', reason: 'Filinq is not installed, so no letter for post can be made.');
		}

		$title = $this->title(notice: $notice);
		$metadata = [
			'informatieobjecttype' => self::DOCUMENT_TYPE,
			'direction' => 'outgoing',
			'addressees' => 'case',
			GeneratedDocumentFilerInterface::FILED_BY_CALLER => true,
		];
		$event = new DocumentGenerationRequestedEvent(
			request: [
				'template' => (string)($notice['body'] ?? ''),
				'templateName' => $title,
				'filename' => $title,
				'format' => 'pdf',
				'storeFile' => true,
				'data' => $case,
				'object' => [
					'register' => $this->settings->getConfigValue(key: 'register'),
					'schema' => $this->settings->getConfigValue(key: 'case_schema'),
					'id' => $caseId,
				],
				'metadata' => $metadata,
			],
			requestingApp: AppIdentity::APP_ID
		);
		$this->events->dispatchTyped($event);

		$result = $event->getResult();
		$fileId = (int)(($result ?? [])['fileId'] ?? 0);
		if ($event->isHandled() === false || $fileId <= 0) {
			$error = trim((string)$event->getError());
			return $this->refused(code: 'paper-post-no-letter', reason: 'Filinq made no letter for post' . ($error !== '' ? ': ' . $error : '.'));
		}

		$filed = $this->filer->file(
			caseId: $caseId,
			fileId: $fileId,
			title: $title,
			mime: (string)($result['mime'] ?? 'application/pdf'),
			metadata: $metadata
		);

		return ['id' => (string)($filed['id'] ?? ''), 'fileId' => $fileId];
	}//end letter()

	/**
	 * Write the print-and-post task for the handler.
	 *
	 * @param array<string, mixed>        $case   The case row.
	 * @param array<string, string>       $notice The notice.
	 * @param array{id: string, fileId: int} $letter The filed letter.
	 * @param string                      $key    The task key, or ''.
	 *
	 * @return array<string, mixed> The sent answer, or the refusal.
	 */
	private function handOver(array $case, array $notice, array $letter, string $key): array {
		$caseId = trim((string)$case['id']);
		$task = [
			'title' => $this->l10n->t('Print and post: %s', [$this->title(notice: $notice)]),
			'description' => $this->l10n->t('The applicant asked for letters by post. Print the letter filed on this case and post it, then complete this task.'),
			'status' => 'available',
			'assignee' => $this->assignees->referenceId(value: ($case['assignee'] ?? '')),
			'assigneeGroup' => $this->assignees->resolveTeam(case: $case),
			'metadata' => [
				'dossiq' => [
					'paperPost' => [
						'template' => (string)($notice['template'] ?? ''),
						'moment' => (string)($notice['moment'] ?? ''),
						'letter' => $letter['id'],
						'fileId' => $letter['fileId'],
					],
				],
			],
		];
		if ($key !== '') {
			$task['onceKey'] = $key;
		}

		$taskId = $this->tasks->mirrorImport(task: $task, caseId: $caseId, actor: null);
		if ($taskId === '') {
			return $this->refused(
				code: 'paper-post-no-task',
				reason: 'The letter is on the case, but no print-and-post task could be written: ' . $this->tasks->lastError()
			);
		}

		return ['sent' => true, 'messageId' => self::MESSAGE_PREFIX . $taskId, 'sentAt' => $this->now()];
	}//end handOver()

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
