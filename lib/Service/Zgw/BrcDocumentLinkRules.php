<?php

/**
 * BRC rules for linking a document to a besluit
 *
 * A besluitinformatieobject names an existing document (brc-003), of a type
 * the besluittype allows (brc-008), and gets its relation text (brc-004).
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
 * Create rules of a besluitinformatieobject.
 *
 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
 */
class BrcDocumentLinkRules extends ZgwRulesBase {
	use ReadsLinkedObjects;

	/**
	 * The besluiten decidiq holds, read before the local besluit schema (REQ-BRC-023).
	 *
	 * @var DecidiqDecisionRecords|null
	 */
	private ?DecidiqDecisionRecords $besluitRecords = null;

	/**
	 * Read a besluit in decidiq before the local besluit schema.
	 *
	 * @param DecidiqDecisionRecords|null $records decidiq's besluiten, or null to read the local schema alone.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	public function readDecidiqBesluiten(?DecidiqDecisionRecords $records): void {
		$this->besluitRecords = $records;
	}//end readDecidiqBesluiten()

	/**
	 * Rules for creating a BesluitInformatieObject.
	 *
	 * Implements brc-003, brc-004, brc-008.
	 *
	 * @param array $body The ZGW request body
	 *
	 * @return array The validation result
	 *
	 * @link https://vng-realisatie.github.io/gemma-zaken/standaard/besluiten/
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	public function rulesBesluitinformatieobjectenCreate(array $body): array {
		// Brc-003: Validate informatieobject URL.
		$ioUrl = $body['informatieobject'] ?? '';
		if ($ioUrl !== '' && $this->objectService !== null) {
			$error = $this->validateInformatieobjectUrl(ioUrl: $ioUrl);
			if ($error !== null) {
				return $error;
			}
		}

		// Brc-008: Validate informatieobjecttype in besluittype.informatieobjecttypen.
		// The request speaks ZGW: the besluit URL is `besluit`.
		$decisionUrl = $body['besluit'] ?? '';
		if ($decisionUrl !== '' && $ioUrl !== '' && $this->objectService !== null) {
			$iotError = $this->validateBioInformatieobjecttype(
				decisionUrl: $decisionUrl,
				ioUrl: $ioUrl
			);
			if ($iotError !== null) {
				return $iotError;
			}
		}

		// Brc-004: Set aardRelatieWeergave automatically.
		$body['natureRelationshipDisplay'] = 'Legt vast, omgekeerd: wordt vastgelegd door';

		return $this->isValid(body: $body);
	}//end rulesBesluitinformatieobjectenCreate()

	/**
	 * Validate informatieobjecttype is in besluittype.informatieobjecttypen (brc-008).
	 *
	 * A besluittype that allows no documenttypes refuses every document. An unresolvable besluit,
	 * document or documenttype skips the check.
	 *
	 * @param string $decisionUrl The besluit URL
	 * @param string $ioUrl The informatieobject URL
	 *
	 * @return array|null Validation error, or null if valid
	 */
	private function validateBioInformatieobjecttype(string $decisionUrl, string $ioUrl): ?array {
		if ($this->objectService === null) {
			return null;
		}

		$btData = $this->decisionTypeOf(decisionUrl: $decisionUrl);
		if ($btData === null) {
			return null;
		}

		return $this->documentTypeNotAllowed(btData: $btData, ioUrl: $ioUrl);
	}//end validateBioInformatieobjecttype()

	/**
	 * The besluittype of a besluit.
	 *
	 * @param string $decisionUrl The besluit URL
	 *
	 * @return array|null The besluittype, or null when the besluit or its besluittype is unresolvable.
	 */
	private function decisionTypeOf(string $decisionUrl): ?array {
		// Get the besluit to find its besluittype, then the besluittype.
		$decisionTypeId = $this->decidiqDecisionTypeOf(decisionUrl: $decisionUrl)
			?? ($this->getObjectByUrl(url: $decisionUrl, schemaKey: 'decision_schema')['decisionType'] ?? '');
		if (empty($decisionTypeId) === true) {
			return null;
		}

		return $this->getObjectByUrl(url: $decisionTypeId, schemaKey: 'decision_type_schema');
	}//end decisionTypeOf()

	/**
	 * The besluittype of a besluit decidiq holds, or null when decidiq holds none under the URL's UUID.
	 *
	 * A besluit the BRC writes lands in decidiq (REQ-BRC-022), so brc-008 asks decidiq first.
	 *
	 * @param string $decisionUrl The besluit URL
	 *
	 * @return string|null The besluittype URL, or null to read the local schema
	 *
	 * @throws \Throwable When decidiq's store cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	private function decidiqDecisionTypeOf(string $decisionUrl): ?string {
		$uuid = $this->extractUuid(url: $decisionUrl);
		if ($this->besluitRecords === null || $uuid === null
			|| $this->besluitRecords->readsBeside(mappingConfig: ($this->mappingConfig ?? [])) === false
		) {
			return null;
		}

		// A failed read is not caught: brc-008 then refuses rather than skips (guards refuse when unsure).
		$type = ($this->besluitRecords->find(uuid: $uuid)['decisionType'] ?? null);
		if (is_string($type) === false || $type === '') {
			return null;
		}

		return $type;
	}//end decidiqDecisionTypeOf()

	/**
	 * Validate the document's documenttype against the besluittype's allowed documenttypes.
	 *
	 * @param array  $btData The besluittype.
	 * @param string $ioUrl  The informatieobject URL
	 *
	 * @return array|null Validation error, or null if valid
	 */
	private function documentTypeNotAllowed(array $btData, string $ioUrl): ?array {
		// Get the allowed documentTypes from besluittype.
		$allowedDocTypes = $this->decodeList(value: $btData['documentTypes'] ?? '[]');
		if (empty($allowedDocTypes) === true) {
			return $this->missingInformatieobjecttypeError();
		}

		$docType = $this->getDocumentTypeOfDocument(ioUrl: $ioUrl);
		if ($docType === null) {
			return null;
		}

		if ($this->isAllowedType(docType: $docType, allowedDocTypes: $allowedDocTypes) === true) {
			return null;
		}

		return $this->missingInformatieobjecttypeError();
	}//end documentTypeNotAllowed()

	/**
	 * Whether the documenttype is in the allowed list, by name or by uuid.
	 *
	 * @param array{uuid: string, name: mixed} $docType         The document's documenttype.
	 * @param array                            $allowedDocTypes The besluittype's allowed documenttypes.
	 *
	 * @return bool True when allowed.
	 */
	private function isAllowedType(array $docType, array $allowedDocTypes): bool {
		// Check if the documentType is in the allowed list, by name or by uuid.
		return in_array($docType['name'], $allowedDocTypes, true) === true
			|| in_array($docType['uuid'], $allowedDocTypes, true) === true;
	}//end isAllowedType()

	/**
	 * The documenttype of the document an informatieobject URL points at.
	 *
	 * @param string $ioUrl The informatieobject URL
	 *
	 * @return array{uuid: string, name: mixed}|null The documenttype's uuid and name, or null when
	 *                                               the document or its type cannot be resolved
	 */
	private function getDocumentTypeOfDocument(string $ioUrl): ?array {
		$docTypeId = $this->getObjectByUrl(url: $ioUrl, schemaKey: 'document_schema')['documentType'] ?? '';
		if (empty($docTypeId) === true) {
			return null;
		}

		$docTypeUuid = $this->extractUuid(url: $docTypeId);
		if ($docTypeUuid === null) {
			return null;
		}

		$dtData = $this->findBySchemaKey(uuid: $docTypeUuid, schemaKey: 'document_type_schema');
		if ($dtData === null) {
			return null;
		}

		return ['uuid' => $docTypeUuid, 'name' => $this->textOf(value: ($dtData['name'] ?? ''))];
	}//end getDocumentTypeOfDocument()

	/**
	 * The brc-008 refusal: the document's type is not one the besluittype allows.
	 *
	 * @return array The validation error
	 */
	private function missingInformatieobjecttypeError(): array {
		$detail = 'Het informatieobjecttype van het informatieobject is niet gespecificeerd in '
			.'het besluittype.informatieobjecttypen.';

		return $this->error(
			status: 400,
			detail: $detail,
			invalidParams: [
				$this->fieldError(
					fieldName: 'nonFieldErrors',
					code: 'missing-informatieobjecttype',
					reason: $detail
				),
			]
		);
	}//end missingInformatieobjecttypeError()
}//end class
