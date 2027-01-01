<?php

/**
 * CaseFieldValue Unit Tests
 *
 * Reading one field of a case: the flat key when the case has it, otherwise
 * the value of the first named entry of its properties list, otherwise null.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Support;

use OCA\Dossiq\Support\CaseFieldValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for CaseFieldValue.
 */
#[CoversClass(\OCA\Dossiq\Support\CaseFieldValue::class)]
final class CaseFieldValueTest extends TestCase {

	/**
	 * A flat key wins over a property of the same name.
	 *
	 * @return void
	 */
	public function testAFlatKeyWinsOverAProperty(): void {
		$case = [
			'status' => 'open',
			'properties' => [['name' => 'status', 'value' => 'closed']],
		];

		$this->assertSame(expected: 'open', actual: (new CaseFieldValue())->valueOf(case: $case, field: 'status'));
	}//end testAFlatKeyWinsOverAProperty()

	/**
	 * Without a flat key the first entry of that name answers.
	 *
	 * @return void
	 */
	public function testTheFirstNamedPropertyAnswers(): void {
		$case = [
			'properties' => [
				['name' => 'amount', 'value' => 10],
				['name' => 'reason', 'value' => 'first'],
				['name' => 'reason', 'value' => 'second'],
			],
		];

		$reader = new CaseFieldValue();
		$this->assertSame(expected: 'first', actual: $reader->valueOf(case: $case, field: 'reason'));
		$this->assertSame(expected: 10, actual: $reader->valueOf(case: $case, field: 'amount'));
	}//end testTheFirstNamedPropertyAnswers()

	/**
	 * A null flat key is not an answer, so the properties are asked.
	 *
	 * @return void
	 */
	public function testANullFlatKeyFallsThroughToTheProperties(): void {
		$case = ['reason' => null, 'properties' => [['name' => 'reason', 'value' => 'from properties']]];

		$this->assertSame(
			expected: 'from properties',
			actual: (new CaseFieldValue())->valueOf(case: $case, field: 'reason')
		);
	}//end testANullFlatKeyFallsThroughToTheProperties()

	/**
	 * A field nobody holds, a properties list that is not a list, and a property without a value are all null.
	 *
	 * @return void
	 */
	public function testWhatIsNotThereIsNull(): void {
		$reader = new CaseFieldValue();

		$this->assertNull(actual: $reader->valueOf(case: [], field: 'reason'));
		$this->assertNull(actual: $reader->valueOf(case: ['properties' => 'text'], field: 'reason'));
		$this->assertNull(actual: $reader->valueOf(case: ['properties' => [['name' => 'other', 'value' => 1]]], field: 'reason'));
		$this->assertNull(actual: $reader->valueOf(case: ['properties' => [['name' => 'reason']]], field: 'reason'));
		$this->assertNull(actual: $reader->valueOf(case: ['properties' => ['reason', 5]], field: 'reason'));
	}//end testWhatIsNotThereIsNull()
}//end class
