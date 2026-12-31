<?php

/**
 * A decision is refused without its title or its case.
 *
 * The rule is declared in the merged register (the `decision` schema's
 * `required` list) and enforced by OpenRegister's validator on create; this
 * asserts the declaration through the same validator shape the save uses.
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
class DecisionRequiredFieldsTest extends TestCase {

	/**
	 * A complete decision, as the case page would save it.
	 *
	 * @return array<string, mixed>
	 */
	private function completeDecision(): array {
		return [
			'title' => 'Vergunning verleend',
			'case'  => '1b7e5d8f-2c3e-4d5f-9a0b-2c3d4e5f6a71',
		];
	}//end completeDecision()

	/**
	 * The complete decision is accepted, so the refusals below come from the missing field alone.
	 *
	 * @return void
	 */
	public function testACompleteDecisionIsAccepted(): void {
		self::assertSame(expected: [], actual: (new RealSchemaValidator())->errors(slug: 'decision', payload: $this->completeDecision()));
	}//end testACompleteDecisionIsAccepted()

	/**
	 * Without a title, a decision is refused and the error names `title`.
	 *
	 * @return void
	 */
	public function testADecisionWithoutATitleIsRefused(): void {
		$this->assertRefusedWithout(field: 'title');
	}//end testADecisionWithoutATitleIsRefused()

	/**
	 * Without a case reference, a decision is refused and the error names `case`.
	 *
	 * @return void
	 */
	public function testADecisionWithoutACaseIsRefused(): void {
		$this->assertRefusedWithout(field: 'case');
	}//end testADecisionWithoutACaseIsRefused()

	/**
	 * Assert a create without one field is refused with an error that names it.
	 *
	 * @param string $field The field left out.
	 *
	 * @return void
	 */
	private function assertRefusedWithout(string $field): void {
		$decision = $this->completeDecision();
		unset($decision[$field]);

		$errors = (new RealSchemaValidator())->errors(slug: 'decision', payload: $decision);

		self::assertNotSame(expected: [], actual: $errors);
		self::assertStringContainsString(needle: $field, haystack: implode(separator: "\n", array: $errors));
	}//end assertRefusedWithout()
}//end class
