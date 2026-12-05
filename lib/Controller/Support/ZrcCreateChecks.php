<?php

/**
 * The checks a ZRC create passes before its save.
 *
 * Split out of {@see \OCA\Dossiq\Controller\ZrcController}: the ZGW business
 * rules run knowing whether the zaak is closed (a closed zaak asks for
 * zaken.geforceerd-bijwerken), then a status that reopens a closed zaak needs
 * zaken.heropenen (zrc-008c), an eindstatus needs every linked document to
 * carry indicatieGebruiksrecht (zrc-007q), and a join needs a case with a
 * folder. Bodies moved unchanged but for the scope question, which the
 * controller answers.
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

use OCA\Dossiq\Kernel\Contracts\DocumentJoinHomingInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZrcStatusEffectsInterface;
use OCA\Dossiq\Service\Zgw\ZgwParentStateResolver;
use OCA\Dossiq\Service\ZgwWriteCheck;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The rules run of a create and its refusals before the save.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZrcCreateChecks {

	/**
	 * The ZGW API identifier for the Zaken register.
	 *
	 * @var string
	 */
	private const ZGW_API = 'zaken';

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface         $zgwService    The shared ZGW service.
	 * @param ZrcStatusEffectsInterface   $statusEffects What a new status does to its zaak.
	 * @param DocumentJoinHomingInterface $joinHoming    Refuses a join to a case without a folder.
	 * @param \Closure                    $scopeDenial   Given a ZRC scope, the controller's permission denied
	 *                                                   response when the consumer lacks it, else null.
	 * @param ZgwParentStateResolver|null $parentState   Answers whether the parent zaak is closed; built on first use when null.
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgwService,
		private readonly ZrcStatusEffectsInterface $statusEffects,
		private readonly DocumentJoinHomingInterface $joinHoming,
		private readonly \Closure $scopeDenial,
		private ?ZgwParentStateResolver $parentState=null,
	) {
	}//end __construct()

	/**
	 * The resolver for the parent zaak's state, built on first use.
	 *
	 * @return ZgwParentStateResolver
	 *
	 * @spec openspec/changes/zgw-service-split-by-concern/tasks.md
	 */
	private function parentState(): ZgwParentStateResolver {
		$this->parentState ??= new ZgwParentStateResolver(
			zgwMappingService: $this->zgwService->getZgwMappingService(),
			logger: $this->zgwService->getLogger()
		);

		return $this->parentState;
	}//end parentState()

	/**
	 * Run the ZGW business rules for a create, knowing whether the zaak is closed.
	 *
	 * @param string $resource      The ZGW resource name.
	 * @param array  $body          The body as received.
	 * @param array  $mappingConfig The resource mapping.
	 *
	 * @return array The rules result: valid, status, enrichedBody, errors.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function rulesResult(string $resource, array $body, array $mappingConfig): array {
		// ZRC-specific: resolve zaak closed from body before validation.
		$caseClosed = $this->parentState()->resolveZaakClosedFromBody(
			objectService: $this->zgwService->getObjectService(),
			resource: $resource,
			body: $body
		);
		$hasGeforceerd = true;
		if ($caseClosed === true) {
			$denial = ($this->scopeDenial)('zaken.geforceerd-bijwerken');
			$hasGeforceerd = $denial === null;
		}

		$check = new ZgwWriteCheck(zgwApi: self::ZGW_API, resource: $resource, action: 'create', body: $body);
		$check->objectService = $this->zgwService->getObjectService();
		$check->mappingConfig = $mappingConfig;
		$check->caseClosed    = $caseClosed;
		$check->hasGeforceerd = $hasGeforceerd;

		return $this->zgwService->getBusinessRulesService()->validate(write: $check);
	}//end rulesResult()

	/**
	 * The checks that run after the rules and before the save.
	 *
	 * @param string $resource     The ZGW resource name.
	 * @param array  $originalBody The body as received.
	 * @param array  $body         The body after the rules ran.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function saveRefusal(string $resource, array $originalBody, array $body): ?JSONResponse {
		if ($resource === 'statussen') {
			return $this->statusSaveRefusal(originalBody: $originalBody);
		}

		if ($resource === 'zaakinformatieobjecten') {
			return $this->joinSaveRefusal(originalBody: $originalBody, body: $body);
		}

		return null;
	}//end saveRefusal()

	/**
	 * The case a zaakinformatieobject body names, as the ZGW client wrote it.
	 *
	 * @param array<string, mixed> $originalBody The body as received.
	 * @param array<string, mixed> $body         The body after the rules ran.
	 *
	 * @return string The zaak URL or uuid, '' when absent.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function joinCaseUrl(array $originalBody, array $body): string {
		return (string)($originalBody['zaak'] ?? ($originalBody['case'] ?? ($body['zaak'] ?? ($body['case'] ?? ''))));
	}//end joinCaseUrl()

	/**
	 * Why a status may not be saved: a reopen without zaken.heropenen (zrc-008c), or an
	 * eindstatus over documents without indicatieGebruiksrecht (zrc-007q); else null.
	 *
	 * @param array $originalBody The body as received.
	 *
	 * @return JSONResponse|null
	 */
	private function statusSaveRefusal(array $originalBody): ?JSONResponse {
		if ($this->statusEffects->isReopenAttempt(body: $originalBody) === true) {
			$denial = ($this->scopeDenial)('zaken.heropenen');
			if ($denial !== null) {
				return $denial;
			}
		}

		$gebruiksrechtError = $this->statusEffects->unsetUsageRightsRefusal(body: $originalBody);
		if ($gebruiksrechtError !== null) {
			return new JSONResponse(data: $gebruiksrechtError, statusCode: Http::STATUS_BAD_REQUEST);
		}

		return null;
	}//end statusSaveRefusal()

	/**
	 * Why a join may not be saved, or null.
	 *
	 * Documents live on the case: a join names the case whose folder the
	 * document's file moves into, so a case without a folder refuses it.
	 *
	 * @param array $originalBody The body as received.
	 * @param array $body         The body after the rules ran.
	 *
	 * @return JSONResponse|null
	 */
	private function joinSaveRefusal(array $originalBody, array $body): ?JSONResponse {
		$refusal = $this->joinHoming->refusal(caseUrl: $this->joinCaseUrl(originalBody: $originalBody, body: $body));
		if ($refusal !== null) {
			return new JSONResponse(data: ['detail' => $refusal], statusCode: Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		return null;
	}//end joinSaveRefusal()
}//end class
