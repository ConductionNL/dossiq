<?php

/**
 * Dossiq IntegriqBrkAdapter.
 *
 * Looks up BRK parcels through integriq's BRK property source.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\External\Brk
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

namespace OCA\Dossiq\Service\External\Brk;

use OCA\Dossiq\Service\External\Integriq\IntegriqRecordSource;
use Override;

/**
 * The BRK adapter for the test and live tiers. Integriq's BRK property source
 * talks to the Kadaster; this adapter validates the aanduiding, asks
 * integriq, and maps the records it returns. It holds no HTTP client.
 *
 * Integriq searches on municipality code, section and parcel number. An
 * appartementsrecht volgnummer narrows the records integriq finds.
 *
 * @spec openspec/changes/outside-clients-to-integriq/specs/outside-clients-to-integriq/spec.md#requirement-registry-lookups-go-through-integriq
 */
class IntegriqBrkAdapter implements BrkAdapterInterface {
	public const SOURCE = 'PropertySource\\Provider\\BrkPropertySource';

	/**
	 * The shape each aanduiding part must match, with its INVALID_INPUT reason, in checking order.
	 */
	private const PART_PATTERNS = [
		'kadastraleGemeenteCode' => ['/^[A-Z]{3}[0-9]{2}$/', 'invalid-gemeentecode'],
		'sectie' => ['/^[A-Z]{1,2}$/', 'invalid-sectie'],
		'perceelnummer' => ['/^[0-9]{1,5}$/', 'invalid-perceelnummer'],
		'appartementsrechtVolgnummer' => ['/^A[0-9]{1,4}$/', 'invalid-volgnummer'],
	];

	/**
	 * Constructor.
	 *
	 * @param IntegriqRecordSource $source The integriq record source.
	 * @param BrkResponseMapper    $mapper Maps a Kadaster record to dossiq's parcel shape.
	 */
	public function __construct(
		private readonly IntegriqRecordSource $source,
		private readonly BrkResponseMapper $mapper,
	) {
	}//end __construct()

	/**
	 * Asks integriq for the parcels an aanduiding names and maps what it finds.
	 *
	 * @param string              $municipalityCode Code such as ASD04.
	 * @param string              $section          One or two letters.
	 * @param string              $perceelnummer    Up to five digits.
	 * @param string|null         $sequenceNumber   An apartment right such as A2, or null.
	 * @param array<string,mixed> $context          Unused here; kept for the interface.
	 *
	 * @return BrkLookupResult FOUND, NOT_FOUND, INVALID_INPUT or LOOKUP_ERROR.
	 *
	 * @spec openspec/changes/outside-clients-to-integriq/specs/outside-clients-to-integriq/spec.md#requirement-registry-lookups-go-through-integriq
	 */
	#[Override]
	public function lookupByKadastraleAanduiding(
		string $municipalityCode, string $section, string $perceelnummer,
		?string $sequenceNumber=null, array $context=[]
	): BrkLookupResult {
		$parts  = self::parts(aanduiding: [$municipalityCode, $section, $perceelnummer], sequenceNumber: $sequenceNumber);
		$reason = self::invalidReason(parts: $parts);
		if ($reason !== null) {
			return new BrkLookupResult(lookupStatus: 'INVALID_INPUT', parcel: [], dormant: false, extras: ['reason' => $reason]);
		}

		$records = $this->source->search(
			source: self::SOURCE,
			query: $parts['kadastraleGemeenteCode'] . ' ' . $parts['sectie'] . ' ' . $parts['perceelnummer']
		);

		return $this->found(records: $records, sequenceNumber: $parts['appartementsrechtVolgnummer'] ?? null);
	}//end lookupByKadastraleAanduiding()

	/**
	 * The aanduiding's parts, upper-cased, with the volgnummer only when one is given.
	 *
	 * @param array{0:string,1:string,2:string} $aanduiding     Code, section and parcel number.
	 * @param string|null                       $sequenceNumber The volgnummer, or null.
	 *
	 * @return array<string,string> The parts by query field.
	 */
	private static function parts(array $aanduiding, ?string $sequenceNumber): array {
		$parts = [
			'kadastraleGemeenteCode' => strtoupper($aanduiding[0]),
			'sectie' => strtoupper($aanduiding[1]),
			'perceelnummer' => $aanduiding[2],
		];
		if ($sequenceNumber !== null && $sequenceNumber !== '') {
			$parts['appartementsrechtVolgnummer'] = strtoupper($sequenceNumber);
		}

		return $parts;
	}//end parts()

	/**
	 * The INVALID_INPUT reason of the first part with the wrong shape, or null.
	 *
	 * @param array<string,string> $parts The parts by query field.
	 *
	 * @return string|null The reason.
	 */
	private static function invalidReason(array $parts): ?string {
		foreach (self::PART_PATTERNS as $key => [$pattern, $reason]) {
			if (isset($parts[$key]) === true && preg_match($pattern, $parts[$key]) !== 1) {
				return $reason;
			}
		}

		return null;
	}//end invalidReason()

	/**
	 * The result of a search integriq answered, or could not answer.
	 *
	 * @param array<int,array<string,mixed>>|string $records        The records, or the reason.
	 * @param string|null                           $sequenceNumber The asked volgnummer.
	 *
	 * @return BrkLookupResult The lookup outcome.
	 */
	private function found(array|string $records, ?string $sequenceNumber): BrkLookupResult {
		if (is_string($records) === true) {
			return self::error(reason: $records);
		}

		$matches = $this->narrowed(matches: $this->mapper->mapMany(rawList: $records), sequenceNumber: $sequenceNumber);
		if ($matches === []) {
			return new BrkLookupResult(lookupStatus: 'NOT_FOUND', parcel: [], dormant: false);
		}

		return new BrkLookupResult(
			lookupStatus: 'FOUND',
			parcel: $matches[0],
			dormant: false,
			extras: ['tier' => 'integriq', 'count' => count($matches), 'matches' => $matches]
		);
	}//end found()

	/**
	 * Look up a parcel by its Kadaster identificatie, through integriq.
	 *
	 * @param string              $id      The identificatie.
	 * @param array<string,mixed> $context Optional context.
	 *
	 * @return BrkLookupResult The lookup outcome.
	 *
	 * @spec openspec/changes/outside-clients-to-integriq/specs/outside-clients-to-integriq/spec.md#requirement-registry-lookups-go-through-integriq
	 */
	#[Override]
	public function lookupObject(string $id, array $context = []): BrkLookupResult {
		if ($id === '') {
			return new BrkLookupResult(lookupStatus: 'INVALID_INPUT', parcel: [], dormant: false, extras: ['reason' => 'invalid-id']);
		}

		return $this->objectResult(record: $this->source->record(source: self::SOURCE, identifier: $id));
	}//end lookupObject()

	/**
	 * The result of an object read integriq answered, or could not answer.
	 *
	 * @param array<string,mixed>|string $record The record, or the reason.
	 *
	 * @return BrkLookupResult FOUND, NOT_FOUND for an empty record, or LOOKUP_ERROR.
	 */
	private function objectResult(array|string $record): BrkLookupResult {
		if (is_string($record) === true) {
			return self::error(reason: $record);
		}

		if ($record === []) {
			return new BrkLookupResult(lookupStatus: 'NOT_FOUND', parcel: [], dormant: false);
		}

		return new BrkLookupResult(lookupStatus: 'FOUND', parcel: $this->mapper->map($record), dormant: false, extras: ['tier' => 'integriq']);
	}//end objectResult()

	/**
	 * The matches that carry the asked volgnummer, or all of them when none was asked.
	 *
	 * @param array<int,array<string,mixed>> $matches        The mapped parcels.
	 * @param string|null                    $sequenceNumber The asked volgnummer.
	 *
	 * @return array<int,array<string,mixed>> The matches that remain.
	 */
	private function narrowed(array $matches, ?string $sequenceNumber): array {
		if ($sequenceNumber === null) {
			return $matches;
		}

		return array_values(
			array_filter(
				$matches,
				static fn (array $parcel): bool => strtoupper((string)($parcel['appartementsrechtVolgnummer'] ?? '')) === $sequenceNumber
			)
		);
	}//end narrowed()

	/**
	 * The result for a lookup integriq could not answer.
	 *
	 * @param string $reason Why there is no answer.
	 *
	 * @return BrkLookupResult The LOOKUP_ERROR result.
	 */
	private static function error(string $reason): BrkLookupResult {
		return new BrkLookupResult(lookupStatus: 'LOOKUP_ERROR', parcel: [], dormant: false, extras: ['reason' => $reason]);
	}//end error()
}//end class
