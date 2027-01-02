<?php

/**
 * Dossiq BRK Controller
 *
 * HTTP surface for the BRK (Basisregistratie Kadaster) authoritative
 * parcel lookup seam (brk-woz-register-adapters):
 *   - GET /api/external/brk/parcel (kadastrale-aanduiding search)
 *   - GET /api/external/brk/parcel/{id}
 *
 * Auth posture and error-shape mirror `BagController` (the closest
 * existing base-registration HTTP sibling): `@NoAdminRequired` + an
 * explicit session guard returning 401, 400 for malformed input, and a
 * graceful 200 passthrough of the adapter's own `lookupStatus` for "not
 * configured" / "not found" rather than surfacing those as HTTP errors.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-07-14-brk-woz-register-adapters/proposal.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\SignedIn;
use OCA\Dossiq\Service\External\Brk\BrkAdapterInterface;
use OCA\Dossiq\Service\External\Brk\BrkLookupResult;
use OCA\Dossiq\Service\External\Brk\CadastralDesignation;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Controller for BRK parcel lookups.
 *
 * @spec openspec/changes/archive/2026-07-14-brk-woz-register-adapters/proposal.md
 *
 * @psalm-suppress UnusedClass
 */
class BrkController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param string $appName App name
	 * @param IRequest $request Request
	 * @param BrkAdapterInterface $brkAdapter BRK lookup port
	 * @param IUserSession $userSession User session
	 * @param LoggerInterface $logger Logger
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly BrkAdapterInterface $brkAdapter,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Look up a parcel by kadastrale aanduiding.
	 *
	 * Query parameters:
	 *   - kadastraleGemeenteCode (string, required)
	 *   - sectie (string, required)
	 *   - perceelnummer (string, required)
	 *   - appartementsrechtVolgnummer (string, optional)
	 *
	 * @return JSONResponse carrying lookupStatus, parcel, dormant and extras.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-07-14-brk-woz-register-adapters/proposal.md
	 */
	public function parcel(): JSONResponse {
		$unauthorized = $this->requireUser();
		if ($unauthorized !== null) {
			return $unauthorized;
		}

		$aanduiding = $this->requestedAanduiding();
		if ($aanduiding === null) {
			return new JSONResponse(
				['error' => 'kadastraleGemeenteCode, sectie and perceelnummer are required'],
				Http::STATUS_BAD_REQUEST,
			);
		}

		return $this->lookUpParcel(aanduiding: $aanduiding);
	}//end parcel()

	/**
	 * The kadastrale aanduiding the request names, or null when a part is missing.
	 *
	 * @return array{municipalityCode: string, section: string, perceelnummer: string, sequenceNumber: string|null}|null
	 */
	private function requestedAanduiding(): ?array {
		$municipalityCode = (string)$this->request->getParam('kadastraleGemeenteCode', '');
		$section = (string)$this->request->getParam('sectie', '');
		$perceelnummer = (string)$this->request->getParam('perceelnummer', '');
		if ($municipalityCode === '' || $section === '' || $perceelnummer === '') {
			return null;
		}

		return [
			'municipalityCode' => $municipalityCode,
			'section' => $section,
			'perceelnummer' => $perceelnummer,
			'sequenceNumber' => $this->nonEmptyString(name: 'appartementsrechtVolgnummer'),
		];
	}//end requestedAanduiding()

	/**
	 * A request parameter when it is a non-empty string, else null.
	 *
	 * @param string $name The parameter.
	 *
	 * @return string|null
	 */
	private function nonEmptyString(string $name): ?string {
		$value = $this->request->getParam($name);
		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;
	}//end nonEmptyString()

	/**
	 * Look the parcel up; an unexpected failure is a logged 500.
	 *
	 * @param array{municipalityCode: string, section: string, perceelnummer: string, sequenceNumber: string|null} $aanduiding The parcel.
	 *
	 * @return JSONResponse
	 */
	private function lookUpParcel(array $aanduiding): JSONResponse {
		try {
			$result = $this->brkAdapter->lookupByCadastralDesignation(
				designation: new CadastralDesignation(
					municipalityCode: $aanduiding['municipalityCode'],
					section: $aanduiding['section'],
					parcelNumber: $aanduiding['perceelnummer'],
					sequenceNumber: $aanduiding['sequenceNumber'],
				),
			);
		} catch (Throwable $e) {
			$this->logger->error('Dossiq BRK parcel lookup failed: ' . $e->getMessage());
			return new JSONResponse(
				['error' => 'BRK parcel lookup failed'],
				Http::STATUS_INTERNAL_SERVER_ERROR,
			);
		}

		return $this->toResponse(result: $result);
	}//end lookUpParcel()

	/**
	 * Look up a parcel by its Kadaster identificatie.
	 *
	 * @param string $id BRK kadastraalOnroerendeZaak identificatie.
	 *
	 * @return JSONResponse carrying lookupStatus, parcel, dormant and extras.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-07-14-brk-woz-register-adapters/proposal.md
	 */
	public function object(string $id): JSONResponse {
		$unauthorized = $this->requireUser();
		if ($unauthorized !== null) {
			return $unauthorized;
		}

		if ($id === '') {
			return new JSONResponse(
				['error' => 'id is required'],
				Http::STATUS_BAD_REQUEST,
			);
		}

		try {
			$result = $this->brkAdapter->lookupObject(id: $id);
		} catch (Throwable $e) {
			$this->logger->error('Dossiq BRK object lookup failed: ' . $e->getMessage());
			return new JSONResponse(
				['error' => 'BRK object lookup failed'],
				Http::STATUS_INTERNAL_SERVER_ERROR,
			);
		}

		return $this->toResponse(result: $result);
	}//end object()

	/**
	 * Require an active user session.
	 *
	 * @return JSONResponse|null A 401 response when unauthenticated, else
	 *                           null.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function requireUser(): ?JSONResponse {
		return (new SignedIn())->refusal(session: $this->userSession);
	}//end requireUser()

	/**
	 * Wrap a BrkLookupResult as a 200 JSON response — the adapter's own
	 * `lookupStatus` (including LOOKUP_DEFERRED / NOT_FOUND / INVALID_INPUT
	 * / LOOKUP_ERROR) carries the outcome; the controller never turns
	 * "not configured" or "not found" into an HTTP error.
	 *
	 * @param BrkLookupResult $result Adapter result.
	 *
	 * @return JSONResponse
	 */
	private function toResponse(BrkLookupResult $result): JSONResponse {
		return new JSONResponse(
			[
				'lookupStatus' => $result->lookupStatus,
				'parcel' => $result->parcel,
				'dormant' => $result->dormant,
				'extras' => $result->extras,
			]
		);
	}//end toResponse()
}//end class
