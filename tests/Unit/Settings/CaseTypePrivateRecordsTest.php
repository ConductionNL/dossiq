<?php

/**
 * Case Type Private Records Test
 *
 * Every record a seeded case type keeps private to the case
 * (`reviewerAccess.records`) must have a schema that is private and declares
 * no `x-openregister-hierarchy`, read from the merged register the importer
 * reads. A record listed there whose schema reads for every authenticated
 * user is not private at all, and a hierarchy that points at another schema
 * makes OpenRegister refuse the whole schema at import
 * (`hierarchy.foreign-reference`). And the other way round: a private schema
 * no case type lists is never reconciled, so nobody but its owner reads it.
 *
 * Generic over every case type (decision 182); the Woo request type is the
 * first that lists records (woo-review-triage REQ-WRT-006).
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/woo-review-triage/spec.md#requirement-a-woo-request-is-an-authorisation-container-req-wrt-006
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use OCA\Dossiq\Service\Settings\SchemaSlugMap;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class CaseTypePrivateRecordsTest extends TestCase {

	/**
	 * The merged register.
	 *
	 * @var array<string, mixed>
	 */
	private array $merged = [];

	protected function setUp(): void {
		parent::setUp();
		$settings = dirname(__DIR__, 3) . '/lib/Settings';
		$base = json_decode((string)file_get_contents($settings . '/dossiq_register.json'), true);
		[$this->merged] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $settings . '/register.d');
	}//end setUp()

	/**
	 * The schema slugs every seeded case type lists under `reviewerAccess.records`, per case type slug.
	 *
	 * @return array<string, list<string>>
	 */
	private function privateRecordSchemas(): array {
		$slugByKey = array_flip(SchemaSlugMap::SLUG_TO_CONFIG_KEY);
		$out = [];
		foreach (($this->merged['components']['objects'] ?? []) as $object) {
			if (($object['@self']['schema'] ?? '') !== 'caseType') {
				continue;
			}

			foreach ((array)($object['reviewerAccess']['records'] ?? []) as $record) {
				$key = (string)($record['schemaKey'] ?? '');
				self::assertArrayHasKey($key, $slugByKey, 'reviewerAccess names a schema setting no schema answers to: ' . $key);
				$out[(string)($object['@self']['slug'] ?? '?')][] = $slugByKey[$key];
			}
		}

		return $out;
	}//end privateRecordSchemas()

	/**
	 * Every listed record's schema is private and declares no hierarchy.
	 *
	 * @return void
	 */
	public function testEveryPrivateRecordSchemaIsPrivateAndDeclaresNoHierarchy(): void {
		$declared = $this->privateRecordSchemas();
		self::assertNotSame([], ($declared['woo-verzoek'] ?? []), 'The Woo request type lists its private records.');

		foreach ($declared as $caseType => $slugs) {
			foreach ($slugs as $slug) {
				$schema = ($this->merged['components']['schemas'][$slug] ?? null);
				self::assertIsArray($schema, $caseType . ' lists ' . $slug . ', which the register does not ship');
				self::assertSame('private', ($schema['authorization']['scope'] ?? null), $slug . ' is listed by ' . $caseType . ' but not private');
				self::assertArrayNotHasKey('x-openregister-hierarchy', $schema, $slug . ' declares a hierarchy');
				self::assertSame(['dossiq-coordinators'], ($schema['authorization']['delete'] ?? null), $slug . ': only the supervisors delete');
			}
		}
	}//end testEveryPrivateRecordSchemaIsPrivateAndDeclaresNoHierarchy()

	/**
	 * None of the eight Woo schemas declares a hierarchy, and each of the seven is private.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-review-triage/spec.md#requirement-a-woo-request-is-an-authorisation-container-req-wrt-006
	 */
	public function testNoWooSchemaDeclaresAHierarchyAndTheSevenArePrivate(): void {
		$seven = ['documentReview', 'reviewBatch', 'triageRule', 'wooExclusion', 'wooSearchPlan', 'wooCollectionQuery', 'wooDeliveredSet'];
		$schemas = (array)($this->merged['components']['schemas'] ?? []);
		foreach (array_merge(['wooDocumentAssessment'], $seven) as $slug) {
			self::assertArrayHasKey($slug, $schemas, $slug . ' is not shipped');
			self::assertArrayNotHasKey('x-openregister-hierarchy', $schemas[$slug], $slug . ' declares a hierarchy');
		}

		foreach ($seven as $slug) {
			self::assertSame('private', ($schemas[$slug]['authorization']['scope'] ?? null), $slug . ' is not private');
		}
	}//end testNoWooSchemaDeclaresAHierarchyAndTheSevenArePrivate()

	/**
	 * The Woo request type lists the records of REQ-WRT-006 whose creators reconcile, and none reads for all users.
	 *
	 * @return void
	 */
	public function testNoListedRecordIsReadableByAllUsers(): void {
		$listed = ($this->privateRecordSchemas()['woo-verzoek'] ?? []);
		$expected = ['wooDocumentAssessment', 'reviewBatch', 'triageRule', 'documentReview', 'wooSearchPlan', 'wooExclusion', 'wooCollectionQuery'];
		$expected[] = 'stoppingRule';
		foreach ($expected as $slug) {
			self::assertContains($slug, $listed);
		}

		foreach ($this->merged['components']['schemas'] as $slug => $schema) {
			$auth = (array)($schema['authorization'] ?? []);
			if (in_array('authenticated', (array)($auth['read'] ?? []), true) === true && in_array($slug, $listed, true) === true) {
				self::assertSame('private', ($auth['scope'] ?? null), $slug . ' reads for every authenticated user');
			}
		}
	}//end testNoListedRecordIsReadableByAllUsers()

	/**
	 * Both Woo request versions grant the stopping rule to the case assignee,
	 * who reads and updates it; batch reviewers are not granted it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-woo-review-recall-and-stopping/tasks.md#1-the-stopping-rule
	 */
	public function testTheStoppingRuleIsGrantedToTheAssigneeOnly(): void {
		$entries = [];
		foreach (($this->merged['components']['objects'] ?? []) as $object) {
			$isWooRequest = (($object['@self']['schema'] ?? '') === 'caseType' && ($object['@self']['slug'] ?? '') === 'woo-verzoek');
			if ($isWooRequest === false) {
				continue;
			}

			foreach ((array)($object['reviewerAccess']['records'] ?? []) as $record) {
				if (($record['schemaKey'] ?? '') === 'stopping_rule_schema') {
					$entries[] = $record;
				}
			}
		}

		self::assertNotSame(expected: [], actual: $entries);
		foreach ($entries as $record) {
			self::assertSame(
				expected: ['schemaKey' => 'stopping_rule_schema', 'caseField' => 'case', 'readers' => 'assignee', 'assigneeMay' => 'update'],
				actual: $record
			);
		}
	}//end testTheStoppingRuleIsGrantedToTheAssigneeOnly()

	/**
	 * The Woo case type names its assessments by the case field they carry, and its supervisors by group.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-request-scoped-access/spec.md#scenario-the-woo-case-type-declares-it
	 */
	public function testTheWooCaseTypeNamesItsAssessmentsByTheirCaseField(): void {
		$wooType = null;
		foreach (($this->merged['components']['objects'] ?? []) as $object) {
			if (($object['@self']['schema'] ?? '') === 'caseType' && ($object['@self']['slug'] ?? '') === 'woo-verzoek') {
				$wooType = $object;
			}
		}

		self::assertIsArray($wooType, 'The register ships the Woo request case type.');
		$assessments = array_values(array_filter(
			(array)($wooType['reviewerAccess']['records'] ?? []),
			static fn (array $record): bool => ($record['schemaKey'] ?? '') === 'woo_assessment_schema'
		));
		self::assertCount(1, $assessments);
		self::assertSame('caseRef', $assessments[0]['caseField']);
		self::assertSame('dossiq-coordinators', $wooType['reviewerAccess']['supervisorGroup']);
	}//end testTheWooCaseTypeNamesItsAssessmentsByTheirCaseField()
}//end class
