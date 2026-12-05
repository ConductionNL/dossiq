<?php

/**
 * The case schema declares the reference card OpenRegister draws when a link to a case
 * is pasted, in the shape OpenRegister's schema save accepts, and no other schema declares one.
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
 * @spec openspec/specs/case-reference-card/spec.md#requirement-a-pasted-case-link-unfolds-as-the-case-card-req-crc-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\TestCase;

/**
 * Tests the shipped `x-openregister-card` declaration.
 */
class CaseReferenceCardDeclarationTest extends TestCase {

	/**
	 * The annotation OpenRegister reads (ReferenceCardDeclaration::ANNOTATION).
	 */
	private const ANNOTATION = 'x-openregister-card';

	/**
	 * OpenRegister shows at most this many summary rows (ReferenceCardDeclaration::MAX_SUMMARY).
	 */
	private const MAX_SUMMARY = 3;

	/**
	 * The effective register's schemas (base plus register.d fragments), by slug.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private array $schemas;

	/**
	 * Read the register as OpenRegister imports it: the base with every fragment merged on top.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$settings = __DIR__ . '/../../../lib/Settings';
		$base     = json_decode((string)file_get_contents($settings . '/dossiq_register.json'), true);
		$this->assertIsArray(actual: $base);
		[$merged]      = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $settings . '/register.d');
		$this->schemas = $merged['components']['schemas'];
	}//end setUp()

	/**
	 * The merged case version is above every version an instance can hold, so the configuration re-imports.
	 *
	 * @return void
	 */
	public function testCaseVersionMovedPastTheLastShippedOne(): void {
		$this->assertTrue(version_compare($this->schemas['case']['version'], '1.81.0', '>='));
	}//end testCaseVersionMovedPastTheLastShippedOne()

	/**
	 * The card is titled by the case title and summarises number, deadline and handler.
	 *
	 * @return void
	 */
	public function testCaseDeclaresItsCard(): void {
		$card = ($this->schemas['case']['configuration'][self::ANNOTATION] ?? null);

		$this->assertIsArray(actual: $card);
		$this->assertSame(expected: 'title', actual: $card['titleProperty'] ?? null);
		$this->assertSame(expected: ['identifier', 'deadline', 'assignee'], actual: $card['summary'] ?? null);
	}//end testCaseDeclaresItsCard()

	/**
	 * Every named property exists as a plain string on the case, so OpenRegister's save check
	 * (ReferenceCardDeclaration::faults) passes and every row renders as readable text, not a uuid.
	 *
	 * @return void
	 */
	public function testTheCardNamesReadableCaseProperties(): void {
		$case  = $this->schemas['case'];
		$card  = $case['configuration'][self::ANNOTATION];
		$named = array_merge([$card['titleProperty']], $card['summary']);

		$this->assertTrue(array_is_list($card['summary']));
		$this->assertLessThanOrEqual(expected: self::MAX_SUMMARY, actual: count($card['summary']));
		foreach ($named as $property) {
			$this->assertArrayHasKey(key: $property, array: $case['properties']);
			$this->assertSame(expected: 'string', actual: $case['properties'][$property]['type']);
			$this->assertNotSame(expected: 'uuid', actual: ($case['properties'][$property]['format'] ?? null), message: $property . ' holds a uuid');
		}
	}//end testTheCardNamesReadableCaseProperties()

	/**
	 * The case keeps the configuration of the other fragments beside the card.
	 *
	 * @return void
	 */
	public function testCaseKeepsItsOtherConfiguration(): void {
		$this->assertArrayHasKey(key: 'x-openregister-team-resources', array: $this->schemas['case']['configuration']);
		$this->assertArrayHasKey(key: 'platformSharing', array: $this->schemas['case']['configuration']);
	}//end testCaseKeepsItsOtherConfiguration()

	/**
	 * Every other schema keeps OpenRegister's default card.
	 *
	 * @return void
	 */
	public function testOnlyCasesDeclareACard(): void {
		$declaring = [];
		foreach ($this->schemas as $slug => $schema) {
			if (array_key_exists(self::ANNOTATION, ($schema['configuration'] ?? [])) === true) {
				$declaring[] = $slug;
			}
		}

		$this->assertSame(expected: ['case'], actual: $declaring);
	}//end testOnlyCasesDeclareACard()
}//end class
