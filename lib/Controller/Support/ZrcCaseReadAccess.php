<?php

/**
 * Who may read which zaak through the ZRC (zrc-006a, zrc-006b).
 *
 * Split out of {@see \OCA\Dossiq\Controller\ZrcController}: a consumer
 * without restrictions reads everything, one without zaken.lezen reads
 * nothing, and otherwise the zaak's vertrouwelijkheidaanduiding decides. A
 * single zaak whose check itself fails is denied (fail-closed); a list is
 * filtered to the zaken the consumer may read. Bodies moved unchanged.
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
use OCA\Dossiq\Service\Zgw\CaseConfidentiality;
use OCA\Dossiq\Support\NormalisesObjectRows;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * The read gate of one zaak and the read filter of a zaken list.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZrcCaseReadAccess {
	use NormalisesObjectRows;

	/**
	 * The ZGW API identifier for the Zaken register.
	 *
	 * @var string
	 */
	private const ZGW_API = 'zaken';

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgwService The shared ZGW service.
	 * @param IRequest            $request    The request, for the consumer's autorisaties.
	 * @param \Closure            $denied     Builds the controller's permission denied response.
	 * @param LoggerInterface $logger Where a failure is written.
	 * @param OpenRegisterBridge $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgwService,
		private readonly IRequest $request,
		private readonly \Closure $denied,
		private readonly LoggerInterface $logger,
		private readonly OpenRegisterBridge $openRegister,
	) {
	}//end __construct()

	/**
	 * Check zaak read access based on consumer scopes and vertrouwelijkheidaanduiding (zrc-006b).
	 *
	 * @param string $uuid The zaak UUID
	 *
	 * @return JSONResponse|null Permission denied response, or null if access is allowed
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function refusal(string $uuid): ?JSONResponse {
		$autorisaties = $this->zgwService->callerAuth()->authorisaties($this->request, 'zrc');
		if ($autorisaties === null) {
			// Unrestricted (superuser or no consumer found).
			return null;
		}

		$lezenAuths = (new CaseConfidentiality())->readAuthorisations(autorisaties: $autorisaties);
		if ($lezenAuths === []) {
			return ($this->denied)();
		}

		// Check vertrouwelijkheidaanduiding of the zaak.
		return $this->confidentialityRefusalFailClosed(uuid: $uuid, lezenAuths: $lezenAuths);
	}//end refusal()

	/**
	 * Filter zaken results based on consumer's vertrouwelijkheidaanduiding (zrc-006a).
	 *
	 * @param JSONResponse $response The original index response
	 *
	 * @return JSONResponse The filtered response
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function filtered(JSONResponse $response): JSONResponse {
		$autorisaties = $this->zgwService->callerAuth()->authorisaties($this->request, 'zrc');
		if ($autorisaties === null) {
			// Unrestricted: return all.
			return $response;
		}

		$lezenAuths = (new CaseConfidentiality())->readAuthorisations(autorisaties: $autorisaties);
		if ($lezenAuths === []) {
			// No zaken.lezen scope at all: return empty.
			return $this->emptiedList(response: $response);
		}

		$data = $response->getData();
		if (is_array($data) === false || isset($data['results']) === false) {
			return $response;
		}

		$confidentiality = new CaseConfidentiality();
		$filtered = array_values(
			array_filter(
				$data['results'],
				static fn ($case): bool => $confidentiality->allows(
					lezenAuths: $lezenAuths,
					confidentiality: ($case['vertrouwelijkheidaanduiding'] ?? 'openbaar')
				)
			)
		);

		$data['count'] = count($filtered);
		$data['results'] = $filtered;
		$response->setData($data);

		return $response;
	}//end filtered()

	/**
	 * Check the zaak's vertrouwelijkheidaanduiding, denying when the check itself fails.
	 *
	 * @param string $uuid       The zaak UUID.
	 * @param array  $lezenAuths The consumer's read autorisaties.
	 *
	 * @return JSONResponse|null Permission denied response, or null if access is allowed.
	 */
	private function confidentialityRefusalFailClosed(string $uuid, array $lezenAuths): ?JSONResponse {
		try {
			return $this->confidentialityRefusal(uuid: $uuid, lezenAuths: $lezenAuths);
		} catch (\InvalidArgumentException $e) {
			// Expected: zaak or mapping config not found: deny to be safe.
			$this->logger->warning(
				'zrc-006b: Zaak read access check failed (expected), denying: ' . $e->getMessage()
			);
			return ($this->denied)();
		} catch (\Throwable $e) {
			// Unexpected failure (OR down, schema rename, etc.): deny rather than
			// silently allow access to potentially confidential data (fail-closed).
			$this->logger->error(
				'zrc-006b: Zaak read access check threw unexpected exception, denying: ' . $e->getMessage()
			);
			return ($this->denied)();
		}//end try
	}//end confidentialityRefusalFailClosed()

	/**
	 * Check the zaak's vertrouwelijkheidaanduiding against the consumer's read autorisaties.
	 *
	 * @param string $uuid       The zaak UUID.
	 * @param array  $lezenAuths The consumer's read autorisaties.
	 *
	 * @return JSONResponse|null Permission denied response, or null if access is allowed.
	 *
	 * @throws \Throwable When the zaak cannot be read.
	 */
	private function confidentialityRefusal(string $uuid, array $lezenAuths): ?JSONResponse {
		$mappingConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, 'zaken');
		if ($mappingConfig === null) {
			return null;
		}

		$caseData = $this->objectToArray(
			row: $this->openRegister->objectService()->find(
				$uuid,
				new ObjectFindOptions(
					register: $mappingConfig['sourceRegister'],
					schema: $mappingConfig['sourceSchema']
				)
			)
		);
		$caseVa = $caseData['confidentiality'] ?? ($caseData['vertrouwelijkheidaanduiding'] ?? 'openbaar');
		if ((new CaseConfidentiality())->allows(lezenAuths: $lezenAuths, confidentiality: $caseVa) === true) {
			return null;
		}

		// No matching autorisatie allows this vertrouwelijkheidaanduiding.
		return ($this->denied)();
	}//end confidentialityRefusal()

	/**
	 * A list response emptied: no results and a count of zero; anything that is not a list object is left alone.
	 *
	 * @param JSONResponse $response The zaken list response.
	 *
	 * @return JSONResponse
	 */
	private function emptiedList(JSONResponse $response): JSONResponse {
		$data = $response->getData();
		if (is_array($data) === true) {
			$data['count'] = 0;
			$data['results'] = [];
			$response->setData($data);
		}

		return $response;
	}//end emptiedList()
}//end class
