<?php

/**
 * The case page reads a case's settlements through its applications and their
 * executions: a settlement names the execution, the execution the
 * application, and only the application names the case.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Money
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-page/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Money;

use OCA\Dossiq\Service\Money\SettlementOverview;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\AnonymousRefusingRegister;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The settlement card on the Overview tab of a grant case.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Money\SettlementOverview::class)]
#[UsesClass(\OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\Money\GrantedAmounts::class)]
#[UsesClass(\OCA\Dossiq\Service\Money\GrantingSummary::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
class SettlementOverviewTest extends TestCase {

	private AnonymousRefusingRegister $register;

	protected function setUp(): void {
		$this->register = new AnonymousRefusingRegister(actor: fn (): string => 'sanne');
		$this->register->seed(schema: 'subsidieAanvraag', id: 'application-1', row: ['case' => 'case-1']);
		$this->register->seed(schema: 'subsidieAanvraag', id: 'application-other', row: ['case' => 'case-2']);
		$this->register->seed(schema: 'subsidieUitvoering', id: 'execution-1', row: ['subsidieaanvraag' => 'application-1']);
		$this->register->seed(schema: 'subsidieUitvoering', id: 'execution-other', row: ['subsidieaanvraag' => 'application-other']);
		$this->register->seed(
			schema: 'subsidieVaststelling',
			id: 'settlement-2025',
			row: [
				'subsidieuitvoering' => 'execution-1',
				'determinationDate' => '2025-12-15T00:00:00+00:00',
				'actualCostTotal' => 23500,
				'determinedAmount' => '22000.456',
				'recoveryTrigger' => true,
				'status' => 'determined',
			]
		);
		$this->register->seed(
			schema: 'subsidieVaststelling',
			id: 'settlement-2026',
			row: [
				'subsidieuitvoering' => 'execution-1',
				'determinationDate' => '2026-06-30',
				'actualCostTotal' => 12000.5,
				'determinedAmount' => 12000,
				'status' => 'determined',
			]
		);
		$this->register->seed(
			schema: 'subsidieVaststelling',
			id: 'settlement-draft',
			row: ['subsidieuitvoering' => 'execution-1', 'actualCostTotal' => 800, 'status' => 'concept']
		);
		$this->register->seed(
			schema: 'subsidieVaststelling',
			id: 'settlement-elsewhere',
			row: ['subsidieuitvoering' => 'execution-other', 'actualCostTotal' => 1, 'status' => 'determined']
		);
	}//end setUp()

	/**
	 * Only the case's own settlements, two references away, the draft first
	 * and then the latest settlement date first.
	 *
	 * @return void
	 */
	public function testTheCaseSettlementsAreReachedThroughApplicationAndExecution(): void {
		$result = $this->overview()->forCase(caseId: 'case-1');

		$this->assertFalse($result['empty']);
		$this->assertSame(['settlement-draft', 'settlement-2026', 'settlement-2025'], array_column($result['settlements'], 'id'));
		$this->assertSame(['application-1'], array_values(array_unique(array_column($result['settlements'], 'applicationId'))));
		$this->assertSame(['execution-1'], array_values(array_unique(array_column($result['settlements'], 'executionId'))));
	}//end testTheCaseSettlementsAreReachedThroughApplicationAndExecution()

	/**
	 * A settlement reads its date, amounts, recovery and status as the card shows them.
	 *
	 * @return void
	 */
	public function testEachSettlementCarriesWhatTheCardShows(): void {
		[$draft, , $settled] = $this->overview()->forCase(caseId: 'case-1')['settlements'];

		$this->assertSame(
			[
				'id' => 'settlement-2025',
				'applicationId' => 'application-1',
				'executionId' => 'execution-1',
				'determinationDate' => '2025-12-15',
				'actualCostTotal' => 23500.0,
				'determinedAmount' => 22000.46,
				'recovery' => true,
				'status' => 'determined',
			],
			$settled
		);
		$this->assertSame('', $draft['determinationDate']);
		$this->assertNull($draft['determinedAmount']);
		$this->assertFalse($draft['recovery']);
		$this->assertSame('draft', $draft['status']);
	}//end testEachSettlementCarriesWhatTheCardShows()

	/**
	 * A settlement whose stored id is not a string is named by its uuid, so the card still links it.
	 *
	 * @return void
	 */
	public function testASettlementWithoutAStringIdIsNamedByItsUuid(): void {
		$this->register->seed(
			schema: 'subsidieVaststelling',
			id: 'settlement-numbered',
			row: ['subsidieuitvoering' => 'execution-1', 'actualCostTotal' => 5, 'status' => 'determined']
		);
		$this->register->rows['subsidieVaststelling']['settlement-numbered']['id'] = 7;

		$ids = array_column($this->overview()->forCase(caseId: 'case-1')['settlements'], 'id');

		$this->assertContains('settlement-numbered', $ids);
		$this->assertNotContains(7, $ids);
		$this->assertNotContains('', $ids);
	}//end testASettlementWithoutAStringIdIsNamedByItsUuid()

	/**
	 * A case without an application, or with one not yet settled, has none.
	 *
	 * @return void
	 */
	public function testACaseWithoutSettlementIsEmpty(): void {
		$this->register->seed(schema: 'subsidieAanvraag', id: 'application-3', row: ['case' => 'case-3']);
		$this->register->seed(schema: 'subsidieUitvoering', id: 'execution-3', row: ['subsidieaanvraag' => 'application-3']);

		$this->assertSame(['empty' => true, 'settlements' => []], $this->overview()->forCase(caseId: 'case-3'));
		$this->assertSame(['empty' => true, 'settlements' => []], $this->overview()->forCase(caseId: 'case-none'));
	}//end testACaseWithoutSettlementIsEmpty()

	/**
	 * Without OpenRegister, or without a case id, nothing is read.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterOrCaseNothingIsRead(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);

		$this->assertSame(['empty' => true, 'settlements' => []], (new SettlementOverview(settings: $settings))->forCase(caseId: 'case-1'));
		$this->assertSame(['empty' => true, 'settlements' => []], $this->overview()->forCase(caseId: ''));
	}//end testWithoutOpenRegisterOrCaseNothingIsRead()

	/**
	 * The grant actions read every execution of the case with its granted
	 * amount, advances, interim reports and settlements.
	 *
	 * @return void
	 */
	public function testTheGrantChainCarriesWhatTheNextStepNeeds(): void {
		$this->seedChain();

		$result = $this->overview()->chainForCase(caseId: 'case-1');

		$this->assertFalse(condition: $result['empty']);
		$this->assertSame(expected: ['execution-1'], actual: array_column(array: $result['executions'], column_key: 'id'));
		$execution = $result['executions'][0];
		$this->assertSame(expected: 'application-1', actual: $execution['applicationId']);
		$this->assertSame(expected: 'SUB-2026-1', actual: $execution['applicationNumber']);
		$this->assertSame(expected: 'in_execution', actual: $execution['status']);
		$this->assertSame(expected: 50000.0, actual: $execution['grantedAmount']);
		$this->assertSame(expected: 40000.0, actual: $execution['advancesPaid']);
		$this->assertSame(expected: ['report-1', 'report-2'], actual: array_column(array: $execution['interimReports'], column_key: 'id'));
		$this->assertSame(
			expected: ['settlement-2025', 'settlement-2026', 'settlement-draft'],
			actual: array_column(array: $execution['settlements'], column_key: 'id')
		);
		$this->assertSame(expected: 'draft', actual: $execution['settlements'][2]['status']);
	}//end testTheGrantChainCarriesWhatTheNextStepNeeds()

	/**
	 * An interim report reads its number, period, state and whether it was assessed.
	 *
	 * @return void
	 */
	public function testAnInterimReportSaysWhetherItWasAssessed(): void {
		$this->seedChain();

		[$open, $assessed] = $this->overview()->chainForCase(caseId: 'case-1')['executions'][0]['interimReports'];

		$this->assertSame(
			expected: [
				'id' => 'report-1',
				'number' => 'TR-1',
				'periodStart' => '2026-01-01',
				'periodEnd' => '2026-06-30',
				'status' => 'expected',
				'opinion' => '',
				'assessed' => false,
			],
			actual: $open
		);
		$this->assertTrue(condition: $assessed['assessed']);
		$this->assertSame(expected: 'voldoende', actual: $assessed['opinion']);
	}//end testAnInterimReportSaysWhetherItWasAssessed()

	/**
	 * Without a decision of its own, an execution takes the granted amount
	 * only from the single decision of its application that names one.
	 *
	 * @return void
	 */
	public function testTheGrantedAmountFallsBackOnlyToASingleDecision(): void {
		$this->seedChain();
		$this->register->seed(schema: 'subsidieUitvoering', id: 'execution-1', row: ['subsidieaanvraag' => 'application-1']);
		$this->assertNull(actual: $this->overview()->chainForCase(caseId: 'case-1')['executions'][0]['grantedAmount']);

		$this->register->seed(schema: 'subsidieAanvraag', id: 'application-3', row: ['case' => 'case-3']);
		$this->register->seed(
			schema: 'subsidieBeschikking',
			id: 'decision-3',
			row: ['subsidieaanvraag' => 'application-3', 'grantedAmount' => '12500.255']
		);
		$this->register->seed(
			schema: 'subsidieUitvoering',
			id: 'execution-3',
			row: ['subsidieaanvraag' => 'application-3', 'betaaldeVoorschotten' => 'n/a']
		);
		$execution = $this->overview()->chainForCase(caseId: 'case-3')['executions'][0];
		$this->assertSame(expected: 12500.26, actual: $execution['grantedAmount']);
		$this->assertNull(actual: $execution['advancesPaid']);
		$this->assertSame(expected: [], actual: $execution['interimReports']);
		$this->assertSame(expected: [], actual: $execution['settlements']);
	}//end testTheGrantedAmountFallsBackOnlyToASingleDecision()

	/**
	 * A case without an execution, or without a case id, has an empty chain.
	 *
	 * @return void
	 */
	public function testWithoutAnExecutionTheChainIsEmpty(): void {
		$this->register->seed(schema: 'subsidieAanvraag', id: 'application-4', row: ['case' => 'case-4']);

		$chain = $this->overview()->chainForCase(caseId: 'case-4');
		$this->assertTrue(condition: $chain['empty']);
		$this->assertSame(expected: [], actual: $chain['executions']);
		$this->assertSame(expected: ['empty' => true, 'executions' => []], actual: $this->overview()->chainForCase(caseId: ''));
	}//end testWithoutAnExecutionTheChainIsEmpty()

	/**
	 * The chain says what the case asked for and was granted (board DqGrant,
	 * Verlening): the scheme's title, the requested amount and the latest
	 * standing decision with its amount, kind and day.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3.3
	 */
	public function testTheChainSaysWhatWasAskedForAndGranted(): void {
		$this->register->seed(schema: 'caseType', id: 'scheme-1', row: ['title' => 'Subsidieregeling bewonersinitiatieven 2026']);
		$this->register->seed(
			schema: 'subsidieAanvraag',
			id: 'application-5',
			row: ['case' => 'case-5', 'subsidyScheme' => 'scheme-1', 'requestedAmount' => 27500]
		);
		$this->register->seed(
			schema: 'subsidieBeschikking',
			id: 'decision-5a',
			row: [
				'subsidieaanvraag' => 'application-5',
				'beschikkingnummer' => 'B-1',
				'beschikkingtype' => 'verleningsbeschikking',
				'decisionDate' => '2026-02-12',
				'grantedAmount' => 24000,
				'termStart' => '2026-01-01',
				'termEnd' => '2026-12-31T00:00:00+00:00',
				'status' => 'granted',
			]
		);
		$this->register->seed(
			schema: 'subsidieBeschikking',
			id: 'decision-5b',
			row: ['subsidieaanvraag' => 'application-5', 'decisionDate' => '2026-10-29', 'grantedAmount' => 1, 'status' => 'withdrawn']
		);

		$this->assertSame(
			expected: [
				'scheme' => 'Subsidieregeling bewonersinitiatieven 2026',
				'requestedAmount' => 27500.0,
				'decisionNumber' => 'B-1',
				'decisionType' => 'verleningsbeschikking',
				'decisionDate' => '2026-02-12',
				'grantedAmount' => 24000.0,
				'termStart' => '2026-01-01',
				'termEnd' => '2026-12-31',
			],
			actual: $this->overview()->chainForCase(caseId: 'case-5')['granting']
		);
	}//end testTheChainSaysWhatWasAskedForAndGranted()

	/**
	 * Before any decision the granting carries the request only; a scheme
	 * that cannot be read leaves its title empty.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3.3
	 */
	public function testBeforeADecisionTheGrantingCarriesTheRequestOnly(): void {
		$this->register->seed(
			schema: 'subsidieAanvraag',
			id: 'application-6',
			row: ['case' => 'case-6', 'subsidyScheme' => 'missing', 'requestedAmount' => '1500.5']
		);

		$granting = $this->overview()->chainForCase(caseId: 'case-6')['granting'];

		$this->assertSame(expected: '', actual: $granting['scheme']);
		$this->assertSame(expected: 1500.5, actual: $granting['requestedAmount']);
		$this->assertNull(actual: $granting['grantedAmount']);
		$this->assertSame(expected: '', actual: $granting['decisionDate']);
	}//end testBeforeADecisionTheGrantingCarriesTheRequestOnly()

	/**
	 * The accountability cards read every interim report of the case, the
	 * latest period first, with its assessment, and every recovery with its
	 * amounts, terms and state; another case's rows stay out.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.1
	 */
	public function testTheAccountabilityListsInterimReportsAndRecoveries(): void {
		$this->seedChain();
		$this->register->seed(
			schema: 'interimReport',
			id: 'report-2',
			row: [
				'subsidieuitvoering' => 'execution-1',
				'rapportagenummer' => 'TR-2',
				'rapportagePeriodEnd' => '2026-12-31',
				'status' => 'approved',
				'beoordelingsoordeel' => 'voldoende',
				'beoordelingsdatum' => '2026-07-29T10:00:00+00:00',
				'receivedAt' => '2026-07-15T09:12:00+00:00',
				'approvedAmount' => '4800',
			]
		);
		$this->register->seed(
			schema: 'terugvordering',
			id: 'recovery-1',
			row: [
				'subsidieuitvoering' => 'execution-1',
				'terugvorderingsnummer' => 'TV-2026-1',
				'amount' => 5000,
				'paidAmount' => '1250.5',
				'objectionPeriodEnd' => '2026-08-12',
				'paymentTermEnd' => '2026-09-09T00:00:00+00:00',
				'managerGoedgekeurd' => true,
				'status' => 'opgelegd',
			]
		);
		$this->register->seed(schema: 'terugvordering', id: 'recovery-draft', row: ['subsidieuitvoering' => 'execution-1']);
		$this->register->seed(schema: 'terugvordering', id: 'recovery-elsewhere', row: ['subsidieuitvoering' => 'execution-other']);

		$result = $this->overview()->accountabilityForCase(caseId: 'case-1');

		$this->assertFalse(condition: $result['empty']);
		// The execution's own decision grants 50.000; the second decision of the application is not its.
		$this->assertSame(expected: 50000.0, actual: $result['granted']);
		$this->assertSame(expected: ['report-2', 'report-1'], actual: array_column(array: $result['interimReports'], column_key: 'id'));
		$this->assertSame(
			expected: [
				'id' => 'report-2',
				'number' => 'TR-2',
				'periodStart' => '',
				'periodEnd' => '2026-12-31',
				'status' => 'approved',
				'opinion' => 'voldoende',
				'assessed' => true,
				'receivedOn' => '2026-07-15',
				'assessedOn' => '2026-07-29',
				'approvedAmount' => 4800.0,
			],
			actual: $result['interimReports'][0]
		);
		$this->assertSame(expected: '', actual: $result['interimReports'][1]['assessedOn']);
		$this->assertSame(expected: '', actual: $result['interimReports'][1]['receivedOn'], message: 'a report without a stamp has no received day');
		$this->assertNull(actual: $result['interimReports'][1]['approvedAmount']);

		$this->assertSame(expected: ['recovery-1', 'recovery-draft'], actual: array_column(array: $result['recoveries'], column_key: 'id'));
		$this->assertSame(
			expected: [
				'id' => 'recovery-1',
				'number' => 'TV-2026-1',
				'amount' => 5000.0,
				'paidAmount' => 1250.5,
				'objectionPeriodEnd' => '2026-08-12',
				'paymentTermEnd' => '2026-09-09',
				'approved' => true,
				'status' => 'opgelegd',
			],
			actual: $result['recoveries'][0]
		);
		$this->assertFalse(condition: $result['recoveries'][1]['approved']);
		$this->assertSame(expected: 'draft', actual: $result['recoveries'][1]['status']);
		$this->assertNull(actual: $result['recoveries'][1]['amount']);
		$this->assertSame(expected: [], actual: $result['evidence']);
	}//end testTheAccountabilityListsInterimReportsAndRecoveries()

	/**
	 * The evidence card reads the documents linked to the case's application,
	 * its interim reports and its settlements, each once, with its kind, its
	 * retention and its archive state; a document of another case stays out.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.1
	 */
	public function testTheAccountabilityListsTheEvidenceOfTheCase(): void {
		$this->seedChain();
		$this->register->seed(
			schema: 'bewijsstuk',
			id: 'evidence-report',
			row: [
				'title' => 'tussenrapportage-2026.pdf',
				'evidenceType' => 'voortgangsrapport',
				'linkedIn' => 'interimReport',
				'gekoppeldObjectRef' => 'report-1',
				'retentionPeriodEnd' => '2033-12-31',
				'retentionPeriodYears' => 7,
				'fileHashSha256' => '3f9ac21e',
			]
		);
		$this->register->seed(
			schema: 'bewijsstuk',
			id: 'evidence-application',
			row: [
				'title' => 'begroting.pdf',
				'evidenceType' => 'budget',
				'linkedIn' => 'request',
				'gekoppeldObjectRef' => 'application-1',
				'archiveStatus' => 'archived',
			]
		);
		$this->register->seed(
			schema: 'bewijsstuk',
			id: 'evidence-settlement',
			row: ['title' => 'facturen.zip', 'evidenceType' => 'invoice', 'linkedIn' => 'determination', 'gekoppeldObjectRef' => 'settlement-2026']
		);
		$this->register->seed(
			schema: 'bewijsstuk',
			id: 'evidence-elsewhere',
			row: ['title' => 'other.pdf', 'evidenceType' => 'ander', 'linkedIn' => 'request', 'gekoppeldObjectRef' => 'application-other']
		);

		$evidence = $this->overview()->accountabilityForCase(caseId: 'case-1')['evidence'];

		$this->assertSame(
			expected: ['evidence-application', 'evidence-report', 'evidence-settlement'],
			actual: array_column(array: $evidence, column_key: 'id')
		);
		$this->assertSame(
			expected: [
				'id' => 'evidence-report',
				'title' => 'tussenrapportage-2026.pdf',
				'sha256' => '3f9ac21e',
				'kind' => 'voortgangsrapport',
				'linkedIn' => 'interimReport',
				'keepUntil' => '2033-12-31',
				'keepYears' => 7,
				'archiveStatus' => 'active',
			],
			actual: $evidence[1]
		);
		$this->assertSame(expected: 'archived', actual: $evidence[0]['archiveStatus']);
		$this->assertNull(actual: $evidence[0]['keepYears'], message: 'a document without its retention years answers none');
	}//end testTheAccountabilityListsTheEvidenceOfTheCase()

	/**
	 * A case without reports or recoveries, or without a case id, is empty.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.1
	 */
	public function testWithoutReportsOrRecoveriesTheAccountabilityIsEmpty(): void {
		$empty = ['empty' => true, 'interimReports' => [], 'recoveries' => [], 'evidence' => []];

		$this->assertSame(expected: $empty, actual: $this->overview()->accountabilityForCase(caseId: 'case-1'));
		$this->assertSame(expected: $empty, actual: $this->overview()->accountabilityForCase(caseId: ''));
	}//end testWithoutReportsOrRecoveriesTheAccountabilityIsEmpty()

	/**
	 * A recovery alone, or a piece of evidence alone, is something to account for.
	 *
	 * @return void
	 */
	public function testARecoveryOrEvidenceAloneIsNotEmpty(): void {
		$this->register->seed(schema: 'subsidieAanvraag', id: 'application-8', row: ['case' => 'case-8']);
		$this->register->seed(schema: 'subsidieUitvoering', id: 'execution-8', row: ['subsidieaanvraag' => 'application-8']);
		$this->register->seed(schema: 'terugvordering', id: 'recovery-8', row: ['subsidieuitvoering' => 'execution-8']);
		$this->register->seed(schema: 'subsidieAanvraag', id: 'application-9', row: ['case' => 'case-9']);
		$this->register->seed(
			schema: 'bewijsstuk',
			id: 'evidence-9',
			row: ['title' => 'begroting.pdf', 'evidenceType' => 'budget', 'linkedIn' => 'request', 'gekoppeldObjectRef' => 'application-9']
		);

		$recovery = $this->overview()->accountabilityForCase(caseId: 'case-8');
		$evidence = $this->overview()->accountabilityForCase(caseId: 'case-9');

		$this->assertFalse(condition: $recovery['empty']);
		$this->assertSame(expected: [[], ['recovery-8'], []], actual: [$recovery['interimReports'], array_column($recovery['recoveries'], 'id'), $recovery['evidence']]);
		$this->assertFalse(condition: $evidence['empty']);
		$this->assertSame(expected: [[], [], ['evidence-9']], actual: [$evidence['interimReports'], $evidence['recoveries'], array_column($evidence['evidence'], 'id')]);
	}//end testARecoveryOrEvidenceAloneIsNotEmpty()

	/**
	 * An application without an execution has nothing granted to account for, even with a decision on it.
	 *
	 * @return void
	 */
	public function testAnApplicationWithoutExecutionGrantsNothingToAccountFor(): void {
		$this->register->seed(schema: 'subsidieAanvraag', id: 'application-3', row: ['case' => 'case-3']);
		$this->register->seed(schema: 'subsidieBeschikking', id: 'decision-3', row: ['subsidieaanvraag' => 'application-3', 'grantedAmount' => 9000]);

		$reads = new class($this->register) {
			/**
			 * The schemas read, in order.
			 *
			 * @var list<string>
			 */
			public array $schemas = [];

			/**
			 * @param AnonymousRefusingRegister $register The register read through.
			 */
			public function __construct(private AnonymousRefusingRegister $register) {
			}

			/**
			 * @param array<string, mixed> $config The query.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $config = []): array {
				$this->schemas[] = (string)($config['filters']['schema'] ?? '');
				return $this->register->findAll($config);
			}
		};
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($reads);

		$this->assertSame(
			expected: ['empty' => true, 'interimReports' => [], 'recoveries' => [], 'evidence' => []],
			actual: (new SettlementOverview(settings: $settings))->accountabilityForCase(caseId: 'case-3')
		);
		$this->assertNotContains(needle: 'subsidieBeschikking', haystack: $reads->schemas);
	}//end testAnApplicationWithoutExecutionGrantsNothingToAccountFor()

	/**
	 * The rows the grant chain reads beside the settlements of setUp().
	 *
	 * @return void
	 */
	private function seedChain(): void {
		$this->register->seed(schema: 'subsidieAanvraag', id: 'application-1', row: ['case' => 'case-1', 'aanvraagnummer' => 'SUB-2026-1']);
		$this->register->seed(schema: 'subsidieBeschikking', id: 'decision-1', row: ['subsidieaanvraag' => 'application-1', 'grantedAmount' => 50000]);
		$this->register->seed(schema: 'subsidieBeschikking', id: 'decision-2', row: ['subsidieaanvraag' => 'application-1', 'grantedAmount' => 12500]);
		$this->register->seed(
			schema: 'subsidieUitvoering',
			id: 'execution-1',
			row: ['subsidieaanvraag' => 'application-1', 'subsidyDecision' => 'decision-1', 'status' => 'in_execution', 'betaaldeVoorschotten' => '40000']
		);
		$this->register->seed(
			schema: 'interimReport',
			id: 'report-1',
			row: [
				'subsidieuitvoering' => 'execution-1',
				'rapportagenummer' => 'TR-1',
				'rapportagePeriodStart' => '2026-01-01T00:00:00+00:00',
				'rapportagePeriodEnd' => '2026-06-30',
				'status' => 'expected',
			]
		);
		$this->register->seed(
			schema: 'interimReport',
			id: 'report-2',
			row: ['subsidieuitvoering' => 'execution-1', 'status' => 'approved', 'beoordelingsoordeel' => 'voldoende']
		);
		$this->register->seed(schema: 'interimReport', id: 'report-elsewhere', row: ['subsidieuitvoering' => 'execution-other']);
	}//end seedChain()

	/**
	 * The overview over the in-memory register.
	 *
	 * @return SettlementOverview
	 */
	private function overview(): SettlementOverview {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->register);

		return new SettlementOverview(settings: $settings);
	}//end overview()
}//end class
