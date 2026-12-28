<?php

/**
 * AcknowledgementCaseRecord unit tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Notification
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

namespace OCA\Dossiq\Tests\Unit\Service\Notification;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\CaseFieldWriter;
use OCA\Dossiq\Service\Notification\AcknowledgementCaseRecord;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * An object service that finds one case, or throws on every read.
 */
class AcknowledgementRecordStore {

	/**
	 * Constructor.
	 *
	 * @param array<string, array<string, mixed>> $cases  Stored cases, keyed by id.
	 * @param boolean                             $throws Whether every read throws.
	 */
	public function __construct(
		public array $cases = [],
		public bool $throws = false,
	) {
	}//end __construct()

	/**
	 * Find one case.
	 *
	 * @param string $id   The case id.
	 * @param mixed  ...$rest The find options OpenRegister passes, not read here.
	 *
	 * @return array<string, mixed>|null The case, or null.
	 */
	public function find(string $id, mixed ...$rest): ?array {
		if ($this->throws === true) {
			throw new RuntimeException('register down');
		}

		return ($this->cases[$id] ?? null);
	}//end find()
}//end class

/**
 * Reading the case an acknowledgement is about, and writing what it owns on it.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\RefusesWhenIndeterminate::class)]
#[CoversClass(\OCA\Dossiq\Service\Notification\AcknowledgementCaseRecord::class)]
class AcknowledgementCaseRecordTest extends TestCase {

	/**
	 * A configured register answers the stored case; an unconfigured one answers null, and readable() refuses it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testTheCaseIsReadOnlyFromAConfiguredRegister(): void {
		$record = $this->record(store: new AcknowledgementRecordStore(cases: ['c-1' => ['id' => 'c-1', 'title' => 'Aanvraag']]));
		$this->assertSame(expected: 'Aanvraag', actual: ($record->read(caseId: 'c-1')['title'] ?? null));
		$this->assertSame(expected: 'Aanvraag', actual: $record->readable(caseId: 'c-1', sentence: 'Not read.')['title']);
		$this->assertNull(actual: $record->read(caseId: ''));

		$unconfigured = $this->record(store: new AcknowledgementRecordStore(cases: ['c-1' => ['id' => 'c-1']]), register: '');
		$this->assertNull(actual: $unconfigured->read(caseId: 'c-1'));

		try {
			$unconfigured->readable(caseId: 'c-1', sentence: 'We could not read the case.');
			$this->fail(message: 'An unconfigured register read as a case.');
		} catch (RefusedException $refused) {
			$this->assertSame(expected: 'acknowledgement-register-not-configured', actual: $refused->getRule());
			$this->assertSame(expected: RefusedException::STATUS_INDETERMINATE, actual: $refused->getStatus());
		}
	}//end testTheCaseIsReadOnlyFromAConfiguredRegister()

	/**
	 * A read that throws is refused as indeterminate, never answered as "no case".
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testAReadThatThrowsIsRefusedNotEmpty(): void {
		$record = $this->record(store: new AcknowledgementRecordStore(throws: true));

		try {
			$record->read(caseId: 'c-1');
			$this->fail(message: 'A failed read answered as no case.');
		} catch (RefusedException $refused) {
			$this->assertSame(expected: 'acknowledgement-case-unreadable', actual: $refused->getRule());
			$this->assertSame(expected: RefusedException::STATUS_INDETERMINATE, actual: $refused->getStatus());
		}
	}//end testAReadThatThrowsIsRefusedNotEmpty()

	/**
	 * A write goes through the partial writer with the register, the case schema and only the changes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testAWriteGoesThroughThePartialWriter(): void {
		$store = new AcknowledgementRecordStore();
		$writer = $this->createMock(originalClassName: CaseFieldWriter::class);
		$writer->expects($this->once())->method('write')->with(
			$store,
			'dossiq',
			'case',
			['id' => 'c-1'],
			['acknowledgementDuty' => ['status' => 'met']],
		);

		$this->record(store: $store, writer: $writer)->write(caseId: 'c-1', changes: ['acknowledgementDuty' => ['status' => 'met']]);
	}//end testAWriteGoesThroughThePartialWriter()

	/**
	 * An unconfigured register writes nothing and says so; a writer that throws is logged, not thrown.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testAWriteThatCannotLandIsLogged(): void {
		$writer = $this->createMock(originalClassName: CaseFieldWriter::class);
		$writer->expects($this->never())->method('write');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with($this->stringContains(string: 'the register is not configured'));
		$this->record(store: new AcknowledgementRecordStore(), register: '', writer: $writer, logger: $logger)
			->write(caseId: 'c-1', changes: ['acknowledgementDuty' => []]);

		$failing = $this->createMock(originalClassName: CaseFieldWriter::class);
		$failing->method('write')->willThrowException(new RuntimeException('write refused'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains(string: 'could not record the acknowledgement'),
			['case' => 'c-1', 'reason' => 'write refused'],
		);
		$this->record(store: new AcknowledgementRecordStore(), writer: $failing, logger: $logger)
			->write(caseId: 'c-1', changes: ['acknowledgementDuty' => []]);
	}//end testAWriteThatCannotLandIsLogged()

	/**
	 * The record over a store, with a configured or empty register.
	 *
	 * @param AcknowledgementRecordStore $store    The object service.
	 * @param string                     $register The configured register.
	 * @param CaseFieldWriter|null       $writer   The partial writer.
	 * @param LoggerInterface|null       $logger   The logger.
	 *
	 * @return AcknowledgementCaseRecord
	 */
	private function record(
		AcknowledgementRecordStore $store,
		string $register = 'dossiq',
		?CaseFieldWriter $writer = null,
		?LoggerInterface $logger = null,
	): AcknowledgementCaseRecord {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => $register,
				'case_schema' => 'case',
				default => '',
			}
		);

		return new AcknowledgementCaseRecord(
			settingsService: $settings,
			writer: ($writer ?? $this->createMock(originalClassName: CaseFieldWriter::class)),
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class)),
		);
	}//end record()
}//end class
