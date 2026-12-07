<?php

/**
 * Dossiq RoutedFilesFiling.
 *
 * Files the files of a channel message on the case it opened. Integriq hands
 * the attachments and media of a routed message over with the routing event
 * (bytes included); until now the case opened and the files stayed on the
 * integriq message. Each file becomes an incoming document of the case,
 * through the same writer as an upload on the case's Documents tab, typed as
 * an attachment (Bijlage) the way a connected mail's attachments are.
 *
 * A file that cannot be stored is logged and skipped: the case is already
 * open, and losing it over one file would lose the message.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Intake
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
 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/intake-from-a-channel/spec.md#requirement-a-case-can-be-started-from-a-word-or-excel-document-req-crs-25
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Intake;

use OCA\Dossiq\Service\CaseDocuments\DocumentTypeResolver;
use OCA\Dossiq\Service\CaseDocumentsService;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes a routed message's files onto its new case.
 *
 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/intake-from-a-channel/spec.md#requirement-a-case-can-be-started-from-a-word-or-excel-document-req-crs-25
 */
class RoutedFilesFiling {

	/**
	 * The document type a routed file is filed under, as a mail's attachments are.
	 *
	 * @var string
	 */
	public const DOCUMENT_TYPE = 'Bijlage';

	/**
	 * Constructor.
	 *
	 * @param CaseDocumentsService $documents Writes a document onto a case, as an upload does.
	 * @param DocumentTypeResolver $types     The catalogue row of a document type name.
	 * @param LoggerInterface      $logger    Logger.
	 */
	public function __construct(
		private readonly CaseDocumentsService $documents,
		private readonly DocumentTypeResolver $types,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * File every file of the message on the case.
	 *
	 * @param string        $caseId The case the message opened.
	 * @param RoutedMessage $routed The message, its files included.
	 *
	 * @return integer How many files were filed.
	 *
	 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/intake-from-a-channel/spec.md#requirement-a-case-can-be-started-from-a-word-or-excel-document-req-crs-25
	 */
	public function fileOn(string $caseId, RoutedMessage $routed): int {
		$filed = 0;
		foreach ($routed->files as $index => $file) {
			if (is_array($file) === false || (string)($file['content'] ?? '') === '') {
				continue;
			}

			$name = $this->nameOf(file: $file, index: (int)$index);
			try {
				$this->documents->uploadDocument(
					caseId: $caseId,
					fileName: $name,
					content: (string)$file['content'],
					metadata: $this->metadataOf(file: $file, name: $name, routed: $routed)
				);
				$filed++;
			} catch (Throwable $e) {
				$this->logger->warning(
					'Dossiq: a file of a routed channel message could not be filed on its case',
					['case' => $caseId, 'channel' => $routed->channel, 'file' => $name, 'error' => $e->getMessage()]
				);
			}
		}

		return $filed;
	}//end fileOn()

	/**
	 * The file's name without any path, or a numbered one when it has none.
	 *
	 * @param array<string, mixed> $file  The file: name, mime, content.
	 * @param integer              $index Its position.
	 *
	 * @return string The name.
	 */
	private function nameOf(array $file, int $index): string {
		$name = basename(str_replace('\\', '/', trim((string)($file['name'] ?? ''))));
		if ($name === '' || $name === '.' || $name === '..') {
			return 'bijlage-' . ($index + 1);
		}

		return $name;
	}//end nameOf()

	/**
	 * The document metadata for one file: incoming, typed, described by the message.
	 *
	 * @param array<string, mixed> $file   The file: name, mime, content.
	 * @param string               $name   Its name.
	 * @param RoutedMessage        $routed The message.
	 *
	 * @return array<string, mixed> The metadata.
	 */
	private function metadataOf(array $file, string $name, RoutedMessage $routed): array {
		$format = trim((string)($file['mime'] ?? ''));
		if ($format === '') {
			$format = 'application/octet-stream';
		}

		$type = $this->types->resolve(name: self::DOCUMENT_TYPE);
		if ($type === '') {
			$type = self::DOCUMENT_TYPE;
		}

		return [
			'title' => $name,
			'format' => $format,
			'direction' => 'incoming',
			'keywords' => [$routed->channel],
			'description' => trim((string)($routed->message['text'] ?? '')),
			'informatieobjecttype' => $type,
		];
	}//end metadataOf()
}//end class
