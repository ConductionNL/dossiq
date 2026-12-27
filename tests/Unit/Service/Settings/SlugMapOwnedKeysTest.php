<?php

/**
 * Every schema slug maps to a config key the app owns.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/openregister-integration/spec.md#scenario-schema-count-matches-slug-to-config-mapping
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Settings;

use OCA\Dossiq\Service\Settings\ConfigKeys;
use OCA\Dossiq\Service\Settings\SchemaSlugMap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The slug map writes only keys the settings allowlist carries.
 */
#[CoversClass(SchemaSlugMap::class)]
#[CoversClass(ConfigKeys::class)]
class SlugMapOwnedKeysTest extends TestCase {

	/**
	 * Schemas that still lack one of the two annotations. The list only shrinks (ConductionNL/dossiq#10590).
	 *
	 * @var string[]
	 */
	private const UNANNOTATED = [
		'caseIncident',
		'workflowTemplate',
		'automaticAction',
		'beroep',
		'mapLayer',
		'wmsLayer',
		'case-location',
		'obligation',
		'consultation',
		'adviceResponse',
		'advisoryBody',
		'adviesAanvraag',
		'handhavingsactie',
		'lhsMatrix',
		'lhsRecommendation',
		'inspectieChecklist',
		'inspectieRapport',
		'inspectionChecklistTemplate',
		'inspectionChecklistRun',
		'tenant',
		'aiAuditEntry',
		'caseShare',
		'caseFederatedShare',
		'caseFederatedActivity',
		'partnerOrganization',
		'casetransfer',
		'bezwaaradviescommissie',
		'complaint',
		'hearing',
		'complaintDisposition',
		'complaintCategory',
		'tenantConfiguration',
		'tenantQuota',
		'tenantUser',
		'tenantMandate',
		'tenantBillingEvent',
		'supplier',
		'supplierUser',
		'supplierTender',
		'supplierContract',
		'caseSupplierInvoice',
		'caseBerichtenboxMessage',
		'supplierMessage',
		'supplierKpi',
		'tenantOnboardingTask',
		'emailTemplate',
		'adviceRequest',
		'checklistItem',
		'inspectionChecklist',
		'inspectionResult',
		'lhsMatrixCell',
		'caseCustody',
		'caseTakeover',
	];

	/**
	 * One case per slug of the map.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function slugs(): array {
		$cases = [];
		foreach (SchemaSlugMap::SLUG_TO_CONFIG_KEY as $slug => $key) {
			$cases[$slug] = [(string) $slug, $key];
		}

		return $cases;
	}//end slugs()

	/**
	 * A slug's key is in ConfigKeys::ALL, so the settings read and write it.
	 *
	 * @param string $slug The schema slug.
	 * @param string $key  The config key it maps to.
	 *
	 * @return void
	 */
	#[DataProvider('slugs')]
	public function testEverySlugMapsToAnOwnedConfigKey(string $slug, string $key): void {
		$this->assertContains(needle: $key, haystack: ConfigKeys::ALL, message: "slug {$slug} maps to {$key}, which ConfigKeys::ALL does not own");
	}//end testEverySlugMapsToAnOwnedConfigKey()

	/**
	 * The case schema requires title and caseType only, and the register has no task schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#scenario-schema-defines-required-properties-for-case
	 */
	public function testCaseSchemaRequiresTitleAndCaseTypeAndNoTaskSchemaExists(): void {
		$register = json_decode((string) file_get_contents(__DIR__ . '/../../../../lib/Settings/dossiq_register.json'), true, 512, JSON_THROW_ON_ERROR);
		$schemas  = $register['components']['schemas'];

		$this->assertSame(expected: ['title', 'caseType'], actual: $schemas['case']['required']);
		$this->assertArrayNotHasKey(key: 'task', array: $schemas);
	}//end testCaseSchemaRequiresTitleAndCaseTypeAndNoTaskSchemaExists()

	/**
	 * Every schema carries x-schema-org and x-zgw-equivalent, except the recorded gaps.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#scenario-all-schemas-include-type-annotations
	 */
	public function testEverySchemaIsAnnotatedExceptTheRecordedGaps(): void {
		$schemas = $this->schemas();
		$bare    = [];
		foreach ($schemas as $name => $schema) {
			if (isset($schema['x-schema-org'], $schema['x-zgw-equivalent']) === false) {
				$bare[] = (string) $name;
			}
		}

		$this->assertEqualsCanonicalizing(expected: self::UNANNOTATED, actual: $bare, message: 'annotate a schema and remove it from UNANNOTATED');
	}//end testEverySchemaIsAnnotatedExceptTheRecordedGaps()

	/**
	 * The register's schemas.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function schemas(): array {
		$register = json_decode((string) file_get_contents(__DIR__ . '/../../../../lib/Settings/dossiq_register.json'), true, 512, JSON_THROW_ON_ERROR);

		return $register['components']['schemas'];
	}//end schemas()
}//end class
