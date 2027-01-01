<?php

/**
 * The payment state on a case is read-only on every dossiq surface: the schema
 * marks it read-only, no card makes it editable, and no route writes it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/financial-integration/spec.md#scenario-dossiq-offers-no-second-way-to-set-it
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The shipped register, manifest and routes.
 */
#[CoversNothing]
class PaymentStateHasNoSecondWriterTest extends TestCase {
	/**
	 * The two projected fields.
	 *
	 * @var string[]
	 */
	private const FIELDS = [
		'paymentState',
		'paymentStateCheckedAt',
	];

	/**
	 * Read a shipped file.
	 *
	 * @param string $path Path under the app root.
	 *
	 * @return string
	 */
	private function contents(string $path): string {
		$text = file_get_contents(__DIR__.'/../../../'.$path);
		$this->assertIsString(actual: $text, message: $path);

		return $text;
	}//end contents()

	/**
	 * The schema marks both fields read-only.
	 *
	 * @return void
	 */
	public function testTheSchemaMarksTheStateReadOnly(): void {
		$register   = json_decode($this->contents(path: 'lib/Settings/dossiq_register.json'), true, 512, JSON_THROW_ON_ERROR);
		$properties = $register['components']['schemas']['case']['properties'];

		foreach (self::FIELDS as $field) {
			$this->assertTrue(condition: $properties[$field]['readOnly'] ?? false, message: $field);
		}
	}//end testTheSchemaMarksTheStateReadOnly()

	/**
	 * No card on the case page overrides the fields to be editable.
	 *
	 * @return void
	 */
	public function testNoCardMakesTheStateEditable(): void {
		$manifest = json_decode($this->contents(path: 'src/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
		$seen     = 0;
		$walk = function (mixed $node) use (&$walk, &$seen): void {
			if (is_array($node) === false) {
				return;
			}

			foreach (self::FIELDS as $field) {
				if (isset($node['overrides'][$field]) === true) {
					$seen++;
					$override = $node['overrides'][$field];
					$this->assertNotTrue(condition: $override['editable'] ?? false, message: $field.' is editable');
					$this->assertNotFalse(condition: $override['readOnly'] ?? true, message: $field.' is made writable');
				}
			}

			foreach ($node as $child) {
				$walk($child);
			}
		};
		$walk($manifest);

		$this->assertGreaterThan(minimum: 0, actual: $seen, message: 'the card that places the state was not found');
	}//end testNoCardMakesTheStateEditable()

	/**
	 * No route that writes names the payment state.
	 *
	 * @return void
	 */
	public function testNoRouteWritesThePaymentState(): void {
		$writers = [];
		foreach (explode("\n", $this->contents(path: 'appinfo/routes.php')) as $line) {
			if (preg_match('/payment-?state/i', $line) === 1 && preg_match("/'verb'\s*=>\s*'(POST|PUT|PATCH|DELETE)'/", $line) === 1) {
				$writers[] = trim($line);
			}
		}

		$this->assertSame(expected: [], actual: $writers);
	}//end testNoRouteWritesThePaymentState()
}//end class
