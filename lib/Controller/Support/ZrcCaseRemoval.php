<?php

/**
 * Deleting a zaak (zrc-023): the stored-zaak refusals, the delete and what follows it.
 *
 * Split out of {@see \OCA\Dossiq\Controller\ZrcController}: a zaak that cannot
 * be found, or an archived one without the forced-delete scope, is refused; the
 * delete translates the case delete guard's refusal (REQ-CM-35, ADR-105); the
 * zaak's relations are stripped from its counterparts; and a deleted zaak is
 * announced. Bodies moved unchanged. The scope and store checks before these,
 * and the DRC document link sync, stay with the controller.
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
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Exception\CaseHeldException;
use OCA\Dossiq\Exception\HeldCaseErrors;
use OCA\Dossiq\Kernel\Contracts\CaseRelationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCA\Dossiq\Support\NormalisesObjectRows;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Refuses, runs and announces the delete of one zaak.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZrcCaseRemoval {
	use NormalisesObjectRows;

	/**
	 * The ZGW API identifier for the Zaken register.
	 *
	 * @var string
	 */
	private const ZGW_API = 'zaken';

	/**
	 * The calls on the object service for an object of a mapped schema.
	 *
	 * @var MappedObjectCalls
	 */
	private readonly MappedObjectCalls $objects;

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface          $zgwService          The shared ZGW service.
	 * @param IRequest                     $request             The request, for the consumer's scopes and the zaak URL.
	 * @param IL10N                        $l10n                The localization service.
	 * @param CaseRelationServiceInterface $caseRelationService The guarded case relation service.
	 * @param LoggerInterface $logger Where a failure is written.
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgwService,
		private readonly IRequest $request,
		private readonly IL10N $l10n,
		private readonly CaseRelationServiceInterface $caseRelationService,
		private readonly LoggerInterface $logger,
	) {
		$this->objects = new MappedObjectCalls();
	}//end __construct()

	/**
	 * Refuse deleting a zaak that cannot be found, or an archived one without the forced-delete scope.
	 *
	 * @param object $objectService The object service.
	 * @param array  $mappingConfig The zaken mapping.
	 * @param string $uuid          The zaak.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function storedCaseDeleteRefusal(object $objectService, array $mappingConfig, string $uuid): ?JSONResponse {
		// C4: a find() that throws or answers null is not-found.
		$caseObj = $this->findCaseOrNull(objectService: $objectService, mappingConfig: $mappingConfig, uuid: $uuid);

		if ($caseObj === null) {
			return new JSONResponse(
				data: ['detail' => 'Not found'],
				statusCode: Http::STATUS_NOT_FOUND
			);
		}

		return $this->archivedCaseDeleteRefusal(caseObj: $caseObj);
	}//end storedCaseDeleteRefusal()

	/**
	 * Find a zaak, answering null when the find throws.
	 *
	 * @param object $objectService The object service.
	 * @param array  $mappingConfig The zaken mapping.
	 * @param string $uuid          The zaak.
	 *
	 * @return mixed The zaak, or null.
	 */
	private function findCaseOrNull(object $objectService, array $mappingConfig, string $uuid): mixed {
		try {
			$caseObj = $this->objects->find(objectService: $objectService, uuid: $uuid, mapping: $mappingConfig);
		} catch (\Throwable $e) {
			$caseObj = null;
		}

		return $caseObj;
	}//end findCaseOrNull()

	/**
	 * Refuse deleting an archived zaak without the zaken.geforceerd-verwijderen scope.
	 *
	 * @param mixed $caseObj The zaak.
	 *
	 * @return JSONResponse|null
	 */
	private function archivedCaseDeleteRefusal(mixed $caseObj): ?JSONResponse {
		$archiefstatus = ($this->objectToArray(row: $caseObj)['archiefstatus'] ?? '');
		if ($archiefstatus !== '' && $archiefstatus !== 'nog_te_archiveren'
			&& $this->zgwService->callerAuth()->hasScope($this->request, 'zrc', 'zaken.geforceerd-verwijderen') === false
		) {
			return new JSONResponse(
				data: [
					'detail' => $this->l10n->t('Archived zaken cannot be deleted without the zaken.geforceerd-verwijderen scope.'),
					'code' => 'permission_denied',
				],
				statusCode: Http::STATUS_FORBIDDEN
			);
		}

		return null;
	}//end archivedCaseDeleteRefusal()

	/**
	 * Strip a zaak's entries from the relatedCases of every counterpart before the zaak is deleted.
	 *
	 * Related-case-linking: no dangling peer references survive (mirrors the
	 * deelzaak orphan cleanup). Runs while the case is still readable so its own
	 * relation list can be dereferenced. A failed cleanup is logged and does not
	 * stop the delete.
	 *
	 * @param string $uuid The zaak UUID
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function cleanupRelationsOfDeletedCase(string $uuid): void {
		try {
			$this->caseRelationService->cleanupForDeletedCase(caseId: $uuid);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'related-case-linking: relation cleanup failed for deleted zaak ' . $uuid . ': ' . $e->getMessage()
			);
		}
	}//end cleanupRelationsOfDeletedCase()

	/**
	 * Delete the zaak object, translating a refusal (REQ-CM-35, ADR-105).
	 *
	 * The case delete guard's refusal is a state conflict (409) rather than a
	 * malformed request. Any OTHER hook that stopped the delete, and any other
	 * failure, keeps the generic 400: this claims only the refusal it can name.
	 *
	 * @param object $objectService The object store.
	 * @param string $uuid          The zaak.
	 *
	 * @return JSONResponse|null The error, or null when deleted.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function deleteCaseObject(object $objectService, string $uuid): ?JSONResponse {
		try {
			$this->objects->delete(objectService: $objectService, uuid: $uuid);
			return null;
		} catch (HookStoppedException $stopped) {
			$held = (new HeldCaseErrors())->heldCase(errors: $stopped->getErrors());
			if ($held !== null) {
				return new JSONResponse(
					data: ($held->toResponseBody() + ['detail' => $held->getMessage()]),
					statusCode: CaseHeldException::STATUS
				);
			}

			return new JSONResponse(
				data: ['detail' => 'Failed to delete case: ' . $stopped->getMessage()],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		} catch (\Throwable $e) {
			return new JSONResponse(
				data: ['detail' => 'Failed to delete case: ' . $e->getMessage()],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}//end try
	}//end deleteCaseObject()

	/**
	 * Announce a deleted zaak and answer 204.
	 *
	 * @param string $uuid The deleted zaak UUID
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function caseDestroyed(string $uuid): JSONResponse {
		$baseUrl = $this->zgwService->requestParts()->baseUrl($this->request, self::ZGW_API, 'zaken');
		$this->zgwService->notifications()->publish(
			self::ZGW_API,
			'zaken',
			$baseUrl . '/' . $uuid,
			'destroy'
		);

		$this->logger->info(
			'zrc-023: Cascade deleted zaak ' . $uuid . ' with all sub-resources'
		);

		return new JSONResponse(data: [], statusCode: Http::STATUS_NO_CONTENT);
	}//end caseDestroyed()
}//end class
