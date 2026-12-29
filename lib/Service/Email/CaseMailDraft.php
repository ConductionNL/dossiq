<?php

/**
 * Dossiq CaseMailDraft.
 *
 * Hands a draft written from a case to Nextcloud Mail: the rendered subject
 * and body, the case's contact as recipient, and the case documents the
 * handler picked as attachments. The draft lands in the handler's own Mail
 * account, in its Drafts folder; the handler sends it from Mail. dossiq sends
 * nothing (case-email-integration: the leaf is link-only).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Email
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
 * @spec openspec/specs/case-email-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Email;

use OCA\Dossiq\Service\CaseDocuments\DocumentProjectionService;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\IURLGenerator;
use RuntimeException;

/**
 * A case's draft, with its picked documents, into the handler's Mail.
 *
 * @spec openspec/specs/case-email-integration/spec.md
 */
class CaseMailDraft {

	/**
	 * The most documents one draft carries.
	 */
	public const MAX_DOCUMENTS = 20;

	/**
	 * The code of the refusal when Nextcloud Mail cannot take a draft: the endpoint answers it as 404.
	 */
	public const MAIL_UNAVAILABLE = 404;

	/**
	 * Constructor.
	 *
	 * @param MailGatewayInterface      $gateway   Nextcloud Mail.
	 * @param DocumentProjectionService $documents The case's folder of documents.
	 * @param IURLGenerator             $urls      Builds the link to the Drafts folder.
	 */
	public function __construct(
		private readonly MailGatewayInterface $gateway,
		private readonly DocumentProjectionService $documents,
		private readonly IURLGenerator $urls,
	) {
	}//end __construct()

	/**
	 * Put the rendered draft in the handler's Mail and answer where it is.
	 *
	 * A draft with unresolved template fields is not created: the answer
	 * carries the names and no `draftUrl` (a draft MUST NOT hold raw
	 * `{{...}}` tokens). The caller has checked the handler may read the case.
	 *
	 * @param string                    $userId  The handler.
	 * @param array<string, mixed>      $draft   EmailTemplateService::prefillDraft()'s answer.
	 * @param array<int, int|string>    $fileIds The picked documents: file ids in the case's folder.
	 *
	 * @return array<string, mixed> The draft answer, with `draftUrl` and `attachments` (the file names) once created.
	 *
	 * @throws RuntimeException When a document is not the case's, the handler has no Mail account,
	 *                          or Nextcloud Mail cannot take a draft (code MAIL_UNAVAILABLE).
	 *
	* @spec openspec/specs/case-email-integration/spec.md#requirement-a-handler-attaches-case-documents-to-a-mail-from-the-case-req-crs-33
	 */
	public function open(string $userId, array $draft, array $fileIds): array {
		if (empty($draft['unresolved']) === false) {
			return $draft;
		}

		$documents = $this->documentsOf(caseId: (string)$draft['caseId'], fileIds: $fileIds);
		$saved     = $this->gateway->saveDraft(userId: $userId, message: $this->mailMessage(draft: $draft, documents: $documents));
		$this->refuseUnsaved(saved: $saved);

		return $draft + [
			'draftUrl' => $this->draftsUrl(mailboxId: $saved['draftsMailboxId']),
			'draftState' => $saved['state'],
			'attachments' => array_column($documents, 'name'),
		];
	}//end open()

	/**
	 * The mail message the draft becomes: recipient, subject, HTML and plain body, attachments.
	 *
	 * @param array<string, mixed>             $draft     The draft answer.
	 * @param array<int, array<string, mixed>> $documents The case documents to attach.
	 *
	 * @return array<string, mixed> The message for the Mail gateway.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md#requirement-a-handler-attaches-case-documents-to-a-mail-from-the-case-req-crs-33
	 */
	private function mailMessage(array $draft, array $documents): array {
		$body       = (string)($draft['body'] ?? '');
		$to         = trim((string)($draft['to'] ?? ''));
		$recipients = array_values(array_filter([$to], static fn (string $address): bool => $address !== ''));

		return [
			'to' => $recipients,
			'subject' => (string)($draft['subject'] ?? ''),
			'html' => $body,
			'plain' => trim(html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5)),
			'account' => '',
			'attachments' => $documents,
		];
	}//end mailMessage()

	/**
	 * Refuse when Nextcloud Mail held no draft: Mail absent, or the handler has no account.
	 *
	 * @param array<string, mixed> $saved The gateway's answer.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When Mail is unavailable (code MAIL_UNAVAILABLE) or the handler has no Mail account.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md#requirement-a-handler-attaches-case-documents-to-a-mail-from-the-case-req-crs-33
	 */
	private function refuseUnsaved(array $saved): void {
		if ($saved['state'] === MailDraftHandoff::STATE_UNAVAILABLE) {
			throw new RuntimeException(message: 'Nextcloud Mail is not available to hold the draft.', code: self::MAIL_UNAVAILABLE);
		}

		if ($saved['state'] === MailDraftHandoff::STATE_NO_ACCOUNT) {
			throw new RuntimeException('You have no mail account in Nextcloud Mail yet. Add one in Mail, then open the draft again.');
		}
	}//end refuseUnsaved()

	/**
	 * The picked documents, each read from the case's own folder.
	 *
	 * @param string                 $caseId  The case.
	 * @param array<int, int|string> $fileIds The picked file ids.
	 *
	 * @return array<int, array{name: string, mimeType: string, content: string}>
	 *
	 * @throws RuntimeException When an id is not a file of this case, or too many are picked.
	 */
	private function documentsOf(string $caseId, array $fileIds): array {
		$fileIds = array_values(array_unique(array_map('intval', $fileIds)));
		if ($fileIds === []) {
			return [];
		}

		if (count($fileIds) > self::MAX_DOCUMENTS) {
			throw new RuntimeException('A draft carries at most '.self::MAX_DOCUMENTS.' documents.');
		}

		$folder = $this->documents->folderOf(objectId: $caseId);
		if ($folder === null) {
			throw new RuntimeException('The documents of this case cannot be read.');
		}

		return self::documentRows(folder: $folder, fileIds: $fileIds);
	}//end documentsOf()

	/**
	 * The name, mime type and content of each file in the case's folder.
	 *
	 * @param Folder          $folder  The case's folder.
	 * @param array<int, int> $fileIds The file ids, without duplicates.
	 *
	 * @return array<int, array{name: string, mimeType: string, content: string}> The documents.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md#requirement-a-handler-attaches-case-documents-to-a-mail-from-the-case-req-crs-33
	 */
	private static function documentRows(Folder $folder, array $fileIds): array {
		$documents = [];
		foreach ($fileIds as $fileId) {
			$file        = self::fileIn(folder: $folder, fileId: $fileId);
			$documents[] = [
				'name' => $file->getName(),
				'mimeType' => $file->getMimeType(),
				'content' => $file->getContent(),
			];
		}

		return $documents;
	}//end documentRows()

	/**
	 * The file with this id inside the case's folder.
	 *
	 * @param Folder  $folder The case's folder.
	 * @param integer $fileId The file id.
	 *
	 * @return File The file.
	 *
	 * @throws RuntimeException When the folder holds no such file: a document of another case is refused.
	 */
	private static function fileIn(Folder $folder, int $fileId): File {
		$nodes = [];
		if ($fileId > 0) {
			$nodes = $folder->getById($fileId);
		}

		foreach ($nodes as $node) {
			if ($node instanceof File) {
				return $node;
			}
		}

		throw new RuntimeException('Document '.$fileId.' is not a document of this case.');
	}//end fileIn()

	/**
	 * Where the handler finds the draft: the account's Drafts folder in Mail, else Mail itself.
	 *
	 * @param integer|null $mailboxId The Drafts folder.
	 *
	 * @return string The URL.
	 */
	private function draftsUrl(?int $mailboxId): string {
		// Built on Mail's index: its `page#mailbox` route does not generate a
		// `/box/{id}` link on Nextcloud 34 (it answered Mail's index live).
		$mail = rtrim($this->urls->linkToRoute('mail.page.index'), '/');
		if ($mail === '') {
			$mail = $this->urls->linkTo('', 'index.php').'/apps/mail';
		}

		if ($mailboxId === null) {
			return $mail.'/';
		}

		return $mail.'/box/'.$mailboxId;
	}//end draftsUrl()
}//end class
