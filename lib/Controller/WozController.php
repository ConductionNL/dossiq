<?php

/**
 * Dossiq WOZ Controller
 *
 * HTTP surface for the WOZ (Waardering Onroerende Zaken) authoritative
 * property-valuation lookup seam (brk-woz-register-adapters):
 *   - GET /api/external/woz/value (postcode + huisnummer, or
 *     nummeraanduidingId, search)
 *   - GET /api/external/woz/value/{wozobjectnummer}
 *
 * Auth posture and error-shape mirror `BagController` / `BrkController`:
 * `@NoAdminRequired` + an explicit session guard returning 401, 400 for
 * malformed input, and a graceful 200 passthrough of the adapter's own
 * `lookupStatus` for "not configured" / "not found" rather than surfacing
 * those as HTTP errors.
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

use OCA\Dossiq\Controller\Support\AnswersRegisterLookups;
use OCA\Dossiq\Service\External\Woz\WozAdapterInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Controller for WOZ value lookups.
 *
 * @spec openspec/changes/archive/2026-07-14-brk-woz-register-adapters/proposal.md
 *
 * @psalm-suppress UnusedClass
 */
class WozController extends Controller {
	use AnswersRegisterLookups;

	/**
	 * Constructor.
	 *
	 * @param string $appName App name
	 * @param IRequest $request Request
	 * @param WozAdapterInterface $wozAdapter WOZ lookup port
	 * @param IUserSession $userSession User session
	 * @param LoggerInterface $logger Logger
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly WozAdapterInterface $wozAdapter,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Look up WOZ object(s) by postcode + huisnummer, or by
	 * nummeraanduidingId.
	 *
	 * Query parameters (exactly one of the two shapes is required):
	 *   - nummeraanduidingId (string): BAG nummeraanduiding identificatie
	 *   - postcode + huisnummer (string, string): Dutch address,
	 *     optionally with huisletter / huisnummertoevoeging
	 *
	 * @return JSONResponse carrying lookupStatus, wozObject, dormant and extras.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-07-14-brk-woz-register-adapters/proposal.md
	 */
	public function value(): JSONResponse {
		$unauthorized = $this->requireUser();
		if ($unauthorized !== null) {
			return $unauthorized;
		}

		// A nummeraanduidingId takes precedence over an address search (the
		// preferred composition path — see design.md Decision 3).
		$addressDesignationId = (string)$this->request->getParam('addressDesignationId', '');
		if ($addressDesignationId !== '') {
			return $this->addressDesignationLookup(addressDesignationId: $addressDesignationId);
		}

		$postcode = (string)$this->request->getParam('postcode', '');
		$houseNumber = (string)$this->request->getParam('houseNumber', '');
		if ($postcode === '' || $houseNumber === '') {
			return new JSONResponse(
				['error' => 'nummeraanduidingId, or postcode and huisnummer, are required'],
				Http::STATUS_BAD_REQUEST,
			);
		}

		return $this->addressLookup(postcode: $postcode, houseNumber: $houseNumber);
	}//end value()

	/**
	 * Look up a WOZ value by BAG nummeraanduiding identificatie.
	 *
	 * @param string $addressDesignationId BAG nummeraanduiding identificatie.
	 *
	 * @return JSONResponse
	 */
	private function addressDesignationLookup(string $addressDesignationId): JSONResponse {
		return $this->lookupResponse(
			lookup: fn () => $this->wozAdapter->lookupByNummeraanduiding(addressDesignationId: $addressDesignationId),
			entityKey: 'wozObject',
			logLabel: 'WOZ nummeraanduiding lookup',
			failureMsg: 'WOZ lookup failed'
		);
	}//end nummeraanduidingLookup()

	/**
	 * Look up a WOZ value by postcode + huisnummer, reading the optional
	 * huisletter / huisnummertoevoeging from the request.
	 *
	 * @param string $postcode Dutch postcode.
	 * @param string $houseNumber House number.
	 *
	 * @return JSONResponse
	 */
	private function addressLookup(string $postcode, string $houseNumber): JSONResponse {
		$huisletter = $this->nonEmptyString(name: 'huisletter');
		$toevoeging = $this->nonEmptyString(name: 'huisnummertoevoeging');

		return $this->lookupResponse(
			lookup: fn () => $this->wozAdapter->lookupAddress(
				postcode: $postcode,
				houseNumber: $houseNumber,
				huisletter: $huisletter,
				toevoeging: $toevoeging,
			),
			entityKey: 'wozObject',
			logLabel: 'WOZ address lookup',
			failureMsg: 'WOZ lookup failed'
		);
	}//end addressLookup()


	/**
	 * Look up a single WOZ object by its wozobjectnummer.
	 *
	 * @param string $wozobjectnummer WOZ object number.
	 *
	 * @return JSONResponse carrying lookupStatus, wozObject, dormant and extras.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-07-14-brk-woz-register-adapters/proposal.md
	 */
	public function object(string $wozobjectnummer): JSONResponse {
		$unauthorized = $this->requireUser();
		if ($unauthorized !== null) {
			return $unauthorized;
		}

		if ($wozobjectnummer === '') {
			return new JSONResponse(['error' => 'wozobjectnummer is required'], Http::STATUS_BAD_REQUEST);
		}

		return $this->lookupResponse(
			lookup: fn () => $this->wozAdapter->lookupByWozObjectNummer(wozobjectnummer: $wozobjectnummer),
			entityKey: 'wozObject',
			logLabel: 'WOZ object lookup',
			failureMsg: 'WOZ object lookup failed'
		);
	}//end object()


}//end class
