<?php

/**
 * The four lifecycle gestures, on a case whose store remembers what was saved.
 *
 * The store mock writes back into the case it hands out, because these
 * gestures are only meaningful in sequence: suspend then resume, extend twice.
 * A store that always answers the same case would let a broken `isSuspended`
 * pass every test in the file.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Lifecycle\CaseDeadlineServices;
use OCA\Dossiq\Kernel\Contracts\OpenRegisterCaseMovesInterface;
use OCA\Dossiq\Service\CaseLifecycleService;
use OCA\Dossiq\Service\DeadlineExtensionService;
use OCA\Dossiq\Service\DeadlinePauseService;
use OCA\Dossiq\Service\TermService;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use OCA\Dossiq\Service\Transitions\CaseTypeReader;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use DateTimeImmutable;
use OCA\Dossiq\Service\TermTimerService;
use OCA\Dossiq\Service\Lifecycle\CaseEndingActs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Suspend, resume, extend and reopen.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseLifecycleService::class)]
#[CoversClass(\OCA\Dossiq\Service\Lifecycle\CaseDeadlineServices::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\RowList::class)]
#[UsesClass(\OCA\Dossiq\Service\Lifecycle\ExtensionEndDate::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseReopening::class)]
#[UsesClass(\OCA\Dossiq\Service\TermExtension::class)]
class CaseLifecycleServiceTest extends TestCase {

	/**
	 * The case as the store currently holds it.
	 *
	 * @var array<string, mixed>
	 */
	private array $case;

	/**
	 * The end date the statutory term was last asked for.
	 *
	 * @var string
	 */
	private string $askedOfTheTerm = '';

	/**
	 * The store.
	 *
	 * @var CaseStatusStore&MockObject
	 */
	private CaseStatusStore $store;

	/**
	 * The case type's rules.
	 *
	 * @var CaseTypeReader&MockObject
	 */
	private CaseTypeReader $caseTypes;

	/**
	 * The statutory-term instances.
	 *
	 * @var TermService&MockObject
	 */
	private TermService $termService;

	/**
	 * Opschorten / hervatten.
	 *
	 * @var DeadlinePauseService&MockObject
	 */
	private DeadlinePauseService $pauseService;

	/**
	 * Verlengen.
	 *
	 * @var DeadlineExtensionService&MockObject
	 */
	private DeadlineExtensionService $extensionService;

	/**
	 * The service under test.
	 *
	 * @var CaseLifecycleService
	 */
	private CaseLifecycleService $service;

	/**
	 * An open case of a type that allows both suspension and extension.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->case = [
			'id' => 'case-1',
			'caseType' => 'ct-1',
			'status' => 'st-progress',
			'plannedEndDate' => '2026-09-01',
			'extensionCount' => 0,
		];

		$this->store = $this->createMock(CaseStatusStore::class);
		$this->store->method('loadCase')->willReturnCallback(fn (): array => $this->case);
		$this->store->method('saveCase')->willReturnCallback(
			function (array $case): array {
				$this->case = $case;
				return $case;
			}
		);
		$this->store->method('lookupStatusName')->willReturn('In behandeling');

		$this->caseTypes = $this->createMock(CaseTypeReader::class);
		$this->caseTypes->method('read')->willReturn(
			[
				'suspensionAllowed' => true,
				'extensionAllowed' => true,
				'extensionPeriod' => 'P14D',
				'initialStatus' => 'st-received',
				'title' => 'Vergunning',
			]
		);
		$this->caseTypes->method('isFinalStatus')->willReturnCallback(
			static fn (string $statusTypeId): bool => $statusTypeId === 'st-done'
		);
		$this->caseTypes->method('statusBelongsTo')->willReturn(true);

		$this->termService = $this->createMock(originalClassName: TermService::class);
		$this->termService->method('getTermijnInstanceForZaak')->willReturn(null);
		$this->pauseService = $this->createMock(DeadlinePauseService::class);
		$this->extensionService = $this->createMock(DeadlineExtensionService::class);

		$this->service = new CaseLifecycleService(
			store: $this->store,
			caseTypes: $this->caseTypes,
			deadlines: new CaseDeadlineServices(
				termService: $this->termService,
				pauseService: $this->pauseService,
				extensionService: $this->extensionService,
			),
			logger: $this->createMock(LoggerInterface::class),
			endings: $this->createMock(originalClassName: CaseEndingActs::class),
		);
	}//end setUp()

	/**
	 * Every gesture asks for a reason, and refuses an empty one before
	 * touching anything.
	 *
	 * @return void
	 */
	public function testAGestureWithoutAReasonIsRefused(): void {
		$this->store->expects($this->never())->method('saveCase');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('reason_required');

		$this->service->suspend(caseId: 'case-1', reason: '   ', days: 14);
	}//end testAGestureWithoutAReasonIsRefused()

	/**
	 * A case type that does not allow suspension refuses it.
	 *
	 * @return void
	 */
	public function testSuspendIsRefusedWhenTheCaseTypeForbidsIt(): void {
		$caseTypes = $this->createMock(CaseTypeReader::class);
		$caseTypes->method('read')->willReturn(
			[
				'suspensionAllowed' => false,
				'extensionAllowed' => false,
				'extensionPeriod' => '',
				'initialStatus' => 'st-received',
				'title' => 'Melding',
			]
		);
		$caseTypes->method('isFinalStatus')->willReturn(false);

		$service = new CaseLifecycleService(
			store: $this->store,
			caseTypes: $caseTypes,
			deadlines: new CaseDeadlineServices(
				termService: $this->termService,
				pauseService: $this->pauseService,
				extensionService: $this->extensionService,
			),
			logger: $this->createMock(LoggerInterface::class),
			endings: $this->createMock(originalClassName: CaseEndingActs::class),
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('suspension_not_allowed');

		$service->suspend(caseId: 'case-1', reason: 'Aanvulling', days: 14);
	}//end testSuspendIsRefusedWhenTheCaseTypeForbidsIt()

	/**
	 * Suspending marks the case, and resuming clears the mark.
	 *
	 * @return void
	 */
	public function testSuspendThenResume(): void {
		$afterSuspend = $this->service->suspend(caseId: 'case-1', reason: 'Aanvulling gevraagd', days: 14);

		$this->assertTrue($afterSuspend['suspended']);
		$this->assertTrue($afterSuspend['canResume']);
		$this->assertFalse($afterSuspend['canSuspend'], 'a suspended case is not offered Suspend again');

		$afterResume = $this->service->resume(caseId: 'case-1', reason: 'Aanvulling ontvangen');

		$this->assertFalse($afterResume['suspended']);
		$this->assertTrue($afterResume['canSuspend']);
	}//end testSuspendThenResume()

	/**
	 * Suspending twice is refused: the second one would journal a state the
	 * case is already in and pause a clock that is already paused.
	 *
	 * @return void
	 */
	public function testSuspendingASuspendedCaseIsRefused(): void {
		$this->service->suspend(caseId: 'case-1', reason: 'Aanvulling gevraagd', days: 14);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('already_suspended');

		$this->service->suspend(caseId: 'case-1', reason: 'Nog eens', days: 7);
	}//end testSuspendingASuspendedCaseIsRefused()

	/**
	 * A case with a TermijnInstance moves its statutory clock too.
	 *
	 * @return void
	 */
	public function testSuspendPausesTheStatutoryClockWhenThereIsOne(): void {
		$termService = $this->createMock(originalClassName: TermService::class);
		$termService->method('getTermijnInstanceForZaak')->willReturn(['id' => 'ti-1']);

		$pauseService = $this->createMock(DeadlinePauseService::class);
		$pauseService->expects($this->once())
			->method('registerPauze')
			->with(termInstanceId: 'ti-1', durationDays: 14, rationale: 'Aanvulling gevraagd')
			->willReturn([]);

		$service = new CaseLifecycleService(
			store: $this->store,
			caseTypes: $this->caseTypes,
			deadlines: new CaseDeadlineServices(
				termService: $termService,
				pauseService: $pauseService,
				extensionService: $this->extensionService,
			),
			logger: $this->createMock(LoggerInterface::class),
			endings: $this->createMock(originalClassName: CaseEndingActs::class),
		);

		$service->suspend(caseId: 'case-1', reason: 'Aanvulling gevraagd', days: 14);
	}//end testSuspendPausesTheStatutoryClockWhenThereIsOne()

	/**
	 * Extending adds the case type's period to the end date and counts the
	 * extension.
	 *
	 * @return void
	 */
	public function testExtendAddsThePeriodAndCountsIt(): void {
		$state = $this->service->extend(caseId: 'case-1', reason: 'Meer onderzoek nodig');

		$this->assertSame('2026-09-15', $state['deadline'], 'P14D past 2026-09-01');
		$this->assertSame(1, $state['extensionCount']);

		$second = $this->service->extend(caseId: 'case-1', reason: 'Nog meer onderzoek');

		$this->assertSame('2026-09-29', $second['deadline']);
		$this->assertSame(2, $second['extensionCount']);
	}//end testExtendAddsThePeriodAndCountsIt()

	/**
	 * An explicit new end date wins over the case type's period. This is what
	 * the bulk Extend term action passes when a reader picks a date.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-bulk-status-transition/spec.md
	 */
	public function testExtendHonoursAnExplicitNewEndDate(): void {
		$state = $this->service->extend(
			caseId: 'case-1',
			reason: 'Complexe zaak',
			newEndDate: '2026-12-01',
		);

		$this->assertSame('2026-12-01', $state['deadline']);
		$this->assertSame(1, $state['extensionCount']);
	}//end testExtendHonoursAnExplicitNewEndDate()

	/**
	 * A named date that is not LATER than the current end is refused: an
	 * extension that shortens the term is a mistake, and refusing it is
	 * cheaper than explaining it afterwards.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-bulk-status-transition/spec.md
	 */
	public function testExtendRefusesADateThatIsNotLater(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('new_end_date_not_later');

		$this->service->extend(caseId: 'case-1', reason: 'Terug in de tijd', newEndDate: '2026-08-01');
	}//end testExtendRefusesADateThatIsNotLater()

	/**
	 * A named date nothing can read is refused rather than silently falling
	 * back to the case type's period, which would extend the term by an
	 * amount nobody asked for.
	 *
	 * @return void
	 */
	public function testExtendRefusesAnUnreadableDate(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('new_end_date_unreadable');

		$this->service->extend(caseId: 'case-1', reason: 'Onleesbaar', newEndDate: 'volgende maand');
	}//end testExtendRefusesAnUnreadableDate()

	/**
	 * The case type's rule still governs a named date: `extensionAllowed`
	 * false refuses whatever date the caller picked.
	 *
	 * @return void
	 */
	public function testAnExplicitDateDoesNotBypassTheCaseTypeRule(): void {
		$caseTypes = $this->createMock(CaseTypeReader::class);
		$caseTypes->method('read')->willReturn(
			[
				'suspensionAllowed' => true,
				'extensionAllowed' => false,
				'extensionPeriod' => 'P14D',
				'initialStatus' => 'st-received',
				'title' => 'Melding',
			]
		);
		$caseTypes->method('isFinalStatus')->willReturn(false);

		$service = new CaseLifecycleService(
			store: $this->store,
			caseTypes: $caseTypes,
			deadlines: new CaseDeadlineServices(
				termService: $this->termService,
				pauseService: $this->pauseService,
				extensionService: $this->extensionService,
			),
			logger: $this->createMock(LoggerInterface::class),
			endings: $this->createMock(originalClassName: CaseEndingActs::class),
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('extension_not_allowed');

		$service->extend(caseId: 'case-1', reason: 'Toch maar', newEndDate: '2026-12-01');
	}//end testAnExplicitDateDoesNotBypassTheCaseTypeRule()

	/**
	 * An open case cannot be reopened.
	 *
	 * @return void
	 */
	public function testReopenIsRefusedOnAnOpenCase(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('case_not_closed');

		$this->service->reopen(caseId: 'case-1', reason: 'Nieuw feit');
	}//end testReopenIsRefusedOnAnOpenCase()

	/**
	 * A closed case goes back to its type's initial status, and the move is
	 * written into the history like any other.
	 *
	 * @return void
	 */
	public function testReopenReturnsTheCaseToItsInitialStatus(): void {
		$this->case['status'] = 'st-done';
		$this->store->expects($this->once())
			->method('writeStatusRecord')
			->with(
				move: ['caseId' => 'case-1', 'toStatus' => 'st-received', 'fromStatus' => 'st-done', 'label' => 'Reopened', 'comment' => 'Nieuw feit'],
				verdict: ['evaluatedGuards' => [], 'noWorkflowTemplate' => true],
			)
			->willReturn(['id' => 'rec-1']);

		$state = $this->service->reopen(caseId: 'case-1', reason: 'Nieuw feit');

		$this->assertSame('st-received', $this->case['status']);
		$this->assertFalse($state['isFinalStatus']);
	}//end testReopenReturnsTheCaseToItsInitialStatus()

	/**
	 * Under the edges lifecycle the status goes back through OpenRegister's move off the edges, not the journal save.
	 *
	 * @return void
	 */
	public function testReopenMovesTheStatusOffTheEdgesWhenOpenRegisterMovesCases(): void {
		$this->case['status'] = 'st-done';
		$this->store->method('writeStatusRecord')->willReturn(['id' => 'rec-1']);
		$saved = [];
		$this->store->method('saveCase')->willReturnCallback(function (array $case) use (&$saved): array {
			$saved[] = $case['status'];
			return $case;
		});
		$moves = $this->createMock(OpenRegisterCaseMovesInterface::class);
		$moves->expects($this->once())->method('moveOffTheEdges')
			->with('case-1', 'st-received', 'Reopened: Nieuw feit')
			->willReturnCallback(function (): array {
				$this->case['status'] = 'st-received';
				return $this->case;
			});

		$service = new CaseLifecycleService(
			store: $this->store,
			caseTypes: $this->caseTypes,
			deadlines: new CaseDeadlineServices(
				termService: $this->termService,
				pauseService: $this->pauseService,
				extensionService: $this->extensionService,
			),
			logger: $this->createMock(LoggerInterface::class),
			endings: $this->createMock(originalClassName: CaseEndingActs::class),
			moves: $moves,
		);

		$service->reopen(caseId: 'case-1', reason: 'Nieuw feit');

		$this->assertSame(['st-done'], $saved, 'the journal is saved with the status unchanged');
		$this->assertSame('st-received', $this->case['status']);
	}//end testReopenMovesTheStatusOffTheEdgesWhenOpenRegisterMovesCases()

	/**
	 * Reopening withdraws the archival claim, not just the end date.
	 *
	 * Closing now derives a nomination and a destruction date (zrc-021), so
	 * reopening has to take them back (zrc-008). A reopened case that kept its
	 * archiefactiedatum would sit in an archivist's due list while it is being
	 * worked, which is the shape of mistake that destroys a record early.
	 *
	 * @return void
	 */
	public function testReopenWithdrawsTheArchivalClaim(): void {
		$this->case['status'] = 'st-done';
		$this->case['endDate'] = '2026-09-08';
		$this->case['archiveNomination'] = 'vernietigen';
		$this->case['archiveActionDate'] = '2031-09-08';
		$this->case['endingAct'] = 'finish';
		$this->store->method('writeStatusRecord')->willReturn(['id' => 'rec-1']);

		$this->service->reopen(caseId: 'case-1', reason: 'Nieuw feit');

		$this->assertSame('', $this->case['endDate']);
		// The ending lives on in the reopen entry; the case itself is no longer ended.
		$this->assertNull($this->case['endingAct']);
		$this->assertNull($this->case['archiveNomination']);
		$this->assertNull($this->case['archiveActionDate']);
	}//end testReopenWithdrawsTheArchivalClaim()

	/**
	 * A closed case offers Reopen and nothing else.
	 *
	 * @return void
	 */
	public function testAClosedCaseOffersOnlyReopen(): void {
		$this->case['status'] = 'st-done';

		$state = $this->service->state(caseId: 'case-1');

		$this->assertTrue($state['canReopen']);
		$this->assertFalse($state['canSuspend']);
		$this->assertFalse($state['canExtend']);
	}//end testAClosedCaseOffersOnlyReopen()

	/**
	 * The state names the case type, so the close form can scope its result
	 * templates without a second read of the case.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-library/spec.md
	 */
	public function testTheStateNamesTheCaseType(): void {
		$state = $this->service->state(caseId: 'case-1');

		$this->assertSame(expected: 'ct-1', actual: $state['caseType']);
	}//end testTheStateNamesTheCaseType()

	/**
	 * A service whose store refuses a readOnly change the way OpenRegister
	 * does, and whose term gestures move the case's deadline the way the
	 * deadline mirror does.
	 *
	 * The mirror runs INSIDE the term gesture: the TermijnInstance is saved,
	 * and the case gets the term's new end as `statutoryDeadline` and, in
	 * that same save, `deadline`. A gesture that then saves a case it read
	 * BEFORE the term moved sends the old `deadline`, and OpenRegister
	 * answers "Cannot modify readOnly property: deadline". That is the 500
	 * the review found on pause, extend and resume (B1, 10 Oct).
	 *
	 * @return CaseLifecycleService The service, wired to the mirroring fakes.
	 */
	private function serviceWithTheDeadlineMirror(array $notice = [], ?TermTimerService $timer = null): CaseLifecycleService {
		$this->case['deadline'] = '2026-09-01';
		$this->case['statutoryDeadline'] = '2026-09-01';

		$store = $this->createMock(CaseStatusStore::class);
		$store->method('loadCase')->willReturnCallback(fn (): array => $this->case);
		$store->method('lookupStatusName')->willReturn('In behandeling');
		$store->method('saveCase')->willReturnCallback(
			function (array $case): array {
				if (array_key_exists('deadline', $case) === true && $case['deadline'] !== ($this->case['deadline'] ?? null)) {
					// OpenRegister's ValidationException; a plain exception
					// keeps the test independent of the OpenRegister classes.
					throw new \Exception('Cannot modify readOnly property: deadline');
				}

				$this->case = $case;
				return $case;
			}
		);

		$mirror = function (string $end): array {
			$this->case['statutoryDeadline'] = $end;
			$this->case['deadline'] = $end;
			return ['id' => 'ti-1', 'endDateCurrent' => $end];
		};

		$termService = $this->createMock(originalClassName: TermService::class);
		$termService->method('getTermijnInstanceForZaak')->willReturn(['id' => 'ti-1']);

		$pauseService = $this->createMock(DeadlinePauseService::class);
		$pauseService->method('registerPauze')->willReturnCallback(fn (): array => $mirror('2026-09-15'));
		$pauseService->method('resumeAfterPauze')->willReturnCallback(fn (): array => $mirror('2026-09-12'));

		$extensionService = $this->createMock(DeadlineExtensionService::class);
		$extensionService->method('requestExtension')->willReturnCallback(
			function (string $termInstanceId, string $rationale, string $newEndDate) use ($mirror, $notice): array {
				$this->askedOfTheTerm = $newEndDate;
				return ($mirror($newEndDate) + $notice);
			}
		);

		return new CaseLifecycleService(
			store: $store,
			caseTypes: $this->caseTypes,
			deadlines: new CaseDeadlineServices(
				termService: $termService,
				pauseService: $pauseService,
				extensionService: $extensionService,
				timerService: $timer,
			),
			logger: $this->createMock(LoggerInterface::class),
			endings: $this->createMock(originalClassName: CaseEndingActs::class),
		);
	}//end serviceWithTheDeadlineMirror()

	/**
	 * Pausing a case with a statutory term saves the case as the mirror left
	 * it: no readOnly refusal, and the term's new end is kept.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function testPauseOnATermSavesTheCaseTheMirrorWrote(): void {
		$service = $this->serviceWithTheDeadlineMirror();

		$state = $service->suspend(caseId: 'case-1', reason: 'Aanvulling gevraagd', days: 14);

		$this->assertTrue($state['suspended']);
		$this->assertSame('2026-09-15', $this->case['deadline']);
		$this->assertSame('2026-09-15', $this->case['statutoryDeadline'], 'a stale payload must not write the old date back');

		$resumed = $service->resume(caseId: 'case-1', reason: 'Aanvulling ontvangen');

		$this->assertFalse($resumed['suspended']);
		$this->assertSame('2026-09-12', $this->case['statutoryDeadline']);
	}//end testPauseOnATermSavesTheCaseTheMirrorWrote()

	/**
	 * Extending a case with a statutory term saves the gesture's own fields
	 * on top of what the mirror wrote.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function testExtendOnATermSavesTheCaseTheMirrorWrote(): void {
		$service = $this->serviceWithTheDeadlineMirror();

		$state = $service->extend(caseId: 'case-1', reason: 'Meer onderzoek nodig');

		$this->assertSame('2026-09-15', $state['deadline']);
		$this->assertSame(1, $state['extensionCount']);
		$this->assertSame('2026-09-15', $this->case['deadline']);
		$this->assertSame('2026-09-15', $this->case['statutoryDeadline']);
		$this->assertStringContainsString('"type":"extend"', (string)$this->case['activity']);
	}//end testExtendOnATermSavesTheCaseTheMirrorWrote()

	/**
	 * The statutory term is asked for the extension BEFORE the calendar rolls
	 * it: the term rolls the end itself and measures the case type's declared
	 * period to the day asked for. Handing it the rolled day made a period
	 * that ends on a Sunday one day too long, and the case type refused its
	 * own period (extension-beyond-declared-period, seen live 13 Dec 2026).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-pause-extension/spec.md
	 */
	public function testTheTermIsAskedForTheDateBeforeTheRoll(): void {
		$timer = $this->createMock(originalClassName: TermTimerService::class);
		// The calendar moves the Sunday end to the Monday.
		$timer->expects($this->once())
			->method('rollTermEndFor')
			->with($this->callback(callback: static fn (DateTimeImmutable $date): bool => $date->format('Y-m-d') === '2026-09-20'))
			->willReturn(new DateTimeImmutable('2026-09-21'));
		$service = $this->serviceWithTheDeadlineMirror(timer: $timer);
		// 2026-09-06 + P14D is Sunday 2026-09-20; the calendar moves it to the Monday.
		$this->case['plannedEndDate'] = '2026-09-06';

		$service->extend(caseId: 'case-1', reason: 'Meer onderzoek nodig');

		$this->assertSame(expected: '2026-09-20', actual: $this->askedOfTheTerm, message: 'the term gets the date as asked and rolls it itself');
		$this->assertSame(expected: '2026-09-21', actual: $this->case['plannedEndDate'], message: 'the case keeps the rolled end');
	}//end testTheTermIsAskedForTheDateBeforeTheRoll()

	/**
	 * A Woo case's four weeks end on 2 November; extending adds 14 days to that end and counts one extension.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-case-type/spec.md
	 */
	public function testAWooTermExtendsFromItsOriginalEndByFourteenDays(): void {
		$service = $this->serviceWithTheDeadlineMirror();
		$this->case['plannedEndDate'] = '2026-11-02';

		$state = $service->extend(caseId: 'case-1', reason: 'Zienswijzen van derden');

		$this->assertSame(expected: '2026-11-16', actual: $this->askedOfTheTerm);
		$this->assertSame(expected: 1, actual: $state['extensionCount']);
		$this->assertSame(expected: '2026-11-16', actual: $state['deadline']);
		$this->assertSame(expected: '2026-11-16', actual: $this->case['deadline']);
	}//end testAWooTermExtendsFromItsOriginalEndByFourteenDays()

	/**
	 * A case type that states how often its term may be extended is held to
	 * it: the extension past the limit is refused by name, and the state says
	 * beforehand that it is no longer offered.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/term-extension-limit/spec.md#requirement-a-case-type-states-how-often-its-term-may-be-extended-req-tel-001
	 */
	public function testExtendIsRefusedOnceTheCaseTypesLimitIsReached(): void {
		$service = $this->serviceLimitedTo(maxExtensions: 1);

		$this->assertTrue($service->state(caseId: 'case-1')['canExtend']);
		$this->assertSame(1, $service->state(caseId: 'case-1')['maxExtensions']);

		$state = $service->extend(caseId: 'case-1', reason: 'Zienswijzen van derden');

		$this->assertSame(1, $state['extensionCount']);
		$this->assertFalse($state['canExtend'], 'the one extension is used');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('extension_limit_reached');

		$service->extend(caseId: 'case-1', reason: 'Nog een keer');
	}//end testExtendIsRefusedOnceTheCaseTypesLimitIsReached()

	/**
	 * A case type that states no limit keeps the behaviour it had.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/term-extension-limit/spec.md#requirement-a-case-type-states-how-often-its-term-may-be-extended-req-tel-001
	 */
	public function testACaseTypeWithoutALimitAnswersNone(): void {
		$state = $this->service->state(caseId: 'case-1');

		$this->assertNull($state['maxExtensions']);
		$this->assertTrue($state['canExtend']);
	}//end testACaseTypeWithoutALimitAnswersNone()

	/**
	 * A case type that states no limit never refuses a second extension for one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/term-extension-limit/spec.md#requirement-a-case-type-states-how-often-its-term-may-be-extended-req-tel-001
	 */
	public function testASecondExtensionIsNotRefusedWhenNoLimitIsStated(): void {
		$this->service->extend(caseId: 'case-1', reason: 'Eerste keer');
		$state = $this->service->extend(caseId: 'case-1', reason: 'Tweede keer');

		$this->assertSame(2, $state['extensionCount']);
		$this->assertTrue($state['canExtend']);
	}//end testASecondExtensionIsNotRefusedWhenNoLimitIsStated()

	/**
	 * The answer to an extension says whether the requester was told, in the
	 * words the term engine gave.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/term-extension-limit/spec.md#requirement-an-extension-answers-whether-the-requester-was-told-req-tel-002
	 */
	public function testExtendAnswersWhetherTheRequesterWasTold(): void {
		$service = $this->serviceWithTheDeadlineMirror(
			notice: [
				'noticeStatus' => 'not-sent',
				'noticeChannel' => '',
				'noticeReasonCode' => 'no-channel',
				'noticeReason' => 'The requester has no reachable channel.',
			]
		);

		$state = $service->extend(caseId: 'case-1', reason: 'Zienswijzen van derden');

		$this->assertSame(
			[
				'noticeStatus' => 'not-sent',
				'noticeChannel' => '',
				'noticeReasonCode' => 'no-channel',
				'noticeReason' => 'The requester has no reachable channel.',
			],
			$state['notice']
		);
	}//end testExtendAnswersWhetherTheRequesterWasTold()

	/**
	 * A case without a statutory term has no notice to send, and the answer
	 * says so instead of leaving the key out.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/term-extension-limit/spec.md#requirement-an-extension-answers-whether-the-requester-was-told-req-tel-002
	 */
	public function testExtendWithoutATermSaysNoNoticeWasSent(): void {
		$state = $this->service->extend(caseId: 'case-1', reason: 'Meer onderzoek nodig');

		$this->assertSame('not-sent', $state['notice']['noticeStatus']);
		$this->assertSame('no-statutory-term', $state['notice']['noticeReasonCode']);
	}//end testExtendWithoutATermSaysNoNoticeWasSent()

	/**
	 * The service over a case type that allows a stated number of extensions.
	 *
	 * @param int $maxExtensions How often the term may be extended.
	 *
	 * @return CaseLifecycleService
	 */
	private function serviceLimitedTo(int $maxExtensions): CaseLifecycleService {
		$caseTypes = $this->createMock(CaseTypeReader::class);
		$caseTypes->method('read')->willReturn(
			[
				'suspensionAllowed' => true,
				'extensionAllowed' => true,
				'extensionPeriod' => 'P14D',
				'maxExtensions' => $maxExtensions,
				'initialStatus' => 'st-received',
				'title' => 'Woo-verzoek',
			]
		);
		$caseTypes->method('isFinalStatus')->willReturn(false);

		return new CaseLifecycleService(
			store: $this->store,
			caseTypes: $caseTypes,
			deadlines: new CaseDeadlineServices(
				termService: $this->termService,
				pauseService: $this->pauseService,
				extensionService: $this->extensionService,
			),
			logger: $this->createMock(LoggerInterface::class),
			endings: $this->createMock(originalClassName: CaseEndingActs::class),
		);
	}//end serviceLimitedTo()
}//end class
