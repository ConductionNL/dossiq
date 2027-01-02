<?php

/**
 * Map a document in and out, and store the content it was sent with.
 *
 * Shared by {@see \OCA\Dossiq\Controller\DrcController} (create, chunks,
 * download) and {@see DrcDocumentUpdate}: the inbound and outbound mapping of
 * an enkelvoudiginformatieobject, storing its base64 inhoud as a file, and
 * stamping the stored file's size and id on the object. The using class
 * provides `$zgwService` (ZgwServiceInterface), `$openRegister`
 * (OpenRegisterBridge, the object store) and `$objects`
 * (MappedObjectCalls). Bodies moved unchanged.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

/**
 * Maps a document and stores its content. The host holds the ZGW service as `$zgwService` and the
 * document file store as `$documents`; it reaches the object store through `$openRegister`.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
trait MapsAndStoresDocumentContent {

	/**
	 * Map an EIO body to English field names; content sent as inhoud is stored as a file and
	 * never travels in the object.
	 *
	 * @param array $body The validated body.
	 * @param array $mappingConfig The EIO mapping.
	 *
	 * @return array The mapped object.
	 */
	private function mapEioBody(array $body, array $mappingConfig): array {
		$englishData = $this->zgwService->fieldMapping()->inboundFor(
			body: $body,
			mappingConfig: $mappingConfig
		);

		if (empty($body['inhoud'] ?? null) === false) {
			unset($englishData['content']);
		}

		return $englishData;
	}//end mapEioBody()

	/**
	 * Map a saved document back to its ZGW shape.
	 *
	 * @param array $objectData The saved document.
	 * @param array $mappingConfig The EIO mapping.
	 * @param string $baseUrl The collection URL.
	 *
	 * @return array The ZGW document.
	 */
	private function mapEioOut(array $objectData, array $mappingConfig, string $baseUrl): array {
		return $this->zgwService->fieldMapping()->outboundFor(
			objectData: $objectData,
			mappingConfig: $mappingConfig,
			baseUrl: $baseUrl
		);
	}//end mapEioOut()

	/**
	 * Store a document's base64 inhoud and stamp its size and file id on the object.
	 *
	 * @param array $objectData The saved document.
	 * @param array{objectUuid: string, inhoud: mixed, mappingConfig: array} $content The document uuid, the base64 content and the EIO mapping.
	 *
	 * @return array The document, with fileSize and fileId when they were stamped.
	 */
	private function storeInhoud(array $objectData, array $content): array {
		['objectUuid' => $objectUuid, 'inhoud' => $inhoud, 'mappingConfig' => $mappingConfig] = $content;
		$fileName = $this->documentFileName(objectData: $objectData);

		$fileSize = $this->documents->storeBase64(uuid: $objectUuid, fileName: $fileName, content: $inhoud);

		// The file id, and NOT only the size. Three surfaces resolve a
		// document through `fileId` and each of them fails SILENTLY
		// without one: `openInFiles()` and `VersionHistoryPanel` both
		// return early on a falsy id, and Files comments hang off the
		// same node. Only the upload path stamped it, so a document
		// created over this API rendered an Open in Files action, a
		// Version history action and a comments sidebar that all did
		// nothing and reported nothing.
		//
		// The old guard is why: keyed on `fileSize` alone, a caller
		// that supplied `bestandsomvang` skipped the write entirely
		// and the id never landed at all.
		$fileId = $this->resolveStoredFileId(uuid: $objectUuid, fileName: $fileName);
		$needsSize = (empty($objectData['fileSize']) === true);
		$needsFileId = ($fileId > 0 && (int)($objectData['fileId'] ?? 0) !== $fileId);

		if ($needsSize === true || $needsFileId === true) {
			$objectData = $this->withFileFacts(objectData: $objectData, fileSize: $fileSize, fileId: $fileId);
			$objectData = $this->saveWholeEio(objectData: $objectData, objectUuid: $objectUuid, mappingConfig: $mappingConfig);
		}

		return $objectData;
	}//end storeInhoud()

	/**
	 * The file name a document's content is stored under: its fileName, or 'document'.
	 *
	 * @param array $objectData The stored document.
	 *
	 * @return string The file name.
	 */
	private function documentFileName(array $objectData): string {
		$fileName = $objectData['fileName'] ?? 'document';
		if ($fileName === '') {
			$fileName = 'document';
		}

		return $fileName;
	}//end documentFileName()

	/**
	 * Stamp the stored file's size (when the document has none) and its file id on a document.
	 *
	 * @param array $objectData The saved document.
	 * @param int $fileSize The stored file's size.
	 * @param int $fileId The stored file's id, 0 when unresolved.
	 *
	 * @return array The stamped document.
	 */
	private function withFileFacts(array $objectData, int $fileSize, int $fileId): array {
		if (empty($objectData['fileSize']) === true) {
			$objectData['fileSize'] = $fileSize;
		}

		if ($fileId > 0) {
			$objectData['fileId'] = $fileId;
		}

		return $objectData;
	}//end withFileFacts()

	/**
	 * Save a whole document back under its uuid.
	 *
	 * @param array $objectData The document.
	 * @param string $objectUuid The document uuid.
	 * @param array $mappingConfig The EIO mapping.
	 *
	 * @return array The document, with its uuid set.
	 */
	private function saveWholeEio(array $objectData, string $objectUuid, array $mappingConfig): array {
		// The WHOLE object, never a partial: ObjectService::saveObject
		// REPLACES, and a partial write drops the four properties the
		// informatieobject schema requires (#1960).
		$objectData['uuid'] = $objectUuid;
		$this->objects->save(objectService: $this->openRegister->objectService(), data: $objectData, mapping: $mappingConfig);

		return $objectData;
	}//end saveWholeEio()

	/**
	 * Resolve the Nextcloud file id of a stored document, or 0.
	 *
	 * Never throws. A missing file id costs three delegated surfaces (Open in
	 * Files, version history, the Files comments sidebar); a document that
	 * cannot be stamped is a worse outcome than one that cannot be created, so
	 * a failure here degrades the metadata rather than failing the write the
	 * caller already committed.
	 *
	 * @param string $uuid The informatieobject UUID
	 * @param string $fileName The stored file name
	 *
	 * @return int The Nextcloud file id, or 0 when it cannot be resolved
	 */
	private function resolveStoredFileId(string $uuid, string $fileName): int {
		try {
			return $this->documents->getFileId(
				uuid: $uuid,
				fileName: $fileName
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'DRC could not resolve the file id for ' . $uuid . ': ' . $e->getMessage(),
				['exception' => $e]
			);
			return 0;
		}
	}//end resolveStoredFileId()
}//end trait
