<?php

/**
 * A role on a case is refused without its participant, role type or case.
 *
 * The rule is declared in the merged register (the `role` schema's `required`
 * list) and enforced by OpenRegister's validator on create; this asserts the
 * declaration through the same validator shape the save uses.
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
 * @spec openspec/specs/roles-decisions/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Tests\Support\RealSchemaValidator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class RoleRequiredFieldsTest extends TestCase {

	/**
	 * A complete role, as the case page would save it.
	 *
	 * @return array<string, mixed>
	 */
	private function completeRole(): array {
		return [
			'name'        => 'Behandelaar',
			'roleType'    => '0a6f4c7e-1b2d-4c3e-8f9a-1b2c3d4e5f60',
			'case'        => '1b7e5d8f-2c3e-4d5f-9a0b-2c3d4e5f6a71',
			'participant' => 'jan.devries',
		];
	}//end completeRole()

	/**
	 * The complete role is accepted, so the refusals below come from the missing field alone.
	 *
	 * @return void
	 */
	public function testACompleteRoleIsAccepted(): void {
		self::assertSame(expected: [], actual: (new RealSchemaValidator())->errors(slug: 'role', payload: $this->completeRole()));
	}//end testACompleteRoleIsAccepted()

	/**
	 * Without a participant, a role is refused and the error names `participant`.
	 *
	 * @return void
	 */
	public function testARoleWithoutAParticipantIsRefused(): void {
		$this->assertRefusedWithout(field: 'participant');
	}//end testARoleWithoutAParticipantIsRefused()

	/**
	 * Without a role type, a role is refused and the error names `roleType`.
	 *
	 * @return void
	 */
	public function testARoleWithoutARoleTypeIsRefused(): void {
		$this->assertRefusedWithout(field: 'roleType');
	}//end testARoleWithoutARoleTypeIsRefused()

	/**
	 * Without a case reference, a role is refused and the error names `case`.
	 *
	 * @return void
	 */
	public function testARoleWithoutACaseIsRefused(): void {
		$this->assertRefusedWithout(field: 'case');
	}//end testARoleWithoutACaseIsRefused()

	/**
	 * Assert a create without one field is refused with an error that names it.
	 *
	 * @param string $field The field left out.
	 *
	 * @return void
	 */
	private function assertRefusedWithout(string $field): void {
		$role = $this->completeRole();
		unset($role[$field]);

		$errors = (new RealSchemaValidator())->errors(slug: 'role', payload: $role);

		self::assertNotSame(expected: [], actual: $errors);
		self::assertStringContainsString(needle: $field, haystack: implode(separator: "\n", array: $errors));
	}//end assertRefusedWithout()
}//end class
