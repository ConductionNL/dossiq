<?php

/**
 * Dossiq ZGW ZRC ZaakInformatieObject rules.
 *
 * The Zaken API rules for the zaakinformatieobjecten sub-resource — the
 * document↔zaak relation — split out of ZgwZrcRulesService. That service owns
 * the zaak itself and its statussen/resultaten/rollen/eigenschappen; this one
 * owns the one sub-resource whose rules reach across into the Documenten and
 * Catalogi registers, and whose fields are immutable after creation.
 *
 * Business rules implemented:
 *
 * - zrc-003: Valideren informatieobject op ZaakInformatieObject
 * - zrc-004: Zetten relatieinformatie op ZaakInformatieObject; zaak en
 *            informatieobject zijn onveranderlijk na aanmaken
 * - zrc-017: Valideren informatieobjecttype bij Zaak.zaaktype
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 * @link https://vng-realisatie.github.io/gemma-zaken/standaard/zaken/
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

use OCA\Dossiq\Service\ZgwRulesBase;

/**
 * ZRC zaakinformatieobjecten validation and enrichment.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
 */
class ZgwZrcZaakinformatieobjectRules extends ZgwRulesBase {
	/**
	 * Rules for creating a ZaakInformatieObject (POST /zaken/v1/zaakinformatieobjecten).
	 *
	 * Implements:
	 * - zrc-003: Validate informatieobject URL exists.
	 * - zrc-004: Set aardRelatieWeergave and registratiedatum.
	 * - zrc-017: Validate informatieobjecttype belongs to Zaak.zaaktype.
	 *
	 * @param array $body The ZGW request body
	 *
	 * @return array The validation result
	 *
	 * @link https://vng-realisatie.github.io/gemma-zaken/standaard/zaken/
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function rulesZaakinformatieobjectenCreate(array $body): array {
		$error = $this->urlRefusal(ioUrl: $body['informatieobject'] ?? '', caseUrl: ($body['zaak'] ?? ($body['case'] ?? '')));
		if ($error !== null) {
			return $error;
		}

		// Zrc-004: Set aardRelatieWeergave and registratiedatum.
		$body['natureRelationshipDisplay'] = 'Hoort bij, omgekeerd: kent';
		$body['registrationDate'] = date('Y-m-d');

		return $this->isValid(body: $body);
	}//end rulesZaakinformatieobjectenCreate()

	/**
	 * The refusal for the informatieobject URL (zrc-003) or its type against the zaak's zaaktype (zrc-017).
	 *
	 * @param string $ioUrl   The informatieobject URL from the body, '' when absent
	 * @param string $caseUrl The zaak URL from the body, '' when absent
	 *
	 * @return array|null The refusal, or null when both checks pass or do not apply
	 */
	private function urlRefusal(string $ioUrl, string $caseUrl): ?array {
		if ($ioUrl === '') {
			return null;
		}

		$error = $this->validateInformatieobjectUrl(ioUrl: $ioUrl);
		if ($error === null && $caseUrl !== '' && $this->objectService !== null) {
			$error = $this->validateZioInformatieobjecttype(caseUrl: $caseUrl, ioUrl: $ioUrl);
		}

		return $error;
	}//end urlRefusal()

	/**
	 * Rules for updating a ZaakInformatieObject (PUT).
	 *
	 * Implements:
	 * - zrc-004: Zaak and informatieobject fields are immutable; aardRelatieWeergave is fixed.
	 *
	 * @param array $body The ZGW request body
	 * @param array|null $existingObject The existing ZIO data
	 *
	 * @return array The validation result
	 *
	 * @link https://vng-realisatie.github.io/gemma-zaken/standaard/zaken/
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function rulesZaakinformatieobjectenUpdate(array $body, ?array $existingObject = null): array {
		$result = $this->checkZioImmutability(result: $this->isValid(body: $body), existingObject: $existingObject);
		if ($result['valid'] === false) {
			return $result;
		}

		$body = $result['enrichedBody'];
		$body['natureRelationshipDisplay'] = 'Hoort bij, omgekeerd: kent';

		return $this->isValid(body: $body);
	}//end rulesZaakinformatieobjectenUpdate()

	/**
	 * Rules for patching a ZaakInformatieObject (PATCH).
	 *
	 * @param array $body The ZGW request body
	 * @param array|null $existingObject The existing ZIO data
	 *
	 * @return array The validation result
	 *
	 * @see rulesZaakinformatieobjectenUpdate() Same immutability rules apply.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function rulesZaakinformatieobjectenPatch(array $body, ?array $existingObject = null): array {
		return $this->rulesZaakinformatieobjectenUpdate(body: $body, existingObject: $existingObject);
	}//end rulesZaakinformatieobjectenPatch()

	/**
	 * Validate ZIO informatieobjecttype belongs to zaak's zaaktype (zrc-017).
	 *
	 * The informatieobjecttype of the linked informatieobject must appear
	 * in Zaak.zaaktype.informatieobjecttypen.
	 *
	 * @param string $caseUrl The zaak URL
	 * @param string $ioUrl The informatieobject URL
	 *
	 * @return array|null Validation error, or null if valid
	 *
	 * @link https://vng-realisatie.github.io/gemma-zaken/standaard/zaken/
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function validateZioInformatieobjecttype(string $caseUrl, string $ioUrl): ?array {
		$types = $this->typesOf(caseUrl: $caseUrl, ioUrl: $ioUrl);
		if ($types === null) {
			return null;
		}

		// Check if a ZaakType-InformatieObjectType record links this zaaktype
		// to the document's informatieobjecttype.
		if ($this->isCaseTypeInformatieobjecttypeMissing(zaaktypeUuid: $types['zaaktype'], docTypeUuid: $types['informatieobjecttype']) === false) {
			return null;
		}

		$detail = 'Het informatieobjecttype van het informatieobject hoort niet bij het zaaktype van de zaak.';
		return $this->error(
			status: 400,
			detail: $detail,
			invalidParams: [$this->fieldError(fieldName: 'nonFieldErrors', code: 'missing-zaaktype-informatieobjecttype-relation', reason: $detail)]
		);
	}//end validateZioInformatieobjecttype()

	/**
	 * The zaak's zaaktype and the document's informatieobjecttype, as uuids; null when either cannot be read.
	 *
	 * @param string $caseUrl The zaak URL
	 * @param string $ioUrl   The informatieobject URL
	 *
	 * @return array{zaaktype: string, informatieobjecttype: string}|null The two types
	 */
	private function typesOf(string $caseUrl, string $ioUrl): ?array {
		$docTypeId = $this->resolveDocumentTypeId(ioUrl: $ioUrl);
		if ($docTypeId === null) {
			return null;
		}

		$zaaktypeUuid = $this->resolveCaseTypeUuid(caseUrl: $caseUrl);
		$docTypeUuid  = $this->extractUuid(url: $docTypeId);
		if ($zaaktypeUuid === null || $docTypeUuid === null) {
			return null;
		}

		return ['zaaktype' => $zaaktypeUuid, 'informatieobjecttype' => $docTypeUuid];
	}//end typesOf()

	/**
	 * Resolve the informatieobjecttype reference carried by an informatieobject.
	 *
	 * @param string $ioUrl The informatieobject URL
	 *
	 * @return string|null The raw documentType reference, or null if unresolvable
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function resolveDocumentTypeId(string $ioUrl): ?string {
		$ioUuid = $this->extractUuid(url: $ioUrl);
		if ($ioUuid === null) {
			return null;
		}

		$ioData = $this->findBySchemaKey(uuid: $ioUuid, schemaKey: 'document_schema');
		if ($ioData === null) {
			return null;
		}

		$docTypeId = $ioData['documentType'] ?? '';
		if (empty($docTypeId) === true) {
			return null;
		}

		return (string)$docTypeId;
	}//end resolveDocumentTypeId()

	/**
	 * Resolve the zaaktype UUID a zaak is registered under.
	 *
	 * @param string $caseUrl The zaak URL
	 *
	 * @return string|null The zaaktype UUID, or null if unresolvable
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function resolveCaseTypeUuid(string $caseUrl): ?string {
		$zaakUuid = $this->extractUuid(url: $caseUrl);
		if ($zaakUuid === null) {
			return null;
		}

		$caseData = $this->findBySchemaKey(uuid: $zaakUuid, schemaKey: 'case_schema');
		if ($caseData === null) {
			return null;
		}

		$caseTypeId = $caseData['caseType'] ?? '';
		return $this->extractUuid(url: (string)$caseTypeId);
	}//end resolveCaseTypeUuid()

	/**
	 * Check whether the ZaakType-InformatieObjectType link is provably absent (zrc-017).
	 *
	 * Returns true only when a lookup actually ran and found nothing. An
	 * unconfigured register/schema or a failing query is "not established",
	 * not "absent", and yields false so the caller raises no error — an
	 * unavailable lookup must never be reported to the client as a rule breach.
	 *
	 * @param string $zaaktypeUuid The zaaktype UUID
	 * @param string $docTypeUuid The informatieobjecttype UUID
	 *
	 * @return bool True when the link is provably missing
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function isCaseTypeInformatieobjecttypeMissing(string $zaaktypeUuid, string $docTypeUuid): bool {
		$ziotSchemaId = $this->settingsService->getConfigValue(key: 'zaaktype_informatieobjecttype_schema');
		$register = $this->settingsService->getConfigValue(key: 'register');
		if ($ziotSchemaId === '' || $register === '') {
			return false;
		}

		try {
			return $this->ziotExists(link: ['caseType' => $zaaktypeUuid, 'informatieobjecttype' => $docTypeUuid], scope: [$register, $ziotSchemaId]) === false;
		} catch (\Throwable $e) {
			return false;
		}
	}//end isZaaktypeInformatieobjecttypeMissing()

	/**
	 * Whether a zaaktype-informatieobjecttype link exists.
	 *
	 * @param array{caseType: string, informatieobjecttype: string} $link  The zaaktype and the document type
	 * @param array{0: string, 1: string}                           $scope The register and the schema of the links
	 *
	 * @return bool True when a link is stored
	 *
	 * @throws \Throwable When the search fails
	 */
	private function ziotExists(array $link, array $scope): bool {
		$query = $this->objectService->buildSearchQuery(requestParams: $link + ['_limit' => 1], register: $scope[0], schema: $scope[1]);
		$result = $this->objectService->searchObjectsPaginated(query: $query);

		return empty($result['results'] ?? []) === false;
	}//end ziotExists()

	/**
	 * Check ZaakInformatieObject field immutability (zrc-004).
	 *
	 * Zaak and informatieobject fields are immutable after creation.
	 *
	 * @param array $result The current validation result
	 * @param array|null $existingObject The existing object data
	 *
	 * @return array The updated validation result
	 *
	 * @link https://vng-realisatie.github.io/gemma-zaken/standaard/zaken/
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function checkZioImmutability(array $result, ?array $existingObject): array {
		if ($existingObject === null) {
			return $result;
		}

		$body = $result['enrichedBody'];

		// Zrc-004: zaak is immutable. The request speaks ZGW (`zaak`); the stored row says `case`.
		$sides = ['body' => $body, 'existing' => $existingObject];
		$caseChanged = $this->isRelationFieldChanged(sides: $sides, relation: ['field' => 'zaak', 'storedKey' => 'case']);
		if ($caseChanged === true) {
			return $this->fieldImmutableError(fieldName: 'zaak');
		}

		// Zrc-004: informatieobject is immutable.
		$ioChanged = $this->isRelationFieldChanged(sides: $sides, relation: ['field' => 'informatieobject', 'storedKey' => 'document']);
		if ($ioChanged === true) {
			return $this->fieldImmutableError(fieldName: 'informatieobject');
		}

		return $result;
	}//end checkZioImmutability()

	/**
	 * Check whether a request body changes an immutable relation field (zrc-004).
	 *
	 * The stored object may carry the relation under the dossiq-side key
	 * ($storedKey) or under the ZGW field name, so both are consulted in that
	 * order. Both sides are reduced to a UUID before comparing, so the same
	 * relation expressed as a bare UUID and as a full URL is not a change.
	 * An unresolvable UUID on either side is not treated as a change.
	 *
	 * @param array{body: array, existing: array} $sides The request body and the stored object data
	 * @param array{field: string, storedKey: string} $relation The ZGW field name in the body and the dossiq-side
	 *                                                          key on the stored object
	 *
	 * @return bool True when the field is present and points at a different object
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function isRelationFieldChanged(array $sides, array $relation): bool {
		['body' => $body, 'existing' => $existingObject] = $sides;
		['field' => $field, 'storedKey' => $storedKey] = $relation;
		if (isset($body[$field]) === false) {
			return false;
		}

		$existing = $existingObject[$storedKey] ?? ($existingObject[$field] ?? '');
		$newUuid = $this->extractUuid(url: $body[$field]);

		$existingId = $existing;
		if (is_string($existing) === true) {
			$existingId = $this->extractUuid(url: $existing);
		}

		return ($existingId !== null && $newUuid !== null && $newUuid !== $existingId);
	}//end isRelationFieldChanged()
}//end class
