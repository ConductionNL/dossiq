<?php

/**
 * CaseTermsService edge-case unit tests
 *
 * The one-read overview of a case's clocks (phases done, term consumed, the
 * rule and the recorded moves), the standing of a single term instance, and
 * the dates nobody can read: absent, equal, unparseable.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/termijn-binding/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Dossiq\Service\CaseTermsService;
use OCA\Dossiq\Service\Term\CaseTermSources;
use OCA\Dossiq\Service\Term\TermMoveHistory;
use OCA\Dossiq\Service\TermDeclarationReader;
use OCA\Dossiq\Service\TermKind;
use OCA\Dossiq\Service\TermService;
use OCA\Dossiq\Service\TermTimerService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Edge cases of CaseTermsService.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseTermsService::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\CaseTermSources::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\DayCount::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermsByKind::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermCaseCondition::class)]
#[UsesClass(\OCA\Dossiq\Service\TermKind::class)]
class CaseTermsServiceEdgesTest extends TestCase {

	/**
	 * The term store mock.
	 *
	 * @var TermService&MockObject
	 */
	private TermService $termService;

	/**
	 * The declarations mock.
	 *
	 * @var TermDeclarationReader&MockObject
	 */
	private TermDeclarationReader $declarations;

	/**
	 * The move history mock.
	 *
	 * @var TermMoveHistory&MockObject
	 */
	private TermMoveHistory $moves;

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The service under test.
	 *
	 * @var CaseTermsService
	 */
	private CaseTermsService $service;

	/**
	 * Wire the service against mocked sources.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->termService = $this->createMock(originalClassName: TermService::class);
		$this->declarations = $this->createMock(originalClassName: TermDeclarationReader::class);
		$this->moves = $this->createMock(originalClassName: TermMoveHistory::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);

		$this->service = new CaseTermsService(
			sources: new CaseTermSources(
				termService: $this->termService,
				declarations: $this->declarations,
				timers: $this->createMock(originalClassName: TermTimerService::class),
			),
			logger: $this->logger,
			moves: $this->moves,
		);
	}//end setUp()

	/**
	 * Four declared phases, as `phasesOf()` answers them.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function fourPhases(): array {
		return [['id' => 'st-1'], ['id' => 'st-2'], ['id' => 'st-3'], ['id' => 'st-4']];
	}//end fourPhases()

	/**
	 * A statutory term from 1 to 11 January, and a planned term overdue since the 3rd.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function twoInstances(): array {
		return [
			[
				'id' => 'stat-1',
				'kind' => TermKind::STATUTORY,
				'startDate' => '2026-01-01T00:00:00+01:00',
				'endDateCalculated' => '2026-01-11',
				'status' => 'lopend',
				'engineTimerId' => 'timer-1',
			],
			[
				'uuid' => 'plan-1',
				'kind' => TermKind::PLANNED,
				'startDate' => '2026-01-01',
				'endDateCurrent' => '2026-01-03',
				'status' => 'paused',
				'chasesSent' => -4,
			],
		];
	}//end twoInstances()

	/**
	 * The overview reads the case's own type and phase, halves phases and term, and carries the rule and moves.
	 *
	 * @return void
	 */
	public function testOverviewReadsTheCaseTypeAndPhaseAndHalvesPhasesAndTerm(): void {
		$rule = ['opensAt' => 'receivedAt', 'deadline' => '2026-01-11', 'basis' => []];
		$move = [['from' => '2026-01-09', 'to' => '2026-01-11', 'reason' => 'pause']];

		$this->declarations->expects($this->once())->method('caseContext')->with('case-1')
			->willReturn(['caseType' => 'ct-1', 'status' => 'st-2']);
		$this->declarations->expects($this->once())->method('phasesOf')->with('ct-1')
			->willReturn($this->fourPhases());
		$this->declarations->expects($this->once())->method('deadlineRuleOf')->with('case-1')
			->willReturn($rule);
		$this->termService->method('instancesForCase')->with('case-1')->willReturn($this->twoInstances());
		$this->moves->method('movesFor')->willReturnCallback(
			static fn (array $instance): array => (($instance['engineTimerId'] ?? '') === 'timer-1') ? $move : []
		);

		$overview = $this->service->overviewFor(caseId: 'case-1', now: new DateTimeImmutable('2026-01-06 15:00'));

		self::assertSame('case-1', $overview['case']);
		self::assertSame($rule, $overview['rule']);
		// One phase of four is behind the case (25) and half the term is gone (50): 37.5 rounds to 38.
		self::assertSame(
			[
				'progress' => 38,
				'daysLeft' => 5,
				'phasesDone' => 1,
				'phasesTotal' => 4,
				'termConsumed' => 50,
				'phaseOverdue' => false,
				'plannedOverdue' => true,
				'statutoryOverdue' => false,
			],
			$overview['progress']
		);

		self::assertCount(2, $overview['terms']);
		[$statutory, $planned] = $overview['terms'];
		self::assertSame('stat-1', $statutory['id']);
		self::assertSame('2026-01-11', $statutory['endDate']);
		self::assertSame(5, $statutory['daysLeft']);
		self::assertFalse($statutory['overdue']);
		self::assertTrue($statutory['citizenVisible']);
		self::assertSame($move, $statutory['moves']);
		self::assertSame([], $statutory['chosenBy']);

		self::assertSame('plan-1', $planned['id']);
		self::assertSame(-3, $planned['daysLeft']);
		self::assertTrue($planned['overdue']);
		self::assertFalse($planned['citizenVisible']);
		self::assertSame(0, $planned['chasesSent']);
		self::assertSame([], $planned['moves']);
	}//end testOverviewReadsTheCaseTypeAndPhaseAndHalvesPhasesAndTerm()

	/**
	 * A phase the case type does not declare counts no phases done.
	 *
	 * @return void
	 */
	public function testAnUndeclaredPhaseCountsNoPhasesDone(): void {
		$this->declarations->method('phasesOf')->with('ct-1')->willReturn($this->fourPhases());
		$this->termService->method('instancesForCase')->willReturn($this->twoInstances());

		$progress = $this->service->progressFor(
			caseId: 'case-1',
			caseTypeId: 'ct-1',
			statusTypeId: 'st-gone',
			now: new DateTimeImmutable('2026-01-06')
		);

		self::assertSame(0, $progress['phasesDone']);
		self::assertSame(4, $progress['phasesTotal']);
		self::assertSame(50, $progress['termConsumed']);
		self::assertSame(25, $progress['progress']);
	}//end testAnUndeclaredPhaseCountsNoPhasesDone()

	/**
	 * A case without a statutory term reads phases only, with no term consumed and no days left.
	 *
	 * @return void
	 */
	public function testACaseWithoutAStatutoryTermReadsPhasesOnly(): void {
		$this->declarations->method('phasesOf')->with('ct-1')->willReturn($this->fourPhases());
		$this->termService->method('instancesForCase')->willReturn([$this->twoInstances()[1]]);

		self::assertSame(
			[
				'progress' => 38,
				'daysLeft' => 0,
				'phasesDone' => 3,
				'phasesTotal' => 4,
				'termConsumed' => 0,
				'phaseOverdue' => false,
				'plannedOverdue' => true,
				'statutoryOverdue' => false,
			],
			$this->service->progressFor(
				caseId: 'case-1',
				caseTypeId: 'ct-1',
				statusTypeId: 'st-4',
				now: new DateTimeImmutable('2026-01-06')
			)
		);
	}//end testACaseWithoutAStatutoryTermReadsPhasesOnly()

	/**
	 * The standing of one instance falls back to the calculated end and counts as the case page does.
	 *
	 * @return void
	 */
	public function testStandingOfReadsTheCalculatedEndWhenNoCurrentEnd(): void {
		$this->logger->expects($this->never())->method('warning');

		self::assertSame(
			['endDate' => '2026-01-11', 'progressPercent' => 80, 'daysLeft' => 2],
			$this->service->standingOf(
				instance: ['startDate' => '2026-01-01', 'endDateCalculated' => '2026-01-11'],
				now: new DateTimeImmutable('2026-01-09 18:00')
			)
		);

		// A start after today has consumed nothing.
		self::assertSame(
			['endDate' => '2026-01-11', 'progressPercent' => 0, 'daysLeft' => 10],
			$this->service->standingOf(
				instance: ['startDate' => '2026-01-05', 'endDateCurrent' => '2026-01-11', 'endDateCalculated' => '2026-01-20'],
				now: new DateTimeImmutable('2026-01-01')
			)
		);
	}//end testStandingOfReadsTheCalculatedEndWhenNoCurrentEnd()

	/**
	 * A term that ends the day it starts is fully consumed, whatever today is.
	 *
	 * @return void
	 */
	public function testATermEndingOnItsStartDayIsFullyConsumed(): void {
		self::assertSame(
			['endDate' => '2026-02-01', 'progressPercent' => 100, 'daysLeft' => 31],
			$this->service->standingOf(
				instance: ['startDate' => '2026-02-01T09:30:00', 'endDateCurrent' => '2026-02-01'],
				now: new DateTimeImmutable('2026-01-01')
			)
		);
	}//end testATermEndingOnItsStartDayIsFullyConsumed()

	/**
	 * Absent dates read as nothing consumed and nothing left, without a warning.
	 *
	 * @return void
	 */
	public function testAbsentDatesReadAsZero(): void {
		$this->logger->expects($this->never())->method('warning');

		self::assertSame(
			['endDate' => '', 'progressPercent' => 0, 'daysLeft' => 0],
			$this->service->standingOf(instance: ['startDate' => '2026-01-01'], now: new DateTimeImmutable('2026-01-05'))
		);
		self::assertSame(
			['endDate' => '2026-01-10', 'progressPercent' => 0, 'daysLeft' => 5],
			$this->service->standingOf(instance: ['endDateCurrent' => '2026-01-10'], now: new DateTimeImmutable('2026-01-05'))
		);
	}//end testAbsentDatesReadAsZero()

	/**
	 * A date nothing can parse is treated as unset, and says so in the log each time it is read.
	 *
	 * @return void
	 */
	public function testAnUnreadableDateIsLoggedAndTreatedAsUnset(): void {
		$this->logger->expects($this->exactly(2))->method('warning')->with(
			'Dossiq terms: a term instance carries a date nothing can read, so it is treated as unset',
			['value' => 'next tuesday-ish']
		);

		self::assertSame(
			['endDate' => 'next tuesday-ish', 'progressPercent' => 0, 'daysLeft' => 0],
			$this->service->standingOf(
				instance: ['startDate' => '2026-01-01', 'endDateCurrent' => 'next tuesday-ish'],
				now: new DateTimeImmutable('2026-01-05')
			)
		);
	}//end testAnUnreadableDateIsLoggedAndTreatedAsUnset()
}//end class
