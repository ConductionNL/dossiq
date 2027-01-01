<?php

/**
 * How the services that read OpenRegister rows turn a result into an array.
 *
 * Pins each private toArray() copy before they share one helper: an array is
 * kept, an object's jsonSerialize() array is used, and anything else (an
 * object without it, a serialisation that is not an array, a scalar, null)
 * becomes an empty array. The copies hold no state, so they are reached by
 * reflection on an instance built without its constructor.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Support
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use ArrayObject;
use JsonSerializable;
use OCA\Dossiq\Controller\SubsidieRegisterController;
use OCA\Dossiq\Service\Kcc\CallbackService;
use OCA\Dossiq\Service\Kcc\ContactMomentService;
use OCA\Dossiq\Service\Kcc\RoutingRuleService;
use OCA\Dossiq\Service\DecisionMoves;
use OCA\Dossiq\Service\Transitions\CaseResultWriter;
use OCA\Dossiq\Service\Transitions\CaseTypeReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use stdClass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Every copy answers the same array for the same result.
 *
 * @spec openspec/specs/case-management/spec.md
 */
#[CoversClass(\OCA\Dossiq\Controller\SubsidieRegisterController::class)]
#[CoversClass(\OCA\Dossiq\Service\Kcc\CallbackService::class)]
#[CoversClass(\OCA\Dossiq\Service\Kcc\ContactMomentService::class)]
#[CoversClass(\OCA\Dossiq\Service\Kcc\RoutingRuleService::class)]
#[CoversClass(\OCA\Dossiq\Service\DecisionMoves::class)]
#[CoversClass(\OCA\Dossiq\Service\Transitions\CaseResultWriter::class)]
#[CoversClass(\OCA\Dossiq\Service\Transitions\CaseTypeReader::class)]
#[UsesClass(\OCA\Dossiq\Service\Queue\QueueCaseFacts::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
class ResultArrayContactCopiesTest extends TestCase {
	/**
	 * Every class carrying a copy, crossed with every kind of result.
	 *
	 * @return array<string, array{0: class-string, 1: mixed, 2: array<mixed>}>
	 */
	public static function cases(): array {
		$classes = [
			SubsidieRegisterController::class,
			CallbackService::class,
			ContactMomentService::class,
			RoutingRuleService::class,
			DecisionMoves::class,
			CaseResultWriter::class,
			CaseTypeReader::class,
		];
		$cases = [];
		foreach ($classes as $class) {
			foreach (self::results() as $kind => [$value, $expected]) {
				$cases[$class . ' ' . $kind] = [$class, $value, $expected];
			}
		}

		return $cases;
	}//end cases()

	/**
	 * Each kind of result with the array it becomes.
	 *
	 * @return array<string, array{0: mixed, 1: array<mixed>}>
	 */
	private static function results(): array {
		$object = new stdClass();
		$object->id = 'plain';

		return [
			'array' => [['id' => 'a'], ['id' => 'a']],
			'empty array' => [[], []],
			'serialisable to an array' => [self::serialisable(value: ['id' => 'b']), ['id' => 'b']],
			'serialisable to a string' => [self::serialisable(value: 'b'), []],
			'object without jsonSerialize' => [$object, []],
			'array object without jsonSerialize' => [new ArrayObject(['id' => 'c']), []],
			'string' => ['abc', []],
			'integer' => [7, []],
			'null' => [null, []],
		];
	}//end results()

	/**
	 * A result whose jsonSerialize() answers the given value.
	 *
	 * @param mixed $value What jsonSerialize() answers.
	 *
	 * @return JsonSerializable The result.
	 */
	private static function serialisable(mixed $value): JsonSerializable {
		return new class ($value) implements JsonSerializable {
			/**
			 * Constructor.
			 *
			 * @param mixed $value What jsonSerialize() answers.
			 */
			public function __construct(private readonly mixed $value) {
			}//end __construct()

			/**
			 * The configured value.
			 *
			 * @return mixed The value.
			 */
			public function jsonSerialize(): mixed {
				return $this->value;
			}//end jsonSerialize()
		};
	}//end serialisable()

	/**
	 * The copy turns the result into the expected array.
	 *
	 * @param class-string $class    The class carrying the copy.
	 * @param mixed        $value    The result.
	 * @param array<mixed> $expected The array it becomes.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testTheResultBecomesTheExpectedArray(string $class, mixed $value, array $expected): void {
		$subject = (new ReflectionClass($class))->newInstanceWithoutConstructor();

		self::assertSame(expected: $expected, actual: (new ReflectionMethod($subject, 'toArray'))->invoke($subject, $value));
	}//end testTheResultBecomesTheExpectedArray()
}//end class
