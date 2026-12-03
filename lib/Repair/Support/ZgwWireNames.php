<?php

/**
 * ZgwWireNames: the ZGW field names the English vocabulary translation renamed by mistake.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zgw-api-mapping/spec.md#requirement-bidirectional-mapping-must-support-both-inbound-and-outbound-transformations
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair\Support;

/**
 * The ZGW side of a mapping speaks the ZGW standard's own (Dutch) field names.
 *
 * The Dutch-to-English vocabulary translation (#832) was meant for dossiq's
 * own schema properties, the right-hand side of an outbound mapping. It also
 * renamed the left-hand side, the names a ZGW client reads and filters on:
 * a zaak came out with `caseType`, `notes`, `registrationDate` and `endDate`
 * instead of `zaaktype`, `toelichting`, `registratiedatum` and `einddatum`, and
 * `?zaaktype=` filtered nothing. Each name here is what the resource's own
 * reverse mapping already reads, so the two directions agree again.
 *
 * Keyed by the mapping's `zgwResource`; `property` renames an outbound key and
 * its `nullableFields` entry, `query` renames a list query parameter.
 *
 * @spec openspec/specs/zgw-api-mapping/spec.md#requirement-bidirectional-mapping-must-support-both-inbound-and-outbound-transformations
 */
final class ZgwWireNames {
	/**
	 * Old (translated) name => ZGW name, per resource.
	 *
	 * @var array<string, array{property?: array<string, string>, query?: array<string, string>}>
	 */
	public const RENAMES = [
		'zaak' => [
			'property' => [
				'notes' => 'toelichting',
				'caseType' => 'zaaktype',
				'registrationDate' => 'registratiedatum',
				'endDate' => 'einddatum',
			],
			'query' => ['caseType' => 'zaaktype', 'endDate' => 'einddatum'],
		],
		'result' => ['property' => ['notes' => 'toelichting']],
		'zaakeigenschap' => ['property' => ['value' => 'waarde']],
		'zaakinformatieobject' => ['property' => ['registrationDate' => 'registratiedatum']],
		'klantcontact' => ['property' => ['subject' => 'onderwerp']],
		'caseType' => [
			'property' => [
				'subject' => 'onderwerp',
				'startValidity' => 'beginGeldigheid',
				'endValidity' => 'eindeGeldigheid',
				'extensionPossible' => 'verlengingMogelijk',
				'responsible' => 'verantwoordelijke',
			],
		],
		'statustype' => [
			'property' => ['sequenceNumber' => 'volgnummer', 'caseType' => 'zaaktype'],
			'query' => ['caseType' => 'zaaktype'],
		],
		'resultaattype' => [
			'property' => ['notes' => 'toelichting', 'caseType' => 'zaaktype'],
			'query' => ['caseType' => 'zaaktype'],
		],
		'roltype' => [
			'property' => ['caseType' => 'zaaktype'],
			'query' => ['caseType' => 'zaaktype'],
		],
		'eigenschap' => [
			'property' => ['name' => 'naam', 'notes' => 'toelichting', 'caseType' => 'zaaktype'],
			'query' => ['caseType' => 'zaaktype'],
		],
		'besluittype' => [
			'property' => ['notes' => 'toelichting', 'startValidity' => 'beginGeldigheid', 'endValidity' => 'eindeGeldigheid'],
		],
		'informatieobjecttype' => [
			'property' => ['notes' => 'toelichting', 'startValidity' => 'beginGeldigheid', 'endValidity' => 'eindeGeldigheid'],
		],
		'zaaktypeinformatieobjecttype' => [
			'property' => ['caseType' => 'zaaktype'],
			'query' => ['caseType' => 'zaaktype'],
		],
		'decision' => [
			'property' => [
				'notes' => 'toelichting',
				'date' => 'datum',
				'effectiveDate' => 'ingangsdatum',
				'publicationDate' => 'publicatiedatum',
			],
		],
		'enkelvoudiginformatieobject' => ['property' => ['format' => 'formaat', 'fileName' => 'bestandsnaam']],
		'gebruiksrechten' => ['property' => ['endDate' => 'einddatum']],
		'verzending' => ['property' => ['notes' => 'toelichting', 'receiptDate' => 'ontvangstdatum']],
		'besluitinformatieobject' => [
			'property' => ['decision' => 'besluit'],
			'query' => ['decision' => 'besluit'],
		],
		'kanaal' => ['query' => ['name' => 'naam']],
	];

	/**
	 * A mapping with its ZGW-side names restored; a name already present in its ZGW form is left as it is.
	 *
	 * @param array<string, mixed> $mapping The mapping configuration.
	 *
	 * @return array<string, mixed> The mapping, renamed.
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md#requirement-bidirectional-mapping-must-support-both-inbound-and-outbound-transformations
	 */
	public function restore(array $mapping): array {
		$renames = (self::RENAMES[(string)($mapping['zgwResource'] ?? '')] ?? []);
		$property = ($renames['property'] ?? []);
		$query = ($renames['query'] ?? []);

		if (is_array($mapping['propertyMapping'] ?? null) === true) {
			$mapping['propertyMapping'] = $this->renameKeys(map: $mapping['propertyMapping'], renames: $property);
		}

		if (is_array($mapping['queryParameterMapping'] ?? null) === true) {
			$mapping['queryParameterMapping'] = $this->renameKeys(map: $mapping['queryParameterMapping'], renames: $query);
		}

		if (is_array($mapping['nullableFields'] ?? null) === true) {
			$mapping['nullableFields'] = array_values(
				array_unique(array_map(static fn ($field) => ($property[$field] ?? $field), $mapping['nullableFields']))
			);
		}

		return $mapping;
	}//end restore()

	/**
	 * The map with each old key renamed in place, keeping the order; an old key whose new name is already there is dropped.
	 *
	 * @param array<string, mixed>  $map     The map.
	 * @param array<string, string> $renames Old key => new key.
	 *
	 * @return array<string, mixed> The renamed map.
	 */
	private function renameKeys(array $map, array $renames): array {
		$renamed = [];
		foreach ($map as $key => $value) {
			$new = ($renames[$key] ?? $key);
			if ($new !== $key && array_key_exists($new, $map) === true) {
				continue;
			}

			$renamed[$new] = $value;
		}

		return $renamed;
	}//end renameKeys()
}//end class
