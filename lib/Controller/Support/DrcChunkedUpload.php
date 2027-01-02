<?php

/**
 * A document's content received in parts (bestandsdelen)
 *
 * The marker a document carries while its content arrives in parts, the parts
 * a create or a read lists, and the receiving of one part: checked against the
 * pending upload, stored, and merged into the document's file once every part
 * is in. Moved unchanged out of DrcController, which keeps the route.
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
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCA\Dossiq\Support\NormalisesObjectRows;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Receives a document's content in parts and lists the parts it waits for.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class DrcChunkedUpload {
	use MapsAndStoresDocumentContent;
	use NormalisesObjectRows;

	/**
	 * The ZGW API identifier for the Documenten register.
	 *
	 * @var string
	 */
	private const ZGW_API = 'documenten';

	/**
	 * Default chunk size for bestandsdelen (10 MB).
	 *
	 * @var int
	 */
	private const DEFAULT_CHUNK_SIZE = 10485760;

	/**
	 * The EIO resource name.
	 *
	 * @var string
	 */
	private const EIO_RESOURCE = 'enkelvoudiginformatieobjecten';

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgwService The shared ZGW service.
	 * @param ZgwDocumentServiceInterface $documents  Stores and reads the document files.
	 * @param IRequest            $request    The incoming request: its sequence number and its base URL.
	 * @param IL10N               $l10n       The localization service.
	 * @param MappedObjectCalls   $objects    The calls on the object service for an object of a mapped schema.
	 * @param LoggerInterface $logger Where a failure is written.
	 * @param OpenRegisterBridge $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgwService,
		private readonly ZgwDocumentServiceInterface $documents,
		private readonly IRequest $request,
		private readonly IL10N $l10n,
		private readonly MappedObjectCalls $objects,
		private readonly LoggerInterface $logger,
		private readonly OpenRegisterBridge $openRegister,
	) {
	}//end __construct()

	/**
	 * The fileParts marker of a document whose content arrives in chunks.
	 *
	 * @param int $fileSize The declared bestandsomvang.
	 *
	 * @return string The JSON-encoded marker.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function pendingFileParts(int $fileSize): string {
		return (string)json_encode(
			[
				'pending' => true,
				'totalParts' => (int)ceil($fileSize / self::DEFAULT_CHUNK_SIZE),
				'chunkSize' => self::DEFAULT_CHUNK_SIZE,
				'fileSize' => $fileSize,
			]
		);
	}//end pendingFileParts()

	/**
	 * The bestandsdelen of a document with a pending chunked upload, else [].
	 *
	 * @param array $objectData The saved document.
	 * @param string $uuid The document uuid.
	 * @param int $fileSize The declared bestandsomvang, used when the marker has none.
	 *
	 * @return array The bestandsdelen.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function pendingBestandsdelen(array $objectData, string $uuid, int $fileSize): array {
		$chunkInfo = $this->parseFileParts(objectData: $objectData);
		if ($chunkInfo === null || ($chunkInfo['pending'] ?? false) !== true) {
			return [];
		}

		return $this->buildBestandsdelenArray(
			uuid: $uuid,
			fileSize: ($chunkInfo['fileSize'] ?? $fileSize),
			totalParts: ($chunkInfo['totalParts'] ?? 1)
		);
	}//end pendingBestandsdelen()

	/**
	 * Enrich a show response with bestandsdelen if a chunked upload is pending.
	 *
	 * @param JSONResponse $response The show response
	 * @param string $uuid The document UUID
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function enrichWithBestandsdelen(JSONResponse $response, string $uuid): void {
		$mappingConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, self::EIO_RESOURCE);
		if ($mappingConfig === null) {
			return;
		}

		try {
			$objectData = $this->storedEioData(uuid: $uuid, mappingConfig: $mappingConfig);

			$data = $response->getData();
			if (is_array($data) === false) {
				return;
			}

			$data['bestandsdelen'] = $this->shownBestandsdelen(objectData: $objectData, uuid: $uuid);

			$response->setData(data: $data);
		} catch (\Throwable $e) {
			// Silently skip enrichment on errors.
		}//end try
	}//end enrichWithBestandsdelen()

	/**
	 * Read a stored document as an array.
	 *
	 * @param string $uuid The document UUID.
	 * @param array $mappingConfig The EIO mapping.
	 *
	 * @return array The stored document.
	 *
	 * @throws \Throwable When the document cannot be found.
	 */
	private function storedEioData(string $uuid, array $mappingConfig): array {
		$existing = $this->objects->find(objectService: $this->openRegister->objectService(), uuid: $uuid, mapping: $mappingConfig);

		return $this->objectToArray(row: $existing);
	}//end storedEioData()

	/**
	 * The bestandsdelen a shown document lists: its pending chunks, else [].
	 *
	 * @param array $objectData The stored document.
	 * @param string $uuid The document UUID.
	 *
	 * @return array The bestandsdelen.
	 */
	private function shownBestandsdelen(array $objectData, string $uuid): array {
		$chunkInfo = $this->parseFileParts(objectData: $objectData);
		$bestandsdelen = [];
		if ($chunkInfo !== null && ($chunkInfo['pending'] ?? false) === true) {
			$bestandsdelen = $this->buildBestandsdelenArray(
				uuid: $uuid,
				fileSize: (int)($chunkInfo['fileSize'] ?? 0),
				totalParts: (int)($chunkInfo['totalParts'] ?? 1)
			);
		}

		return $bestandsdelen;
	}//end shownBestandsdelen()

	/**
	 * Check a chunk against the document's pending upload, read it from the body and store it.
	 *
	 * @param string $uuid The document UUID.
	 * @param object $objectService The object service.
	 * @param array $mappingConfig The EIO mapping.
	 *
	 * @return JSONResponse
	 *
	 * @throws \Throwable When finding, storing or merging fails.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function receive(string $uuid, object $objectService, array $mappingConfig): JSONResponse {
		// Find the EIO object.
		$existing = $this->objects->find(objectService: $objectService, uuid: $uuid, mapping: $mappingConfig);
		$objectData = $this->objectToArray(row: $existing);

		// Verify this document has a pending chunked upload, and the volgnummer (query
		// parameter or request body) falls inside it.
		$chunkInfo = $this->parseFileParts(objectData: $objectData);
		$totalParts = (int)($chunkInfo['totalParts'] ?? 0);
		$sequenceNumber = (int)($this->request->getParam('sequenceNumber') ?? 0);
		$content = $this->chunkContentOrRefusal(chunkInfo: $chunkInfo, totalParts: $totalParts, sequenceNumber: $sequenceNumber);
		if ($content instanceof JSONResponse) {
			return $content;
		}

		[$chunkSize, $uploadedParts] = $this->storeChunkAndCount(
			chunk: ['uuid' => $uuid, 'sequenceNumber' => $sequenceNumber, 'content' => $content, 'totalParts' => $totalParts]
		);

		return $this->chunkProgress(
			progress: $this->progressAfter(
				objectData: $objectData,
				chunk: [
					'uuid' => $uuid,
					'sequenceNumber' => $sequenceNumber,
					'size' => $chunkSize,
					'uploadedParts' => $uploadedParts,
					'totalParts' => $totalParts,
					'mappingConfig' => $mappingConfig,
				]
			)
		);
	}//end receive()

	/**
	 * The progress a stored chunk answers; when it was the last one, the chunks are merged into the final file first.
	 *
	 * @param array<string, mixed> $objectData The document.
	 * @param array<string, mixed> $chunk      uuid, sequenceNumber, size, uploadedParts, totalParts and mappingConfig.
	 *
	 * @return array<string, mixed> The progress, with bestandsomvang once the upload is complete.
	 */
	private function progressAfter(array $objectData, array $chunk): array {
		$complete = $chunk['uploadedParts'] === $chunk['totalParts'];
		$progress = ['sequenceNumber' => $chunk['sequenceNumber'], 'size' => $chunk['size'], 'uploadComplete' => $complete];
		if ($complete === true) {
			// All chunks present: merge into the final file.
			$progress['bestandsomvang'] = $this->mergeUploadedChunks(objectData: $objectData, chunk: $chunk);
		}

		$progress['uploadedParts'] = $chunk['uploadedParts'];
		$progress['totalParts'] = $chunk['totalParts'];
		return $progress;
	}//end progressAfter()

	/**
	 * Store one chunk, then count how many of the document's chunks are in.
	 *
	 * @param array{uuid: string, sequenceNumber: int, content: string, totalParts: int} $chunk The document UUID, the volgnummer
	 *                                                                                          of the chunk, its raw content and
	 *                                                                                          the number of parts expected.
	 *
	 * @return array{0: int, 1: int} The stored chunk's size and the number of uploaded parts.
	 */
	private function storeChunkAndCount(array $chunk): array {
		// Store the chunk.
		$docService = $this->documents;
		$chunkSize = $docService->storeChunk(
			uuid: $chunk['uuid'],
			sequenceNumber: $chunk['sequenceNumber'],
			content: $chunk['content']
		);

		// Check if all chunks have been uploaded.
		$uploaded = $docService->getUploadedChunks(uuid: $chunk['uuid'], totalParts: $chunk['totalParts']);

		return [$chunkSize, count($uploaded)];
	}//end storeChunkAndCount()

	/**
	 * Refuse a chunk that does not fit the pending upload or arrived without content; otherwise read the content.
	 *
	 * @param array|null $chunkInfo The document's fileParts marker.
	 * @param int $totalParts The number of parts it expects.
	 * @param int $sequenceNumber The volgnummer sent.
	 *
	 * @return string|JSONResponse The raw chunk content, or the refusal.
	 */
	private function chunkContentOrRefusal(?array $chunkInfo, int $totalParts, int $sequenceNumber): string|JSONResponse {
		$refusal = $this->refuseChunk(chunkInfo: $chunkInfo, totalParts: $totalParts, sequenceNumber: $sequenceNumber);
		if ($refusal !== null) {
			return $refusal;
		}

		// Read raw body content.
		$content = file_get_contents('php://input');
		if ($content === false || $content === '') {
			return new JSONResponse(
				data: ['detail' => $this->l10n->t('No file content received.')],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		return $content;
	}//end chunkContentOrRefusal()

	/**
	 * Merge a document's uploaded chunks into its file, and close the chunked upload on the object.
	 *
	 * @param array $objectData The stored document.
	 * @param array{uuid: string, totalParts: int, mappingConfig: array} $chunk The document uuid, the number of
	 *                                                                         chunks and the EIO mapping; other keys are ignored.
	 *
	 * @return int The merged file size.
	 */
	private function mergeUploadedChunks(array $objectData, array $chunk): int {
		$uuid = $chunk['uuid'];
		$fileName = $this->documentFileName(objectData: $objectData);

		$mergedSize = $this->documents->mergeChunks(
			uuid: $uuid,
			fileName: $fileName,
			totalParts: $chunk['totalParts']
		);

		// Update the object: clear chunk metadata, set file size.
		unset(
			$objectData['@self'],
			$objectData['id'],
			$objectData['organisation']
		);
		$objectData['fileParts'] = '';
		$objectData['fileSize'] = $mergedSize;

		// Same stamp as the single-shot path: the merged file is the first moment a chunked
		// upload HAS a node to point at.
		$mergedFileId = $this->resolveStoredFileId(uuid: $uuid, fileName: $fileName);
		if ($mergedFileId > 0) {
			$objectData['fileId'] = $mergedFileId;
		}

		$this->objects->save(objectService: $this->openRegister->objectService(), data: $objectData, mapping: $chunk['mappingConfig'], uuid: $uuid);

		return $mergedSize;
	}//end mergeUploadedChunks()

	/**
	 * Refuse a chunk for a document without a pending upload, with a broken chunk
	 * configuration, or with a volgnummer outside 1..totalParts.
	 *
	 * @param array|null $chunkInfo The document's fileParts marker.
	 * @param int $totalParts The number of parts it expects.
	 * @param int $sequenceNumber The volgnummer sent.
	 *
	 * @return JSONResponse|null The refusal, or null when the chunk may be stored.
	 */
	private function refuseChunk(?array $chunkInfo, int $totalParts, int $sequenceNumber): ?JSONResponse {
		$detail = $this->chunkRefusalDetail(chunkInfo: $chunkInfo, totalParts: $totalParts, sequenceNumber: $sequenceNumber);
		if ($detail === null) {
			return null;
		}

		return new JSONResponse(data: ['detail' => $detail], statusCode: Http::STATUS_BAD_REQUEST);
	}//end refuseChunk()

	/**
	 * Why a chunk is refused, or null when it may be stored.
	 *
	 * @param array|null $chunkInfo The document's fileParts marker.
	 * @param int $totalParts The number of parts it expects.
	 * @param int $sequenceNumber The volgnummer sent.
	 *
	 * @return string|null The refusal's detail, or null.
	 */
	private function chunkRefusalDetail(?array $chunkInfo, int $totalParts, int $sequenceNumber): ?string {
		if ($chunkInfo === null || ($chunkInfo['pending'] ?? false) !== true) {
			return $this->l10n->t('This document has no pending chunked upload.');
		}

		if ($totalParts <= 0) {
			return $this->l10n->t('Invalid chunk configuration.');
		}

		if ($sequenceNumber <= 0 || $sequenceNumber > $totalParts) {
			return $this->l10n->t('Invalid sequence number. Expected 1-%s.', [$totalParts]);
		}

		return null;
	}//end chunkRefusalDetail()

	/**
	 * The answer to a stored chunk: the chunk's facts, then how many parts are in.
	 *
	 * @param array $progress The chunk's sequenceNumber, size, uploadComplete (and bestandsomvang when complete),
	 *                        then the number of parts uploaded so far and the number expected.
	 *
	 * @return JSONResponse
	 */
	private function chunkProgress(array $progress): JSONResponse {
		return new JSONResponse(
			data: $progress,
			statusCode: Http::STATUS_OK
		);
	}//end chunkProgress()

	/**
	 * Parse the fileParts JSON field from an object data array.
	 *
	 * @param array $objectData The object data array
	 *
	 * @return array|null Decoded chunk info, or null if not set
	 */
	private function parseFileParts(array $objectData): ?array {
		$raw = $objectData['fileParts'] ?? '';
		if ($raw === '') {
			return null;
		}

		if (is_string($raw) === true) {
			$decoded = json_decode($raw, true);
			if (is_array($decoded) === true) {
				return $decoded;
			}

			return null;
		}

		if (is_array($raw) === true) {
			return $raw;
		}

		return null;
	}//end parseFileParts()

	/**
	 * Build the bestandsdelen array for a chunked upload response.
	 *
	 * @param string $uuid The document UUID
	 * @param int $fileSize The total file size in bytes
	 * @param int $totalParts The total number of parts
	 *
	 * @return array The bestandsdelen array with volgnummer, omvang, and url
	 */
	private function buildBestandsdelenArray(string $uuid, int $fileSize, int $totalParts): array {
		$baseUrl = $this->zgwService->requestParts()->baseUrl(
			$this->request,
			self::ZGW_API,
			'bestandsdelen'
		);

		$bestandsdelen = [];
		$remaining = $fileSize;

		for ($i = 1; $i <= $totalParts; $i++) {
			$chunkSize = min(self::DEFAULT_CHUNK_SIZE, $remaining);
			$remaining -= $chunkSize;

			$bestandsdelen[] = [
				'url' => $baseUrl . '/' . $uuid . '?volgnummer=' . $i,
				'sequenceNumber' => $i,
				'size' => $chunkSize,
				'lock' => '',
			];
		}

		return $bestandsdelen;
	}//end buildBestandsdelenArray()
}//end class
