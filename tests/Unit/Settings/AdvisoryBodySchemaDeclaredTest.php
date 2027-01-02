<?php

/**
 * The advisory body a consultation goes to is configured through one register schema.
 *
 * The admin form of Settings, Adviesinstanties saves what the schema declares
 * as an OpenRegister object. The asserts are on the merged configuration, the
 * array `SettingsService::loadConfiguration()` hands to OpenRegister.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/consultation-management/spec.md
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
class AdvisoryBodySchemaDeclaredTest extends TestCase {

	/**
	 * The merged advisory body schema.
	 *
	 * @var array<string, mixed>
	 */
	private array $schema = [];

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
		$schema = ($merged['components']['schemas']['advisoryBody'] ?? null);
		$this->assertIsArray($schema, 'The register declares no advisoryBody schema');
		$this->schema = $schema;
	}//end setUp()

	/**
	 * An advisory body asks for a name and a type, internal or external, and can carry the rest.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#scenario-configure-advisory-body
	 *
	 * @return void
	 */
	public function testAnAdvisoryBodyIsConfiguredWithItsNameTypeGroupEmailAndSpecializations(): void {
		$this->assertSame(['name', 'type'], $this->schema['required']);

		$properties = $this->schema['properties'];
		$this->assertSame(['internal', 'external'], $properties['type']['enum']);
		$this->assertSame('string', $properties['defaultGroup']['type']);
		$this->assertSame('email', $properties['email']['format']);
		$this->assertSame('array', $properties['specializations']['type']);
		$this->assertSame('string', $properties['specializations']['items']['type']);
	}//end testAnAdvisoryBodyIsConfiguredWithItsNameTypeGroupEmailAndSpecializations()

	/**
	 * An advisory body is kept out of unified search; it is configuration, not a hit.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#scenario-configure-advisory-body
	 *
	 * @return void
	 */
	public function testAnAdvisoryBodyIsStoredInTheRegisterAndNotIndexed(): void {
		$this->assertSame('advisoryBody', $this->schema['slug']);
		$this->assertFalse($this->schema['searchable']);
	}//end testAnAdvisoryBodyIsStoredInTheRegisterAndNotIndexed()
}//end class
