<?php

/**
 * The lock a document holds, and the lock check of a document update (drc-009).
 *
 * Split out of {@see \OCA\Dossiq\Controller\DrcController}: the stored
 * lockId is read from OpenRegister's lock system and else from the object
 * (where the fallback lock writes it), and an update of a document that is
 * not locked, or that names no lockId or the wrong one, is refused. Bodies
 * moved unchanged.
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
 * @spec openspec/changes/method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Controller\EioDocument;
use OCA\Dossiq\Controller\EioUpdateRun;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCA\Dossiq\Support\NormalisesObjectRows;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;

/**
 * Reads a document's lock and refuses an update that does not hold it.
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */
final class DrcLockCheck {
	use NormalisesObjectRows;

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgwService The shared ZGW service (the object service).
	 * @param IL10N               $l10n       The localization service.
	 * @param MappedObjectCalls   $objects    The calls on the object service for an object of a mapped schema.
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgwService,
		private readonly IL10N $l10n,
		private readonly MappedObjectCalls $objects,
	) {
	}//end __construct()

	/**
	 * Check document lock state before allowing update.
	 *
	 * Validates DRC business rules:
	 * - drc-009a/b: Document must be locked for updates.
	 * - drc-009d/e: Lock ID must be provided.
	 * - drc-009h/i: Lock ID must match the stored lock.
	 *
	 * @param EioUpdateRun $run The update: the document, its mapping, the body and whether it is partial.
	 *
	 * @return JSONResponse|null Error response if lock check fails, null if OK.
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function updateRefusal(EioUpdateRun $run): ?JSONResponse {
		// Drc-009a/b: Document must be locked to allow updates.
		// Try OpenRegister's LockHandler first, then check the object data
		// blob (used by lockFallback in JWT-only contexts).
		$storedLockId = $this->storedLockId(
			document: new EioDocument(
				objectService: $this->zgwService->getObjectService(),
				mappingConfig: $run->mappingConfig,
				uuid: $run->uuid
			)
		);

		if ($storedLockId === null) {
			return $this->unlockedRefusal();
		}

		return $this->lockIdRefusal(run: $run, storedLockId: $storedLockId);
	}//end updateRefusal()

	/**
	 * Resolve the stored lock ID from either OpenRegister's LockHandler
	 * or the object data blob (fallback lock).
	 *
	 * @param EioDocument $document The document, its object service and its mapping.
	 *
	 * @return string|null The stored lock ID, or null if not locked
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function storedLockId(EioDocument $document): ?string {
		// Try OpenRegister's dedicated lock system first, then the object data blob.
		return $this->lockIdFromLockSystem(objectService: $document->objectService, uuid: $document->uuid)
			?? $this->lockIdFromObject(document: $document);
	}//end storedLockId()

	/**
	 * Refuse an update of a locked document whose lock ID is missing or does not match.
	 *
	 * @param EioUpdateRun $run          The update: the body and whether it is partial.
	 * @param string       $storedLockId The document's lock ID.
	 *
	 * @return JSONResponse|null Error response if the lock ID is missing or wrong, null if it matches.
	 */
	private function lockIdRefusal(EioUpdateRun $run, string $storedLockId): ?JSONResponse {
		$providedLockId = $run->body['lock'] ?? '';

		// Drc-009d/e: Lock ID must be provided.
		if ($providedLockId === '') {
			return $this->missingLockIdRefusal(run: $run);
		}

		// Drc-009h/i: Lock ID must match.
		if ($providedLockId !== $storedLockId) {
			return $this->incorrectLockIdRefusal();
		}

		return null;
	}//end lockIdRefusal()

	/**
	 * Refuse an update of a locked document that names no lock ID.
	 *
	 * PUT (full update): lock is a required field (drc-009d). PATCH (partial):
	 * lock is missing for lock enforcement (drc-009e).
	 *
	 * @param EioUpdateRun $run The update: whether it is partial.
	 *
	 * @return JSONResponse The refusal.
	 */
	private function missingLockIdRefusal(EioUpdateRun $run): JSONResponse {
		$missing = ['name' => 'nonFieldErrors', 'code' => 'missing-lock-id'];
		if ($run->partial === false) {
			$missing = ['name' => 'lock', 'code' => 'required'];
		}

		return $this->lockRefusal(
			detail: $this->l10n->t('Lock ID is required for editing a locked document.'),
			invalidParam: $missing + ['reason' => $this->l10n->t('Lock ID is missing from the request.')]
		);
	}//end missingLockIdRefusal()

	/**
	 * Refuse an update of a document that is not locked (drc-009a/b).
	 *
	 * @return JSONResponse The refusal.
	 */
	private function unlockedRefusal(): JSONResponse {
		return $this->lockRefusal(
			detail: $this->l10n->t('Only locked documents may be edited.'),
			invalidParam: [
				'name' => 'nonFieldErrors',
				'code' => 'unlocked',
				'reason' => $this->l10n->t('The document is not locked. Lock the document first.'),
			]
		);
	}//end unlockedRefusal()

	/**
	 * Refuse an update whose lock ID does not match the stored lock (drc-009h/i).
	 *
	 * @return JSONResponse The refusal.
	 */
	private function incorrectLockIdRefusal(): JSONResponse {
		return $this->lockRefusal(
			detail: $this->l10n->t('Lock ID does not match.'),
			invalidParam: [
				'name' => 'nonFieldErrors',
				'code' => 'incorrect-lock-id',
				'reason' => $this->l10n->t('Lock ID does not match the stored lock.'),
			]
		);
	}//end incorrectLockIdRefusal()

	/**
	 * A 400 refusing an update for its lock, in the ZGW invalidParams envelope.
	 *
	 * @param string                $detail       The detail.
	 * @param array<string, string> $invalidParam The one invalid param: name, code and reason.
	 *
	 * @return JSONResponse The refusal.
	 */
	private function lockRefusal(string $detail, array $invalidParam): JSONResponse {
		return new JSONResponse(
			data: ['detail' => $detail, 'invalidParams' => [$invalidParam]],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end lockRefusal()

	/**
	 * The lock id OpenRegister's lock system holds for the object, if it has that system.
	 *
	 * @param object $objectService The OpenRegister ObjectService.
	 * @param string $uuid The document uuid.
	 *
	 * @return string|null The lock id, or null when there is none or no lock system.
	 */
	private function lockIdFromLockSystem(object $objectService, string $uuid): ?string {
		if (method_exists($objectService, 'getLockInfo') === false) {
			return null;
		}

		try {
			$lockId = $objectService->getLockInfo($uuid)['lock_id'] ?? null;
			if ($lockId !== null && $lockId !== '') {
				return $lockId;
			}
		} catch (\Throwable $e) {
			// GetLockInfo not available — fall through to data blob check.
			return null;
		}

		return null;
	}//end lockIdFromLockSystem()

	/**
	 * The lock id stored on the object by lock/lockFallback, or 'entity-lock' for a locked flag.
	 *
	 * @param EioDocument $document The document, its object service and its mapping.
	 *
	 * @return string|null The lock id, or null when the object is not locked or not found.
	 */
	private function lockIdFromObject(EioDocument $document): ?string {
		try {
			$existingData = $this->objectToArray(
				row: $this->objects->find(objectService: $document->objectService, uuid: $document->uuid, mapping: $document->mappingConfig)
			);
		} catch (\Throwable $e) {
			// Object not found — treat as not locked.
			return null;
		}

		$lockId = $existingData['lockId'] ?? null;
		if ($lockId !== null && $lockId !== '') {
			return (string)$lockId;
		}

		// Fallback: check locked field (boolean or entity lock structure).
		$isLocked = $existingData['locked'] ?? false;
		if (in_array($isLocked, [true, 'true', 1], true) === true || is_array($isLocked) === true) {
			return 'entity-lock';
		}

		return null;
	}//end lockIdFromObject()
}//end class
