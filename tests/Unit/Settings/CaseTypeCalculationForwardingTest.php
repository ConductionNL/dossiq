<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Settings
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A case type's computed field reaches the case schema as a JSON calculation, never as a Twig template.
 *
 * The case form builds its fields from the case type's property definitions
 * through the case schema's `x-openregister-extends-form` map. That map is the
 * only route from a property definition to the case schema, so what it does not
 * name is not forwarded when the case type is published.
 *
 * @spec openspec/specs/property-definition-management/spec.md
 */
#[UsesClass(RegisterFragmentMerger::class)]
final class CaseTypeCalculationForwardingTest extends TestCase {

	/**
	 * Repository root.
	 *
	 * @var string
	 */
	private const ROOT = __DIR__ . '/../../..';

	/**
	 * Every extends-form map that reads property definitions, from the register as shipped with its fragments.
	 *
	 * @return array<string, array<string, mixed>> The maps, keyed by `<schema>.<property>`.
	 */
	private function propertyDefinitionMaps(): array {
		$base = json_decode(json: (string)file_get_contents(filename: self::ROOT . '/lib/Settings/dossiq_register.json'), associative: true);
		$this->assertIsArray(actual: $base, message: 'lib/Settings/dossiq_register.json did not parse');
		[$register] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: self::ROOT . '/lib/Settings/register.d');

		$maps = [];
		foreach ((array)($register['components']['schemas'] ?? []) as $schemaName => $schema) {
			foreach ((array)(((array)$schema)['properties'] ?? []) as $propertyName => $property) {
				$form = (((array)$property)['x-openregister-extends-form'] ?? null);
				if (is_array(value: $form) === true && (($form['definitions']['schema'] ?? null) === 'propertyDefinition')) {
					$maps[$schemaName . '.' . $propertyName] = (array)($form['map'] ?? []);
				}
			}
		}

		$this->assertNotSame(expected: [], actual: $maps, message: 'No extends-form map reads property definitions, so this test is asserting nothing');
		return $maps;
	}

	/**
	 * @spec openspec/specs/property-definition-management/spec.md#scenario-a-twig-expression-is-not-accepted-on-a-case-type-property
	 *
	 * @return void
	 */
	public function testATwigComputedExpressionIsNotForwardedToTheCaseSchema(): void {
		foreach ($this->propertyDefinitionMaps() as $where => $map) {
			$this->assertArrayNotHasKey(key: 'computed', array: $map, message: $where . ' forwards a Twig `computed` expression to the case schema');
			$this->assertNotContains(needle: 'computed', haystack: $map, message: $where . ' reads a Twig `computed` expression from the property definition');
		}
	}

	/**
	 * @spec openspec/specs/property-definition-management/spec.md#requirement-a-computed-field-declares-a-json-expression-not-a-template-req-pdm-13
	 *
	 * @return void
	 */
	public function testTheJsonCalculationIsForwardedUnderItsOwnKey(): void {
		foreach ($this->propertyDefinitionMaps() as $where => $map) {
			$this->assertSame(expected: 'calculation', actual: ($map['calculation'] ?? null), message: $where . ' does not forward the JSON calculation');
		}
	}
}
