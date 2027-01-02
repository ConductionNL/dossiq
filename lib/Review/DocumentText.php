<?php

/**
 * Dossiq document text: the text OpenRegister extracted from a document's file.
 *
 * @category Review
 * @package  OCA\Dossiq\Review
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/document-review/spec.md#requirement-rules-mark-documents-without-opening-them-visibly-req-wrt-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Review;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\DocumentTextInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Reads a document's extracted text through OpenRegister's text extraction.
 *
 * Only text OpenRegister already extracted is read; nothing is extracted on
 * demand, so applying the triage rules never opens a file. A document
 * without a file, without extracted text, or on an OpenRegister without the
 * extraction service has no text, and a text condition never matches it.
 *
 * @spec openspec/specs/document-review/spec.md#requirement-rules-mark-documents-without-opening-them-visibly-req-wrt-002
 */
class DocumentText implements DocumentTextInterface {

	/**
	 * OpenRegister's text extraction service.
	 */
	private const EXTRACTION = 'OCA\OpenRegister\Files\Service\TextExtractionService';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves OpenRegister's extraction service by name.
	 * @param LoggerInterface    $logger    The logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The extracted text of the document's file, or null when it has none.
	 *
	 * @param array<string, mixed> $document The document record; its `fileId` names the file.
	 *
	 * @return string|null The text, null when there is no file, no extracted text or no extraction.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-rules-mark-documents-without-opening-them-visibly-req-wrt-002
	 */
	#[Override]
	public function extracted(array $document): ?string {
		$fileId = $document['fileId'] ?? null;
		if (is_numeric($fileId) === false || (int)$fileId <= 0) {
			return null;
		}

		$extraction = $this->extraction();
		if ($extraction === null) {
			return null;
		}

		$text = $this->textOf(extraction: $extraction, fileId: (int)$fileId);
		if (is_string($text) === false || trim($text) === '') {
			return null;
		}

		return $text;
	}//end extracted()

	/**
	 * The text the extraction service holds for a file, or null, logged, when it cannot be read.
	 *
	 * @param object $extraction The extraction service.
	 * @param int    $fileId     The file id.
	 *
	 * @return mixed The text as the service answers it, or null.
	 */
	private function textOf(object $extraction, int $fileId): mixed {
		try {
			return $extraction->getExtractedText($fileId);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: the extracted text of a document could not be read, so no text condition matches it',
				['app' => AppIdentity::APP_ID, 'fileId' => $fileId, 'exception' => $e->getMessage()]
			);
			return null;
		}
	}//end textOf()

	/**
	 * OpenRegister's extraction service when it reads extracted text, else null.
	 *
	 * @return object|null
	 */
	private function extraction(): ?object {
		try {
			if ($this->container->has(self::EXTRACTION) === false) {
				return null;
			}

			$service = $this->container->get(self::EXTRACTION);
		} catch (Throwable $e) {
			$this->logger->info(
				'Dossiq: OpenRegister\'s text extraction is not available, so no text condition matches',
				['app' => AppIdentity::APP_ID, 'exception' => $e->getMessage()]
			);
			return null;
		}

		if (is_object($service) === false || method_exists($service, 'getExtractedText') === false) {
			return null;
		}

		return $service;
	}//end extraction()
}//end class
