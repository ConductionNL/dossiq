<?php

/**
 * Which case values made a term apply, as declared and as recorded.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Term
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use OCA\Dossiq\Service\Term\TermCaseCondition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Term\TermCaseCondition::class)]
class TermCaseConditionTest extends TestCase {

	/**
	 * A running term answers the condition it was chosen under, from its snapshot.
	 *
	 * @return void
	 */
	public function testARecordedConditionIsReadFromTheSnapshot(): void {
		$instance = ['resolutionSnapshot' => ['whenCase' => [' procedure ' => ' uitgebreid ', 'urgent' => true, '' => 'x', 'list' => ['a']]]];

		$this->assertSame(
			expected: ['procedure' => 'uitgebreid', 'urgent' => '1'],
			actual: (new TermCaseCondition())->recordedOn(instance: $instance)
		);
	}//end testARecordedConditionIsReadFromTheSnapshot()

	/**
	 * Without a snapshot, or without a condition in it, nothing was chosen by.
	 *
	 * @return void
	 */
	public function testNoSnapshotOrNoConditionRecordsNothing(): void {
		$condition = new TermCaseCondition();

		$this->assertSame(expected: [], actual: $condition->recordedOn(instance: []));
		$this->assertSame(expected: [], actual: $condition->recordedOn(instance: ['resolutionSnapshot' => 'stale']));
		$this->assertSame(expected: [], actual: $condition->recordedOn(instance: ['resolutionSnapshot' => ['whenCase' => 'procedure']]));
	}//end testNoSnapshotOrNoConditionRecordsNothing()

	/**
	 * Only the candidates whose condition the case meets hold, read from the case in a context.
	 *
	 * @return void
	 */
	public function testOnlyCandidatesTheCaseMeetsHold(): void {
		$candidates = [
			['id' => 'regular', 'whenCase' => ['procedure' => 'regulier']],
			['id' => 'extended', 'whenCase' => ['procedure' => 'uitgebreid']],
			['id' => 'always'],
		];

		$holding = (new TermCaseCondition())->holdingFor(candidates: $candidates, context: ['case' => ['procedure' => ' uitgebreid']]);

		$this->assertSame(expected: ['extended', 'always'], actual: array_column($holding, 'id'));
		$this->assertSame(
			expected: ['regular', 'extended'],
			actual: array_column((new TermCaseCondition())->conditioned(candidates: $candidates), 'id')
		);
	}//end testOnlyCandidatesTheCaseMeetsHold()
}//end class
