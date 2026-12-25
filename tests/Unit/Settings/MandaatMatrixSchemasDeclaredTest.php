<?php

/**
 * The mandate matrix schemas as the register fragment declares them.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The six mandate schemas, their references and the audit-snapshot fields.
 *
 * @spec openspec/specs/mandaat-matrix/spec.md
 */
class MandaatMatrixSchemasDeclaredTest extends TestCase {

	/**
	 * The schemas of the mandate matrix fragment, keyed by slug.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function schemas(): array {
		$path = dirname(__DIR__, 3).'/lib/Settings/register.d/61-mandaat-matrix.json';
		$data = json_decode((string)file_get_contents($path), true);

		return $data['components']['schemas'];
	}//end schemas()

	/**
	 * The mandate, role, assignment, usage and escalation schemas all ship in the fragment.
	 *
	 * @return void
	 */
	public function testTheSixMandateSchemasAreDeclared(): void {
		$schemas = $this->schemas();

		foreach (['mandateDecision', 'mandate', 'organisatieRol', 'medewerkerRolToewijzing', 'mandateUsage', 'mandateEscalation'] as $slug) {
			self::assertArrayHasKey($slug, $schemas);
			self::assertSame($slug, $schemas[$slug]['slug']);
		}
	}//end testTheSixMandateSchemasAreDeclared()

	/**
	 * A mandate names its decision and its role, and an assignment names its role.
	 *
	 * @return void
	 */
	public function testTheReferencesBetweenTheSchemasAreDeclared(): void {
		$schemas = $this->schemas();

		self::assertArrayHasKey('mandateDecision', $schemas['mandate']['properties']);
		self::assertArrayHasKey('mandateeRole', $schemas['mandate']['properties']);
		self::assertArrayHasKey('roleId', $schemas['medewerkerRolToewijzing']['properties']);
	}//end testTheReferencesBetweenTheSchemasAreDeclared()

	/**
	 * The usage log declares its audit-snapshot fields, the applied terms as an object, and says it is immutable.
	 *
	 * @return void
	 */
	public function testTheUsageLogDeclaresItsSnapshotFields(): void {
		$usage = $this->schemas()['mandateUsage'];

		self::assertArrayHasKey('roleOnMomentFromDecision', $usage['properties']);
		self::assertSame('object', $usage['properties']['usedTerms']['type']);
		self::assertStringContainsString('Immutable audit log', $usage['description']);
	}//end testTheUsageLogDeclaresItsSnapshotFields()
}//end class
