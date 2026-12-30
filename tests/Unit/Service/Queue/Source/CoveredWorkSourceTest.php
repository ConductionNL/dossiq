<?php

/**
 * Unit tests for CoveredWorkSource: the cases and tasks the reader covers for
 * an absent colleague become rows naming that colleague; rows without an id
 * or an absentee are not covered work.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Queue\Source;

use OCA\Dossiq\Service\Queue\Source\CoveredWorkSource;
use OCA\Dossiq\Service\SubstitutionService;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Queue\Source\CoveredWorkSource::class)]
#[UsesClass(\OCA\Dossiq\Service\Queue\QueueItem::class)]
class CoveredWorkSourceTest extends TestCase {
	use PersonalSourcesL10n;

	private SubstitutionService&MockObject $substitutions;

	protected function setUp(): void {
		parent::setUp();
		$this->substitutions = $this->createMock(SubstitutionService::class);
	}//end setUp()

	public function testCoveredCasesThenTasksBecomeRowsNamingTheAbsentee(): void {
		$this->substitutions->expects($this->once())->method('getSubstitutedWorkFor')->with('alice')->willReturn(
			[
				'cases' => [
					['id' => 'case-1', 'title' => 'Bezwaar', 'priority' => 'high', 'deadline' => ' 2026-12-01 ', '_substituted' => ['absentee' => ' bob ']],
					['uuid' => 'case-2', 'deadline' => '', '_substituted' => ['absentee' => 'bob']],
					['id' => 'case-3', '_substituted' => ['absentee' => '']],
					['id' => '', '_substituted' => ['absentee' => 'bob']],
					['id' => 'case-5', '_substituted' => 'bob'],
				],
				'tasks' => [
					['id' => 't-1', 'title' => 'Bel', 'dueAt' => '2026-12-03', 'deadline' => '2026-01-01', '_substituted' => ['absentee' => 'carol']],
				],
			]
		);

		$items = (new CoveredWorkSource($this->substitutions, $this->l10n()))->itemsFor('alice');

		$this->assertSame(
			['covered-work:case:case-1', 'covered-work:case:case-2', 'covered-work:task:t-1'],
			array_map(static fn ($item): string => $item->identity(), $items)
		);
		$this->assertSame(['Bezwaar', 'high', '2026-12-01', 'bob', true], [$items[0]->title, $items[0]->priority, $items[0]->dueAt, $items[0]->coveredFor, $items[0]->isCovered()]);
		$this->assertSame(['name' => 'CaseDetail', 'params' => ['id' => 'case-1']], $items[0]->route);
		$this->assertSame(['case-2', null], [$items[1]->title, $items[1]->dueAt]);
		$this->assertSame(['2026-12-03', 'carol'], [$items[2]->dueAt, $items[2]->coveredFor]);
		$this->assertSame(['name' => 'TaskDetail', 'params' => ['id' => 't-1']], $items[2]->route);
	}//end testCoveredCasesThenTasksBecomeRowsNamingTheAbsentee()

	/**
	 * A covered item says whose work it is by name and until when, so the
	 * queue can write "For Bob Jansen, until 2 Nov" (board DqAssignedToMe);
	 * the reader's own work carries neither.
	 *
	 * @spec openspec/specs/handler-vervanging-waarneming/spec.md#requirement-active-substitution-must-route-the-absent-handlers-workload-to-the-waarnemer
	 *
	 * @return void
	 */
	public function testACoveredItemCarriesTheAbsenteesNameAndTheLastDay(): void {
		$this->substitutions->method('getSubstitutedWorkFor')->willReturn(
			[
				'cases' => [
					['id' => 'case-1', '_substituted' => ['absentee' => 'bob', 'until' => '2026-11-02']],
					['id' => 'case-2', '_substituted' => ['absentee' => 'ghost', 'until' => '2026-11-02T00:00:00+00:00']],
					['id' => 'case-3', '_substituted' => ['absentee' => 'bob', 'until' => 'soon']],
				],
			]
		);
		$users = $this->createMock(IUserManager::class);
		$users->method('getDisplayName')->willReturnMap([['bob', 'Bob Jansen'], ['ghost', null]]);

		$source = new CoveredWorkSource(substitutions: $this->substitutions, l10n: $this->l10n(), users: $users);
		$items  = $source->itemsFor(userId: 'alice');

		$this->assertSame(expected: ['Bob Jansen', '2026-11-02'], actual: [$items[0]->coveredForName(), $items[0]->coveredUntil()]);
		$this->assertSame(expected: ['ghost', '2026-11-02'], actual: [$items[1]->coveredForName(), $items[1]->coveredUntil()]);
		$this->assertSame(expected: ['Bob Jansen', null], actual: [$items[2]->coveredForName(), $items[2]->coveredUntil()]);

		$wire = $items[0]->jsonSerialize();
		$this->assertSame(
			expected: ['bob', true, 'Bob Jansen', '2026-11-02'],
			actual: [$wire['coveredFor'], $wire['covered'], $wire['coveredForName'], $wire['coveredUntil']]
		);
	}//end testACoveredItemCarriesTheAbsenteesNameAndTheLastDay()

	/**
	 * Without a user manager the name is the user id; the reader's own
	 * items carry no name and no last day on the wire.
	 *
	 * @spec openspec/specs/handler-vervanging-waarneming/spec.md#requirement-active-substitution-must-route-the-absent-handlers-workload-to-the-waarnemer
	 *
	 * @return void
	 */
	public function testWithoutAUserManagerTheNameIsTheUserIdAndOwnWorkCarriesNeither(): void {
		$this->substitutions->method('getSubstitutedWorkFor')->willReturn(['cases' => [['id' => 'case-1', '_substituted' => ['absentee' => 'bob']]]]);

		$source = new CoveredWorkSource(substitutions: $this->substitutions, l10n: $this->l10n());
		$items  = $source->itemsFor(userId: 'alice');

		$this->assertSame(expected: ['bob', null], actual: [$items[0]->coveredForName(), $items[0]->coveredUntil()]);
		$own = (new \OCA\Dossiq\Service\Queue\QueueItem(fields: ['source' => 'cases', 'subjectType' => 'case', 'subjectId' => 'c', 'title' => 'Own']))
			->withCover(name: 'X', until: '2026-11-02')
			->jsonSerialize();
		$this->assertArrayNotHasKey(key: 'coveredForName', array: $own);
		$this->assertArrayNotHasKey(key: 'coveredUntil', array: $own);
	}//end testWithoutAUserManagerTheNameIsTheUserIdAndOwnWorkCarriesNeither()

	public function testNoOrMalformedCoveredWorkGivesNoRows(): void {
		$this->substitutions->method('getSubstitutedWorkFor')->willReturnOnConsecutiveCalls([], ['cases' => 'none', 'tasks' => null]);
		$source = new CoveredWorkSource($this->substitutions, $this->l10n());

		$this->assertSame([], $source->itemsFor('alice'));
		$this->assertSame([], $source->itemsFor('alice'));
	}//end testNoOrMalformedCoveredWorkGivesNoRows()

	public function testTheSourceDescribesItself(): void {
		$source = new CoveredWorkSource($this->substitutions, $this->l10n());

		$this->assertSame('covered-work', $source->name());
		$this->assertSame('Work you are covering', $source->label());
		$this->assertSame('Covered work leaves when your colleague is back, or when the work is done.', $source->closesWhen());
		$this->assertSame(['notification:substitutionRegisteredForSubstitute'], $source->mechanisms());
	}//end testTheSourceDescribesItself()
}//end class
