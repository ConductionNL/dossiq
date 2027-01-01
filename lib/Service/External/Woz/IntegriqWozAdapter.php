<?php

/**
 * Dossiq IntegriqWozAdapter.
 *
 * Looks up WOZ objects through integriq's WOZ property source.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\External\Woz
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\External\Woz;

use OCA\Dossiq\Service\External\Integriq\IntegriqRecordSource;
use Override;

/**
 * The WOZ adapter for the test and live tiers. Integriq's WOZ property source
 * talks to WOZ Bevragen; this adapter validates the input, asks integriq and
 * maps the records it returns. It holds no HTTP client.
 *
 * @spec openspec/changes/outside-clients-to-integriq/specs/outside-clients-to-integriq/spec.md#requirement-registry-lookups-go-through-integriq
 */
class IntegriqWozAdapter implements WozAdapterInterface {
	public const SOURCE = 'PropertySource\\Provider\\WozPropertySource';

	private const POSTCODE_PATTERN = '/^[1-9][0-9]{3}[A-Z]{2}$/';

	/**
	 * Constructor.
	 *
	 * @param IntegriqRecordSource $source The integriq record source.
	 * @param WozResponseMapper    $mapper Maps a WOZ record to dossiq's WOZ object shape.
	 */
	public function __construct(
		private readonly IntegriqRecordSource $source,
		private readonly WozResponseMapper $mapper,
	) {
	}//end __construct()

	/**
	 * Asks integriq for the WOZ objects at an address and maps what it finds.
	 *
	 * @param string              $postcode    Such as 3904 JB; the space is optional.
	 * @param string              $houseNumber Digits only.
	 * @param string|null         $huisletter  A house letter such as a, or null.
	 * @param string|null         $toevoeging  An addition such as 2, or null.
	 * @param array<string,mixed> $context     Unused here; kept for the interface.
	 *
	 * @return WozLookupResult FOUND, NOT_FOUND, INVALID_INPUT or LOOKUP_ERROR.
	 *
	 * @spec openspec/changes/outside-clients-to-integriq/specs/outside-clients-to-integriq/spec.md#requirement-registry-lookups-go-through-integriq
	 */
	#[Override]
	public function lookupAddress(
		string $postcode, string $houseNumber,
		?string $huisletter=null, ?string $toevoeging=null, array $context=[]
	): WozLookupResult {
		$postcode = strtoupper(str_replace(' ', '', $postcode));
		$reason   = self::invalidAddress(postcode: $postcode, houseNumber: $houseNumber);
		if ($reason !== null) {
			return self::invalid(reason: $reason);
		}

		$query = $postcode . ' ' . $houseNumber . strtoupper((string)$huisletter);
		if ($toevoeging !== null && $toevoeging !== '') {
			$query .= '-' . strtoupper($toevoeging);
		}

		return $this->found(records: $this->source->search(source: self::SOURCE, query: $query));
	}//end lookupAddress()

	/**
	 * The INVALID_INPUT reason of an address with the wrong shape, or null.
	 *
	 * @param string $postcode    The normalised postcode.
	 * @param string $houseNumber The house number.
	 *
	 * @return string|null The reason.
	 */
	private static function invalidAddress(string $postcode, string $houseNumber): ?string {
		if (preg_match(self::POSTCODE_PATTERN, $postcode) !== 1) {
			return 'invalid-postcode';
		}

		if ($houseNumber === '' || ctype_digit($houseNumber) === false) {
			return 'invalid-huisnummer';
		}

		return null;
	}//end invalidAddress()

	/**
	 * Look up WOZ objects by BAG nummeraanduiding, through integriq.
	 *
	 * @param string              $addressDesignationId The nummeraanduiding identification.
	 * @param array<string,mixed> $context              Optional context.
	 *
	 * @return WozLookupResult The lookup outcome.
	 *
	 * @spec openspec/changes/outside-clients-to-integriq/specs/outside-clients-to-integriq/spec.md#requirement-registry-lookups-go-through-integriq
	 */
	#[Override]
	public function lookupByNummeraanduiding(string $addressDesignationId, array $context = []): WozLookupResult {
		if ($addressDesignationId === '') {
			return self::invalid(reason: 'invalid-nummeraanduiding-id');
		}

		return $this->found(records: $this->source->search(source: self::SOURCE, query: $addressDesignationId));
	}//end lookupByNummeraanduiding()

	/**
	 * Look up one WOZ object by its number, through integriq.
	 *
	 * @param string              $wozobjectnummer The WOZ object number.
	 * @param array<string,mixed> $context         Optional context.
	 *
	 * @return WozLookupResult The lookup outcome.
	 *
	 * @spec openspec/changes/outside-clients-to-integriq/specs/outside-clients-to-integriq/spec.md#requirement-registry-lookups-go-through-integriq
	 */
	#[Override]
	public function lookupByWozObjectNummer(string $wozobjectnummer, array $context = []): WozLookupResult {
		if ($wozobjectnummer === '') {
			return self::invalid(reason: 'invalid-wozobjectnummer');
		}

		$record = $this->source->record(source: self::SOURCE, identifier: $wozobjectnummer);
		if (is_string($record) === true) {
			return self::error(reason: $record);
		}

		if ($record === []) {
			return new WozLookupResult(lookupStatus: 'NOT_FOUND', wozObject: [], dormant: false);
		}

		return new WozLookupResult(lookupStatus: 'FOUND', wozObject: $this->mapper->map($record), dormant: false, extras: ['tier' => 'integriq']);
	}//end lookupByWozObjectNummer()

	/**
	 * The result of a search integriq answered, or could not answer.
	 *
	 * @param array<int,array<string,mixed>>|string $records The records, or the reason.
	 *
	 * @return WozLookupResult The lookup outcome.
	 */
	private function found(array|string $records): WozLookupResult {
		if (is_string($records) === true) {
			return self::error(reason: $records);
		}

		if ($records === []) {
			return new WozLookupResult(lookupStatus: 'NOT_FOUND', wozObject: [], dormant: false);
		}

		$matches = $this->mapper->mapMany(rawList: $records);

		return new WozLookupResult(
			lookupStatus: 'FOUND',
			wozObject: $matches[0],
			dormant: false,
			extras: ['tier' => 'integriq', 'count' => count($matches), 'matches' => $matches]
		);
	}//end found()

	/**
	 * An INVALID_INPUT result.
	 *
	 * @param string $reason The reason.
	 *
	 * @return WozLookupResult The result.
	 */
	private static function invalid(string $reason): WozLookupResult {
		return new WozLookupResult(lookupStatus: 'INVALID_INPUT', wozObject: [], dormant: false, extras: ['reason' => $reason]);
	}//end invalid()

	/**
	 * The result for a lookup integriq could not answer.
	 *
	 * @param string $reason Why there is no answer.
	 *
	 * @return WozLookupResult The LOOKUP_ERROR result.
	 */
	private static function error(string $reason): WozLookupResult {
		return new WozLookupResult(lookupStatus: 'LOOKUP_ERROR', wozObject: [], dormant: false, extras: ['reason' => $reason]);
	}//end error()
}//end class
