<?php

/**
 * Who owns a party (DOSSIQ-FIXES #3187): the contact page's Source card and delete gate.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://conduction.nl
 *
 * @spec openspec/specs/party-pages/spec.md#requirement-a-party-says-which-source-owns-it-and-a-source-owned-party-offers-no-plain-delete
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\Contracts\ReadableObjectsInterface;
use OCA\Dossiq\Service\Registry\PartyOwnership;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * Who owns a person or company, for a user who may read it.
 *
 * @spec openspec/specs/party-pages/spec.md#requirement-a-party-says-which-source-owns-it-and-a-source-owned-party-offers-no-plain-delete
 */
class PartyOwnershipController extends Controller {
	/**
	 * The party schemas a synchronisation can own.
	 *
	 * @var array<int, string>
	 */
	public const PARTY_SCHEMAS = ['brpPerson', 'kvkCompany'];

	/**
	 * Constructor.
	 *
	 * @param string                   $appName   The app name.
	 * @param IRequest                 $request   The request.
	 * @param PartyOwnership           $ownership Asks integriq who owns the party.
	 * @param ReadableObjectsInterface $readable  Whether the caller may read the party.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly PartyOwnership $ownership,
		private readonly ReadableObjectsInterface $readable,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Who owns the party; 404 when the caller may not read it, so the answer
	 * never says who maintains a record the caller cannot see.
	 *
	 * @param string $id     The party's uuid.
	 * @param string $schema `brpPerson` or `kvkCompany`.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/party-pages/spec.md#requirement-a-party-says-which-source-owns-it-and-a-source-owned-party-offers-no-plain-delete
	 */
	#[NoAdminRequired]
	public function show(string $id, string $schema = 'brpPerson'): JSONResponse {
		if ($this->readable->hasCaller() === false) {
			return new JSONResponse(['error' => 'Sign in to read this party.'], Http::STATUS_UNAUTHORIZED);
		}

		if (in_array($schema, self::PARTY_SCHEMAS, true) === false) {
			return new JSONResponse(['error' => 'Ask for a brpPerson or a kvkCompany.'], Http::STATUS_BAD_REQUEST);
		}

		try {
			$refusal = $this->requireReadableParty(schema: $schema, id: trim($id));
			if ($refusal !== null) {
				return $refusal;
			}

			return new JSONResponse($this->ownership->forObject(id: trim($id)));
		} catch (Throwable) {
			return new JSONResponse(['error' => 'Who owns this party could not be read. Try again later.'], Http::STATUS_SERVICE_UNAVAILABLE);
		}
	}//end show()

	/**
	 * A 404 when the caller may not read the party, so the answer never says
	 * who maintains a record the caller cannot see; null when they may.
	 *
	 * @param string $schema `brpPerson` or `kvkCompany`.
	 * @param string $id     The party's uuid.
	 *
	 * @return JSONResponse|null The refusal, or null.
	 *
	 * @spec openspec/specs/party-pages/spec.md#requirement-a-party-says-which-source-owns-it-and-a-source-owned-party-offers-no-plain-delete
	 */
	private function requireReadableParty(string $schema, string $id): ?JSONResponse {
		if ($this->readable->findsAsCaller(schema: $schema, id: $id) === true) {
			return null;
		}

		return new JSONResponse(['error' => 'Party not found'], Http::STATUS_NOT_FOUND);
	}//end requireReadableParty()
}//end class
