<?php

/**
 * A zaak's documents mirrored as ObjectInformatieObjecten in the DRC.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\Zgw\ZgwSearchScope;
use OCA\Dossiq\Service\Zgw\ZgwSearchScopes;
use OCA\Dossiq\Support\NormalisesObjectRows;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Keeps the DRC's ObjectInformatieObjecten in step with the zaak's ZaakInformatieObjecten.
 *
 * A new ZaakInformatieObject creates its ObjectInformatieObject (zrc-005a); a
 * deleted one, and every one of a zaak that is deleted, removes it
 * (zrc-005b, zrc-023). Every step is best effort: a failure is logged and the
 * ZRC write it follows stands. The one exception is a zaak delete whose ZIO
 * mapping cannot be searched: that delete is refused (409), since it would
 * leave every OIO of the zaak behind.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZrcDocumentLinkSync {
	use NormalisesObjectRows;

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgwService The shared ZGW service.
	 * @param IRequest            $request    The request, for the zaak URL.
	 * @param IL10N               $l10n       The translations, for the refused zaak delete.
	 * @param ZgwMappingServiceInterface $mappings The ZGW mapping configurations, by resource key.
	 * @param LoggerInterface $logger Where a failure is written.
	 * @param OpenRegisterBridge $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgwService,
		private readonly IRequest $request,
		private readonly IL10N $l10n,
		private readonly ZgwMappingServiceInterface $mappings,
		private readonly LoggerInterface $logger,
		private readonly OpenRegisterBridge $openRegister,
	) {
	}//end __construct()

	/**
	 * Create an ObjectInformatieObject in the DRC when a ZaakInformatieObject is created (zrc-005a).
	 *
	 * @param string $caseUrl The zaak URL
	 * @param string $ioUrl The informatieobject URL
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function syncCreateObjectInformatieObject(string $caseUrl, string $ioUrl): void {
		if ($caseUrl === '' || $ioUrl === '') {
			return;
		}

		try {
			$this->createObjectInformatieObject(caseUrl: $caseUrl, ioUrl: $ioUrl);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'zrc-005a: Failed to create ObjectInformatieObject: ' . $e->getMessage()
			);
		}//end try
	}//end syncCreateObjectInformatieObject()

	/**
	 * Save the ObjectInformatieObject linking a zaak and an informatieobject, when its mapping is configured.
	 *
	 * @param string $caseUrl The zaak URL.
	 * @param string $ioUrl The informatieobject URL.
	 *
	 * @return void
	 *
	 * @throws \Throwable When mapping or saving fails.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function createObjectInformatieObject(string $caseUrl, string $ioUrl): void {
		$oioConfig = $this->mappings->getMapping('objectinformatieobject');
		if ($oioConfig === null) {
			$this->logger->debug(
				'zrc-005a: objectinformatieobject mapping not configured'
			);
			return;
		}

		$englishData = $this->oioEnglishData(oioConfig: $oioConfig, caseUrl: $caseUrl, ioUrl: $ioUrl);

		$this->openRegister->objectService()->saveObject(
			object: $englishData,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(
					register: $oioConfig['sourceRegister'],
					schema: $oioConfig['sourceSchema']
				))
		);

		$this->logger->info(
			'zrc-005a: Created ObjectInformatieObject for zaak/io sync'
		);
	}//end createObjectInformatieObject()

	/**
	 * Map the ObjectInformatieObject of a zaak and an informatieobject to English field names.
	 *
	 * @param array $oioConfig The objectinformatieobject mapping.
	 * @param string $caseUrl The zaak URL.
	 * @param string $ioUrl The informatieobject URL.
	 *
	 * @return array The object to save.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function oioEnglishData(array $oioConfig, string $caseUrl, string $ioUrl): array {
		$oioData = [
			'object' => $caseUrl,
			'objectType' => 'case',
			'informatieobject' => $ioUrl,
		];

		return $this->zgwService->fieldMapping()->inboundFor(
			body: $oioData,
			mappingConfig: $oioConfig
		);
	}//end oioEnglishData()

	/**
	 * Get ZaakInformatieObject data needed for OIO sync before deletion.
	 *
	 * @param string $uuid The ZaakInformatieObject UUID
	 *
	 * @return array|null The zaakUrl and ioUrl, or null if not found
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function getZioDataForOioSync(string $uuid): ?array {
		try {
			return $this->readZioDataForOioSync(uuid: $uuid);
		} catch (\Throwable $e) {
			$this->logger->debug(
				'zrc-005b: Could not get ZIO data for OIO sync: ' . $e->getMessage()
			);
			return null;
		}//end try
	}//end getZioDataForOioSync()

	/**
	 * Read a ZaakInformatieObject and answer the zaak and informatieobject URLs it links.
	 *
	 * @param string $uuid The ZaakInformatieObject UUID.
	 *
	 * @return array|null The zaakUrl and ioUrl, or null if not found.
	 *
	 * @throws \Throwable When the ZaakInformatieObject cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function readZioDataForOioSync(string $uuid): ?array {
		$zioConfig = $this->zgwService->loadMappingConfig('zaken', 'zaakinformatieobjecten');
		if ($zioConfig === null) {
			return null;
		}

		$zioObj = $this->openRegister->objectService()->find(
			$uuid,
			new ObjectFindOptions(register: $zioConfig['sourceRegister'], schema: $zioConfig['sourceSchema'])
		);
		$zioData = $this->objectToArray(row: $zioObj);

		return $this->zioLinkUrls(zioData: $zioData);
	}//end readZioDataForOioSync()

	/**
	 * The zaak and informatieobject URLs a ZaakInformatieObject links, or null when either is missing.
	 *
	 * @param array $zioData The ZaakInformatieObject data.
	 *
	 * @return array|null The zaakUrl and ioUrl.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function zioLinkUrls(array $zioData): ?array {
		// The ZIO stores 'case' as a UUID (format: uuid with $ref) and
		// 'document' as a full URL (format: uri). Build the zaak URL from
		// the case UUID, and use the document URL directly.
		$zaakUuid = $zioData['case'] ?? ($zioData['zaak'] ?? '');
		$ioUrl = $zioData['document'] ?? ($zioData['informatieobject'] ?? '');

		if ($zaakUuid === '' || $ioUrl === '') {
			return null;
		}

		// Build zaak URL from the UUID (case field stores UUID).
		$caseBaseUrl = $this->zgwService->requestParts()->baseUrl($this->request, 'zaken', 'zaken');

		return [
			'zaakUrl' => $caseBaseUrl . '/' . $zaakUuid,
			'ioUrl' => $ioUrl,
		];
	}//end zioLinkUrls()

	/**
	 * Delete the ObjectInformatieObject in DRC when a ZaakInformatieObject is deleted (zrc-005b).
	 *
	 * @param string $caseUrl The zaak URL
	 * @param string $ioUrl The informatieobject URL
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function syncDeleteObjectInformatieObject(string $caseUrl, string $ioUrl): void {
		try {
			$this->deleteObjectInformatieObjects(caseUrl: $caseUrl, ioUrl: $ioUrl);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'zrc-005b: Failed to delete ObjectInformatieObject: ' . $e->getMessage()
			);
		}//end try
	}//end syncDeleteObjectInformatieObject()

	/**
	 * Delete the ObjectInformatieObjecten linking a zaak and an informatieobject, when they can be searched.
	 *
	 * @param string $caseUrl The zaak URL.
	 * @param string $ioUrl The informatieobject URL.
	 *
	 * @return void
	 *
	 * @throws \Throwable When searching or deleting fails.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function deleteObjectInformatieObjects(string $caseUrl, string $ioUrl): void {
		$oioConfig = $this->mappings->getMapping('objectinformatieobject');
		if ($oioConfig === null) {
			return;
		}

		// The OIO schema (documentLink) stores 'object' and 'document' as
		// full URLs (format: uri). Search by the full URL values directly.
		if ($caseUrl === '' || $ioUrl === '') {
			return;
		}

		$oioScope = $this->oioDeleteScope(oioConfig: $oioConfig, ioUrl: $ioUrl);
		if ($oioScope === null) {
			return;
		}

		$this->deleteMatchingOios(oioScope: $oioScope, caseUrl: $caseUrl, ioUrl: $ioUrl);
	}//end deleteObjectInformatieObjects()

	/**
	 * The searchable ObjectInformatieObject scope, or null (logged) when the mapping cannot be searched.
	 *
	 * @param array $oioConfig The objectinformatieobject mapping.
	 * @param string $ioUrl The informatieobject URL.
	 *
	 * @return ZgwSearchScope|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function oioDeleteScope(array $oioConfig, string $ioUrl): ?ZgwSearchScope {
		// An unsearchable scope answers with an empty page and no error
		// ({@see ZgwSearchScope}), which reads as "there is no OIO to
		// delete" and leaves the DRC link behind. Name it instead.
		$oioScope = $this->searchScopeOf(mappingConfig: $oioConfig);
		if ($oioScope === null) {
			$this->logger->error(
				'zrc-005b: objectinformatieobject mapping has no searchable register/schema, '
				. 'so the OIO for ' . $ioUrl . ' is being left behind as an orphan'
			);
			return null;
		}

		return $oioScope;
	}//end oioDeleteScope()

	/**
	 * The searchable scope of a ZGW mapping, or null when it cannot be searched.
	 *
	 * @param array<string, mixed>|null $mappingConfig The stored ZGW mapping, or null.
	 *
	 * @return ZgwSearchScope|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function searchScopeOf(?array $mappingConfig): ?ZgwSearchScope {
		return (new ZgwSearchScopes())->ofMapping(mappingConfig: $mappingConfig);
	}//end searchScopeOf()

	/**
	 * Delete every ObjectInformatieObject that links the zaak and the informatieobject.
	 *
	 * @param ZgwSearchScope $oioScope The ObjectInformatieObject scope.
	 * @param string $caseUrl The zaak URL.
	 * @param string $ioUrl The informatieobject URL.
	 *
	 * @return void
	 *
	 * @throws \Throwable When searching or deleting fails.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function deleteMatchingOios(ZgwSearchScope $oioScope, string $caseUrl, string $ioUrl): void {
		$query = $this->openRegister->objectService()->buildSearchQuery(
			requestParams: ['object' => $caseUrl, 'document' => $ioUrl],
			register: $oioScope->register,
			schema: $oioScope->schema
		);
		$result = $this->openRegister->objectService()->searchObjectsPaginated(query: $query);

		foreach (($result['results'] ?? []) as $oioObj) {
			$oioData = $this->objectToArray(row: $oioObj);

			$oioUuid = $oioData['id'] ?? ($oioData['@self']['id'] ?? '');
			if ($oioUuid !== '') {
				$this->openRegister->objectService()->deleteObject(new ObjectDeletion(uuid: $oioUuid));
				$this->logger->info(
					'zrc-005b: Deleted ObjectInformatieObject ' . $oioUuid
				);
			}
		}
	}//end deleteMatchingOios()

	/**
	 * Delete the OIOs in DRC of a zaak's ZaakInformatieObjecten before the zaak goes (zrc-005b, zrc-023).
	 *
	 * This cross-component side-effect cannot be handled by OpenRegister's
	 * cascade delete. A ZIO mapping that is configured but cannot be searched
	 * refuses the delete instead of leaving the OIOs behind; no ZIO mapping at
	 * all lets the delete go on with nothing to clean up.
	 *
	 * @param string $uuid The zaak UUID
	 *
	 * @return JSONResponse|null The refusal, or null when the delete may go on
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function syncDeleteOiosBeforeCaseDelete(string $uuid): ?JSONResponse {
		$zioConfig = $this->mappings->getMapping('zaakinformatieobject');
		$zioScope = $this->searchScopeOf(mappingConfig: $zioConfig);
		if ($zioConfig !== null && $zioScope === null) {
			return $this->unsearchableZioRefusal(uuid: $uuid);
		}

		if ($zioScope !== null) {
			$this->syncDeleteOiosOfCase(uuid: $uuid, zioScope: $zioScope);
		}

		return null;
	}//end syncDeleteOiosBeforeCaseDelete()

	/**
	 * Refuse the delete when the OIO cascade cannot even look (zrc-023).
	 *
	 * 🔴 DO NOT DESTROY THE ZAAK WHEN THE CASCADE CANNOT EVEN LOOK. A
	 * zaakinformatieobject mapping whose register or schema OpenRegister
	 * cannot resolve answers the paged search with an empty first page and no
	 * error ({@see ZgwSearchScope}), so the cascade would run zero times, the
	 * zaak would be destroyed and every OIO in DRC that pointed at it would
	 * survive as an orphan. Refusing the delete is recoverable; the orphans
	 * are not.
	 *
	 * @param string $uuid The zaak.
	 *
	 * @return JSONResponse The 409.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function unsearchableZioRefusal(string $uuid): JSONResponse {
		$this->logger->error(
			'zrc-023: refusing to delete zaak ' . $uuid
			. ': the zaakinformatieobject mapping has no searchable register/schema, '
			. 'so linked OIOs in DRC cannot be sync-deleted'
		);

		return new JSONResponse(
			data: [
				'detail' => $this->l10n->t(
					'This case cannot be deleted yet. Its zaakinformatieobject mapping has no '
					. 'usable register and schema. Without that, the linked documents cannot be unlinked.'
				),
				'code' => 'zaakinformatieobject-mapping-unsearchable',
			],
			statusCode: Http::STATUS_CONFLICT
		);
	}//end unsearchableZioRefusal()

	/**
	 * Sync-delete the DRC OIO of every ZIO of the zaak, paging through all of them (zrc-005b, L1).
	 *
	 * @param string $uuid The zaak.
	 * @param ZgwSearchScope $zioScope The searchable ZIO scope.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function syncDeleteOiosOfCase(string $uuid, ZgwSearchScope $zioScope): void {
		$objectService = $this->openRegister->objectService();
		try {
			$page = 1;
			do {
				$query = $objectService->buildSearchQuery(
					requestParams: ['case' => $uuid, '_limit' => 100, '_page' => $page],
					register: $zioScope->register,
					schema: $zioScope->schema
				);
				$objects = ($objectService->searchObjectsPaginated(query: $query)['results'] ?? []);
				foreach ($objects as $obj) {
					$this->syncDeleteOioOfZio(zio: $obj);
				}

				$page++;
				$hasMore = count($objects) === 100;
			} while ($hasMore === true);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'zrc-023: Failed to sync-delete OIOs for zaak ' . $uuid . ': ' . $e->getMessage()
			);
		}//end try
	}//end syncDeleteOiosOfCase()

	/**
	 * Sync-delete the DRC OIO of one ZIO.
	 *
	 * @param mixed $zio The ZIO row.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function syncDeleteOioOfZio(mixed $zio): void {
		$data = $this->objectToArray(row: $zio);
		$subUuid = $data['id'] ?? ($data['@self']['id'] ?? '');
		if ($subUuid === '') {
			return;
		}

		$zioData = $this->getZioDataForOioSync(uuid: $subUuid);
		if ($zioData !== null) {
			$this->syncDeleteObjectInformatieObject(
				caseUrl: $zioData['zaakUrl'],
				ioUrl: $zioData['ioUrl']
			);
		}
	}//end syncDeleteOioOfZio()
}//end class
