<?php

/**
 * Live Dossiq WOZ adapter (Kadaster Haal Centraal WOZ Bevragen API).
 *
 * Calls the Kadaster Haal Centraal WOZ Bevragen API (LV-WOZ) — the
 * authoritative, key-gated property-valuation channel restricted to WOZ
 * data holders (municipalities), mirroring the BRP/KvK/BAG/BRK config-tier
 * conventions exactly. Selected by `integration.woz.mode` ∈ {test, live};
 * base URL and X-Api-Key come from `integration.woz.baseUrl` /
 * `integration.woz.apiKey`.
 *
 * Unlike BAG/BRK, Kadaster does not publish a stable public acceptatie
 * hostname for WOZ Bevragen (production access additionally requires an
 * OIN + PKIOverheid certificate issued per registered WOZ data holder — see
 * design.md "Known trade-off"). `DEFAULT_BASE_URL` therefore points at the
 * SwaggerHub-hosted auto-mock server generated from the published OpenAPI
 * spec, intended for `test`-tier smoke-testing only; a real deployment
 * MUST override `integration.woz.baseUrl` once Kadaster issues acceptatie
 * or live credentials.
 *
 * Address/nummeraanduiding lookups (`lookupAddress`,
 * `lookupByNummeraanduiding`) use the `/wozobjecten` resource, which
 * returns 200 with an empty `_embedded.wozObjecten` on no match (mirrors
 * the BAG/BRK "empty result set" convention). Object lookup
 * (`lookupByWozObjectNummer`) uses the singular `/wozobjecten/{id}`
 * resource, which returns a true HTTP 404 on no match.
 *
 * Any transport/HTTP failure other than a mapped 404 degrades to a
 * `LOOKUP_ERROR` result (never throws into the lifecycle), mirroring the
 * BAG/BRK/BRP/KvK adapters' fail-soft contract.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\External\Woz
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 * @link https://kadaster.github.io/WOZ-bevragen/
 *
 * @spec openspec/changes/archive/2026-07-14-brk-woz-register-adapters/proposal.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\External\Woz;

use OCA\Dossiq\Service\External\IntegrationMode;
use OCA\Dossiq\Service\Support\AnswersHalLookup;
use OCA\Dossiq\Service\Support\SendsHalHeaders;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Live Kadaster Haal Centraal WOZ Bevragen API adapter (test / live tiers).
 *
 * @spec openspec/changes/archive/2026-07-14-brk-woz-register-adapters/proposal.md
 */
class WozApiAdapter implements WozAdapterInterface {
	use AnswersHalLookup;
	use SendsHalHeaders;

	/**
	 * Default base URL — SwaggerHub auto-mock of the published WOZ
	 * Bevragen OpenAPI spec (`test`-tier smoke-testing only; see class
	 * docblock). Override via `integration.woz.baseUrl` for a real
	 * Kadaster environment.
	 */
	public const DEFAULT_BASE_URL = 'https://virtserver.swaggerhub.com/VNG-sandbox/Waardering-onroerende-zaken/1.0.0';

	/**
	 * Dutch postcode shape — 4 digits (first non-zero) + 2 uppercase
	 * letters, no space. Same pattern as `BagApiAdapter` — WOZ objects
	 * share the BAG address taxonomy.
	 */
	private const POSTCODE_PATTERN = '/^[1-9][0-9]{3}[A-Z]{2}$/';

	/**
	 * Constructor.
	 *
	 * @param IClientService $clientService HTTP client factory.
	 * @param IntegrationMode $mode Config-tier resolver.
	 * @param WozResponseMapper $mapper Pure response normalizer.
	 * @param LoggerInterface $logger Structured logger.
	 */
	public function __construct(
		private readonly IClientService $clientService,
		private readonly IntegrationMode $mode,
		private readonly WozResponseMapper $mapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Look up WOZ object(s) by postcode + huisnummer against the
	 * configured tier.
	 *
	 * @param string $postcode Dutch postcode.
	 * @param string $houseNumber House number.
	 * @param string|null $huisletter Optional house letter.
	 * @param string|null $toevoeging Optional house number
	 *                                addition.
	 * @param array<string,mixed> $context Lookup context.
	 *
	 * @return WozLookupResult
	 *
	 * @spec openspec/changes/archive/2026-07-14-brk-woz-register-adapters/proposal.md
	 */
	#[Override]
	public function lookupAddress(
		string $postcode,
		string $houseNumber,
		?string $huisletter = null,
		?string $toevoeging = null,
		array $context = [],
	): WozLookupResult {
		$query = ['postcode' => strtoupper(str_replace(' ', '', $postcode)), 'houseNumber' => $houseNumber];
		$invalid = $this->invalidInput(query: $query);
		if ($invalid !== null) {
			return $invalid;
		}

		return $this->search(query: $this->withAddition(query: $query, addition: [$huisletter, $toevoeging]), context: $context);
	}//end lookupAddress()

	/**
	 * The INVALID_INPUT result for a malformed postcode or house number, or null when both are well formed.
	 *
	 * @param array{postcode: string, houseNumber: string} $query The normalised postcode and the house number.
	 *
	 * @return WozLookupResult|null The refusal, or null.
	 */
	private function invalidInput(array $query): ?WozLookupResult {
		if (preg_match(self::POSTCODE_PATTERN, $query['postcode']) !== 1) {
			return new WozLookupResult(lookupStatus: 'INVALID_INPUT', wozObject: [], dormant: false, extras: ['reason' => 'invalid-postcode']);
		}

		$houseNumber = $query['houseNumber'];
		if ($houseNumber === '' || ctype_digit($houseNumber) === false) {
			return new WozLookupResult(lookupStatus: 'INVALID_INPUT', wozObject: [], dormant: false, extras: ['reason' => 'invalid-huisnummer']);
		}

		return null;
	}//end invalidInput()

	/**
	 * The query with the house letter and the house number addition, each when given.
	 *
	 * @param array<string, string>        $query    The postcode and house number.
	 * @param array{0: ?string, 1: ?string} $addition The house letter and the house number addition.
	 *
	 * @return array<string, string> The query.
	 */
	private function withAddition(array $query, array $addition): array {
		[$huisletter, $toevoeging] = $addition;
		if ($huisletter !== null && $huisletter !== '') {
			$query['huisletter'] = $huisletter;
		}

		if ($toevoeging !== null && $toevoeging !== '') {
			$query['huisnummertoevoeging'] = $toevoeging;
		}

		return $query;
	}//end withAddition()

	/**
	 * Look up WOZ object(s) by BAG nummeraanduiding identificatie.
	 *
	 * @param string $addressDesignationId BAG nummeraanduiding identificatie.
	 * @param array<string,mixed> $context Lookup context.
	 *
	 * @return WozLookupResult
	 *
	 * @spec openspec/changes/archive/2026-07-14-brk-woz-register-adapters/proposal.md
	 */
	#[Override]
	public function lookupByNummeraanduiding(string $addressDesignationId, array $context = []): WozLookupResult {
		if ($addressDesignationId === '') {
			return new WozLookupResult(
				lookupStatus: 'INVALID_INPUT',
				wozObject: [],
				dormant: false,
				extras: ['reason' => 'invalid-nummeraanduiding-id']
			);
		}

		return $this->search(query: ['nummeraanduidingIdentificatie' => $addressDesignationId], context: $context);
	}//end lookupByNummeraanduiding()

	/**
	 * Shared search-shaped request against `/wozobjecten`.
	 *
	 * @param array<string,string> $query Query parameters.
	 * @param array<string,mixed> $context Lookup context.
	 *
	 * @return WozLookupResult
	 */
	private function search(array $query, array $context): WozLookupResult {
		$baseUrl = $this->mode->setting(integration: 'woz', key: 'baseUrl', default: self::DEFAULT_BASE_URL);

		try {
			$response = $this->clientService->newClient()->get(
				rtrim($baseUrl, '/') . '/wozobjecten',
				['timeout' => 10, 'query' => $query, 'headers' => $this->halHeaders(integration: 'woz')]
			);

			return $this->searchResultOf(response: $response, context: $context);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq WOZ search lookup failed',
				['query' => $query, 'error' => $e->getMessage(), 'context' => $context]);

			return new WozLookupResult(lookupStatus: 'LOOKUP_ERROR', wozObject: [], dormant: false, extras: ['reason' => 'transport-error']);
		}//end try
	}//end search()

	/**
	 * The lookup result of a `/wozobjecten` search response.
	 *
	 * @param IResponse           $response The search response.
	 * @param array<string,mixed> $context  Lookup context.
	 *
	 * @return WozLookupResult
	 */
	private function searchResultOf(IResponse $response, array $context): WozLookupResult {
		return $this->resultOf(
			outcome: $this->halSearchOutcome(response: $response, integration: 'woz', listKey: 'wozObjecten', context: $context)
		);
	}//end searchResultOf()

	/**
	 * The result object of a lookup outcome.
	 *
	 * @param array{lookupStatus: string, entity: array<string, mixed>, extras: array<string, mixed>} $outcome The outcome.
	 *
	 * @return WozLookupResult
	 */
	private function resultOf(array $outcome): WozLookupResult {
		return new WozLookupResult(
			lookupStatus: $outcome['lookupStatus'],
			wozObject: $outcome['entity'],
			dormant: false,
			extras: $outcome['extras']
		);
	}//end resultOf()

	/**
	 * Look up a single WOZ object by its wozobjectnummer against the
	 * configured tier.
	 *
	 * @param string $wozobjectnummer WOZ object number.
	 * @param array<string,mixed> $context Lookup context.
	 *
	 * @return WozLookupResult
	 *
	 * @spec openspec/changes/archive/2026-07-14-brk-woz-register-adapters/proposal.md
	 */
	#[Override]
	public function lookupByWozObjectNummer(string $wozobjectnummer, array $context = []): WozLookupResult {
		if ($wozobjectnummer === '') {
			return new WozLookupResult(lookupStatus: 'INVALID_INPUT', wozObject: [], dormant: false, extras: ['reason' => 'invalid-wozobjectnummer']);
		}

		$baseUrl = $this->mode->setting(integration: 'woz', key: 'baseUrl', default: self::DEFAULT_BASE_URL);

		try {
			$response = $this->fetchHalObject(integration: 'woz', url: rtrim($baseUrl, '/') . '/wozobjecten/' . rawurlencode($wozobjectnummer));

			return $this->objectResult(response: $response, context: $context);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq WOZ object lookup failed',
				['wozobjectnummer' => $wozobjectnummer, 'error' => $e->getMessage(), 'context' => $context]
			);

			return new WozLookupResult(lookupStatus: 'LOOKUP_ERROR', wozObject: [], dormant: false, extras: ['reason' => 'transport-error']);
		}//end try
	}//end lookupByWozObjectNummer()

	/**
	 * The result of an object lookup's answer.
	 *
	 * A 404 and an answer without an object are NOT_FOUND; any other status
	 * outside 2xx is a LOOKUP_ERROR.
	 *
	 * @param IResponse            $response The answer.
	 * @param array<string, mixed> $context  Caller context for the log.
	 *
	 * @return WozLookupResult
	 */
	private function objectResult(IResponse $response, array $context): WozLookupResult {
		return $this->resultOf(
			outcome: $this->halObjectOutcome(response: $response, integration: 'woz', objectKey: 'wozObject', context: $context)
		);
	}//end objectResult()
}//end class
