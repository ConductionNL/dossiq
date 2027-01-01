<?php

/**
 * The planned end and the planned start, beside the statutory term.
 *
 * The pair these cases exist for: a case late against its plan and inside its
 * statutory term has to read as BOTH, because those two facts lead to different
 * actions. A test that only asserted the plan was overdue would pass on an
 * implementation that had collapsed the two into one field.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Term\CaseTermSources;
use DateTimeImmutable;
use OCA\Dossiq\Service\CaseTermsService;
use OCA\Dossiq\Service\TermDeclarationReader;
use OCA\Dossiq\Service\TermService;
use OCA\Dossiq\Service\TermTimerService;
use OCA\Dossiq\Service\TermKind;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * REQ-TERM-062: a planned end and a planned start sit beside the statutory term.
 */
#[CoversClass(\OCA\Dossiq\Service\CaseTermsService::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermDefinitionReadings::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermsByKind::class)]
#[CoversClass(\OCA\Dossiq\Service\Term\CaseTermSources::class)]
#[UsesClass(\OCA\Dossiq\Service\TermKind::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermDefinitions::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\DayCount::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseTermBinding::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermCaseCondition::class)]
#[UsesClass(\OCA\Dossiq\Service\LeadTimeClock::class)]
class PlannedTermTest extends TestCase {
	use BindsTermFixtures;

	/**
	 * The store.
	 *
	 * @var TermService&MockObject
	 */
	private TermService $termService;

	/**
	 * The declarations.
	 *
	 * @var TermDeclarationReader&MockObject
	 */
	private TermDeclarationReader $declarations;

	/**
	 * The service under test.
	 *
	 * @var CaseTermsService
	 */
	private CaseTermsService $service;

	/**
	 * Wire the service against a store that remembers what it was handed.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->termService = $this->createMock(TermService::class);
		$this->declarations = $this->createMock(TermDeclarationReader::class);
		$timers = $this->createMock(TermTimerService::class);
		$timers->method('rollTermEndFor')->willReturnArgument(0);

		$this->written = [];
		$this->termService->method('saveTermInstance')->willReturnCallback(
			function (array $instance): array {
				$instance['id'] = ('written-' . count($this->written));
				$this->written[] = $instance;

				return $instance;
			}
		);
		$this->termService->method('instancesForCase')->willReturnCallback(
			fn (string $caseId): array => $this->instances
		);

		$this->service = new CaseTermsService(
			sources: new CaseTermSources(
				termService: $this->termService,
				declarations: $this->declarations,
				timers: $timers,
			),
			logger: new NullLogger(),
		);
	}//end setUp()

	/**
	 * A declared planned lead time becomes its own instance of kind planned.
	 *
	 * @return void
	 */
	public function testThePlannedEndIsItsOwnInstance(): void {
		$this->declarations->method('forCaseType')->willReturn(
			$this->declared(['plannedLeadTimeDays' => 30])
		);

		$this->service->bindForCase(
			caseId: 'c1',
			caseTypeId: 'ct1',
			start: new DateTimeImmutable('2026-09-01'),
		);

		self::assertCount(1, $this->written);
		self::assertSame(TermKind::PLANNED, $this->written[0]['kind']);
		self::assertSame('2026-10-01', $this->written[0]['endDateCurrent']);
	}//end testThePlannedEndIsItsOwnInstance()

	/**
	 * A case with a planned start carries it on the planned instance.
	 *
	 * @return void
	 */
	public function testWorkIsScheduledFromAPlannedStart(): void {
		$this->declarations->method('forCaseType')->willReturn(
			$this->declared(['plannedLeadTimeDays' => 30])
		);

		$this->service->bindForCase(
			caseId: 'c1',
			caseTypeId: 'ct1',
			start: new DateTimeImmutable('2026-09-01'),
			plannedStart: '2026-09-15',
		);

		self::assertSame('2026-09-15', $this->written[0]['plannedStartDate']);
	}//end testWorkIsScheduledFromAPlannedStart()

	/**
	 * Late against the plan and on time against the law, read as both.
	 *
	 * @return void
	 */
	public function testLateAgainstThePlanAndOnTimeAgainstTheLaw(): void {
		$this->instances = [
			$this->instanceOf(kind: TermKind::STATUTORY, end: '2026-11-01'),
			$this->instanceOf(kind: TermKind::PLANNED, end: '2026-09-10'),
		];

		$terms = $this->service->termsForCase(caseId: 'c1', now: new DateTimeImmutable('2026-09-15'));

		$byKind = array_column($terms, null, 'kind');

		self::assertTrue($byKind[TermKind::PLANNED]['overdue'], 'The planned end has passed.');
		self::assertFalse($byKind[TermKind::STATUTORY]['overdue'], 'The statutory term has not.');
	}//end testLateAgainstThePlanAndOnTimeAgainstTheLaw()

	/**
	 * The two overruns are reported on separately, not folded into one flag.
	 *
	 * @return void
	 */
	public function testThePlannedOverrunIsReportedApartFromTheStatutoryOne(): void {
		$this->instances = [
			$this->instanceOf(kind: TermKind::STATUTORY, end: '2026-11-01'),
			$this->instanceOf(kind: TermKind::PLANNED, end: '2026-09-10'),
		];
		$this->declarations->method('phasesOf')->willReturn([]);

		$progress = $this->service->progressFor(
			caseId: 'c1',
			caseTypeId: 'ct1',
			now: new DateTimeImmutable('2026-09-15'),
		);

		self::assertTrue($progress['plannedOverdue']);
		self::assertFalse($progress['statutoryOverdue']);
	}//end testThePlannedOverrunIsReportedApartFromTheStatutoryOne()

	/**
	 * The share of the statutory term that is gone, day for day.
	 *
	 * Without phases the progress IS the term consumed, so both read the same
	 * number: 15 of 60 days is 25, the day before the start is 0, the end day
	 * is 100 and a day past it stays 100.
	 *
	 * @return void
	 */
	public function testTheTermConsumedIsCountedInDays(): void {
		$this->instances = [$this->instanceOf(kind: TermKind::STATUTORY, end: '2026-10-31')];
		$this->declarations->method('phasesOf')->willReturn([]);

		$consumed = [];
		$daysLeft = [];
		foreach (['2026-08-31', '2026-09-01', '2026-09-16', '2026-09-21', '2026-10-31', '2026-11-03'] as $day) {
			$progress = $this->service->progressFor(caseId: 'c1', caseTypeId: 'ct1', now: new DateTimeImmutable($day));
			$consumed[] = $progress['termConsumed'];
			$daysLeft[] = $progress['daysLeft'];
			self::assertSame($progress['termConsumed'], $progress['progress']);
		}

		self::assertSame([0, 0, 25, 33, 100, 100], $consumed);
		self::assertSame([61, 60, 45, 40, 0, -3], $daysLeft);
	}//end testTheTermConsumedIsCountedInDays()

	/**
	 * A term that ends on the day it starts is spent, not divided by zero.
	 *
	 * @return void
	 */
	public function testATermWithNoLengthReadsAsSpent(): void {
		$this->instances = [$this->instanceOf(kind: TermKind::STATUTORY, end: '2026-09-01')];
		$this->declarations->method('phasesOf')->willReturn([]);

		$progress = $this->service->progressFor(caseId: 'c1', caseTypeId: 'ct1', now: new DateTimeImmutable('2026-09-01'));

		self::assertSame(100, $progress['termConsumed']);
	}//end testATermWithNoLengthReadsAsSpent()

	/**
	 * A case type that declares no plan gets no planned instance.
	 *
	 * @return void
	 */
	public function testACaseTypeWithNoPlanBindsNothing(): void {
		$this->declarations->method('forCaseType')->willReturn($this->declared([]));

		$this->service->bindForCase(caseId: 'c1', caseTypeId: 'ct1', start: new DateTimeImmutable('2026-09-01'));

		self::assertSame([], $this->written);
	}//end testACaseTypeWithNoPlanBindsNothing()
}//end class
