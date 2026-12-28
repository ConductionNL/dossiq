<?php

/**
 * Dossiq Case Turnaround Calculation Test
 *
 * The case schema declares (register.d/99-case-turnaround-facts.json) `turnaroundDays` and `decidedWithinTerm` as
 * materialised OpenRegister calculations, so a dashboard can average the
 * turnaround and count the cases decided on time. The evaluator below mirrors
 * the subset of OpenRegister's CalculationEvaluator the two expressions use
 * (if / and / gte / dateDiff / formatDate / prop), so the assertions exercise
 * the expressions as the register file declares them.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Pins the turnaround and within-term calculations of the case schema.
 */
final class CaseTurnaroundCalculationTest extends TestCase {
	/**
	 * The case schema.
	 *
	 * @var array<string, mixed>
	 */
	private array $case;

	/**
	 * Read the case schema from the register.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$json = json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/register.d/99-case-turnaround-facts.json'), true);
		$this->case = $json['components']['schemas']['case'];
	}//end setUp()

	/**
	 * Both are stored calculations, declared as read-only properties with a title and a description,
	 * and the case schema version moves above every other fragment so an instance re-imports it.
	 *
	 * @return void
	 */
	public function testBothAreMaterialisedAndDeclared(): void {
		foreach (glob(__DIR__.'/../../../lib/Settings/register.d/*.json') as $file) {
			$other = (json_decode((string)file_get_contents($file), true)['components']['schemas']['case']['version'] ?? '0');
			if (str_ends_with($file, '99-case-turnaround-facts.json') === false) {
				$this->assertTrue(version_compare($this->case['version'], $other, '>'), basename($file).' carries a newer case version');
			}
		}

		foreach (['turnaroundDays' => 'integer', 'decidedWithinTerm' => 'boolean'] as $field => $type) {
			$calculation = $this->case['configuration']['x-openregister-calculations'][$field];
			$this->assertTrue($calculation['materialise'], $field.' must be stored to be aggregated');
			$this->assertSame($type, $calculation['type']);
			$property = $this->case['properties'][$field];
			$this->assertSame($type, $property['type']);
			$this->assertTrue($property['readOnly']);
			$this->assertNotSame('', trim((string)$property['title']));
			$this->assertNotSame('', trim((string)$property['description']));
		}
	}//end testBothAreMaterialisedAndDeclared()

	/**
	 * The turnaround counts calendar days from start to end, and stays empty while the case is open.
	 *
	 * @return void
	 */
	public function testTurnaroundIsTheDaysFromStartToEnd(): void {
		$this->assertSame(23, $this->calculate('turnaroundDays', ['startDate' => '2026-11-03', 'endDate' => '2026-11-26']));
		$this->assertSame(0, $this->calculate('turnaroundDays', ['startDate' => '2026-11-03', 'endDate' => '2026-11-03']));
		$this->assertNull($this->calculate('turnaroundDays', ['startDate' => '2026-11-03']));
	}//end testTurnaroundIsTheDaysFromStartToEnd()

	/**
	 * A case is decided within its term when it ends on or before its deadline.
	 *
	 * @return void
	 */
	public function testWithinTermComparesTheEndWithTheDeadline(): void {
		$this->assertTrue($this->calculate('decidedWithinTerm', ['endDate' => '2026-11-26', 'deadline' => '2026-12-29']));
		$this->assertTrue($this->calculate('decidedWithinTerm', ['endDate' => '2026-12-29', 'deadline' => '2026-12-29']));
		$this->assertFalse($this->calculate('decidedWithinTerm', ['endDate' => '2026-12-30', 'deadline' => '2026-12-29']));
		$this->assertNull($this->calculate('decidedWithinTerm', ['deadline' => '2026-12-29']));
		$this->assertNull($this->calculate('decidedWithinTerm', ['endDate' => '2026-12-30']));
	}//end testWithinTermComparesTheEndWithTheDeadline()

	/**
	 * Evaluate one of the case's declared calculations over an object.
	 *
	 * @param string               $field  The calculated field.
	 * @param array<string, mixed> $object The case.
	 *
	 * @return mixed
	 */
	private function calculate(string $field, array $object): mixed {
		return $this->eval(expr: $this->case['configuration']['x-openregister-calculations'][$field]['expression'], object: $object);
	}//end calculate()

	/**
	 * A minimal evaluator for the operators the two expressions use.
	 *
	 * @param mixed                $expr   The expression node.
	 * @param array<string, mixed> $object The case.
	 *
	 * @return mixed
	 */
	private function eval(mixed $expr, array $object): mixed {
		if (is_array($expr) === false || array_is_list($expr) === true) {
			return $expr;
		}

		$op   = (string)array_key_first($expr);
		$args = $expr[$op];

		return match ($op) {
			'prop' => ($object[(string)$args] ?? null),
			'and' => array_reduce($args, fn (bool $all, mixed $arg): bool => $all && (bool)$this->eval(expr: $arg, object: $object), true),
			'if' => ((bool)$this->eval(expr: $args[0], object: $object) === true ? $this->eval(expr: $args[1], object: $object) : ($args[2] ?? null)),
			'gte' => ($this->eval(expr: $args[0], object: $object) >= $this->eval(expr: $args[1], object: $object)),
			'formatDate' => (new DateTimeImmutable((string)$this->eval(expr: $args[0], object: $object)))->format($args[1]),
			'dateDiff' => (int)(new DateTimeImmutable((string)$this->eval(expr: $args['from'], object: $object)))
				->diff(new DateTimeImmutable((string)$this->eval(expr: $args['to'], object: $object)))->format('%r%a'),
			default => $this->fail("the evaluator does not model operator '$op'"),
		};
	}//end eval()
}//end class
