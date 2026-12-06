<?php

/**
 * Whether the zaak behind an existing ZRC resource is closed, and whether the caller may still change it (zrc-007).
 *
 * Split out of {@see \OCA\Dossiq\Controller\ZrcController}: the stored
 * resource is read, the shared service decides whether its zaak is closed,
 * and a closed zaak asks for the zaken.geforceerd-bijwerken scope. Any
 * unexpected error denies (fail-closed). Bodies moved unchanged.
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

use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCA\Dossiq\Service\Zgw\ZgwParentStateResolver;
use OCA\Dossiq\Support\NormalisesObjectRows;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * The zaak-closed state and the forced-update scope of an existing resource.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZrcClosedCaseState {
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
	 * @param ZgwServiceInterface         $zgwService  The shared ZGW service.
	 * @param IRequest                    $request     The request, for the consumer's scopes.
	 * @param ZgwParentStateResolver      $parentState Answers whether the parent zaak is closed.
	 * @param LoggerInterface $logger Where a failure is written.
	 * @param OpenRegisterBridge $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgwService,
		private readonly IRequest $request,
		private readonly ZgwParentStateResolver $parentState,
		private readonly LoggerInterface $logger,
		private readonly OpenRegisterBridge $openRegister,
	) {
		$this->objects = new MappedObjectCalls();
	}//end __construct()

	/**
	 * Resolve zaak-closed state and geforceerd scope for an existing resource.
	 *
	 * @param string $resource The ZGW resource name
	 * @param string $uuid The resource UUID
	 *
	 * @return array{0: ?bool, 1: bool} [zaakClosed, hasGeforceerd]
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function resolveCaseClosedForExisting(string $resource, string $uuid): array {
		$caseClosed = null;
		$hasGeforceerd = true;

		$mappingConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, $resource);
		if ($mappingConfig !== null && $this->openRegister->objectService() !== null) {
			[$caseClosed, $hasGeforceerd] = $this->closedStateOrDeny(resource: $resource, uuid: $uuid, mappingConfig: $mappingConfig);
		}

		return [$caseClosed, $hasGeforceerd];
	}//end resolveCaseClosedForExisting()

	/**
	 * The zaak-closed state and geforceerd scope of a stored resource, denying on any error.
	 *
	 * @param string               $resource      The ZGW resource name
	 * @param string               $uuid          The resource UUID
	 * @param array<string, mixed> $mappingConfig The resource's mapping configuration
	 *
	 * @return array{0: ?bool, 1: bool} [zaakClosed, hasGeforceerd]
	 */
	private function closedStateOrDeny(string $resource, string $uuid, array $mappingConfig): array {
		try {
			return $this->closedStateOf(resource: $resource, uuid: $uuid, mappingConfig: $mappingConfig);
		} catch (\Throwable $e) {
			// WF3c fix: fail-CLOSED on any unexpected error. Returning
			// [true, false] (zaak=closed, no geforceerd scope) causes the
			// upstream caller to emit a 403 rather than silently allowing
			// modification of a legally-finalised zaak (zrc-007, Awb 4:5).
			$this->logger->error(
				'Could not resolve zaakClosed for ' . $resource . '/' . $uuid . ' — denying (fail-closed)',
				['exception' => $e->getMessage()]
			);
			return [true, false];
		}//end try
	}//end closedStateOrDeny()

	/**
	 * The zaak-closed state and geforceerd scope of a stored resource.
	 *
	 * @param string               $resource      The ZGW resource name
	 * @param string               $uuid          The resource UUID
	 * @param array<string, mixed> $mappingConfig The resource's mapping configuration
	 *
	 * @return array{0: ?bool, 1: bool} [zaakClosed, hasGeforceerd]
	 *
	 * @throws \Throwable When the resource cannot be read; closedStateOrDeny() denies on it.
	 */
	private function closedStateOf(string $resource, string $uuid, array $mappingConfig): array {
		$existingData = $this->objectToArray(
			row: $this->objects->find(objectService: $this->openRegister->objectService(), uuid: $uuid, mapping: $mappingConfig)
		);

		$caseClosed = $this->parentState->resolveZaakClosed(
			objectService: $this->openRegister->objectService(),
			resource: $resource,
			existingData: $existingData
		);
		$hasGeforceerd = true;
		if ($caseClosed === true) {
			$hasGeforceerd = $this->zgwService->callerAuth()->hasScope($this->request, 'zrc', 'zaken.geforceerd-bijwerken');
		}

		return [$caseClosed, $hasGeforceerd];
	}//end closedStateOf()
}//end class
