<?php

/**
 * The consultation schema declares what an answered advice request writes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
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
 * @spec openspec/specs/consultation-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Consultation\ConsultationStatusRules;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;

/**
 * OpenRegister discards a property its schema does not declare.
 *
 * The live pass of case-type-advice-types 4.1 (7 Dec 2026) answered an advice
 * request and found the advice itself gone: 'Discarding 3 properties the schema
 * Consultation does not declare: advice, notes, adviesDatum', and the same for
 * the `decisionRef` written on placing.
 *
 * @spec openspec/specs/consultation-management/spec.md
 */
class ConsultationAnswerStoredTest extends TestCase {
	/**
	 * The consultation properties the base schema and its fragments declare.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function declared(): array {
		$root = __DIR__ . '/../../../lib/Settings';
		$fragments = glob($root . '/register.d/*.json');
		if ($fragments === false) {
			$fragments = [];
		}

		$files = array_merge([$root . '/dossiq_register.json'], $fragments);
		$properties = [];
		foreach ($files as $file) {
			$config = json_decode(json: (string)file_get_contents(filename: $file), associative: true);
			$schema = ($config['components']['schemas']['consultation'] ?? null);
			if (is_array($schema) === true) {
				$properties = array_merge($properties, ($schema['properties'] ?? []));
			}
		}

		return $properties;
	}//end declared()

	/**
	 * Every key ConsultationService writes on an answer and on placing is declared.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consultation-management/spec.md
	 */
	public function testEveryKeyAnAnswerWritesIsDeclared(): void {
		$declared = $this->declared();
		foreach (['advice', 'notes', 'terms', 'adviesDatum', 'status', 'decisionRef'] as $key) {
			self::assertArrayHasKey(key: $key, array: $declared, message: "consultation must declare {$key}, or OpenRegister discards it");
		}
	}//end testEveryKeyAnAnswerWritesIsDeclared()

	/**
	 * The advice the schema accepts is exactly the advice the service accepts.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consultation-management/spec.md
	 */
	public function testTheAdviceValuesAreTheOnesTheServiceAccepts(): void {
		$accepted = (new ReflectionClassConstant(class: ConsultationStatusRules::class, constant: 'VALID_RESPONSES'))->getValue();

		self::assertSame(expected: $accepted, actual: $this->declared()['advice']['enum']);
	}//end testTheAdviceValuesAreTheOnesTheServiceAccepts()
}//end class
