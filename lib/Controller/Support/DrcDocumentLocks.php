<?php

/**
 * Lock and unlock a document (drc-009).
 *
 * Split out of {@see \OCA\Dossiq\Controller\DrcController}: locking through
 * OpenRegister's lock system with a generated ZGW lockId on the object, the
 * fallback that writes the lock into the object when that system refuses (a
 * JWT-only request has no Nextcloud user), and unlocking with the lockId or
 * the geforceerd-bijwerken scope. Reading the stored lock is
 * {@see DrcLockCheck}'s. Bodies moved unchanged.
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

use OCA\Dossiq\Controller\EioDocument;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCA\Dossiq\Support\NormalisesObjectRows;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Locks and unlocks a document.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class DrcDocumentLocks {
	use NormalisesObjectRows;

	/**
	 * The ZGW API identifier for the Documenten register.
	 *
	 * @var string
	 */
	private const ZGW_API = 'documenten';

	/**
	 * The EIO resource name.
	 *
	 * @var string
	 */
	private const EIO_RESOURCE = 'enkelvoudiginformatieobjecten';

	/**
	 * Reads the lock a document holds.
	 *
	 * @var DrcLockCheck
	 */
	private readonly DrcLockCheck $lockCheck;

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgwService The shared ZGW service (mappings, logger, scopes).
	 * @param IRequest            $request    The incoming request: the unlock's body and its consumer.
	 * @param IL10N               $l10n       The localization service.
	 * @param MappedObjectCalls   $objects    The calls on the object service for an object of a mapped schema.
	 * @param LoggerInterface $logger Where a failure is written.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgwService,
		private readonly IRequest $request,
		private readonly IL10N $l10n,
		private readonly MappedObjectCalls $objects,
		private readonly LoggerInterface $logger,
	) {
		$this->lockCheck = new DrcLockCheck(l10n: $l10n, objects: $objects);
	}//end __construct()

	/**
	 * Lock a document: refused when it is already locked, through the object when the lock system refuses.
	 *
	 * @param object $objectService The OpenRegister ObjectService.
	 * @param string $uuid          The document UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function lock(object $objectService, string $uuid): JSONResponse {
		// Check if already locked (entity lock or data blob fallback).
		$mappingConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, self::EIO_RESOURCE);
		if ($this->storedLockIdFor(objectService: $objectService, mappingConfig: $mappingConfig, uuid: $uuid) !== null) {
			return $this->alreadyLockedResponse();
		}

		try {
			return $this->lockWithNewLockId(objectService: $objectService, mappingConfig: $mappingConfig, uuid: $uuid);
		} catch (\Throwable $e) {
			// Fallback: OpenRegister lock may fail without a Nextcloud user
			// session (JWT-only context). Use manual lock via saveObject.
			return $this->lockFallback(objectService: $objectService, uuid: $uuid, original: $e);
		}//end try
	}//end lock()

	/**
	 * Unlock a document: refused when it is not locked, or names the wrong lock without the forcing scope.
	 *
	 * @param object $objectService The OpenRegister ObjectService.
	 * @param string $uuid          The document UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function unlock(object $objectService, string $uuid): JSONResponse {
		$mappingConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, self::EIO_RESOURCE);

		$refusal = $this->unlockRefusal(objectService: $objectService, mappingConfig: $mappingConfig, uuid: $uuid);
		if ($refusal !== null) {
			return $refusal;
		}

		// Try OpenRegister's LockHandler, fall back to clearing data blob.
		try {
			return $this->unlockAndClearLockId(objectService: $objectService, mappingConfig: $mappingConfig, uuid: $uuid);
		} catch (\Throwable $e) {
			// Fallback: unlock via saveObject when LockHandler fails
			// (e.g., no Nextcloud user session in JWT-only context).
			return $this->unlockFallback(objectService: $objectService, uuid: $uuid, original: $e);
		}
	}//end unlock()

	/**
	 * The lockId stored for a document (entity lock or data blob), null when unlocked or unmapped.
	 *
	 * @param object $objectService The object service.
	 * @param array|null $mappingConfig The EIO mapping, null when not configured.
	 * @param string $uuid The document UUID.
	 *
	 * @return string|null The stored lockId.
	 */
	private function storedLockIdFor(object $objectService, ?array $mappingConfig, string $uuid): ?string {
		if ($mappingConfig === null) {
			return null;
		}

		return $this->lockCheck->storedLockId(document: new EioDocument(objectService: $objectService, mappingConfig: $mappingConfig, uuid: $uuid));
	}//end storedLockIdFor()

	/**
	 * The refusal for locking a document that is already locked.
	 *
	 * @return JSONResponse
	 */
	private function alreadyLockedResponse(): JSONResponse {
		return new JSONResponse(
			data: ['detail' => $this->l10n->t('Document is already locked.')],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end alreadyLockedResponse()

	/**
	 * Lock a document through OpenRegister and store a generated ZGW lockId on it.
	 *
	 * @param object $objectService The object service.
	 * @param array|null $mappingConfig The EIO mapping, null when not configured.
	 * @param string $uuid The document UUID.
	 *
	 * @return JSONResponse The new lock.
	 *
	 * @throws \Throwable When OpenRegister refuses or fails the lock.
	 */
	private function lockWithNewLockId(object $objectService, ?array $mappingConfig, string $uuid): JSONResponse {
		if ($this->objects->lock(objectService: $objectService, uuid: $uuid) === false) {
			return $this->alreadyLockedResponse();
		}

		// OpenRegister's lock system doesn't produce a ZGW lockId.
		// Generate one and store it in the data blob for verification.
		$lockId = bin2hex(random_bytes(16));
		if ($mappingConfig !== null) {
			$this->storeLockIdInData(document: new EioDocument(objectService: $objectService, mappingConfig: $mappingConfig, uuid: $uuid), lockId: $lockId);
		}

		return new JSONResponse(
			data: ['lock' => $lockId],
			statusCode: Http::STATUS_OK
		);
	}//end lockWithNewLockId()

	/**
	 * Fallback lock implementation for when OpenRegister's LockHandler
	 * fails due to missing Nextcloud user session (JWT-only context).
	 *
	 * @param object $objectService The OpenRegister ObjectService
	 * @param string $uuid The document UUID
	 * @param \Throwable $original The original exception
	 *
	 * @return JSONResponse
	 */
	private function lockFallback(object $objectService, string $uuid, \Throwable $original): JSONResponse {
		$mappingConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, self::EIO_RESOURCE);
		if ($mappingConfig === null) {
			return $this->fallbackBadRequest(detail: $original->getMessage());
		}

		try {
			return $this->lockViaSave(document: new EioDocument(objectService: $objectService, mappingConfig: $mappingConfig, uuid: $uuid));
		} catch (\Throwable $e) {
			return $this->fallbackFailure(logPrefix: 'DRC lock fallback error: ', e: $e);
		}//end try
	}//end lockFallback()

	/**
	 * Lock a document by writing a fresh lockId into its stored data.
	 *
	 * @param EioDocument $document The document, its object service and its mapping.
	 *
	 * @return JSONResponse
	 *
	 * @throws \Throwable When the object cannot be read or saved.
	 */
	private function lockViaSave(EioDocument $document): JSONResponse {
		$existingData = $this->fallbackObjectData(document: $document);

		$lockId = bin2hex(random_bytes(16));

		unset($existingData['@self'], $existingData['id'], $existingData['organisation']);
		$existingData['locked'] = true;
		$existingData['lockId'] = $lockId;

		$this->saveFallbackObject(document: $document, data: $existingData);

		return new JSONResponse(data: ['lock' => $lockId], statusCode: Http::STATUS_OK);
	}//end lockViaSave()

	/**
	 * Read a document's stored data for the lock fallbacks.
	 *
	 * @param EioDocument $document The document, its object service and its mapping.
	 *
	 * @return array The object data
	 *
	 * @throws \Throwable When the object cannot be found.
	 */
	private function fallbackObjectData(EioDocument $document): array {
		$existing = $this->objects->find(objectService: $document->objectService, uuid: $document->uuid, mapping: $document->mappingConfig);
		return $this->objectToArray(row: $existing);
	}//end fallbackObjectData()

	/**
	 * Save a document's data for the lock fallbacks.
	 *
	 * @param EioDocument $document The document, its object service and its mapping.
	 * @param array       $data     The object data to save
	 *
	 * @return void
	 *
	 * @throws \Throwable When the object cannot be saved.
	 */
	private function saveFallbackObject(EioDocument $document, array $data): void {
		$this->objects->save(objectService: $document->objectService, data: $data, mapping: $document->mappingConfig, uuid: $document->uuid);
	}//end saveFallbackObject()

	/**
	 * Log a lock fallback failure and build the 400 response.
	 *
	 * @param string     $logPrefix The log message prefix
	 * @param \Throwable $e         The caught failure
	 *
	 * @return JSONResponse
	 */
	private function fallbackFailure(string $logPrefix, \Throwable $e): JSONResponse {
		$this->logger->error(
			$logPrefix . $e->getMessage(),
			['exception' => $e]
		);

		return $this->fallbackBadRequest(detail: $e->getMessage());
	}//end fallbackFailure()

	/**
	 * Build a 400 response carrying a detail message.
	 *
	 * @param string $detail The detail message
	 *
	 * @return JSONResponse
	 */
	private function fallbackBadRequest(string $detail): JSONResponse {
		return new JSONResponse(
			data: ['detail' => $detail],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end fallbackBadRequest()

	/**
	 * Refuse unlocking a document that is not locked, or an unforced unlock with the wrong lockId.
	 *
	 * @param object $objectService The object service.
	 * @param array|null $mappingConfig The EIO mapping, null when not configured.
	 * @param string $uuid The document UUID.
	 *
	 * @return JSONResponse|null The refusal, or null when the unlock may go ahead.
	 */
	private function unlockRefusal(object $objectService, ?array $mappingConfig, string $uuid): ?JSONResponse {
		// Check if the document is actually locked (entity or data blob).
		$storedLockId = $this->storedLockIdFor(objectService: $objectService, mappingConfig: $mappingConfig, uuid: $uuid);

		if ($storedLockId === null) {
			return new JSONResponse(
				data: ['detail' => $this->l10n->t('Document is not locked.')],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		$body = $this->zgwService->requestParts()->body($this->request);
		$lockId = $body['lock'] ?? '';

		// Determine if this is a forced unlock (wrong/empty lockId + scope).
		return $this->refuseUnforcedUnlock(lockId: $lockId, storedLockId: $storedLockId);
	}//end unlockRefusal()

	/**
	 * Unlock a document through OpenRegister and clear its stored lockId.
	 *
	 * @param object $objectService The object service.
	 * @param array|null $mappingConfig The EIO mapping, null when not configured.
	 * @param string $uuid The document UUID.
	 *
	 * @return JSONResponse
	 *
	 * @throws \Throwable When OpenRegister fails the unlock.
	 */
	private function unlockAndClearLockId(object $objectService, ?array $mappingConfig, string $uuid): JSONResponse {
		$this->objects->unlock(objectService: $objectService, uuid: $uuid);

		// Clear lockId from the data blob.
		if ($mappingConfig !== null) {
			$this->clearLockIdInData(document: new EioDocument(objectService: $objectService, mappingConfig: $mappingConfig, uuid: $uuid));
		}

		return new JSONResponse(data: [], statusCode: Http::STATUS_NO_CONTENT);
	}//end unlockAndClearLockId()

	/**
	 * Refuse an unlock with a wrong or empty lock id from a consumer without the
	 * geforceerd-bijwerken scope.
	 *
	 * @param mixed $lockId The lock id the caller sent.
	 * @param string $storedLockId The lock id the document holds.
	 *
	 * @return JSONResponse|null The refusal, or null when the unlock may proceed.
	 */
	private function refuseUnforcedUnlock(mixed $lockId, string $storedLockId): ?JSONResponse {
		if ($lockId === $storedLockId
			|| $this->zgwService->callerAuth()->hasScope($this->request, 'documenten', 'geforceerd-bijwerken') === true
		) {
			return null;
		}

		$detail = $this->l10n->t('Lock ID does not match and forced unlocking is not allowed.');
		if ($lockId === '') {
			$detail = $this->l10n->t('Forced unlocking is not allowed without the correct scope.');
		}

		return new JSONResponse(
			data: [
				'detail' => $detail,
				'invalidParams' => [
					[
						'name' => 'nonFieldErrors',
						'code' => 'incorrect-lock-id',
						'reason' => $detail,
					],
				],
			],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end refuseUnforcedUnlock()

	/**
	 * Fallback unlock for when OpenRegister's LockHandler fails (no NC session).
	 *
	 * @param object $objectService The OpenRegister ObjectService
	 * @param string $uuid The document UUID
	 * @param \Throwable $original The original exception
	 *
	 * @return JSONResponse
	 */
	private function unlockFallback(object $objectService, string $uuid, \Throwable $original): JSONResponse {
		$mappingConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, self::EIO_RESOURCE);
		if ($mappingConfig === null) {
			return $this->fallbackBadRequest(detail: $original->getMessage());
		}

		try {
			return $this->unlockViaSave(document: new EioDocument(objectService: $objectService, mappingConfig: $mappingConfig, uuid: $uuid));
		} catch (\Throwable $e) {
			return $this->fallbackFailure(logPrefix: 'DRC unlock fallback error: ', e: $e);
		}//end try
	}//end unlockFallback()

	/**
	 * Unlock a document by clearing the lock fields in its stored data.
	 *
	 * @param EioDocument $document The document, its object service and its mapping.
	 *
	 * @return JSONResponse
	 *
	 * @throws \Throwable When the object cannot be read or saved.
	 */
	private function unlockViaSave(EioDocument $document): JSONResponse {
		$existingData = $this->fallbackObjectData(document: $document);

		unset($existingData['@self'], $existingData['id'], $existingData['organisation']);
		$existingData['locked'] = false;
		$existingData['lockId'] = '';

		foreach ($existingData as $key => $value) {
			if ($value === null) {
				unset($existingData[$key]);
			}
		}

		$this->saveFallbackObject(document: $document, data: $existingData);

		return new JSONResponse(data: [], statusCode: Http::STATUS_NO_CONTENT);
	}//end unlockViaSave()

	/**
	 * Store a ZGW lockId in the object data blob.
	 *
	 * @param EioDocument $document The document, its object service and its mapping.
	 * @param string      $lockId   The lock ID to store
	 *
	 * @return void
	 */
	private function storeLockIdInData(EioDocument $document, string $lockId): void {
		try {
			$existingData = $this->lockDataOf(document: $document);
			$existingData['locked'] = true;
			$existingData['lockId'] = $lockId;

			$this->saveLockData(document: $document, data: $existingData);
		} catch (\Throwable $e) {
			$this->logger->warning('DRC: Failed to store lockId in data blob: ' . $e->getMessage());
		}//end try
	}//end storeLockIdInData()

	/**
	 * Clear the ZGW lockId from the object data blob after unlocking.
	 *
	 * @param EioDocument $document The document, its object service and its mapping.
	 *
	 * @return void
	 */
	private function clearLockIdInData(EioDocument $document): void {
		try {
			$existingData = $this->lockDataOf(document: $document);
			$existingData['locked'] = false;
			$existingData['lockId'] = '';

			$this->saveLockData(document: $document, data: $existingData);
		} catch (\Throwable $e) {
			$this->logger->warning('DRC: Failed to clear lockId in data blob: ' . $e->getMessage());
		}//end try
	}//end clearLockIdInData()

	/**
	 * The document's stored data, without the keys a save must not carry.
	 *
	 * @param EioDocument $document The document, its object service and its mapping.
	 *
	 * @return array<string, mixed> The data to write back.
	 *
	 * @throws \Throwable When the document cannot be found.
	 */
	private function lockDataOf(EioDocument $document): array {
		$existing = $this->objects->find(objectService: $document->objectService, uuid: $document->uuid, mapping: $document->mappingConfig);
		$existingData = $this->objectToArray(row: $existing);

		unset($existingData['@self'], $existingData['id'], $existingData['organisation']);

		return $existingData;
	}//end lockDataOf()

	/**
	 * Write the document's data back.
	 *
	 * @param EioDocument          $document The document, its object service and its mapping.
	 * @param array<string, mixed> $data     The data to write.
	 *
	 * @return void
	 *
	 * @throws \Throwable When the save fails.
	 */
	private function saveLockData(EioDocument $document, array $data): void {
		$this->objects->save(objectService: $document->objectService, data: $data, mapping: $document->mappingConfig, uuid: $document->uuid);
	}//end saveLockData()
}//end class
