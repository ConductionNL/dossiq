<?php

/**
 * Dossiq DefaultMappingTables.
 *
 * Which setting names each default mapping's source schema, and the identity every sourced mapping starts with.
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zgw-api-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair\Support;

/**
 * Which setting names each default mapping's source schema, and the identity every sourced mapping starts with.
 *
 * @spec openspec/specs/zgw-api-mapping/spec.md
 */
final class DefaultMappingTables {
	/**
	 * The first two properties of every sourced mapping: the record's own url and uuid.
	 *
	 * @var array<string, string>
	 */
	public const RECORD_IDENTITY = [
		'url' => '{{ _baseUrl }}/{{ _uuid }}',
		'uuid' => '{{ _uuid }}',
	];

	/**
	 * Each resource key, in the order its default mapping is written, and the setting that names its source schema (null: no source).
	 *
	 * The mappings themselves are in lib/Settings/zgw_mappings/ ({@see ZgwMappingFiles}). A sourced mapping is stored with
	 * API version 1, enabled, and RECORD_IDENTITY ahead of its own properties.
	 *
	 * @var array<string, string|null>
	 */
	public const SCHEMA_SETTINGS = [
		'catalogus' => 'catalogus_schema',
		'zaak' => 'case_schema',
		'caseType' => 'case_type_schema',
		'status' => 'status_record_schema',
		'statustype' => 'status_type_schema',
		'result' => 'result_schema',
		'resultaattype' => 'result_type_schema',
		'role' => 'role_schema',
		'roltype' => 'role_type_schema',
		'eigenschap' => 'property_definition_schema',
		'decision' => 'decision_schema',
		'besluittype' => 'decision_type_schema',
		'informatieobjecttype' => 'document_type_schema',
		'zaaktypeinformatieobjecttype' => 'zaaktype_informatieobjecttype_schema',
		'enkelvoudiginformatieobject' => 'document_schema',
		'objectinformatieobject' => 'document_link_schema',
		'gebruiksrechten' => 'usage_rights_schema',
		'zaakeigenschap' => 'case_property_schema',
		'zaakinformatieobject' => 'case_document_schema',
		'zaakobject' => 'case_object_schema',
		'klantcontact' => 'customer_contact_schema',
		'besluitinformatieobject' => 'decision_document_schema',
		'verzending' => 'dispatch_schema',
		'applicatie' => null,
		'kanaal' => 'kanaal_schema',
		'abonnement' => 'abonnement_schema',
	];
}//end class
