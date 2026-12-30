<?php

/**
 * StalledCaseDetector waiting-on tests: which milestone an open case waits on.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Milestone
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
 * @spec openspec/specs/milestone-tracking/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Milestone;

use OCA\Dossiq\Service\Milestone\MilestoneRepository;
use OCA\Dossiq\Service\Milestone\MilestoneSchedule;
use OCA\Dossiq\Service\Milestone\StalledCaseDetector;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\WorkingDayCalculator;
use PHPUnit\Framework\TestCase;

/**
 * An open case waits on its first unreached milestone, and is late when that milestone's deadline has passed.
 *
 * @covers \OCA\Dossiq\Service\Milestone\StalledCaseDetector
 * @uses \OCA\Dossiq\Service\Milestone\MilestoneSchedule
 * @uses \OCA\Dossiq\Service\Milestone\MilestoneProjection
 * @uses \OCA\Dossiq\Service\Milestone\ChainStep
 * @uses \OCA\Dossiq\Service\Milestone\StallCandidate
 * @uses \OCA\Dossiq\Service\Milestone\StallWindow
 * @uses \OCA\Dossiq\Service\Term\DayCount
 * @uses \OCA\Dossiq\Service\WorkingDayCalculator
 */
final class StalledCaseDetectorWaitingOnTest extends TestCase {

	/**
	 * Two milestones: m1 due 5 working days after the start, m2 due 3 after that.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function definitions(): array {
		return [
			// Listed out of order on purpose: the detector sorts on `order`.
			['id' => 'd2', 'identifier' => 'm2', 'label' => 'Assessment', 'order' => 2, 'expectedDurationWorkingDays' => 3],
			['id' => 'd1', 'identifier' => 'm1', 'label' => 'Documents complete', 'order' => 1, 'expectedDurationWorkingDays' => 5],
		];
	}//end definitions()

	/**
	 * The detector over a repository that serves these definitions and records.
	 *
	 * @param array<int, array<string, mixed>> $definitions The case type's milestones.
	 * @param array<int, array<string, mixed>> $records      The milestones the case reached.
	 *
	 * @return StalledCaseDetector
	 */
	private function detector(array $definitions, array $records=[]): StalledCaseDetector {
		$repository = $this->createMock(originalClassName: MilestoneRepository::class);
		$repository->method('findDefinitions')->willReturn($definitions);
		$repository->method('findRecords')->willReturn($records);

		return new StalledCaseDetector(
			settingsService: $this->createMock(originalClassName: SettingsService::class),
			repository: $repository,
			workingDays: new WorkingDayCalculator(),
			schedule: new MilestoneSchedule(workingDays: new WorkingDayCalculator()),
		);
	}//end detector()

	/**
	 * A case opened on a Monday in 2020, still open.
	 *
	 * @param array<string, mixed> $overrides Fields that replace the defaults.
	 *
	 * @return array<string, mixed>
	 */
	private function openCase(array $overrides=[]): array {
		return array_merge(
			['id' => 'zaak-1', 'title' => 'Permit', 'caseType' => 'ct-1', 'status' => 'in progress', 'startDate' => '2020-01-06', 'assignee' => 'alice'],
			$overrides
		);
	}//end openCase()

	/**
	 * With nothing reached the case waits on the first milestone, whose deadline is counted in working days.
	 *
	 * @return void
	 */
	public function testACaseWithNothingReachedWaitsOnTheFirstMilestoneAndIsLate(): void {
		$row = $this->detector(definitions: $this->definitions())->waitingOn(case: $this->openCase());

		$this->assertNotNull(actual: $row);
		$this->assertSame(expected: 'zaak-1', actual: $row['caseId']);
		$this->assertSame(expected: 'm1', actual: $row['milestoneIdentifier']);
		$this->assertSame(expected: 'Documents complete', actual: $row['milestoneLabel']);
		$this->assertSame(expected: '2020-01-13', actual: $row['deadline']);
		$this->assertGreaterThan(expected: 0, actual: $row['daysOverdue']);
		$this->assertSame(expected: 'Permit', actual: $row['caseTitle']);
		$this->assertSame(expected: 'ct-1', actual: $row['caseType']);
		$this->assertSame(expected: 'alice', actual: $row['assignee']);
	}//end testACaseWithNothingReachedWaitsOnTheFirstMilestoneAndIsLate()

	/**
	 * Once the first milestone is reached the case waits on the second.
	 *
	 * @return void
	 */
	public function testAReachedMilestoneMovesTheWaitToTheNextOne(): void {
		$records = [['milestoneDefinition' => 'd1', 'milestoneIdentifier' => 'm1', 'reached' => true, 'reachedAt' => '2020-01-08T10:00:00+00:00']];

		$row = $this->detector(definitions: $this->definitions(), records: $records)->waitingOn(case: $this->openCase());

		$this->assertNotNull(actual: $row);
		$this->assertSame(expected: 'm2', actual: $row['milestoneIdentifier']);
		$this->assertSame(expected: 'Assessment', actual: $row['milestoneLabel']);
	}//end testAReachedMilestoneMovesTheWaitToTheNextOne()

	/**
	 * A record marked as not reached does not count: the case still waits on that milestone.
	 *
	 * @return void
	 */
	public function testAReversedRecordDoesNotCountAsReached(): void {
		$records = [['milestoneDefinition' => 'd1', 'milestoneIdentifier' => 'm1', 'reached' => false, 'reachedAt' => '2020-01-08']];

		$row = $this->detector(definitions: $this->definitions(), records: $records)->waitingOn(case: $this->openCase());

		$this->assertNotNull(actual: $row);
		$this->assertSame(expected: 'm1', actual: $row['milestoneIdentifier']);
	}//end testAReversedRecordDoesNotCountAsReached()

	/**
	 * A case with every milestone reached is complete, not stalled.
	 *
	 * @return void
	 */
	public function testACaseWithEveryMilestoneReachedWaitsOnNothing(): void {
		$records = [
			['milestoneDefinition' => 'd1', 'milestoneIdentifier' => 'm1', 'reached' => true, 'reachedAt' => '2020-01-08'],
			['milestoneDefinition' => 'd2', 'milestoneIdentifier' => 'm2', 'reached' => true, 'reachedAt' => '2020-01-09'],
		];

		$this->assertNull(actual: $this->detector(definitions: $this->definitions(), records: $records)->waitingOn(case: $this->openCase()));
	}//end testACaseWithEveryMilestoneReachedWaitsOnNothing()

	/**
	 * A closed case waits on nothing, whatever its milestones say.
	 *
	 * @return void
	 */
	public function testAClosedCaseWaitsOnNothing(): void {
		$detector = $this->detector(definitions: $this->definitions());

		foreach (['Closed', 'handled', 'Refused', 'withdrawn', 'archived'] as $status) {
			$this->assertNull(actual: $detector->waitingOn(case: $this->openCase(overrides: ['status' => $status])), message: $status);
		}
	}//end testAClosedCaseWaitsOnNothing()

	/**
	 * A case type with no milestones, or a case with no start, no id or no case type, waits on nothing.
	 *
	 * @return void
	 */
	public function testACaseThatCannotBeScheduledWaitsOnNothing(): void {
		$this->assertNull(actual: $this->detector(definitions: [])->waitingOn(case: $this->openCase()));

		$detector = $this->detector(definitions: $this->definitions());
		$this->assertNull(actual: $detector->waitingOn(case: $this->openCase(overrides: ['startDate' => '', 'created' => ''])));
		$this->assertNull(actual: $detector->waitingOn(case: $this->openCase(overrides: ['id' => ''])));
		$this->assertNull(actual: $detector->waitingOn(case: $this->openCase(overrides: ['caseType' => ''])));
	}//end testACaseThatCannotBeScheduledWaitsOnNothing()

	/**
	 * A milestone whose deadline is still ahead is reported with a negative number of days overdue.
	 *
	 * @return void
	 */
	public function testAMilestoneNotYetDueReadsAsNegativeDaysOverdue(): void {
		$future = (new \DateTimeImmutable('today'))->modify('+60 days')->format('Y-m-d');

		$row = $this->detector(definitions: $this->definitions())->waitingOn(case: $this->openCase(overrides: ['startDate' => $future]));
		$this->assertNotNull(actual: $row);
		$this->assertLessThan(expected: 0, actual: $row['daysOverdue']);
	}//end testAMilestoneNotYetDueReadsAsNegativeDaysOverdue()
}//end class
