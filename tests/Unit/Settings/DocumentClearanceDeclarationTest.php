<?php

/**
 * The document schema declares its clearance rule in the shape OpenRegister's schema save accepts.
 *
 * Read over the merged register (base plus register.d fragments), as OpenRegister
 * imports it. The checks are OpenRegister's ClassificationDeclarationValidator's;
 * when OpenRegister sits beside this app the validator itself is asked too.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/document-clearance-declared-on-the-schema/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Kernel\Contracts\InformatieobjectAccessGuardInterface;
use OCA\Dossiq\Service\InformatieobjectAccessGuard;
use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\TestCase;

/**
 * Tests the shipped `x-openregister-classification` block on `informatieobject`.
 */
class DocumentClearanceDeclarationTest extends TestCase {

	/**
	 * OpenRegister's validator, when it is on the autoload path.
	 */
	private const VALIDATOR = 'OCA\\OpenRegister\\Service\\Rbac\\ClassificationDeclarationValidator';

	/**
	 * The document schema as the merged register ships it.
	 *
	 * @var array<string,mixed>
	 */
	private array $schema;

	/**
	 * The block on it.
	 *
	 * @var array<string,mixed>
	 */
	private array $block;

	/**
	 * Read the register as OpenRegister imports it.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$settings = __DIR__ . '/../../../lib/Settings';
		$base     = json_decode((string)file_get_contents($settings . '/dossiq_register.json'), true);
		$this->assertIsArray(actual: $base);
		[$merged]     = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $settings . '/register.d');
		$this->schema = $merged['components']['schemas']['informatieobject'];
		$block        = ($this->schema['configuration']['x-openregister-classification'] ?? null);
		$this->assertIsArray(actual: $block, message: 'informatieobject declares no x-openregister-classification');
		$this->block = $block;
	}//end setUp()

	/**
	 * The version moved past the last shipped one, so the configuration re-imports.
	 *
	 * @return void
	 */
	public function testTheVersionMovedPastTheLastShippedOne(): void {
		$this->assertTrue(condition: version_compare($this->schema['version'], '1.8.0', '>='));
	}//end testTheVersionMovedPastTheLastShippedOne()

	/**
	 * The levels are the label property's enum, in order, and the guard's hierarchy.
	 *
	 * @return void
	 */
	public function testTheLevelsEqualThePropertyEnum(): void {
		$this->assertSame(expected: 'vertrouwelijkheidaanduiding', actual: $this->block['property']);
		$this->assertSame(
			expected: $this->schema['properties']['vertrouwelijkheidaanduiding']['enum'],
			actual: $this->block['levels']
		);
		$this->assertSame(expected: InformatieobjectAccessGuardInterface::HIERARCHY, actual: $this->block['levels']);
	}//end testTheLevelsEqualThePropertyEnum()

	/**
	 * The block says what the guard does: default intern, administrators at the top, no public share from vertrouwelijk, the type's floor.
	 *
	 * @return void
	 */
	public function testTheBlockSaysWhatTheGuardDoes(): void {
		$this->assertSame(expected: 'intern', actual: $this->block['default']);
		$this->assertSame(expected: [], actual: $this->block['clearances']);
		$this->assertSame(expected: 'top', actual: $this->block['administratorClearance']);
		$this->assertSame(
			expected: [['scope' => 'public', 'atOrAbove' => InformatieobjectAccessGuard::PUBLISH_THRESHOLD]],
			actual: $this->block['ceilings']
		);
		$this->assertSame(
			expected: ['property' => 'vertrouwelijkheidaanduiding', 'sourceRelation' => 'informatieobjecttype'],
			actual: $this->block['floor']
		);
	}//end testTheBlockSaysWhatTheGuardDoes()

	/**
	 * The block passes OpenRegister's save checks (ClassificationDeclarationValidator::validate).
	 *
	 * @return void
	 */
	public function testTheBlockValidatesByOpenRegistersRules(): void {
		$properties = $this->schema['properties'];
		$levels     = $this->block['levels'];

		$this->assertGreaterThanOrEqual(expected: 2, actual: count($levels));
		$this->assertSame(expected: count($levels), actual: count(array_unique($levels)));
		$this->assertArrayHasKey(key: $this->block['property'], array: $properties);
		$this->assertContains(needle: $this->block['default'], haystack: $levels);
		foreach ($this->block['ceilings'] as $ceiling) {
			$this->assertNotSame(expected: '', actual: $ceiling['scope']);
			$this->assertContains(needle: $ceiling['atOrAbove'], haystack: $levels);
		}

		// Behind a reference only the reference is checked on this schema; the
		// property sits on the referenced one.
		$this->assertArrayHasKey(key: $this->block['floor']['sourceRelation'], array: $properties);
		$this->assertContains(needle: $this->block['administratorClearance'], haystack: ['top', 'groups']);

		if (class_exists(self::VALIDATOR) === true) {
			$validator = self::VALIDATOR;
			$this->assertSame(expected: [], actual: (new $validator())->validate($this->block, $properties));
		}
	}//end testTheBlockValidatesByOpenRegistersRules()

	/**
	 * The floor's property is on the document type, with the same levels.
	 *
	 * @return void
	 */
	public function testTheFloorIsReadFromTheDocumentType(): void {
		$settings = __DIR__ . '/../../../lib/Settings';
		$base     = json_decode((string)file_get_contents($settings . '/dossiq_register.json'), true);
		[$merged] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $settings . '/register.d');
		$type     = $merged['components']['schemas']['informatieobjecttype'];

		$this->assertSame(
			expected: $this->block['levels'],
			actual: $type['properties'][$this->block['floor']['property']]['enum']
		);
	}//end testTheFloorIsReadFromTheDocumentType()
}//end class
