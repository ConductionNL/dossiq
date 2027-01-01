<?php

/**
 * CaseDeadlineMirror unit tests.
 *
 * One term engine (REQ-OTE-01): while a case has a statutory term, the case's
 * deadline is that term's current end. The store is the shared fake with the
 * real ObjectService signatures, so the write goes through the same
 * read-merge-save path a live install without `patchObject()` takes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\CaseDeadlineMirror;
use OCA\Dossiq\Service\Term\TermInstanceStore;
use OCA\Dossiq\Service\TermKind;
use OCA\Dossiq\Tests\Unit\Service\FakeTermijnStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Tests\Support\LegacyObjectArgs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Term\CaseDeadlineMirror::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermInstanceStore::class)]
#[UsesClass(\OCA\Dossiq\Service\TermKind::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\MirroredCaseDeadline::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\StatutoryTermReading::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\SettledTermMarks::class)]
class CaseDeadlineMirrorTest extends TestCase {

	/**
	 * The store.
	 *
	 * @var FakeTermijnStore
	 */
	private FakeTermijnStore $objects;

	/**
	 * The mirror under test.
	 *
	 * @var CaseDeadlineMirror
	 */
	private CaseDeadlineMirror $mirror;

	/**
	 * Wire the mirror over an empty store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = new FakeTermijnStore();
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => 'dossiq',
				'case_schema' => 'case',
				'termijn_instance_schema' => 'deadlineInstance',
				default => '',
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		$this->mirror = new CaseDeadlineMirror(
			settingsService: $settings,
			store: new TermInstanceStore(settingsService: $settings, logger: $logger),
			logger: $logger,
		);
	}//end setUp()

	/**
	 * Seed one instance.
	 *
	 * @param string               $id     Its id.
	 * @param array<string, mixed> $fields Its fields.
	 *
	 * @return void
	 */
	private function instance(string $id, array $fields): void {
		$this->objects->seed(
			'deadlineInstance',
			array_merge(
				['id' => $id, 'case' => 'case-1', 'status' => 'lopend', 'startDate' => '2026-09-01T09:00:00+02:00'],
				$fields
			)
		);
	}//end instance()

	/**
	 * A paused term's moved end date is the case's deadline (the pause scenario).
	 *
	 * @return void
	 */
	public function testAPausedTermsEndIsTheCaseDeadline(): void {
		$this->objects->seed('case', ['id' => 'case-1', 'title' => 'Dakkapel', 'deadline' => '2026-11-02']);
		$this->instance('t1', ['status' => 'paused', 'endDateCurrent' => '2026-11-12']);

		self::assertTrue($this->mirror->follow('case-1'), 'A case that disagrees with its term is written.');

		$case = $this->objects->get('case', 'case-1');
		self::assertSame('2026-11-12', $case[CaseDeadlineMirror::FIELD]);
		self::assertSame('Dakkapel', $case['title'], 'The write merges; it does not replace the case.');
	}//end testAPausedTermsEndIsTheCaseDeadline()

	/**
	 * A case that already agrees is not written again.
	 *
	 * @return void
	 */
	public function testACaseThatAgreesIsNotWritten(): void {
		$this->objects->seed(
			'case',
			['id' => 'case-1', 'deadline' => '2026-11-12', CaseDeadlineMirror::FIELD => '2026-11-12']
		);
		$this->instance('t1', ['endDateCurrent' => '2026-11-12']);

		self::assertFalse($this->mirror->follow('case-1'));
	}//end testACaseThatAgreesIsNotWritten()

	/**
	 * Planned, internal and phase clocks never decide the case's deadline.
	 *
	 * @return void
	 */
	public function testOnlyTheStatutoryTermDecides(): void {
		$this->objects->seed('case', ['id' => 'case-1', 'deadline' => '2026-11-02']);
		$this->instance('planned', ['kind' => TermKind::PLANNED, 'endDateCurrent' => '2026-10-01', 'startDate' => '2026-09-03T09:00:00+02:00']);
		$this->instance('internal', ['kind' => TermKind::INTERNAL, 'endDateCurrent' => '2026-09-20', 'startDate' => '2026-09-02T09:00:00+02:00']);

		self::assertNull($this->mirror->deadlineFor('case-1'), 'No statutory term: the fallback stands.');
		self::assertFalse($this->mirror->follow('case-1'));

		$this->instance('statutory', ['endDateCurrent' => '2026-10-27T00:00:00+01:00']);
		self::assertSame('2026-10-27', $this->mirror->deadlineFor('case-1'), 'A term without a kind is statutory, and its date is a day.');
	}//end testOnlyTheStatutoryTermDecides()

	/**
	 * A running statutory term wins over a completed one; when all are
	 * completed, the newest decides.
	 *
	 * @return void
	 */
	public function testTheRunningTermWinsOverACompletedOne(): void {
		$rows = [
			['id' => 'new', 'kind' => 'statutory', 'status' => 'completed', 'endDateCurrent' => '2026-12-01'],
			['id' => 'old', 'kind' => 'statutory', 'status' => 'verlengd', 'endDateCurrent' => '2026-11-16'],
		];
		self::assertSame('old', CaseDeadlineMirror::decidingInstance($rows)['id']);

		$rows[1]['status'] = 'completed';
		self::assertSame('new', CaseDeadlineMirror::decidingInstance($rows)['id']);

		self::assertNull(CaseDeadlineMirror::decidingInstance([]));
	}//end testTheRunningTermWinsOverACompletedOne()

	/**
	 * A statutory instance that carries no end date yet cannot decide a
	 * deadline, so it is passed over for the next statutory instance that has
	 * one, rather than deciding a case's deadline to be nothing.
	 *
	 * @return void
	 */
	public function testAStatutoryInstanceWithoutAnEndIsPassedOver(): void {
		$rows = [
			['id' => 'no-end', 'kind' => 'statutory', 'status' => 'verlengd'],
			['id' => 'has-end', 'kind' => 'statutory', 'status' => 'verlengd', 'endDateCurrent' => '2026-11-20'],
		];

		self::assertSame('has-end', CaseDeadlineMirror::decidingInstance($rows)['id']);

		self::assertNull(
			CaseDeadlineMirror::decidingInstance([
				['id' => 'only-no-end', 'kind' => 'statutory', 'status' => 'verlengd'],
			]),
			'A statutory term with no end decides nothing at all.'
		);
	}//end testAStatutoryInstanceWithoutAnEndIsPassedOver()

	/**
	 * A case the store does not hold is not invented.
	 *
	 * @return void
	 */
	public function testAMissingCaseIsNotWritten(): void {
		$this->instance('t1', ['endDateCurrent' => '2026-11-12']);

		self::assertFalse($this->mirror->follow('case-1'));
		self::assertNull($this->objects->get('case', 'case-1'));
	}//end testAMissingCaseIsNotWritten()

	/**
	 * A saved instance moves the case only when it is the statutory one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function testFollowInstanceMovesTheCaseOnlyForAStatutoryTerm(): void {
		$this->objects->seed('case', ['id' => 'case-1', 'deadline' => '2026-10-01']);
		$this->instance('t1', ['endDateCurrent' => '2026-11-12']);

		self::assertFalse($this->mirror->followInstance(null));
		self::assertFalse($this->mirror->followInstance(['id' => 'p1', 'case' => 'case-1', 'kind' => TermKind::PLANNED, 'endDateCurrent' => '2026-12-01']));
		self::assertTrue($this->mirror->followInstance(['id' => 't1', 'case' => 'case-1', 'endDateCurrent' => '2026-11-12']));
		self::assertSame('2026-11-12', $this->objects->get('case', 'case-1')[CaseDeadlineMirror::FIELD]);
	}//end testFollowInstanceMovesTheCaseOnlyForAStatutoryTerm()

	/**
	 * No case id, no deadline.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function testAnEmptyCaseIdHasNoDeadline(): void {
		self::assertNull($this->mirror->deadlineFor('  '));
	}//end testAnEmptyCaseIdHasNoDeadline()

	/**
	 * Terms that cannot be read leave the case as it is, and say so.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function testAnUnreadableStoreLeavesTheCaseAndLogs(): void {
		$broken = new class {
			/**
			 * @param mixed ...$args Anything.
			 *
			 * @return array<int, mixed>
			 */
			public function findObjects(mixed ...$args): array {
				throw new \RuntimeException('database gone');
			}

			/**
			 * @param mixed ...$args Anything.
			 *
			 * @return array<int, mixed>
			 */
			public function searchObjects(mixed ...$args): array {
				throw new \RuntimeException('database gone');
			}

			/**
			 * @param mixed ...$args Anything.
			 *
			 * @return mixed
			 */
			public function find(mixed ...$args): mixed {
				$args = LegacyObjectArgs::flatten(args: $args);
				throw new \RuntimeException('database gone');
			}
		};
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::atLeastOnce())->method('warning');

		$mirror = new CaseDeadlineMirror(
			settingsService: $this->settingsWith(objectService: $broken, caseSchema: 'case'),
			store: new TermInstanceStore(settingsService: $this->settingsWith(objectService: $broken, caseSchema: 'case'), logger: $logger),
			logger: $logger,
		);

		self::assertFalse($mirror->follow('case-1'));
	}//end testAnUnreadableStoreLeavesTheCaseAndLogs()

	/**
	 * Without a configured case schema nothing is read or written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function testAnUnconfiguredCaseSchemaWritesNothing(): void {
		$this->objects->seed('case', ['id' => 'case-1', 'deadline' => '2026-10-01']);
		$this->instance('t1', ['endDateCurrent' => '2026-11-12']);
		$settings = $this->settingsWith(objectService: $this->objects, caseSchema: '');
		$logger = $this->createMock(LoggerInterface::class);
		$mirror = new CaseDeadlineMirror(
			settingsService: $settings,
			store: new TermInstanceStore(settingsService: $settings, logger: $logger),
			logger: $logger,
		);

		self::assertFalse($mirror->follow('case-1'));
		self::assertArrayNotHasKey(CaseDeadlineMirror::FIELD, $this->objects->get('case', 'case-1'));
	}//end testAnUnconfiguredCaseSchemaWritesNothing()

	/**
	 * A write the store refuses is logged and answered false.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function testARefusedWriteIsLoggedAndAnsweredFalse(): void {
		$store = new class extends FakeTermijnStore {
			/**
			 * @param mixed ...$args Anything.
			 *
			 * @return never
			 */
			public function patchObject(mixed ...$args): never {
				$args = LegacyObjectArgs::flatten(args: $args);
				throw new \RuntimeException('validation failed');
			}
		};
		$store->seed('case', ['id' => 'case-1', 'deadline' => '2026-10-01']);
		$store->seed('deadlineInstance', ['id' => 't1', 'case' => 'case-1', 'status' => 'lopend', 'endDateCurrent' => '2026-11-12']);
		$settings = $this->settingsWith(objectService: $store, caseSchema: 'case');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')
			->with(self::stringContains('could not follow'));
		$mirror = new CaseDeadlineMirror(
			settingsService: $settings,
			store: new TermInstanceStore(settingsService: $settings, logger: $logger),
			logger: $logger,
		);

		self::assertFalse($mirror->follow('case-1'));
	}//end testARefusedWriteIsLoggedAndAnsweredFalse()


	/**
	 * A case schema unconfigured between the read and the write writes nothing and answers false.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function testACaseSchemaGoneBeforeTheWriteWritesNothing(): void {
		$this->objects->seed('case', ['id' => 'case-1', 'deadline' => '2026-10-01']);
		$this->instance(id: 't1', fields: ['endDateCurrent' => '2026-11-12']);
		$caseSchemaReads = 0;
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static function (string $key) use (&$caseSchemaReads): string {
				if ($key === 'case_schema') {
					$caseSchemaReads++;
					// The read sees the schema; the write that follows does not.
					if ($caseSchemaReads === 1) {
						return 'case';
					}

					return '';
				}

				return match ($key) {
					'register' => 'dossiq',
					'termijn_instance_schema' => 'deadlineInstance',
					default => '',
				};
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method('warning');
		$mirror = new CaseDeadlineMirror(
			settingsService: $settings,
			store: new TermInstanceStore(settingsService: $settings, logger: $logger),
			logger: $logger,
		);

		self::assertFalse(condition: $mirror->follow('case-1'));
		self::assertSame(expected: 2, actual: $caseSchemaReads, message: 'The case schema is read once for the read and once for the write.');
		self::assertArrayNotHasKey(key: CaseDeadlineMirror::FIELD, array: $this->objects->get('case', 'case-1'));
	}//end testACaseSchemaGoneBeforeTheWriteWritesNothing()
	/**
	 * Settings over a given object service.
	 *
	 * @param object $objectService The store.
	 * @param string $caseSchema    The case schema slug, or empty.
	 *
	 * @return SettingsService The settings double.
	 */
	private function settingsWith(object $objectService, string $caseSchema): SettingsService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => 'dossiq',
				'case_schema' => $caseSchema,
				'termijn_instance_schema' => 'deadlineInstance',
				default => '',
			}
		);

		return $settings;
	}//end settingsWith()
	/**
	 * A term being saved (its after-save event withheld) decides with the stored ones, and the case's
	 * own save is told that deadline while the term is not stored yet.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function testATermBeingSavedMovesItsCaseBeforeItIsStored(): void {
		$this->objects->seed('case', ['id' => 'case-1', 'title' => 'Losse stoeptegels', 'deadline' => '2026-12-18']);
		$seen = [];
		$this->objects->onSave = function (string $schema, array $object) use (&$seen): void {
			if ($schema === 'case') {
				$seen[] = $this->mirror->deadlineFor('case-1');
			}
		};

		$incoming = ['case' => 'case-1', 'kind' => 'statutory', 'status' => 'lopend', 'startDate' => '2026-12-04T08:40:00+01:00', 'endDateCurrent' => '2026-12-16'];
		self::assertTrue($this->mirror->followIncoming($incoming, ''));

		$case = $this->objects->get('case', 'case-1');
		self::assertSame('2026-12-16', $case[CaseDeadlineMirror::FIELD]);
		self::assertSame(['2026-12-16'], $seen, 'Inside the case save, the term not yet stored decides.');
		self::assertNull($this->mirror->deadlineFor('case-1'), 'After the write the store answers again: the term is not stored in this test.');
	}//end testATermBeingSavedMovesItsCaseBeforeItIsStored()

	/**
	 * An update of a stored term counts in its new form, a completed one only when nothing else runs,
	 * and a planned term or an unknown case writes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function testAnIncomingTermReplacesItsStoredVersionAndOnlyAStatutoryOneCounts(): void {
		$this->objects->seed('case', ['id' => 'case-1', 'deadline' => '2026-11-02']);
		$this->instance('t1', ['endDateCurrent' => '2026-11-12']);

		$moved = ['id' => 't1', 'case' => 'case-1', 'status' => 'lopend', 'startDate' => '2026-09-01T09:00:00+02:00', 'endDateCurrent' => '2026-11-20'];
		self::assertTrue($this->mirror->followIncoming($moved, 't1'));
		self::assertSame('2026-11-20', $this->objects->get('case', 'case-1')[CaseDeadlineMirror::FIELD], 'The new end, not the stored one.');

		self::assertFalse($this->mirror->followIncoming(['case' => 'case-1', 'kind' => TermKind::PLANNED, 'endDateCurrent' => '2026-10-01'], ''));
		self::assertFalse($this->mirror->followIncoming(['case' => 'no-such-case', 'endDateCurrent' => '2026-10-01'], ''));
		self::assertFalse($this->mirror->followIncoming(['endDateCurrent' => '2026-10-01'], ''), 'No case named: nothing to move.');
	}//end testAnIncomingTermReplacesItsStoredVersionAndOnlyAStatutoryOneCounts()
}//end class
