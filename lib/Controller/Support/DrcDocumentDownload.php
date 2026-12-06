<?php

/**
 * A document's stored file, answered as a download
 *
 * Reads the document through its mapping, answers its stored file with the
 * document's format, and answers 404 when the mapping, the document or the file
 * is missing. Moved unchanged out of DrcController, which keeps the route and
 * the token check.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\ZgwDocumentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCA\Dossiq\Support\NormalisesObjectRows;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * Answers a document's stored file.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class DrcDocumentDownload {
	use MapsAndStoresDocumentContent;
	use NormalisesObjectRows;

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgwService The shared ZGW service.
	 * @param ZgwDocumentServiceInterface $documents  Stores and reads the document files.
	 * @param IL10N               $l10n       The localization service.
	 * @param MappedObjectCalls   $objects    The calls on the object service for an object of a mapped schema.
	 * @param ZgwMappingServiceInterface $mappings The ZGW mapping configurations, by resource key.
	 * @param LoggerInterface $logger Where a failure is written.
	 * @param OpenRegisterBridge $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgwService,
		private readonly ZgwDocumentServiceInterface $documents,
		private readonly IL10N $l10n,
		private readonly MappedObjectCalls $objects,
		private readonly ZgwMappingServiceInterface $mappings,
		private readonly LoggerInterface $logger,
		private readonly OpenRegisterBridge $openRegister,
	) {
	}//end __construct()

	/**
	 * The document's stored file, or the 404 that says what is missing.
	 *
	 * @param string $uuid The document UUID.
	 *
	 * @return DataDownloadResponse|JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function download(string $uuid): DataDownloadResponse|JSONResponse {
		$mappingConfig = $this->mappings->getMapping('enkelvoudiginformatieobject');
		if ($mappingConfig === null) {
			return new JSONResponse(data: ['detail' => 'Document mapping not configured'], statusCode: Http::STATUS_NOT_FOUND);
		}

		try {
			return $this->downloadStoredFile(uuid: $uuid, mappingConfig: $mappingConfig);
		} catch (\Throwable $e) {
			return $this->downloadFailure(e: $e);
		}//end try
	}//end download()

	/**
	 * Log a failed download and answer it as not found.
	 *
	 * @param \Throwable $e The failure.
	 *
	 * @return JSONResponse
	 */
	private function downloadFailure(\Throwable $e): JSONResponse {
		$this->logger->error(
			'DRC download error: ' . $e->getMessage(),
			['exception' => $e]
		);

		return new JSONResponse(
			data: ['detail' => 'Not found'],
			statusCode: Http::STATUS_NOT_FOUND
		);
	}//end downloadFailure()

	/**
	 * Answer a document's stored file, or 404 when it has none.
	 *
	 * @param string $uuid The document UUID.
	 * @param array $mappingConfig The EIO mapping.
	 *
	 * @return DataDownloadResponse|JSONResponse
	 *
	 * @throws \Throwable When the document or its file cannot be read.
	 */
	private function downloadStoredFile(string $uuid, array $mappingConfig): DataDownloadResponse|JSONResponse {
		$object = $this->objects->find(objectService: $this->openRegister->objectService(), uuid: $uuid, mapping: $mappingConfig);
		$objectData = $this->objectToArray(row: $object);

		$fileName = $this->documentFileName(objectData: $objectData);

		$format = $objectData['format'] ?? 'application/octet-stream';

		if ($this->documents->fileExists(uuid: $uuid, fileName: $fileName) === false) {
			return new JSONResponse(
				data: ['detail' => $this->l10n->t('File not found.')],
				statusCode: Http::STATUS_NOT_FOUND
			);
		}

		$content = $this->documents->getContent(uuid: $uuid, fileName: $fileName);

		return new DataDownloadResponse(data: $content, filename: $fileName, contentType: $format);
	}//end downloadStoredFile()
}//end class
