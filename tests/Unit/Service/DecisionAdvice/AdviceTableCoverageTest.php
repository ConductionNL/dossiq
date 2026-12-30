<?php

/**
 * AdviceTable loose-shape tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\DecisionAdvice
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/enforcement-lhs/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionAdvice;

use OCA\Dossiq\Service\DecisionAdvice\AdviceTable;
use OCA\Dossiq\Service\DecisionAdvice\DecisionAdviceRefusal;
use OCP\AppFramework\Http;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Stray inputs and rules are skipped; a table without inputs or advice refuses.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\DecisionAdvice\AdviceTable::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionAdvice\DecisionAdviceRefusal::class)]
class AdviceTableCoverageTest extends TestCase {

	/**
	 * Input definitions and rule entries that are not records or scalars are skipped.
	 *
	 * @return void
	 */
	public function testStrayInputsAndEntriesAreSkipped(): void {
		$table = new AdviceTable(
			table: [
				'inputs' => ['not a definition', ['name' => 'grondslag', 'type' => 'string']],
				'rules' => [
					['inputEntries' => [['nested']], 'outputEntries' => ['"toekennen"']],
					['inputEntries' => ['"wet"'], 'outputEntries' => ['afwijzen']],
				],
			]
		);

		self::assertSame(expected: [['name' => 'grondslag', 'type' => 'string', 'options' => ['wet']]], actual: $table->offeredInputs());
		self::assertSame(expected: ['grondslag' => 'wet'], actual: $table->declaredValues(inputs: ['grondslag' => ' wet ']));
	}//end testStrayInputsAndEntriesAreSkipped()

	/**
	 * A table whose inputs are not a list declares none, and refuses with 409.
	 *
	 * @return void
	 */
	public function testATableWithoutInputsRefuses(): void {
		try {
			(new AdviceTable(table: ['inputs' => 'grondslag']))->declaredValues(inputs: ['grondslag' => 'wet']);
			self::fail(message: 'expected a refusal');
		} catch (DecisionAdviceRefusal $e) {
			self::assertSame(expected: 'De beslistabel declareert geen invoer', actual: $e->getMessage());
			self::assertSame(expected: Http::STATUS_CONFLICT, actual: $e->getStatus());
		}
	}//end testATableWithoutInputsRefuses()

	/**
	 * An empty advice for the declared output refuses with 422.
	 *
	 * @return void
	 */
	public function testAnEmptyAdviceRefuses(): void {
		$table = new AdviceTable(table: ['outputs' => [['name' => 'advies']]]);

		self::assertSame(expected: 'toekennen', actual: $table->recommendation(outputs: ['advies' => 'toekennen']));

		try {
			$table->recommendation(outputs: ['advies' => '  ', 'other' => 'x']);
			self::fail(message: 'expected a refusal');
		} catch (DecisionAdviceRefusal $e) {
			self::assertSame(expected: Http::STATUS_UNPROCESSABLE_ENTITY, actual: $e->getStatus());
		}
	}//end testAnEmptyAdviceRefuses()
}//end class
