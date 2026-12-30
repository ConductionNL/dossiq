<?php

/**
 * Writing a bezwaar entry before the act it records: a new record without its entry is deleted, a change
 * is not made without its entry, and a failed change is recorded as not applied.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Objection
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/bezwaar-hearing/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Objection;

use OCA\Dossiq\Service\Audit\RecordEntryCommand;
use OCA\Dossiq\Service\Audit\RecordEntryTrail;
use OCA\Dossiq\Service\Audit\StatutoryEntryTags;
use OCA\Dossiq\Service\Audit\EntryNotWrittenException;
use OCA\Dossiq\Tests\Support\MakesBezwaarAuditTrail;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Audit\RecordEntryTrail::class)]
#[UsesClass(\OCA\Dossiq\Service\Audit\EntryNotWrittenException::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectAuditEvents::class)]
#[UsesClass(\OCA\Dossiq\Service\Audit\RecordEntryCommand::class)]
class BezwaarAuditWriteOrUndoTest extends TestCase {
	use MakesBezwaarAuditTrail;

	/**
	 * One hearing session in the store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->startBezwaarStore();
		$this->store->seed('hearingSession', 'session-1', ['case' => 'case-1']);
	}//end setUp()

	public function testANewRecordWithItsEntryIsKept(): void {
		$this->bezwaarAuditTrail()->recordForNewRecord(objectService: $this->store, entry: [
				'register' => 'dossiq',
				'schema' => 'hearingSession',
				'objectUuid' => 'session-1',
				'event' => 'hearing-scheduled',
				'payload' => ['case' => 'case-1'],
				'tag' => StatutoryEntryTags::TAG_SCHEDULED,
			]);

		self::assertSame('case-1', $this->store->row('hearingSession', 'session-1')['case']);
		self::assertSame(['dossiq.bezwaar.hearing-scheduled'], $this->trail->actionsOn('session-1'));
		self::assertSame([], $this->auditErrors);
	}//end testANewRecordWithItsEntryIsKept()

	public function testANewRecordWhoseEntryCannotBeWrittenIsDeletedAndTheActRefused(): void {
		$this->trail->failsAll = true;

		try {
			$this->bezwaarAuditTrail()->recordForNewRecord(objectService: $this->store, entry: [
				'register' => 'dossiq',
				'schema' => 'hearingSession',
				'objectUuid' => 'session-1',
				'event' => 'hearing-scheduled',
				'payload' => [],
			]);
			self::fail('the act must be refused');
		} catch (EntryNotWrittenException $notWritten) {
			self::assertSame('dossiq.bezwaar.hearing-scheduled', $notWritten->logContext()['action']);
		}

		self::assertSame([], $this->store->row('hearingSession', 'session-1'));
		self::assertCount(1, $this->auditErrors);
		self::assertStringContainsString('the record it describes is deleted', $this->auditErrors[0][0]);
	}//end testANewRecordWhoseEntryCannotBeWrittenIsDeletedAndTheActRefused()

	public function testAFailedDeleteIsLoggedAndTheOriginalRefusalStillThrown(): void {
		$this->trail->failsAll = true;
		$objects = new class {
			/**
			 * Refuses every delete.
			 *
			 * @param string $register Register.
			 * @param string $schema   Schema.
			 * @param string $uuid     Uuid.
			 *
			 * @return bool
			 */
			public function deleteObject(ObjectDeletion $deletion, bool $_rbac = true, bool $_multitenancy = true, bool $_retentionSweep = false): bool {
				$register = $deletion->target->register;
				$schema = $deletion->target->schema;
				$uuid = $deletion->uuid;
				throw new RuntimeException('locked');
			}
		};

		$this->expectException(exception: EntryNotWrittenException::class);
		try {
			$this->bezwaarAuditTrail()->recordForNewRecord(objectService: $objects, entry: [
				'register' => 'dossiq',
				'schema' => 'hearingSession',
				'objectUuid' => 'session-1',
				'event' => 'hearing-scheduled',
				'payload' => [],
			]);
		} finally {
			self::assertSame(
				['Dossiq: the record without an entry could not be deleted', ['object' => 'session-1', 'exception' => 'locked']],
				$this->auditErrors[1]
			);
		}
	}//end testAFailedDeleteIsLoggedAndTheOriginalRefusalStillThrown()

	public function testRecordThenApplyWritesTheEntryFirstAndAnswersTheChange(): void {
		$order = [];
		$result = $this->bezwaarAuditTrail()->recordThenApply(apply: function () use (&$order): string {
				$order[] = $this->trail->actionsOn('session-1');
				return 'applied';
			}, entry: [
				'register' => 'dossiq',
				'schema' => 'hearingSession',
				'objectUuid' => 'session-1',
				'event' => 'hearing-waived',
				'payload' => ['reason' => 'afgezien'],
				'tag' => StatutoryEntryTags::TAG_WAIVER,
			]);

		self::assertSame('applied', $result);
		self::assertSame([['dossiq.bezwaar.hearing-waived']], $order);
	}//end testRecordThenApplyWritesTheEntryFirstAndAnswersTheChange()

	public function testWithoutItsEntryTheChangeIsNotMade(): void {
		$this->trail->failsAll = true;
		$applied = false;

		try {
			$this->bezwaarAuditTrail()->recordThenApply(apply: static function () use (&$applied): void {
					$applied = true;
				}, entry: [
				'register' => 'dossiq',
				'schema' => 'hearingSession',
				'objectUuid' => 'session-1',
				'event' => 'hearing-waived',
				'payload' => [],
				'tag' => StatutoryEntryTags::TAG_WAIVER,
			]);
			self::fail('must throw');
		} catch (EntryNotWrittenException $notWritten) {
			self::assertFalse($applied);
		}

		self::assertStringContainsString('the change it records is not made', $this->auditErrors[0][0]);
	}//end testWithoutItsEntryTheChangeIsNotMade()

	public function testAFailedChangeIsRecordedAsNotAppliedAndRethrown(): void {
		try {
			$this->bezwaarAuditTrail()->recordThenApply(apply: static function (): void {
					throw new RuntimeException('save failed');
				}, entry: [
				'register' => 'dossiq',
				'schema' => 'hearingSession',
				'objectUuid' => 'session-1',
				'event' => 'verslag-recorded',
				'payload' => ['summary' => 'x'],
				'tag' => StatutoryEntryTags::TAG_VERSLAG,
			]);
			self::fail('must rethrow');
		} catch (RuntimeException $e) {
			self::assertSame('save failed', $e->getMessage());
		}

		self::assertSame(['dossiq.bezwaar.verslag-recorded', 'dossiq.bezwaar.verslag-recorded-not-applied'], $this->trail->actionsOn('session-1'));
		$context = $this->rowContext(uuid: 'session-1', action: 'dossiq.bezwaar.verslag-recorded-not-applied');
		self::assertSame(['summary' => 'x', 'error' => 'save failed'], $context['payload']);
		self::assertSame(expected: StatutoryEntryTags::TAG_VERSLAG, actual: $context['tag']);
	}//end testAFailedChangeIsRecordedAsNotAppliedAndRethrown()

	public function testARefusalAnswersWhetherItsEntryWasWritten(): void {
		$trail = $this->bezwaarAuditTrail();

		self::assertTrue($trail->recordRefusal(command: new RecordEntryCommand(register: 'dossiq', schema: 'hearingSession', objectUuid: 'session-1', event: 'audio-upload-denied', payload: [], tag: '')));
		self::assertFalse($trail->recordRefusal(command: new RecordEntryCommand(register: 'dossiq', schema: 'hearingSession', objectUuid: 'session-ghost', event: 'audio-upload-denied', payload: [], tag: '')));
		self::assertSame('Dossiq: entry not written', $this->auditErrors[0][0]);
		self::assertSame('session-ghost', $this->auditErrors[0][1]['object']);
	}//end testARefusalAnswersWhetherItsEntryWasWritten()
}//end class
