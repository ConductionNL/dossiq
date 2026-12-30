<?php

/**
 * Tests for SettledTermMarks.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use OCA\Dossiq\Service\Term\SettledTermMarks;
use PHPUnit\Framework\TestCase;

/**
 * The marks a case was last settled for are remembered per case, and only real ones.
 */
class SettledTermMarksTest extends TestCase {

	/**
	 * A remembered mark matches the same mark for the same case only.
	 *
	 * @return void
	 */
	public function testARememberedMarkMatchesItsOwnCaseAndMarkOnly(): void {
		$marks = new SettledTermMarks();
		$marks->remember(caseId: 'case-1', mark: 'm1');

		self::assertTrue(condition: $marks->has(caseId: 'case-1', mark: 'm1'));
		self::assertFalse(condition: $marks->has(caseId: 'case-1', mark: 'm2'));
		self::assertFalse(condition: $marks->has(caseId: 'case-2', mark: 'm1'));
	}//end testARememberedMarkMatchesItsOwnCaseAndMarkOnly()

	/**
	 * Nothing matches before anything is remembered, and a missing mark never matches.
	 *
	 * @return void
	 */
	public function testAMissingMarkNeverMatches(): void {
		$marks = new SettledTermMarks();

		self::assertFalse(condition: $marks->has(caseId: 'case-1', mark: null));

		$marks->remember(caseId: 'case-1', mark: null);
		self::assertFalse(condition: $marks->has(caseId: 'case-1', mark: null));
	}//end testAMissingMarkNeverMatches()

	/**
	 * An instance that names no case is not remembered.
	 *
	 * @return void
	 */
	public function testACaselessInstanceIsNotRemembered(): void {
		$marks = new SettledTermMarks();
		$marks->remember(caseId: '', mark: 'm1');

		self::assertFalse(condition: $marks->has(caseId: '', mark: 'm1'));
	}//end testACaselessInstanceIsNotRemembered()

	/**
	 * Forgetting a case drops its mark and leaves the others.
	 *
	 * @return void
	 */
	public function testForgettingACaseDropsOnlyItsMark(): void {
		$marks = new SettledTermMarks();
		$marks->remember(caseId: 'case-1', mark: 'm1');
		$marks->remember(caseId: 'case-2', mark: 'm2');
		$marks->forget(caseId: 'case-1');

		self::assertFalse(condition: $marks->has(caseId: 'case-1', mark: 'm1'));
		self::assertTrue(condition: $marks->has(caseId: 'case-2', mark: 'm2'));
	}//end testForgettingACaseDropsOnlyItsMark()
}//end class
