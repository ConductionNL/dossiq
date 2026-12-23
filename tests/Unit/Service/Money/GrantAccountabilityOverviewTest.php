<?php

/**
 * The case page reads a grant case's obligations with their evidence, its
 * interim reports, settlement and recovery, and which steps can be taken.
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
use OCA\Dossiq\Service\Money\GrantAccountabilityOverview;
use OCA\Dossiq\Service\Money\PaymentScheduleOverview;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\AnonymousRefusingRegister;
use PHPUnit\Framework\TestCase;

/**
 * REQ-SUB-CASE-01, the obligations and accountability cards.
 *
 * @covers \OCA\Dossiq\Service\Money\GrantAccountabilityOverview
 * @uses \OCA\Dossiq\Service\Money\PaymentScheduleOverview
 * @uses \OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser
 */
class GrantAccountabilityOverviewTest extends TestCase {

	private AnonymousRefusingRegister $register;

	protected function setUp(): void {
		$this->register = new AnonymousRefusingRegister(actor: fn (): string => 'sanne');
		$this->register->seed(schema: 'subsidieAanvraag', id: 'application-1', row: ['case' => 'case-1']);
		$this->register->seed(
			schema: 'subsidieBeschikking',
			id: 'decision-1',
			row: [
				'subsidieaanvraag' => 'application-1',
				'grantedAmount' => 24000,
				'status' => 'granted',
				'verplichtingen' => json_encode(
					[
						['id' => 'o-1', 'beschrijving' => 'Minstens 12 activiteiten in 2026'],
						['id' => 'o-2', 'beschrijving' => 'Tussenrapportage voor 1 aug', 'status' => 'voldaan'],
						['id' => 'o-3', 'beschrijving' => 'Eindverantwoording voor 1 apr 2027', 'deadline' => '2027-04-01'],
					]
				),
			]
		);
		$this->register->seed(schema: 'subsidieUitvoering', id: 'execution-1', row: ['subsidieaanvraag' => 'application-1']);
		$this->register->seed(schema: 'bewijsstuk', id: 'evidence-1', row: ['gekoppeldObjectRef' => 'execution-1', 'linkedCommitmentId' => 'o-1', 'title' => 'Activiteitenverslag']);
		$this->register->seed(schema: 'bewijsstuk', id: 'evidence-2', row: ['gekoppeldObjectRef' => 'decision-1', 'linkedCommitmentId' => 'o-2', 'title' => 'Tussenrapportage 2026']);
		$this->register->seed(schema: 'interimReport', id: 'report-2', row: ['subsidieuitvoering' => 'execution-1', 'rapportagePeriodEnd' => '2026-12-31', 'status' => 'submitted']);
		$this->register->seed(schema: 'interimReport', id: 'report-1', row: ['subsidieuitvoering' => 'execution-1', 'rapportagePeriodEnd' => '2026-06-30', 'status' => 'approved', 'beoordelingsdatum' => '2026-07-29T10:00:00+02:00', 'approvedAmount' => 12000]);
		$this->register->seed(
			schema: 'beschikking',
			id: 'schedule-1',
			row: ['caseId' => 'case-1', 'paymentSchedule' => ['instalments' => [['label' => '1e', 'dueOn' => '2026-03-01', 'amountCents' => 480000, 'payableId' => 'p-1']]]]
		);
	}//end setUp()

	/**
	 * The board's obligations: one met, one running on its evidence, one open.
	 *
	 * @return void
	 */
	public function testObligationsCarryTheirEvidenceAndState(): void {
		$answer = $this->overview()->forCase(caseId: 'case-1', today: new DateTimeImmutable('2026-10-31'));

		$this->assertFalse($answer['empty']);
		$this->assertSame(['running', 'met', 'open'], array_column($answer['obligations'], 'state'));
		$this->assertSame('Activiteitenverslag', $answer['obligations'][0]['evidence']);
		$this->assertSame(1, $answer['obligations'][1]['evidenceCount']);
		$this->assertSame('2027-04-01', $answer['obligations'][2]['deadline']);
		$this->assertSame(24000.0, $answer['granted']);
		$this->assertSame(4800.0, $answer['advancesPaid']);
	}//end testObligationsCarryTheirEvidenceAndState()

	/**
	 * Reports in period order, then the settlement and recovery not started; the waiting report can be assessed.
	 *
	 * @return void
	 */
	public function testStepsListTheReportsThenSettlementAndRecovery(): void {
		$answer = $this->overview()->forCase(caseId: 'case-1', today: new DateTimeImmutable('2026-10-31'));

		$this->assertSame(['interimReport', 'interimReport', 'settlement', 'recovery'], array_column($answer['steps'], 'step'));
		$this->assertSame(['approved', 'received', 'notYet', 'none'], array_column($answer['steps'], 'state'));
		$this->assertSame('2026-07-29', $answer['steps'][0]['date']);
		$this->assertSame(12000.0, $answer['steps'][0]['amount']);
		$this->assertSame(['id' => 'report-2', 'periodEnd' => '2026-12-31', 'amendments' => 0], $answer['awaitingReport']);
		$this->assertTrue($answer['canRecordInterimReport']);
		$this->assertTrue($answer['canAssessInterimReport']);
		$this->assertTrue($answer['canSettle']);
	}//end testStepsListTheReportsThenSettlementAndRecovery()

	/**
	 * A settled grant offers no further step and shows its recovery.
	 *
	 * @return void
	 */
	public function testASettledGrantOffersNoStep(): void {
		$this->register->seed(schema: 'subsidieVaststelling', id: 'settlement-1', row: ['subsidieuitvoering' => 'execution-1', 'status' => 'determined', 'determinedAmount' => 20000, 'determinationDate' => '2027-05-01']);
		$this->register->seed(schema: 'terugvordering', id: 'recovery-1', row: ['subsidieuitvoering' => 'execution-1', 'status' => 'draft', 'amount' => 4000, 'paymentTermEnd' => '2027-05-29']);

		$answer = $this->overview()->forCase(caseId: 'case-1', today: new DateTimeImmutable('2027-05-02'));

		$this->assertSame(['determined', 'draft'], [$answer['steps'][2]['state'], $answer['steps'][3]['state']]);
		$this->assertSame(4000.0, $answer['steps'][3]['amount']);
		$this->assertFalse($answer['canRecordInterimReport']);
		$this->assertFalse($answer['canAssessInterimReport']);
		$this->assertFalse($answer['canSettle']);
	}//end testASettledGrantOffersNoStep()

	/**
	 * A case without a grant, and an absent OpenRegister, answer empty with no step open.
	 *
	 * @return void
	 */
	public function testACaseWithoutAGrantAnswersEmpty(): void {
		$answer = $this->overview()->forCase(caseId: 'case-2', today: new DateTimeImmutable('2026-10-31'));
		$this->assertTrue($answer['empty']);
		$this->assertSame([], $answer['steps']);
		$this->assertSame([], $answer['obligations']);
		$this->assertFalse($answer['canSettle']);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);
		$absent = new GrantAccountabilityOverview(settings: $settings, schedule: new PaymentScheduleOverview(settings: $settings));
		$this->assertTrue($absent->forCase(caseId: 'case-1', today: new DateTimeImmutable('2026-10-31'))['empty']);
		$this->assertNull($absent->chainOf(caseId: '')['execution']);
	}//end testACaseWithoutAGrantAnswersEmpty()

	/**
	 * The overview over the in-memory register.
	 *
	 * @return GrantAccountabilityOverview
	 */
	private function overview(): GrantAccountabilityOverview {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->register);

		return new GrantAccountabilityOverview(settings: $settings, schedule: new PaymentScheduleOverview(settings: $settings));
	}//end overview()
}//end class
