<?php

/**
 * RecordEntryTrail writes each Awb entry onto OpenRegister's trail of its record.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Objection
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/bezwaar-awb-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Audit;

use OCA\Dossiq\Service\Audit\RecordEntryTrail;
use OCA\Dossiq\Service\Audit\StatutoryEntryTags;
use OCA\Dossiq\Service\Audit\EntryNotWrittenException;
use OCA\Dossiq\Tests\Support\MakesBezwaarAuditTrail;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[UsesClass(\OCA\Dossiq\Service\Support\ObjectAuditEvents::class)]
#[CoversClass(\OCA\Dossiq\Service\Audit\RecordEntryTrail::class)]
#[CoversClass(\OCA\Dossiq\Service\Audit\EntryNotWrittenException::class)]
class RecordEntryTrailTest extends TestCase {
	use MakesBezwaarAuditTrail;

	protected function setUp(): void {
		parent::setUp();
		$this->startBezwaarStore();
		$this->store->seed('hearingSession', 'session-1', ['case' => 'case-1']);
	}

	/**
	 * One record() call is one tagged row on the record's own trail (REQ-BAT-001).
	 *
	 * @return void
	 */
	public function testRecordWritesOneTaggedRowThroughTheMapper(): void {
		$this->bezwaarAuditTrail()->record(
			register: 'dossiq',
			schema: 'hearingSession',
			objectUuid: 'session-1',
			event: 'hearing-scheduled',
			payload: ['case' => 'case-1'],
			tag: StatutoryEntryTags::TAG_SCHEDULED,
		);

		$this->assertSame(['dossiq.bezwaar.hearing-scheduled'], $this->trail->actionsOn('session-1'));
		$context = $this->rowContext(uuid: 'session-1', action: 'dossiq.bezwaar.hearing-scheduled');
		$this->assertSame('awb-art-7:2', $context['tag']);
		$this->assertSame(['case' => 'case-1'], $context['payload']);
	}

	/**
	 * The context keeps the entry's key order, and an untagged entry has no tag.
	 *
	 * @return void
	 */
	public function testTheContextKeepsTheEntryKeyOrder(): void {
		$trail = $this->bezwaarAuditTrail();
		$trail->record(
			register: 'dossiq',
			schema: 'hearingSession',
			objectUuid: 'session-1',
			event: 'hearing-waived',
			payload: [],
			tag: StatutoryEntryTags::TAG_WAIVER
		);
		$trail->record(register: 'dossiq', schema: 'hearingSession', objectUuid: 'session-1', event: 'panel-member-added', payload: []);

		$this->assertSame(['event', 'tag', 'actor', 'at', 'payload'], array_keys($this->rowContext(uuid: 'session-1', action: 'dossiq.bezwaar.hearing-waived')));
		$this->assertSame(['event', 'actor', 'at', 'payload'], array_keys($this->rowContext(uuid: 'session-1', action: 'dossiq.bezwaar.panel-member-added')));
	}

	/**
	 * An entry is stamped with the moment it was built, as an ATOM timestamp with its offset.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testAnEntryIsStampedWithAnAtomTimestamp(): void {
		$before = time();
		$entry = $this->bezwaarAuditTrail()->entry(event: 'hearing-waived', payload: []);
		$after = time();

		$this->assertMatchesRegularExpression(pattern: '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', string: $entry['at']);
		$stamped = (new \DateTimeImmutable($entry['at']))->getTimestamp();
		$this->assertGreaterThanOrEqual(expected: $before, actual: $stamped);
		$this->assertLessThanOrEqual(expected: $after, actual: $stamped);
		$this->assertSame(expected: (new \DateTimeImmutable())->format('P'), actual: substr(string: $entry['at'], offset: -6));
	}//end testAnEntryIsStampedWithAnAtomTimestamp()

	/**
	 * The actor is the session's, never the payload's, and `system` without a session.
	 *
	 * @return void
	 */
	public function testTheActorComesFromTheSessionNeverThePayload(): void {
		$this->bezwaarAuditTrail(uid: 'handler-1')->record(
			register: 'dossiq',
			schema: 'hearingSession',
			objectUuid: 'session-1',
			event: 'verslag-recorded',
			payload: ['actor' => 'someone-else'],
			tag: StatutoryEntryTags::TAG_VERSLAG,
		);
		$this->bezwaarAuditTrail(uid: null)->record(register: 'dossiq', schema: 'hearingSession', objectUuid: 'session-1', event: 'hearing-waived', payload: []);

		$this->assertSame('handler-1', $this->rowContext(uuid: 'session-1', action: 'dossiq.bezwaar.verslag-recorded')['actor']);
		$this->assertSame('system', $this->rowContext(uuid: 'session-1', action: 'dossiq.bezwaar.hearing-waived')['actor']);
	}

	/**
	 * Without OpenRegister, an unknown record or a failing store, record() throws.
	 *
	 * @return void
	 */
	public function testRecordThrowsWhenOpenRegisterIsAbsent(): void {
		$cases = [
			'OpenRegister absent' => [$this->bezwaarAuditTrail(openRegister: false), 'session-1'],
			'unknown record'      => [$this->bezwaarAuditTrail(), 'session-ghost'],
		];
		foreach ($cases as $label => [$trail, $uuid]) {
			try {
				$trail->record(register: 'dossiq', schema: 'hearingSession', objectUuid: $uuid, event: 'hearing-scheduled', payload: []);
				$this->fail($label.': record() must throw');
			} catch (EntryNotWrittenException $notWritten) {
				$this->assertInstanceOf(RuntimeException::class, $notWritten);
				$this->assertSame('dossiq.bezwaar.hearing-scheduled', $notWritten->logContext()['action']);
			}
		}

		$this->assertSame([], $this->trail->rows, 'a refused write must leave no row');

		$this->trail->failsAll = true;
		$this->expectException(exception: EntryNotWrittenException::class);
		$this->bezwaarAuditTrail()->record(register: 'dossiq', schema: 'hearingSession', objectUuid: 'session-1', event: 'hearing-scheduled', payload: []);
	}
}
