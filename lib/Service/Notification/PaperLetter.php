<?php

/**
 * Dossiq PaperLetter.
 *
 * The letter a requester who asked for post receives: the notice rendered as
 * a PDF through Filinq and filed in the case dossier as an outgoing document,
 * so the handler's print-and-post task can name it (PaperPostChannel).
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

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\GeneratedDocumentFilerInterface;
use OCA\Dossiq\Service\CaseDocuments\GeneratedFile;
use OCA\Dossiq\Service\SettingsService;
use OCA\Filinq\Event\DocumentGenerationRequestedEvent;
use OCP\EventDispatcher\IEventDispatcher;
use RuntimeException;

/**
 * Renders a notice as a letter PDF and files it on the case.
 *
 * @spec openspec/changes/archive/2026-11-29-portal-contact-channel-follows-the-resident/specs/portal-contribution/spec.md#requirement-a-notice-to-a-requester-who-asked-for-post-becomes-a-print-and-post-task-req-portal-025
 */
class PaperLetter {

	/**
	 * The Filinq event that renders the letter.
	 */
	public const REQUEST_EVENT = 'OCA\\Filinq\\Event\\DocumentGenerationRequestedEvent';

	/**
	 * The document type the letter is filed under.
	 */
	public const DOCUMENT_TYPE = 'Brief';

	/**
	 * The metadata the letter is rendered and filed with.
	 */
	private const LETTER_METADATA = [
		'informatieobjecttype' => self::DOCUMENT_TYPE,
		'direction' => 'outgoing',
		'addressees' => 'case',
		GeneratedDocumentFilerInterface::FILED_BY_CALLER => true,
	];

	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher                $events   Asks Filinq for the letter.
	 * @param GeneratedDocumentFilerInterface $filer    Files the letter in the case dossier.
	 * @param SettingsService                 $settings The register and the case schema.
	 */
	public function __construct(
		private readonly IEventDispatcher $events,
		private readonly GeneratedDocumentFilerInterface $filer,
		private readonly SettingsService $settings,
	) {
	}//end __construct()

	/**
	 * Render the notice as a letter PDF through Filinq and file it on the case.
	 *
	 * @param array<string, mixed>  $case   The case row; `id` names it.
	 * @param array<string, string> $notice The notice: template, subject, body.
	 * @param string                $title  The letter's title.
	 *
	 * @return array{id: string, fileId: int} The filed letter.
	 *
	 * @throws RuntimeException When Filinq is absent or makes no letter, or the letter cannot be filed.
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-contact-channel-follows-the-resident/specs/portal-contribution/spec.md#requirement-a-notice-to-a-requester-who-asked-for-post-becomes-a-print-and-post-task-req-portal-025
	 */
	public function make(array $case, array $notice, string $title): array {
		if (class_exists(self::REQUEST_EVENT) === false) {
			throw new RuntimeException('Filinq is not installed, so no letter for post can be made.');
		}

		$letter = [
			'caseId' => trim((string)($case['id'] ?? '')),
			'body' => (string)($notice['body'] ?? ''),
			'title' => $title,
		];
		$letter += $this->rendered(event: $this->render(case: $case, letter: $letter));
		$filed = $this->fileLetter(letter: $letter);

		return ['id' => (string)($filed['id'] ?? ''), 'fileId' => $letter['fileId']];
	}//end make()

	/**
	 * Ask Filinq to render the letter as a PDF stored beside the case.
	 *
	 * @param array<string, mixed>  $case   The case row the template reads.
	 * @param array<string, string> $letter The letter: caseId, body, title.
	 *
	 * @return DocumentGenerationRequestedEvent The dispatched request, carrying Filinq's answer.
	 */
	private function render(array $case, array $letter): DocumentGenerationRequestedEvent {
		$event = new DocumentGenerationRequestedEvent(
			request: $this->letterRequest(case: $case, letter: $letter),
			requestingApp: AppIdentity::APP_ID
		);
		$this->events->dispatchTyped($event);

		return $event;
	}//end render()

	/**
	 * The generation request Filinq renders: the notice body as a PDF template over the case.
	 *
	 * @param array<string, mixed>  $case   The case row the template reads.
	 * @param array<string, string> $letter The letter: caseId, body, title.
	 *
	 * @return array<string, mixed> The request.
	 */
	private function letterRequest(array $case, array $letter): array {
		return [
			'template' => $letter['body'],
			'templateName' => $letter['title'],
			'filename' => $letter['title'],
			'format' => 'pdf',
			'storeFile' => true,
			'data' => $case,
			'object' => $this->caseObject(caseId: $letter['caseId']),
			'metadata' => self::LETTER_METADATA,
		];
	}//end letterRequest()

	/**
	 * The OpenRegister object the letter belongs to.
	 *
	 * @param string $caseId The case's id.
	 *
	 * @return array{register: mixed, schema: mixed, id: string} The object reference.
	 */
	private function caseObject(string $caseId): array {
		return [
			'register' => $this->settings->getConfigValue(key: 'register'),
			'schema' => $this->settings->getConfigValue(key: 'case_schema'),
			'id' => $caseId,
		];
	}//end caseObject()

	/**
	 * The file Filinq made, or a refusal when it made none.
	 *
	 * @param DocumentGenerationRequestedEvent $event The dispatched request.
	 *
	 * @return array{fileId: int, mime: string} The rendered file.
	 *
	 * @throws RuntimeException When Filinq did not handle the request or stored no file.
	 */
	private function rendered(DocumentGenerationRequestedEvent $event): array {
		$result = (array)($event->getResult() ?? []);
		$fileId = (int)($result['fileId'] ?? 0);
		if ($event->isHandled() === false || $fileId <= 0) {
			throw new RuntimeException(trim('Filinq made no letter for post. ' . (string)$event->getError()));
		}

		return ['fileId' => $fileId, 'mime' => (string)($result['mime'] ?? 'application/pdf')];
	}//end rendered()

	/**
	 * File the rendered letter in the case dossier as an outgoing document.
	 *
	 * @param array{caseId: string, title: string, fileId: int, mime: string} $letter The rendered letter.
	 *
	 * @return array<string, mixed> The filed document.
	 */
	private function fileLetter(array $letter): array {
		return $this->filer->file(
			caseId: $letter['caseId'],
			generated: new GeneratedFile(
				fileId: $letter['fileId'],
				title: $letter['title'],
				mime: $letter['mime'],
				metadata: self::LETTER_METADATA
			),
		);
	}//end fileLetter()
}//end class
