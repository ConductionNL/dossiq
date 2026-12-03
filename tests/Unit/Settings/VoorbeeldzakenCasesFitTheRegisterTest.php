<?php

/**
 * The cases of the Voorbeeldzaken example set fit the case schema the app
 * ships, so OpenRegister does not refuse the set as a whole: every field is
 * one the case schema (with its register.d additions) declares, every
 * property answer is text, and a Woo request's origin is one the schema allows.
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
 * @spec exclude example-set data integrity; no requirement covers the demo fragment
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The case objects of the ministry fragment against the case schema.
 */
class VoorbeeldzakenCasesFitTheRegisterTest extends TestCase {

	private const SETTINGS = __DIR__.'/../../../lib/Settings/';

	/**
	 * A JSON file under lib/Settings, decoded.
	 *
	 * @param string $path The path below lib/Settings.
	 *
	 * @return array<string, mixed>
	 */
	private function read(string $path): array {
		return json_decode((string)file_get_contents(self::SETTINGS.$path), true);
	}//end read()

	/**
	 * The case schema's properties: the register's own plus every register.d addition.
	 *
	 * @return array<string, mixed>
	 */
	private function caseProperties(): array {
		$properties = $this->read(path: 'dossiq_register.json')['components']['schemas']['case']['properties'];
		foreach (glob(self::SETTINGS.'register.d/*.json') as $file) {
			$addition   = json_decode((string)file_get_contents($file), true);
			$properties = array_merge($properties, ($addition['components']['schemas']['case']['properties'] ?? []));
		}

		return $properties;
	}//end caseProperties()

	/**
	 * The fragment's case objects.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function cases(): array {
		$objects = $this->read(path: 'example-sets/voorbeeldzaken.json')['objects'];
		return array_values(array_filter($objects, static fn (array $o): bool => $o['schema'] === 'case'));
	}//end cases()

	/**
	 * Every field a case writes is one the case schema keeps.
	 *
	 * @return void
	 */
	public function testEveryCaseFieldIsDeclared(): void {
		$declared = array_keys($this->caseProperties());
		foreach ($this->cases() as $case) {
			$unknown = array_values(array_diff(array_keys($case['data']), $declared));
			$this->assertSame(expected: [], actual: $unknown, message: $case['key']);
		}
	}//end testEveryCaseFieldIsDeclared()

	/**
	 * A property answer is stored as text, also for a number or a yes/no field.
	 *
	 * @return void
	 */
	public function testEveryPropertyAnswerIsText(): void {
		foreach ($this->cases() as $case) {
			foreach (($case['data']['properties'] ?? []) as $answer) {
				$this->assertIsString(actual: $answer['value'], message: $case['key'].' '.$answer['name']);
			}
		}
	}//end testEveryPropertyAnswerIsText()

	/**
	 * A Woo request's origin is one of the origins the schema allows.
	 *
	 * @return void
	 */
	public function testEveryWooRequestOriginIsAllowed(): void {
		$allowed = $this->caseProperties()['wooRequest']['properties']['origin']['enum'];
		$seen    = 0;
		foreach ($this->cases() as $case) {
			if (isset($case['data']['wooRequest']) === false) {
				continue;
			}

			$this->assertContains(needle: $case['data']['wooRequest']['origin'], haystack: $allowed, message: $case['key']);
			$seen++;
		}

		$this->assertSame(expected: 4, actual: $seen);
	}//end testEveryWooRequestOriginIsAllowed()
}//end class
