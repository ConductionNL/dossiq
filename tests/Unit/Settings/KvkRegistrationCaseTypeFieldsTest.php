<?php

/**
 * The kvk registration case type declares its trade names and its SBI code list.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/kvk-register/spec.md#requirement-a-first-registration-records-every-trade-name-and-its-sbi-codes
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The handelsregister-inschrijving package's case properties for trade names and SBI activities.
 *
 * @spec openspec/specs/kvk-register/spec.md#requirement-a-first-registration-records-every-trade-name-and-its-sbi-codes
 */
class KvkRegistrationCaseTypeFieldsTest extends TestCase {

	/**
	 * One case property of the package, by name.
	 *
	 * @param string $name The property name.
	 *
	 * @return array<string, mixed> The property declaration.
	 */
	private function property(string $name): array {
		$package = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/packages/handelsregister-inschrijving/case-type.json'), true);
		$stack   = [$package];
		while ($stack !== []) {
			$node = array_pop($stack);
			if (is_array($node) === false) {
				continue;
			}

			if (($node['name'] ?? null) === $name && isset($node['propertyType']) === true) {
				return $node;
			}

			foreach ($node as $child) {
				$stack[] = $child;
			}
		}

		self::fail(message: "$name is not a case property of handelsregister-inschrijving");
	}

	/**
	 * Handelsnamen is a list of strings, so a case keeps both names in the order they were entered.
	 *
	 * @return void
	 */
	public function testTheCaseKeepsEveryTradeNameInOrder(): void {
		$property = $this->property(name: 'handelsnamen');

		self::assertSame(expected: 'array', actual: $property['propertyType']);
		self::assertSame(expected: ['type' => 'string'], actual: $property['items']);
		self::assertSame(expected: 'Handelsnamen', actual: $property['definition']);
	}

	/**
	 * The SBI activities are a list whose items come only from the code list, and both bakery codes are on it.
	 *
	 * @return void
	 */
	public function testTheSbiCodesComeFromTheCodeList(): void {
		$property = $this->property(name: 'sbiActiviteiten');

		self::assertSame(expected: 'array', actual: $property['propertyType']);
		self::assertSame(expected: 'string', actual: $property['items']['type']);
		self::assertContains(needle: '10711 Brood- en banketbakkerijen', haystack: $property['items']['enum']);
		self::assertContains(needle: '47241 Winkels in brood en banketbakkerswerk', haystack: $property['items']['enum']);
		self::assertSame(expected: 'Activiteiten (SBI)', actual: $property['definition']);
	}
}
