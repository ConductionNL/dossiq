<?php

/**
 * Case search declarations and the hits the Nextcloud search draws.
 *
 * The half of the unified-search scenarios that dossiq owns is configuration:
 * what the merged register declares about each schema and property, and the
 * `deepLinks` the manifest hands OpenRegister's search provider. OpenRegister
 * draws the hit; the url it carries and whether a schema is indexed at all are
 * read from these two files. The asserts below are on the merged configuration,
 * the array `SettingsService::loadConfiguration()` hands to OpenRegister.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/case-search-via-or-unified-search/spec.md
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Service\Settings\RegisterFragmentMerger::class)]
class CaseSearchDeclarationsTest extends TestCase {

	/**
	 * The merged schema map.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $schemas = [];

	/**
	 * Build the effective configuration the way SettingsService does.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$settingsDir = __DIR__ . '/../../../lib/Settings';
		$base = json_decode((string)file_get_contents($settingsDir . '/dossiq_register.json'), true);
		$this->assertIsArray($base, 'dossiq_register.json must be readable JSON');

		[$merged] = (new RegisterFragmentMerger())->merge(
			base: $base,
			fragmentDir: $settingsDir . '/register.d'
		);
		$schemas = ($merged['components']['schemas'] ?? []);
		$this->assertIsArray($schemas);
		$this->schemas = $schemas;
	}//end setUp()

	/**
	 * Every boolean case property declares a control and no match type.
	 *
	 * A declared match type enlists the column in the free-text scan, so a
	 * boolean with one answers to the word "true".
	 *
	 * @spec openspec/specs/case-search-via-or-unified-search/spec.md#a-boolean-is-filterable-without-joining-the-scan
	 *
	 * @return void
	 */
	public function testEveryBooleanCasePropertyDeclaresAControlAndNoMatchType(): void {
		$booleans = [];
		foreach ($this->caseProperties() as $name => $property) {
			if (($property['type'] ?? null) === 'boolean') {
				$booleans[$name] = $property;
			}
		}

		$this->assertGreaterThan(2, count($booleans), 'The case schema declares almost no booleans');

		$noControl = [];
		$withMatch = [];
		foreach ($booleans as $name => $property) {
			if (isset($property['inputControl']) === false) {
				$noControl[] = $name;
			}

			if (array_key_exists('matchType', $property) === true) {
				$withMatch[] = $name;
			}
		}

		$this->assertSame([], $noControl, 'Booleans without an inputControl: ' . implode(', ', $noControl));
		$this->assertSame([], $withMatch, 'Booleans that join the free-text scan: ' . implode(', ', $withMatch));
	}//end testEveryBooleanCasePropertyDeclaresAControlAndNoMatchType()

	/**
	 * The DSO fragment's overdue flag is a boolean filter, not a scanned column.
	 *
	 * @spec openspec/specs/case-search-via-or-unified-search/spec.md#the-dso-overdue-flag-is-filterable
	 *
	 * @return void
	 */
	public function testTheDsoOverdueFlagIsFilterable(): void {
		$properties = $this->caseProperties();
		$this->assertArrayHasKey('deadlineOverdue', $properties);

		$overdue = $properties['deadlineOverdue'];
		$this->assertSame('boolean', $overdue['type'] ?? null);
		$this->assertSame('boolean', $overdue['inputControl'] ?? null);
		$this->assertArrayNotHasKey('matchType', $overdue);
	}//end testTheDsoOverdueFlagIsFilterable()

	/**
	 * A configuration object is kept out of the search index.
	 *
	 * @spec openspec/specs/case-search-via-or-unified-search/spec.md#a-configuration-object-is-not-a-hit
	 *
	 * @return void
	 */
	public function testADecisionTypeIsNotIndexed(): void {
		$this->assertArrayHasKey('decisionType', $this->schemas);
		$this->assertFalse($this->schemas['decisionType']['searchable'] ?? true);
		$this->assertNull($this->deepLink('decisionType'), 'A schema kept out of search needs no deep link');
	}//end testADecisionTypeIsNotIndexed()

	/**
	 * An audit log is kept out of the search index, even though it names a case.
	 *
	 * @spec openspec/specs/case-search-via-or-unified-search/spec.md#an-audit-log-is-not-a-hit
	 *
	 * @return void
	 */
	public function testAnAuditLogIsNotIndexed(): void {
		$this->assertArrayHasKey('sociaalDomeinAuditLog', $this->schemas);
		$this->assertFalse($this->schemas['sociaalDomeinAuditLog']['searchable'] ?? true);
		$this->assertNull($this->deepLink('sociaalDomeinAuditLog'));
	}//end testAnAuditLogIsNotIndexed()

	/**
	 * A document hit opens the case it belongs to.
	 *
	 * @spec openspec/specs/case-search-via-or-unified-search/spec.md#a-document-hit-opens-its-case
	 *
	 * @return void
	 */
	public function testADocumentHitOpensItsCase(): void {
		$this->assertOpensTheCaseThroughItsCaseField(schema: 'caseDocument');
	}//end testADocumentHitOpensItsCase()

	/**
	 * A contact moment hit opens the case it belongs to.
	 *
	 * @spec openspec/specs/case-search-via-or-unified-search/spec.md#a-contact-moment-hit-opens-its-case
	 *
	 * @return void
	 */
	public function testAContactMomentHitOpensItsCase(): void {
		$this->assertOpensTheCaseThroughItsCaseField(schema: 'contactmoment');
	}//end testAContactMomentHitOpensItsCase()

	/**
	 * A decision on an objection opens its own page, not a case.
	 *
	 * @spec openspec/specs/case-search-via-or-unified-search/spec.md#a-bezwaar-decision-opens-its-own-page
	 *
	 * @return void
	 */
	public function testABezwaarDecisionOpensItsOwnPage(): void {
		$link = $this->deepLink('objectionDecision');
		$this->assertNotNull($link);
		$this->assertSame('/apps/dossiq/bezwaar-decisions/{uuid}', $link['urlTemplate']);
		$this->assertNotFalse($this->schemas['objectionDecision']['searchable'] ?? true);
	}//end testABezwaarDecisionOpensItsOwnPage()

	/**
	 * What a re-import hands OpenRegister keeps the case schemas searchable and carries a version to gate on.
	 *
	 * The repair step only re-imports when the register version advances, so the
	 * source of the re-import has to carry a dotted version, and the schemas
	 * that opted in explicitly must not be flagged out of search.
	 *
	 * @spec openspec/specs/case-search-via-or-unified-search/spec.md#version-gated-re-import
	 *
	 * @return void
	 */
	public function testTheReImportSourceCarriesAVersionAndKeepsTheCaseSchemasSearchable(): void {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/dossiq_register.json'), true);
		$this->assertIsArray($register);
		$this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', (string)($register['info']['version'] ?? ''));

		foreach (['case', 'objectionProceeding', 'appeal', 'aanvullingsverzoek'] as $slug) {
			$this->assertArrayHasKey($slug, $this->schemas);
			$this->assertTrue(($this->schemas[$slug]['searchable'] ?? true), $slug . ' is flagged out of search');
		}
	}//end testTheReImportSourceCarriesAVersionAndKeepsTheCaseSchemasSearchable()

	/**
	 * Assert a schema's hit links to `/apps/dossiq/cases/{case}` and the field holds the case.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return void
	 */
	private function assertOpensTheCaseThroughItsCaseField(string $schema): void {
		$this->assertArrayHasKey($schema, $this->schemas);
		$this->assertNotFalse($this->schemas[$schema]['searchable'] ?? true, $schema . ' is kept out of search');

		$link = $this->deepLink($schema);
		$this->assertNotNull($link, $schema . ' has no deep link, so its hit opens openregister.objects.show');
		$this->assertSame('dossiq', $link['registerSlug']);
		$this->assertSame('/apps/dossiq/cases/{case}', $link['urlTemplate']);
		$this->assertArrayHasKey('case', ($this->schemas[$schema]['properties'] ?? []), $schema . ' has no case field');
	}//end assertOpensTheCaseThroughItsCaseField()

	/**
	 * The manifest's deep link for a schema, or null.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return array<string, mixed>|null
	 */
	private function deepLink(string $schema): array|null {
		$manifest = json_decode((string)file_get_contents(__DIR__ . '/../../../src/manifest.json'), true);
		$this->assertIsArray($manifest);
		foreach (($manifest['deepLinks'] ?? []) as $link) {
			if (($link['schemaSlug'] ?? null) === $schema) {
				return $link;
			}
		}

		return null;
	}//end deepLink()

	/**
	 * The merged case schema's properties.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function caseProperties(): array {
		$properties = ($this->schemas['case']['properties'] ?? []);
		$this->assertIsArray($properties);
		$this->assertNotEmpty($properties, 'The merged case schema declares no properties');

		return $properties;
	}//end caseProperties()
}//end class
