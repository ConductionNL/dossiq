<?php

/**
 * A case object is named after its case, through the relation, in a form OpenRegister resolves.
 *
 * OpenRegister resolves a relation in an objectNameField only inside a
 * template (`{{ ... }}`); a bare `case | objectIdentification | objectType`
 * chain stored the case uuid as the record's name, so the reverse view on a
 * building listed uuids instead of cases (seen live, 29 Nov 2026).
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
 * @spec openspec/specs/case-management/spec.md#requirement-an-objects-own-page-names-the-cases-it-carries-req-hinge-04
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\TestCase;

/**
 * The caseObject name field as an instance imports it.
 */
class CaseObjectNamedAfterItsCaseTest extends TestCase {

	/**
	 * The caseObject schema of the register an instance imports: the base with every fragment.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private function caseObject(): array {
		$root = dirname(__DIR__, 3);
		$base = json_decode((string)file_get_contents($root . '/lib/Settings/dossiq_register.json'), true);
		[$merged] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $root . '/lib/Settings/register.d');

		return $merged['components']['schemas']['caseObject'];
	}//end caseObject()

	public function testTheNameIsATemplateSoTheCaseRelationIsResolved(): void {
		$field = $this->caseObject()['configuration']['objectNameField'] ?? '';

		$this->assertSame('{{ case | objectIdentification | objectType }}', $field);
	}//end testTheNameIsATemplateSoTheCaseRelationIsResolved()

	public function testTheFirstLinkIsTheCaseRelationAndTheLastIsRequired(): void {
		$schema = $this->caseObject();

		$this->assertSame('case', $schema['properties']['case']['$ref'] ?? null);
		$this->assertContains('case', $schema['required']);
		$this->assertContains('objectType', $schema['required']);
	}//end testTheFirstLinkIsTheCaseRelationAndTheLastIsRequired()
}//end class
