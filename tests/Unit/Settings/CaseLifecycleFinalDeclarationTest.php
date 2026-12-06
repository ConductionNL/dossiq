<?php

/**
 * The case lifecycle names its end by the status row's isFinal, in the reference form
 * OpenRegister's archival nomination reads, and the case declares no retention sweep.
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
 * @spec openspec/specs/case-lifecycle-end/spec.md#requirement-a-case-ends-where-its-status-row-says-so-req-cle-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\TestCase;

/**
 * Tests the shipped `x-openregister-lifecycle.final` reference form on the case.
 */
class CaseLifecycleFinalDeclarationTest extends TestCase {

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
		$this->assertTrue(version_compare($this->schemas['case']['version'], '1.82.0', '>='));
	}//end testCaseVersionMovedPastTheLastShippedOne()

	/**
	 * The end is read from the row the lifecycle field references, by a boolean that row carries.
	 *
	 * @return void
	 */
	public function testFinalIsTheStatusRowsIsFinal(): void {
		$case      = $this->schemas['case'];
		$lifecycle = $case['configuration']['x-openregister-lifecycle'];

		$this->assertSame(expected: ['from' => 'statusType', 'field' => 'isFinal'], actual: $lifecycle['final'] ?? null);
		$this->assertSame(expected: 'status', actual: $lifecycle['field']);
		$this->assertSame(expected: 'statusType', actual: $case['properties']['status']['$ref']);
		$this->assertSame(expected: 'boolean', actual: $this->schemas['statusType']['properties']['isFinal']['type']);
	}//end testFinalIsTheStatusRowsIsFinal()

	/**
	 * The merge keeps the lifecycle's field, initial form and edges beside the new end.
	 *
	 * @return void
	 */
	public function testTheRestOfTheLifecycleStands(): void {
		$lifecycle = $this->schemas['case']['configuration']['x-openregister-lifecycle'];

		$this->assertSame(expected: ['from' => 'caseType', 'field' => 'initialStatus'], actual: $lifecycle['initial']);
		$this->assertArrayNotHasKey(key: 'provider', array: $lifecycle);
		$this->assertSame(expected: 'workflowTemplate', actual: $lifecycle['edges']['schema']);
		$this->assertSame(expected: 'OCA\\Dossiq\\Lifecycle\\CaseEdgeGuard', actual: $lifecycle['edges']['defaults']['requires']);
	}//end testTheRestOfTheLifecycleStands()

	/**
	 * No retention annotation on the case: OpenRegister's sweep would delete a case whose term ran out.
	 *
	 * @return void
	 */
	public function testTheCaseArmsNoRetentionSweep(): void {
		$this->assertArrayNotHasKey(key: 'x-openregister-archival', array: $this->schemas['case']['configuration']);
	}//end testTheCaseArmsNoRetentionSweep()
}//end class
