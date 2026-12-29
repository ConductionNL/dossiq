<?php

/**
 * BRC rules for what a besluit may not change
 *
 * A besluit keeps its besluittype (brc-001), its identificatie and its
 * verantwoordelijkeOrganisatie (brc-002) for life. A PUT that leaves the last
 * two out gets them from the stored besluit.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 * @link https://vng-realisatie.github.io/gemma-zaken/standaard/besluiten/
 *
 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

use OCA\Dossiq\Service\ZgwRulesBase;

/**
 * Update and patch rules of a besluit.
 *
 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
 */
class BrcImmutabilityRules extends ZgwRulesBase {
	/**
	 * Rules for updating a besluit (PUT /besluiten/v1/besluiten/{uuid}).
	 *
	 * Implements brc-001 and brc-002 immutability.
	 *
	 * @param array $body The ZGW request body
	 * @param array|null $existingObject The existing besluit data
	 *
	 * @return array The validation result
	 *
	 * @link https://vng-realisatie.github.io/gemma-zaken/standaard/besluiten/
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	public function rulesBesluitenUpdate(array $body, ?array $existingObject = null): array {
		$result = $this->rulesBesluitenPatch(body: $body, existingObject: $existingObject);
		if ($result['valid'] === false) {
			return $result;
		}

		// Preserve immutable fields from existing object when omitted in PUT body.
		return $this->preserveImmutableDecisionFields(
			result: $result,
			existingObject: $existingObject
		);
	}//end rulesBesluitenUpdate()

	/**
	 * Rules for patching a besluit (PATCH /besluiten/v1/besluiten/{uuid}).
	 *
	 * @param array $body The ZGW request body
	 * @param array|null $existingObject The existing besluit data
	 *
	 * @return array The validation result
	 *
	 * @see rulesBesluitenUpdate() Same immutability rules apply.
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	public function rulesBesluitenPatch(array $body, ?array $existingObject = null): array {
		$result = $this->isValid(body: $body);

		$result = $this->checkDecisionTypeImmutability(
			result: $result,
			existingObject: $existingObject
		);
		if ($result['valid'] === false) {
			return $result;
		}

		return $this->checkDecisionFieldImmutability(
			result: $result,
			existingObject: $existingObject
		);
	}//end rulesBesluitenPatch()

	/**
	 * Check that besluittype is not changed on update/patch (brc-001).
	 *
	 * @param array $result The current validation result
	 * @param array|null $existingObject The existing object data
	 *
	 * @return array The updated validation result
	 */
	private function checkDecisionTypeImmutability(array $result, ?array $existingObject): array {
		if ($existingObject === null) {
			return $result;
		}

		$newBesluittype = $result['enrichedBody']['besluittype'] ?? null;
		if ($this->replacesType(newType: $newBesluittype, existing: $existingObject['decisionType'] ?? '') === true) {
			return $this->fieldImmutableError(fieldName: 'besluittype');
		}

		return $result;
	}//end checkDecisionTypeImmutability()

	/**
	 * Whether the body names a besluittype other than the stored one.
	 *
	 * @param mixed $newType  The besluittype URL in the body, null when absent
	 * @param mixed $existing The stored besluittype
	 *
	 * @return bool True when the type would change
	 */
	private function replacesType(mixed $newType, mixed $existing): bool {
		if ($newType === null || $existing === '') {
			return false;
		}

		$newUuid = $this->extractUuid(url: $newType);

		return $newUuid !== null && $newUuid !== $existing && $this->extractUuid(url: $existing) !== $newUuid;
	}//end replacesType()

	/**
	 * Check besluit field immutability (brc-002).
	 *
	 * Identificatie and verantwoordelijkeOrganisatie are immutable after creation.
	 *
	 * @param array $result The current validation result
	 * @param array|null $existingObject The existing object data
	 *
	 * @return array The updated validation result
	 */
	private function checkDecisionFieldImmutability(array $result, array|null $existingObject): array {
		if ($existingObject === null) {
			return $result;
		}

		$body = $result['enrichedBody'];

		// Brc-002: identificatie and verantwoordelijkeOrganisatie are immutable.
		$organisation = ($existingObject['responsibleOrganisation'] ?? $existingObject['verantwoordelijkeOrganisatie'] ?? '');
		$stored = ['identificatie' => $this->storedIdentificatie(existing: $existingObject), 'verantwoordelijkeOrganisatie' => $organisation];
		foreach ($stored as $field => $existing) {
			if (isset($body[$field]) === true && $existing !== '' && $body[$field] !== $existing) {
				return $this->fieldImmutableError(fieldName: $field);
			}
		}

		return $result;
	}//end checkDecisionFieldImmutability()

	/**
	 * The identificatie a stored besluit carries: its title or identifier, else its identificatie.
	 *
	 * @param array<string, mixed> $existing The stored besluit.
	 *
	 * @return mixed The identificatie, or ''.
	 */
	private function storedIdentificatie(array $existing): mixed {
		$identificatie = ($existing['title'] ?? $existing['identifier'] ?? '');
		if ($identificatie === '') {
			$identificatie = ($existing['identificatie'] ?? '');
		}

		return $identificatie;
	}//end storedIdentificatie()

	/**
	 * Preserve immutable besluit fields from existing object when omitted in PUT body.
	 *
	 * @param array $result The current validation result
	 * @param array|null $existingObject The existing object data
	 *
	 * @return array The updated validation result with preserved fields
	 */
	private function preserveImmutableDecisionFields(array $result, ?array $existingObject): array {
		if ($existingObject === null) {
			return $result;
		}

		$body = $result['enrichedBody'];

		$body = $this->withIdentificatie(body: $body, existingObject: $existingObject);
		$body = $this->withResponsibleOrganisation(body: $body, existingObject: $existingObject);

		$result['enrichedBody'] = $body;

		return $result;
	}//end preserveImmutableDecisionFields()

	/**
	 * Keep the stored identificatie when the body leaves it out or empty.
	 *
	 * @param array $body           The enriched besluit body.
	 * @param array $existingObject The stored besluit.
	 *
	 * @return array The body.
	 */
	private function withIdentificatie(array $body, array $existingObject): array {
		if (isset($body['identificatie']) === false || $body['identificatie'] === '') {
			$existingId = $existingObject['title'] ?? $existingObject['identifier'] ?? '';
			if ($existingId === '') {
				$existingId = $existingObject['identificatie'] ?? '';
			}

			if ($existingId !== '') {
				$body['identificatie'] = $existingId;
			}
		}

		return $body;
	}//end withIdentificatie()

	/**
	 * Keep the stored verantwoordelijkeOrganisatie when the body leaves it out or empty.
	 *
	 * @param array $body           The enriched besluit body.
	 * @param array $existingObject The stored besluit.
	 *
	 * @return array The body.
	 */
	private function withResponsibleOrganisation(array $body, array $existingObject): array {
		if (isset($body['verantwoordelijkeOrganisatie']) === false
			|| $body['verantwoordelijkeOrganisatie'] === ''
		) {
			$orgKey = 'responsibleOrganisation';
			$orgFallback = 'verantwoordelijkeOrganisatie';
			$existingOrg = $existingObject[$orgKey] ?? $existingObject[$orgFallback] ?? '';
			if ($existingOrg !== '') {
				$body['verantwoordelijkeOrganisatie'] = $existingOrg;
			}
		}

		return $body;
	}//end withResponsibleOrganisation()
}//end class
