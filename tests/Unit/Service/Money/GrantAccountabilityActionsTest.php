<?php

/**
 * A handler records and assesses interim reports and settles a grant from its
 * case; settling below the advances paid proposes a recovery.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Money
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#requirement-a-handler-runs-a-grant-from-its-case-page-req-sub-case-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Money;

use DateTimeImmutable;
use DomainException;
use InvalidArgumentException;
use OCA\Dossiq\Service\Money\GrantAccountabilityActions;
use OCA\Dossiq\Service\Money\GrantAccountabilityOverview;
use OCA\Dossiq\Service\Money\PaymentScheduleOverview;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Subsidie\TerugvorderingService;
use OCA\Dossiq\Service\Subsidie\TussenrapportageService;
use OCA\Dossiq\Service\Subsidie\VaststellingService;
use OCA\Dossiq\Service\Timeline\CaseTimeline;
use OCA\Dossiq\Tests\Support\AnonymousRefusingRegister;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * REQ-SUB-CASE-01, the acts on a grant case.
 *
 * @covers \OCA\Dossiq\Service\Money\GrantAccountabilityActions
 * @uses \OCA\Dossiq\Service\Money\GrantAccountabilityOverview
 * @uses \OCA\Dossiq\Service\Money\PaymentScheduleOverview
 * @uses \OCA\Dossiq\Service\Subsidie\TussenrapportageService
 * @uses \OCA\Dossiq\Service\Subsidie\VaststellingService
 * @uses \OCA\Dossiq\Service\Subsidie\TerugvorderingService
 * @uses \OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser
 * @uses \OCA\Dossiq\Service\Term\DayCount
 */
class GrantAccountabilityActionsTest extends TestCase {

	private AnonymousRefusingRegister $register;

	/**
	 * What the case history was told, as [kind, message, fields].
	 *
	 * @var list<array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	private array $history = [];

	protected function setUp(): void {
		$this->register = new AnonymousRefusingRegister(actor: fn (): string => 'sanne');
		$this->register->seed(schema: 'subsidieAanvraag', id: 'application-1', row: ['case' => 'case-1', 'status' => 'granted']);
		$this->register->seed(schema: 'subsidieBeschikking', id: 'decision-1', row: ['subsidieaanvraag' => 'application-1', 'grantedAmount' => 50000, 'status' => 'granted']);
		$this->register->seed(schema: 'subsidieUitvoering', id: 'execution-1', row: ['subsidieaanvraag' => 'application-1', 'subsidyDecision' => 'decision-1', 'status' => 'in_execution']);
		$this->register->seed(
			schema: 'beschikking',
			id: 'schedule-1',
			row: [
				'caseId' => 'case-1',
				'paymentSchedule' => [
					'instalments' => [
						['label' => '1e voorschot', 'dueOn' => '2026-03-01', 'amountCents' => 2000000, 'payableId' => 'payable-1'],
						['label' => '2e voorschot', 'dueOn' => '2026-06-01', 'amountCents' => 2000000, 'payableId' => 'payable-2'],
						['label' => 'Restant', 'amountCents' => 1000000, 'condition' => 'Eindverantwoording goedgekeurd'],
					],
				],
			]
		);
	}//end setUp()

	/**
	 * The handler records a report and assesses it as sufficient; the history shows both steps.
	 *
	 * @return void
	 */
	public function testRecordingAndAssessingAnInterimReport(): void {
		$actions = $this->actions();

		$report = $actions->recordInterimReport(caseId: 'case-1', periodEnd: '2026-06-30', progress: 'Six activities held');
		$this->assertSame('execution-1', $report['subsidieuitvoering']);
		$this->assertSame('submitted', $report['status']);
		$this->assertSame('2026-06-30', $report['rapportagePeriodEnd']);

		$assessed = $actions->assessInterimReport(caseId: 'case-1', outcome: 'approved', explanation: 'voldoende', approvedAmount: null);
		$this->assertSame('approved', $assessed['status']);
		$this->assertSame('voldoende', $this->register->row(schema: 'interimReport', id: (string)$report['id'])['beoordelingsoordeel']);

		$this->assertSame(['document', 'document'], array_column($this->history, 0));
		$this->assertSame(['added', 'reviewed'], [$this->history[0][2]['act'], $this->history[1][2]['act']]);
		$this->assertStringContainsString('approved', $this->history[1][1]);
	}//end testRecordingAndAssessingAnInterimReport()

	/**
	 * Corrections need an explanation, and send the report back with one more amendment.
	 *
	 * @return void
	 */
	public function testCorrectionsSendTheReportBack(): void {
		$actions = $this->actions();
		$actions->recordInterimReport(caseId: 'case-1', periodEnd: '2026-06-30', progress: '');

		try {
			$actions->assessInterimReport(caseId: 'case-1', outcome: 'corrections', explanation: ' ', approvedAmount: null);
			$this->fail('Corrections without an explanation must be refused.');
		} catch (InvalidArgumentException) {
			$this->assertCount(1, $this->history);
		}

		$assessed = $actions->assessInterimReport(caseId: 'case-1', outcome: 'corrections', explanation: 'Add the receipts', approvedAmount: null);
		$this->assertSame('gedeeltelijk_approved', $assessed['status']);
		$this->assertSame(1, $assessed['amendmentNumerator']);
	}//end testCorrectionsSendTheReportBack()

	/**
	 * Without a report waiting, or with an unknown outcome, nothing is assessed.
	 *
	 * @return void
	 */
	public function testAssessingRefusesWithoutAWaitingReportOrAKnownOutcome(): void {
		$this->expectException(DomainException::class);

		try {
			$this->actions()->assessInterimReport(caseId: 'case-1', outcome: 'maybe', explanation: '', approvedAmount: null);
			$this->fail('An unknown outcome must be refused.');
		} catch (InvalidArgumentException) {
			$this->actions()->assessInterimReport(caseId: 'case-1', outcome: 'approved', explanation: '', approvedAmount: null);
		}
	}//end testAssessingRefusesWithoutAWaitingReportOrAKnownOutcome()

	/**
	 * 50.000 granted, 40.000 paid in advances, settled at 35.000: a recovery of 5.000 is proposed.
	 *
	 * @return void
	 */
	public function testSettlingLowerThanGrantedStartsARecovery(): void {
		$result = $this->actions()->settle(caseId: 'case-1', actualCost: 35000.0, today: new DateTimeImmutable('2026-10-31'));

		$this->assertSame(35000.0, $result['determination']['determinedAmount']);
		$this->assertSame('determined', $result['determination']['status']);
		$this->assertSame('execution-1', $result['determination']['subsidieuitvoering']);
		$this->assertSame(5000.0, $result['terugvordering']['amount']);
		$this->assertSame('draft', $result['terugvordering']['status']);
		$this->assertSame('termijngebeurtenis', $this->history[0][0]);
		$this->assertStringContainsString('recovery of 5000.00', $this->history[0][1]);

		$this->expectException(DomainException::class);
		$this->actions()->settle(caseId: 'case-1', actualCost: 35000.0, today: new DateTimeImmutable('2026-10-31'));
	}//end testSettlingLowerThanGrantedStartsARecovery()

	/**
	 * A settlement at or above the advances proposes nothing; negative costs are refused.
	 *
	 * @return void
	 */
	public function testSettlingAtTheAdvancesProposesNoRecovery(): void {
		$result = $this->actions()->settle(caseId: 'case-1', actualCost: 45000.0, today: new DateTimeImmutable('2026-10-31'));
		$this->assertNull($result['terugvordering']);

		$this->expectException(InvalidArgumentException::class);
		$this->actions()->settle(caseId: 'case-2', actualCost: -1.0, today: new DateTimeImmutable('2026-10-31'));
	}//end testSettlingAtTheAdvancesProposesNoRecovery()

	/**
	 * A case without a grant in execution refuses every act and writes nothing.
	 *
	 * @return void
	 */
	public function testACaseWithoutAGrantRefuses(): void {
		$actions = $this->actions();
		foreach ([
			fn () => $actions->recordInterimReport(caseId: 'case-2', periodEnd: '2026-06-30', progress: ''),
			fn () => $actions->settle(caseId: 'case-2', actualCost: 1.0, today: new DateTimeImmutable('2026-10-31')),
		] as $act) {
			try {
				$act();
				$this->fail('A case without a grant must refuse.');
			} catch (DomainException $refused) {
				$this->assertSame('This case has no grant in execution.', $refused->getMessage());
			}
		}

		$this->assertSame([], $this->register->writers());
		$this->assertSame([], $this->history);

		$this->expectException(InvalidArgumentException::class);
		$actions->recordInterimReport(caseId: 'case-1', periodEnd: 'soon', progress: '');
	}//end testACaseWithoutAGrantRefuses()

	/**
	 * The actions over the in-memory register, with the history captured.
	 *
	 * @return GrantAccountabilityActions
	 */
	private function actions(): GrantAccountabilityActions {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->register);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => [
				'register' => 'dossiq',
				'tussenrapportage_schema' => 'interimReport',
				'subsidie_vaststelling_schema' => 'subsidieVaststelling',
				'terugvordering_schema' => 'terugvordering',
			][$key] ?? ''
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('sanne');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$logger = $this->createMock(LoggerInterface::class);

		$timeline = $this->createMock(CaseTimeline::class);
		$timeline->method('record')->willReturnCallback(
			function (string $caseId, string $kind, string $message, array $fields = []): string {
				$this->history[] = [$kind, $message, $fields];
				return 'entry';
			}
		);

		$overview = new GrantAccountabilityOverview(settings: $settings, schedule: new PaymentScheduleOverview(settings: $settings));

		return new GrantAccountabilityActions(
			overview: $overview,
			reports: new TussenrapportageService(settingsService: $settings, userSession: $session, logger: $logger),
			settlements: new VaststellingService(settingsService: $settings, terugvordering: new TerugvorderingService(settingsService: $settings, logger: $logger), logger: $logger),
			timeline: $timeline,
		);
	}//end actions()
}//end class
