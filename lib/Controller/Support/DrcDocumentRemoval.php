<?php

/**
 * Deleting a document or one of its usage rights (gebruiksrechten)
 *
 * A document is refused while object relations point at it; after a delete its
 * usage rights and its stored files go. A usage right that was the document's
 * last clears the document's indicatieGebruiksrecht. Moved unchanged out of
 * DrcController, which keeps the route and the scope check.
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
use OCA\Dossiq\Service\Zgw\ResourceRoute;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Deletes a document or a usage right and cleans up what it leaves behind.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class DrcDocumentRemoval {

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
	 * Constructor.
	 *
	 * @param ZgwServiceInterface    $zgwService     The shared ZGW service.
	 * @param ZgwDocumentServiceInterface $documents      Stores and reads the document files.
	 * @param IRequest               $request        The incoming request.
	 * @param DocumentReferenceRules $referenceRules Refuses a delete a document's references forbid, and keeps its usage rights in step.
	 * @param MappedObjectCalls      $objects        The calls on the object service for an object of a mapped schema.
	 * @param LoggerInterface $logger Where a failure is written.
	 * @param OpenRegisterBridge $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgwService,
		private readonly ZgwDocumentServiceInterface $documents,
		private readonly IRequest $request,
		private readonly DocumentReferenceRules $referenceRules,
		private readonly MappedObjectCalls $objects,
		private readonly LoggerInterface $logger,
		private readonly OpenRegisterBridge $openRegister,
	) {
	}//end __construct()

	/**
	 * Delete a gebruiksrecht, and clear its document's indicatieGebruiksrecht when it was the last.
	 *
	 * @param string $uuid The gebruiksrecht uuid.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function destroyGebruiksrecht(string $uuid): JSONResponse {
		$grData = $this->referenceRules->documentOf(uuid: $uuid);
		$response = $this->zgwService->resources()->destroy(
			new ResourceRoute(request: $this->request, api: self::ZGW_API, resource: 'gebruiksrechten', uuid: $uuid),
			null,
			null,
			true
		);
		if ($response->getStatus() === Http::STATUS_NO_CONTENT && $grData !== null) {
			$this->referenceRules->clearWhenNoneRemain(eioUuid: $grData['informatieobjectUuid']);
		}

		return $response;
	}//end destroyGebruiksrecht()

	/**
	 * Delete an enkelvoudiginformatieobject.
	 *
	 * Refused while ObjectInformatieObjecten point at it (drc-008a), and refused when that could
	 * not be looked up. After a successful delete its
	 * gebruiksrechten go (drc-008), and its stored files go when the document could be read
	 * before the delete.
	 *
	 * @param string $uuid The document uuid.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function destroyEio(string $uuid): JSONResponse {
		$hasStoredFiles = $this->isReadableEio(uuid: $uuid);

		// Drc-008a (VNG): Block EIO deletion when OIO relations exist.
		$refusal = $this->referenceRules->deleteRefusal(uuid: $uuid);
		if ($refusal !== null) {
			return $refusal;
		}

		$response = $this->destroyEioObject(uuid: $uuid);
		if ($response->getStatus() !== Http::STATUS_NO_CONTENT) {
			return $response;
		}

		$this->cleanUpDeletedEio(uuid: $uuid, hasStoredFiles: $hasStoredFiles);

		return $response;
	}//end destroyEio()

	/**
	 * Delete the enkelvoudiginformatieobject itself through the shared ZGW service.
	 *
	 * @param string $uuid The document uuid.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function destroyEioObject(string $uuid): JSONResponse {
		return $this->zgwService->resources()->destroy(
			new ResourceRoute(request: $this->request, api: self::ZGW_API, resource: self::EIO_RESOURCE, uuid: $uuid),
			null,
			null,
			true
		);
	}//end destroyEioObject()

	/**
	 * Remove what a deleted document leaves behind: its gebruiksrechten and its stored files.
	 *
	 * @param string $uuid The document UUID.
	 * @param bool $hasStoredFiles Whether the document had stored files.
	 *
	 * @return void
	 */
	private function cleanUpDeletedEio(string $uuid, bool $hasStoredFiles): void {
		// Drc-008 (VNG): Cascade delete gebruiksrechten after EIO deletion.
		$this->referenceRules->cascadeDelete(eioUuid: $uuid);

		if ($hasStoredFiles === true) {
			$this->deleteStoredFiles(uuid: $uuid);
		}
	}//end cleanUpDeletedEio()

	/**
	 * Delete a deleted document's stored files, logging a failure instead of raising it.
	 *
	 * @param string $uuid The document UUID.
	 *
	 * @return void
	 */
	private function deleteStoredFiles(string $uuid): void {
		try {
			$this->documents->deleteFiles(uuid: $uuid);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'DRC file cleanup failed: ' . $e->getMessage(),
				['exception' => $e]
			);
		}
	}//end deleteStoredFiles()

	/**
	 * Whether the document can be read, which is what decides whether its files are cleaned up.
	 *
	 * @param string $uuid The document uuid.
	 *
	 * @return bool True when the document was found.
	 */
	private function isReadableEio(string $uuid): bool {
		if ($this->openRegister->objectService() === null) {
			return false;
		}

		$mappingConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, self::EIO_RESOURCE);
		if ($mappingConfig === null) {
			return false;
		}

		try {
			$this->objects->find(objectService: $this->openRegister->objectService(), uuid: $uuid, mapping: $mappingConfig);
			return true;
		} catch (\Throwable $e) {
			return false;
		}
	}//end isReadableEio()
}//end class
