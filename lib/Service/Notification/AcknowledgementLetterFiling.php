<?php

/**
 * Files a sent acknowledgement of receipt on its case, as it went out.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/complaints-are-a-case-type/specs/complaint-management/spec.md#requirement-the-sent-acknowledgement-is-a-document-of-the-case-req-cmp-ct-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Notification;

use OCA\Dossiq\Kernel\Contracts\CaseFileCollectorInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes the rendered acknowledgement as a text document on the case.
 *
 * Plain text, the subject and body the sender rendered, until Filinq renders
 * letters as PDF (Ruben, 3 Dec 2026, option a). Filing never undoes the
 * send: the duty is met by the acknowledgement going out, so a failed write
 * is a warning and an empty id.
 *
 * @spec openspec/changes/complaints-are-a-case-type/specs/complaint-management/spec.md#requirement-the-sent-acknowledgement-is-a-document-of-the-case-req-cmp-ct-12
 */
final class AcknowledgementLetterFiling {

	/**
	 * Constructor.
	 *
	 * @param CaseFileCollectorInterface $collector Writes bytes as a document on a case, with provenance.
	 * @param LoggerInterface            $logger    The logger.
	 */
	public function __construct(
		private readonly CaseFileCollectorInterface $collector,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * File the acknowledgement that went out on the case.
	 *
	 * @param string               $caseId  The case uuid.
	 * @param array<string, mixed> $payload What the sender rendered: `subject` and `body`.
	 * @param array<string, mixed> $met     The met duty: `channel` and `sentAt`.
	 *
	 * @return string The document record uuid, '' when nothing was filed.
	 *
	 * @spec openspec/changes/complaints-are-a-case-type/specs/complaint-management/spec.md#requirement-the-sent-acknowledgement-is-a-document-of-the-case-req-cmp-ct-12
	 */
	public function file(string $caseId, array $payload, array $met): string {
		$subject = trim((string)($payload['subject'] ?? ''));
		$body = trim((string)($payload['body'] ?? ''));
		if ($body === '') {
			return '';
		}

		try {
			return $this->collector->collect(
				caseId: $caseId,
				fileName: $this->fileName(subject: $subject),
				content: $this->content(subject: $subject, body: $body),
				provenance: [
					'kind' => 'sent-notice',
					'template' => (string)($payload['template'] ?? ''),
					'channel' => (string)($met['channel'] ?? ''),
					'at' => (string)($met['sentAt'] ?? ''),
				],
				mimeType: 'text/plain',
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq acknowledgement: case {case} was confirmed, but the letter could not be filed: {reason}',
				['case' => $caseId, 'reason' => $e->getMessage()],
			);

			return '';
		}
	}//end file()

	/**
	 * The file name: the letter's subject, safe for a file system.
	 *
	 * @param string $subject The rendered subject.
	 *
	 * @return string The file name, with `.txt`.
	 */
	private function fileName(string $subject): string {
		$name = trim((string)preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', ' ', $subject));
		if ($name === '') {
			$name = 'Ontvangstbevestiging';
		}

		return $name . '.txt';
	}//end fileName()

	/**
	 * The letter as text: its subject, a blank line and its body.
	 *
	 * @param string $subject The rendered subject.
	 * @param string $body    The rendered body.
	 *
	 * @return string The text.
	 */
	private function content(string $subject, string $body): string {
		if ($subject === '') {
			return $body . "\n";
		}

		return $subject . "\n\n" . $body . "\n";
	}//end content()
}//end class
