<?php

/**
 * The document schema's classification block, as the import receives it.
 *
 * OpenRegister refuses a schema whose `x-openregister-classification` block does not validate
 * (ClassificationDeclarationValidator, run on every schema save). Its classes are not loadable
 * here, so the rules it applies are restated below against the merged register, and the levels
 * are held equal to the property's enum: a level the enum lacks can never be written, an enum
 * value the levels lack ranks as the most restrictive and hides the document from everyone.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://conduction.nl
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\CaseDocuments\DocumentClearanceBlock;
use OCA\Dossiq\Service\InformatieobjectAccessGuard;
use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\TestCase;

/**
 * The block on `informatieobject` validates and matches the guard it replaces.
 *
 * @coversNothing
 */
class DocumentClearanceDeclarationTest extends TestCase {

	/**
	 * The merged `informatieobject` schema.
	 *
	 * @var array<string, mixed>
	 */
	private array $schema = [];

	/**
	 * Merge the register the way SettingsService does.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$settingsDir = __DIR__ . '/../../../lib/Settings';
		$base = json_decode((string)file_get_contents($settingsDir . '/dossiq_register.json'), true);
		$this->assertIsArray($base);

		[$merged] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $settingsDir . '/register.d');
		$this->schema = $merged['components']['schemas']['informatieobject'];
	}//end setUp()

	/**
	 * The declared block.
	 *
	 * @return array<string, mixed>
	 */
	private function block(): array {
		$block = ($this->schema[DocumentClearanceBlock::ANNOTATION] ?? null);
		$this->assertIsArray($block, 'informatieobject must declare ' . DocumentClearanceBlock::ANNOTATION);

		return $block;
	}//end block()

	/**
	 * The block passes the rules OpenRegister checks on save.
	 *
	 * @return void
	 */
	public function testTheBlockValidatesByOpenRegistersRules(): void {
		$block = $this->block();
		$levels = $block['levels'];

		$this->assertGreaterThanOrEqual(2, count($levels));
		$this->assertSame($levels, array_values(array_unique($levels)));
		$this->assertArrayHasKey($block['property'], $this->schema['properties']);
		$this->assertContains($block['default'], $levels);
		$this->assertArrayNotHasKey('administratorClearance', $block, 'administrators stay at the top, as the guard clears them');
		$this->assertArrayNotHasKey('clearances', $block, 'clearances are tenant configuration, written by the repair step');
		$this->assertSame([['scope' => 'public', 'atOrAbove' => InformatieobjectAccessGuard::PUBLISH_THRESHOLD]], $block['ceilings']);
		$this->assertArrayHasKey($block['floor']['sourceRelation'], $this->schema['properties']);
		$this->assertSame('vertrouwelijkheidaanduiding', $block['floor']['property']);
	}//end testTheBlockValidatesByOpenRegistersRules()

	/**
	 * The levels are the property's enum, in the guard's order.
	 *
	 * @return void
	 */
	public function testTheLevelsEqualThePropertysEnum(): void {
		$block = $this->block();

		$this->assertSame($this->schema['properties'][$block['property']]['enum'], $block['levels']);
		$this->assertSame(InformatieobjectAccessGuard::HIERARCHY, $block['levels']);
	}//end testTheLevelsEqualThePropertysEnum()

	/**
	 * The merged version is the clearance fragment's, so the import picks the block up.
	 *
	 * @return void
	 */
	public function testTheVersionMovedForTheBlock(): void {
		$this->assertTrue(version_compare((string)$this->schema['version'], '1.8.0', '>='));
	}//end testTheVersionMovedForTheBlock()
}//end class
