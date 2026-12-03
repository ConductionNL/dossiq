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

		$caseId = trim((string)($case['id'] ?? ''));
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

		$result = (array)($event->getResult() ?? []);
		$fileId = (int)($result['fileId'] ?? 0);
		if ($event->isHandled() === false || $fileId <= 0) {
			throw new RuntimeException(trim('Filinq made no letter for post. ' . (string)$event->getError()));
		}

		$filed = $this->filer->file(
			caseId: $caseId,
			fileId: $fileId,
			title: $title,
			mime: (string)($result['mime'] ?? 'application/pdf'),
			metadata: $metadata
		);

		return ['id' => (string)($filed['id'] ?? ''), 'fileId' => $fileId];
	}//end make()
}//end class
