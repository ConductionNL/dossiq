<?php

/**
 * AnchoredDeadline anchor-resolution edge tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Term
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
 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use OCA\Dossiq\Service\Term\AnchoredDeadline;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Edges of how an anchor resolves to a date.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Term\AnchoredDeadline::class)]
class AnchoredDeadlineCoverageTest extends TestCase {

	/**
	 * Compute a one-term rule against a case.
	 *
	 * @param array<string, mixed> $case   The case.
	 * @param string               $offset The term offset.
	 *
	 * @return array<string, mixed> The computation.
	 */
	private function computeOne(array $case, string $offset = 'P8D'): array {
		return (new AnchoredDeadline())->compute(
			rule: ['terms' => [['anchor' => 'received', 'offset' => $offset, 'label' => 'Term']]],
			case: $case
		);
	}//end computeOne()

	/**
	 * An empty offset keeps the anchor date as the deadline.
	 *
	 * @return void
	 */
	public function testEmptyOffsetKeepsAnchorDate(): void {
		$result = $this->computeOne(case: ['received' => '2024-05-01T10:00:00Z'], offset: '');

		$this->assertSame(expected: '2024-05-01', actual: $result['deadline']);
		$this->assertTrue(condition: $result['basis'][0]['decides']);
	}//end testEmptyOffsetKeepsAnchorDate()

	/**
	 * A non-string or impossible anchor value yields no date.
	 *
	 * @return void
	 */
	public function testNonStringAndImpossibleDatesYieldNothing(): void {
		$this->assertSame(expected: '', actual: $this->computeOne(case: ['received' => 20240501])['deadline']);

		$impossible = $this->computeOne(case: ['received' => '2024-02-30']);
		$this->assertSame(expected: '', actual: $impossible['deadline']);
		$this->assertSame(expected: '', actual: $impossible['basis'][0]['anchorDate']);
		$this->assertFalse(condition: $impossible['basis'][0]['decides']);
	}//end testNonStringAndImpossibleDatesYieldNothing()

	/**
	 * Properties stored as a JSON string are decoded and searched.
	 *
	 * @return void
	 */
	public function testJsonEncodedPropertiesAreRead(): void {
		$result = $this->computeOne(
			case: ['properties' => json_encode(value: [['name' => 'received', 'value' => '2024-01-10']])]
		);

		$this->assertSame(expected: '2024-01-18', actual: $result['deadline']);
		$this->assertSame(expected: '2024-01-10', actual: $result['basis'][0]['anchorDate']);
	}//end testJsonEncodedPropertiesAreRead()

	/**
	 * Unreadable properties or a missing answer yield no date.
	 *
	 * @return void
	 */
	public function testUnreadableOrMissingPropertiesYieldNothing(): void {
		$this->assertSame(expected: '', actual: $this->computeOne(case: ['properties' => 'not json'])['deadline']);
		$this->assertSame(expected: '', actual: $this->computeOne(case: ['properties' => 42])['deadline']);
		$this->assertSame(
			expected: '',
			actual: $this->computeOne(case: ['properties' => [['name' => 'other', 'value' => '2024-01-10'], 'x' => 'y']])['deadline']
		);
	}//end testUnreadableOrMissingPropertiesYieldNothing()

	/**
	 * An opensAt edge without an anchor gives an empty window start.
	 *
	 * @return void
	 */
	public function testOpensAtWithoutAnchorIsEmpty(): void {
		$result = (new AnchoredDeadline())->compute(
			rule: ['opensAt' => ['offset' => 'P1D']],
			case: ['received' => '2024-01-10']
		);

		$this->assertSame(expected: '', actual: $result['opensAt']);
		$this->assertSame(expected: '', actual: $result['deadline']);
		$this->assertSame(expected: 'opens', actual: $result['basis'][0]['edge']);
		$this->assertSame(expected: '', actual: $result['basis'][0]['anchorDate']);
	}//end testOpensAtWithoutAnchorIsEmpty()
}//end class
