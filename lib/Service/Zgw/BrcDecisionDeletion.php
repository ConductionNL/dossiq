<?php

/**
 * Dossiq BRC decision deletion.
 *
 * Deleting a besluit (brc-009): find it, run its destroy business rules,
 * sync-delete its OIOs in DRC, then delete it. A store failure answers the
 * store failure response, a missing besluit 404, and a rule that refuses its
 * validation error, before anything is deleted. Split out of
 * {@see \OCA\Dossiq\Controller\BrcController}, which keeps the route, the
 * mapping lookup and the delete notification.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

use OCA\Dossiq\Kernel\Contracts\BrcCrossRegisterSyncInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\ZgwWriteCheck;
use OCA\Dossiq\Support\NormalisesObjectRows;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Deletes a besluit after its destroy rules, with its OIOs in DRC.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class BrcDecisionDeletion {
	use NormalisesObjectRows;

	/**
	 * The ZGW API the besluit belongs to.
	 *
	 * @var string
	 */
	private const ZGW_API = 'besluiten';

	/**
	 * The besluit resource, as the business rules name it.
	 *
	 * @var string
	 */
	private const DECISION_RESOURCE = 'besluiten';

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface           $zgwService The shared ZGW service.
	 * @param BrcCrossRegisterSyncInterface $sync       Sync-deletes the besluit's OIOs in DRC.
	 * @param LoggerInterface $logger Where a failure is written.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgwService,
		private readonly BrcCrossRegisterSyncInterface $sync,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Find a besluit and delete it, answering why not when it cannot be.
	 *
	 * @param object $objectService The object service.
	 * @param array $mappingConfig The besluiten mapping.
	 * @param string $uuid The besluit UUID.
	 * @param IRequest $request The request, for the besluit's URL.
	 *
	 * @return JSONResponse|null The failure, not-found or validation response, or null once deleted.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function delete(object $objectService, array $mappingConfig, string $uuid, IRequest $request): ?JSONResponse {
		$object = self::DECISION_RESOURCE . ' ' . $uuid;
		try {
			$existingObj = $objectService->find(
				$uuid,
				new ObjectFindOptions(
					register: $mappingConfig['sourceRegister'],
					schema: $mappingConfig['sourceSchema']
				)
			);
		} catch (\Throwable $e) {
			return $this->zgwService->errorAnswers()->storeFailure(error: $e, operation: 'BRC delete besluit', object: $object);
		}

		if ($existingObj === null) {
			return $this->zgwService->errorAnswers()->notFound();
		}

		try {
			return $this->validateAndDeleteDecision(
				objectService: $objectService,
				existingObj: $existingObj,
				decision: ['uuid' => $uuid, 'request' => $request]
			);
		} catch (\Throwable $e) {
			return $this->zgwService->errorAnswers()->storeFailure(error: $e, operation: 'BRC delete besluit', object: $object);
		}//end try
	}//end delete()

	/**
	 * Run the destroy business rules, then sync-delete the besluit's OIOs and delete it.
	 *
	 * @param object $objectService The object service.
	 * @param mixed $existingObj The stored besluit.
	 * @param array{uuid: string, request: IRequest} $decision The besluit UUID, and the request for its URL.
	 *
	 * @return JSONResponse|null The validation error, or null once deleted.
	 *
	 * @throws \Throwable When the sync or the delete fails.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function validateAndDeleteDecision(object $objectService, mixed $existingObj, array $decision): ?JSONResponse {
		['uuid' => $uuid, 'request' => $request] = $decision;

		$refusal = $this->refusalOf(existingData: $this->objectToArray(row: $existingObj));
		if ($refusal !== null) {
			return $refusal;
		}

		// Build the besluit URL for OIO cleanup.
		$decisionUrl = $this->zgwService->requestParts()->baseUrl($request, self::ZGW_API, 'besluiten') . '/' . $uuid;

		$this->deleteLinksLogged(objectService: $objectService, uuid: $uuid);

		// Brc-009: Sync-delete OIOs in DRC (cross-component side-effect).
		$this->sync->deleteOiosForDecision(decisionUrl: $decisionUrl);

		// Delete the besluit itself.
		$objectService->deleteObject(new ObjectDeletion(uuid: $uuid));

		return null;
	}//end validateAndDeleteDecision()

	/**
	 * The error answer when the destroy business rules refuse the delete.
	 *
	 * @param array $existingData The stored besluit
	 *
	 * @return JSONResponse|null The validation error, or null when the rules allow it
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function refusalOf(array $existingData): ?JSONResponse {
		$check = new ZgwWriteCheck(zgwApi: self::ZGW_API, resource: self::DECISION_RESOURCE, action: 'destroy', body: []);
		$check->existingObject = $existingData;
		$ruleResult            = $this->zgwService->resources()->rules()->validate(write: $check);
		if ($ruleResult['valid'] === false) {
			return new JSONResponse(
				data: $this->zgwService->errorAnswers()->validationError($ruleResult),
				statusCode: $ruleResult['status']
			);
		}

		return null;
	}//end refusalOf()

	/**
	 * Delete the besluit's besluitinformatieobjecten (brc-009), logging a failure instead of stopping.
	 *
	 * A besluit decidiq holds (REQ-BRC-022) has no relation an OpenRegister cascade on
	 * the local schema could follow, so they are deleted here by reference.
	 *
	 * @param object $objectService The object service
	 * @param string $uuid          The besluit UUID
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function deleteLinksLogged(object $objectService, string $uuid): void {
		try {
			$this->deleteDocumentLinks(objectService: $objectService, uuid: $uuid);
		} catch (\Throwable $e) {
			$this->logger->error(
				'brc-009: the besluitinformatieobjecten of a besluit were not all deleted: ' . $e->getMessage(),
				['rule' => 'brc-009', 'resource' => 'besluitinformatieobjecten', 'decision' => $uuid, 'exception' => $e]
			);
		}
	}//end deleteLinksLogged()

	/**
	 * Delete the besluitinformatieobjecten that point at a besluit (brc-009).
	 *
	 * @param object $objectService The object service.
	 * @param string $uuid          The besluit UUID, as the besluitinformatieobject stores it.
	 *
	 * @return void
	 *
	 * @throws \Throwable When the search or a delete fails.
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function deleteDocumentLinks(object $objectService, string $uuid): void {
		$scope = (new ZgwSearchScopes())->ofMapping(mappingConfig: $this->zgwService->loadMappingConfig(self::ZGW_API, 'besluitinformatieobjecten'));
		if ($scope === null) {
			return;
		}

		$query = $objectService->buildSearchQuery(requestParams: ['decision' => $uuid], register: $scope->register, schema: $scope->schema);
		foreach (($objectService->searchObjectsPaginated(query: $query)['results'] ?? []) as $link) {
			$linkData = $this->objectToArray(row: $link);
			$linkUuid = (string) ($linkData['id'] ?? ($linkData['@self']['id'] ?? ''));
			if ($linkUuid !== '') {
				$objectService->deleteObject(new ObjectDeletion(uuid: $linkUuid), _rbac: false, _multitenancy: false);
			}
		}
	}//end deleteDocumentLinks()
}//end class
