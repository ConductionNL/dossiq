<?php

/**
 * A report filed without an account opens a case that holds the report reference only.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\Intake
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Intake;

use OCA\Dossiq\Service\Intake\PortalReportCase;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Intake\PortalReportCase::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\SystemCaseStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\UnscopedObjectReader::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\WrittenCase::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\CaseOpeningDefaults::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReadableDay::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\CaseTypeHandling::class)]
class PortalReportCaseTest extends TestCase {

	/**
	 * The case type that declares it takes reports.
	 */
	private const DECLARING = [
		'title' => 'Melding van een vermoeden van een misstand',
		'initialStatus' => 'status-received',
		'portalReportDeclaration' => [
			'custodianGroup' => 'vertrouwenspersonen',
			'handlerGroup' => 'integriteit',
			'acknowledgementDays' => 7,
			'feedbackDays' => 91,
		],
	];

	/**
	 * The register the cases are written in.
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $register;

	/**
	 * The logger, to see a refusal told.
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * A register with one declaring and one ordinary case type.
	 * @return void
	 */
	protected function setUp(): void {
		$this->register = new InMemoryRegister();
		$this->register->seed(schema: 'caseType', uuid: 'type-report', row: self::DECLARING);
		$this->register->seed(schema: 'caseType', uuid: 'type-ordinary', row: ['title' => 'Omgevingsvergunning']);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The opener under test, on the in-memory register.
	 * @return PortalReportCase
	 */
	private function opener(): PortalReportCase {
				$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->register);
		$settings->method('getConfigValue')->willReturnCallback(
			fn (string $key, string $default = ''): string => [
				'register' => 'dossiq',
				'case_schema' => 'case',
				'case_type_schema' => 'caseType',
			][$key] ?? $default
		);

		return new PortalReportCase(settingsService: $settings, logger: $this->logger);
	}//end opener()

	/**
	 * A report on a declaring case type opens a case with the report reference and nothing about the reporter.
	 * @return void
	 */
	public function testAReportOpensACaseHoldingTheReferenceOnly(): void {
		$caseId = $this->opener()->open(report: [
			'id' => 'report-1',
			'caseType' => 'type-report',
			'subject' => 'Fraude bij inkoop',
			'body' => 'Wat ik zag',
			'receivedAt' => '2026-12-02T10:15:00+00:00',
			'contactRef' => 'contact-9',
			'answers' => ['afdeling' => 'Inkoop'],
		]);

		self::assertNotSame(expected: '', actual: $caseId);
		$case = $this->register->row(schema: 'case', uuid: $caseId);
		self::assertSame(expected: 'report-1', actual: $case['portalReportRef']);
		self::assertSame(expected: 'type-report', actual: $case['caseType']);
		self::assertSame(expected: 'Melding van een vermoeden van een misstand', actual: $case['title']);
		self::assertSame(expected: '2026-12-02', actual: $case['startDate']);
		self::assertSame(expected: 'integriteit', actual: $case['assignedGroup']);
		foreach (['requester', 'portalSubject', 'parties', 'contactRef', 'body', 'subject', 'answers'] as $absent) {
			self::assertArrayNotHasKey(key: $absent, array: $case, message: $absent . ' must not reach the case');
		}
	}//end testAReportOpensACaseHoldingTheReferenceOnly()

	/**
	 * A report naming a case type without the declaration is refused: no case, and the refusal is told.
	 * @return void
	 */
	public function testACaseTypeWithoutTheDeclarationIsRefused(): void {
		$this->logger->expects(self::once())->method('warning');

		$caseId = $this->opener()->open(report: ['id' => 'report-2', 'caseType' => 'type-ordinary', 'receivedAt' => '2026-12-02']);

		self::assertSame(expected: '', actual: $caseId);
		self::assertSame(expected: [], actual: $this->register->all(schema: 'case'));
	}//end testACaseTypeWithoutTheDeclarationIsRefused()

	/**
	 * A report heard twice opens one case.
	 * @return void
	 */
	public function testAReportHeardTwiceOpensOneCase(): void {
		$report = ['id' => 'report-3', 'caseType' => 'type-report', 'receivedAt' => '2026-12-02'];

		$first = $this->opener()->open(report: $report);
		$second = $this->opener()->open(report: $report);

		self::assertSame(expected: $first, actual: $second);
		self::assertCount(expectedCount: 1, haystack: $this->register->all(schema: 'case'));
	}//end testAReportHeardTwiceOpensOneCase()

	/**
	 * A report without an id or a case type opens nothing.
	 * @return void
	 */
	public function testAReportWithoutReferenceOrCaseTypeOpensNothing(): void {
		self::assertSame(expected: '', actual: $this->opener()->open(report: ['caseType' => 'type-report']));
		self::assertSame(expected: '', actual: $this->opener()->open(report: ['id' => 'report-4']));
		self::assertSame(expected: [], actual: $this->register->all(schema: 'case'));
	}//end testAReportWithoutReferenceOrCaseTypeOpensNothing()

	/**
	 * Only a declaration that names a custodian group counts.
	 * @return void
	 */
	public function testOnlyADeclarationNamingACustodianCounts(): void {
		$opener = $this->opener();

		self::assertTrue(condition: $opener->declares(caseType: self::DECLARING));
		self::assertFalse(condition: $opener->declares(caseType: ['portalReportDeclaration' => ['handlerGroup' => 'integriteit']]));
		self::assertFalse(condition: $opener->declares(caseType: ['portalReportDeclaration' => 'yes']));
		self::assertFalse(condition: $opener->declares(caseType: []));
	}//end testOnlyADeclarationNamingACustodianCounts()

	/**
	 * A report without a readable receipt moment leaves the start date to the case type.
	 * @return void
	 */
	public function testAnUnreadableReceiptLeavesTheStartDateOut(): void {
		$case = $this->opener()->caseFor(
			report: ['id' => 'report-5', 'receivedAt' => 'not a date'],
			caseType: ['id' => 'type-report', 'title' => 'Melding']
		);

		self::assertArrayNotHasKey(key: 'startDate', array: $case);
		self::assertArrayNotHasKey(key: 'assignedGroup', array: $case);
		self::assertSame(expected: ['caseType' => 'type-report', 'title' => 'Melding', 'portalReportRef' => 'report-5'], actual: $case);
	}//end testAnUnreadableReceiptLeavesTheStartDateOut()

	/**
	 * A report with no receipt moment at all gets no start date either: an empty stamp is not "now".
	 * @return void
	 */
	public function testAReportWithoutAReceiptMomentLeavesTheStartDateOut(): void {
		$case = $this->opener()->caseFor(
			report: ['id' => 'report-6'],
			caseType: ['id' => 'type-report', 'title' => 'Melding']
		);

		self::assertArrayNotHasKey(key: 'startDate', array: $case);
	}//end testAReportWithoutAReceiptMomentLeavesTheStartDateOut()

	/**
	 * A readable receipt moment becomes the start date, as a calendar day.
	 * @return void
	 */
	public function testAReadableReceiptMomentBecomesTheStartDate(): void {
		$case = $this->opener()->caseFor(
			report: ['id' => 'report-7', 'receivedAt' => '2026-03-04T23:30:00+00:00'],
			caseType: ['id' => 'type-report', 'title' => 'Melding']
		);

		self::assertSame(expected: '2026-03-04', actual: $case['startDate']);
	}//end testAReadableReceiptMomentBecomesTheStartDate()
}//end class
