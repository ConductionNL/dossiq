<?php

/**
 * Unit tests for the Woo report read log.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Disclosure
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Disclosure;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\EntityAnsweringRegister;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCA\Dossiq\Tests\Support\RecordingAuditTrailMapper;
use OCA\Dossiq\Disclosure\DisclosureReportReadLog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A throughput read is written on the audit trail of each case it counted, or refused.
 *
 *
 * @spec openspec/specs/woo-review-reports/spec.md#requirement-throughput-per-reviewer-per-day-read-by-the-named-group-only-req-wrr-002
 */
#[CoversClass(\OCA\Dossiq\Disclosure\DisclosureReportReadLog::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectAuditEvents::class)]
class DisclosureReportReadLogTest extends TestCase {

	/**
	 * The read log over a store holding the given cases.
	 *
	 * @param RecordingAuditTrailMapper|null $trail The audit trail, or null when OpenRegister has none.
	 * @param list<string> $cases The case uuids that exist.
	 *
	 * @return DisclosureReportReadLog The read log.
	 */
	private function readLog(?RecordingAuditTrailMapper $trail, array $cases = ['case-x', 'case-y']): DisclosureReportReadLog {
		$store = new InMemoryRegister();
		foreach ($cases as $case) {
			$store->seed(schema: 'case', uuid: $case, row: ['title' => 'Woo verzoek']);
		}

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(new EntityAnsweringRegister(register: $store));
		$settings->method('getOpenRegisterClass')->willReturn($trail);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (['register' => 'dossiq', 'case_schema' => 'case'][$key] ?? $default)
		);

		return new DisclosureReportReadLog(settingsService: $settings, logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end readLog()

	/**
	 * Each case gets one entry with the reader, the time and the scope.
	 *
	 * @return void
	 */
	public function testEachCaseGetsAnEntryWithReaderTimeAndScope(): void {
		$trail = new RecordingAuditTrailMapper();

		$written = $this->readLog(trail: $trail)->recordThroughputRead(
			readerId: 'lead',
			scope: ['from' => '2026-11-01', 'to' => '2026-11-30'],
			caseIds: ['case-x', 'case-y', 'case-x', '']
		);

		$this->assertSame(expected: ['written' => 2, 'gone' => []], actual: $written);
		$this->assertSame(['case-x', 'case-y'], array_column($trail->rows, 'object'));
		foreach ($trail->rows as $row) {
			$this->assertSame(expected: DisclosureReportReadLog::ACTION_THROUGHPUT, actual: $row['action']);
			$this->assertSame('lead', $row['actor']);
			$this->assertSame('lead', $row['context']['reader']);
			$this->assertSame(['from' => '2026-11-01', 'to' => '2026-11-30'], $row['context']['scope']);
			$this->assertNotFalse(\DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, $row['context']['at']));
		}
	}//end testEachCaseGetsAnEntryWithReaderTimeAndScope()

	/**
	 * A read that counted no case writes nothing and refuses nothing.
	 *
	 * @return void
	 */
	public function testAReadOfNoCaseWritesNothing(): void {
		$this->assertSame(
			expected: ['written' => 0, 'gone' => []],
			actual: $this->readLog(trail: null)->recordThroughputRead(readerId: 'lead', scope: ['case' => 'x'], caseIds: [])
		);
	}//end testAReadOfNoCaseWritesNothing()

	/**
	 * No audit trail or a refusing trail: the read is refused.
	 *
	 * @return void
	 */
	public function testAReadThatCannotBeRecordedIsRefused(): void {
		$refusing = new RecordingAuditTrailMapper();
		$refusing->failsAll = true;
		$subjects = [
			$this->readLog(trail: null),
			$this->readLog(trail: $refusing),
		];
		foreach ($subjects as $index => $readLog) {
			try {
				$readLog->recordThroughputRead(readerId: 'lead', scope: ['case' => 'case-x'], caseIds: ['case-x']);
				$this->fail('Subject '.$index.' answered an unrecorded read');
			} catch (RefusedException $e) {
				$this->assertSame('woo-throughput-not-recorded', $e->getRule());
				$this->assertSame(503, $e->getStatus());
			}
		}
	}//end testAReadThatCannotBeRecordedIsRefused()

	/**
	 * A case that is gone gets no entry and is named back; the cases that exist still get theirs.
	 *
	 * @return void
	 */
	public function testAGoneCaseGetsNoEntryAndIsNamedBack(): void {
		$trail = new RecordingAuditTrailMapper();

		$record = $this->readLog(trail: $trail, cases: ['case-x'])->recordThroughputRead(
			readerId: 'lead',
			scope: ['from' => '2026-11-01', 'to' => '2026-11-30'],
			caseIds: ['case-x', 'case-gone']
		);

		$this->assertSame(expected: ['written' => 1, 'gone' => ['case-gone']], actual: $record);
		$this->assertSame(expected: ['case-x'], actual: array_column($trail->rows, 'object'));
	}//end testAGoneCaseGetsNoEntryAndIsNamedBack()
}//end class
