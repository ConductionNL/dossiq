<?php

/**
 * Unit tests for QueueCaseFacts.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Queue
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Queue;

use OCA\Dossiq\Service\Lifecycle\CaseJournal;
use OCA\Dossiq\Service\Queue\QueueCaseFacts;
use OCA\Dossiq\Service\Queue\UrgencyProfile;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The deadline, last activity and urgency profile of a case, asked of the class itself.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Service\Queue\QueueCaseFacts::class)]
#[UsesClass(\OCA\Dossiq\Service\Queue\UrgencyProfile::class)]
#[UsesClass(\OCA\Dossiq\Service\Lifecycle\CaseJournal::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\RowList::class)]
#[UsesClass(\OCA\Dossiq\Service\Queue\QueueCaseTypeRows::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class QueueCaseFactsTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * The warnings logged, each with its context.
	 *
	 * @var array<int, array{0: string, 1: array}>
	 */
	private array $warnings = [];

	/**
	 * The facts, over the given schema configuration.
	 *
	 * @param array<string, string> $config Schema per settings key.
	 *
	 * @return QueueCaseFacts
	 */
	private function facts(array $config = ['termijn_instance_schema' => 'term', 'case_type_schema' => 'caseType']): QueueCaseFacts {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ($config[$key] ?? ''));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message, array $context = []): void {
				$this->warnings[] = [$message, $context];
			}
		);

		return new QueueCaseFacts(
			settingsService: $settings,
			journal: new CaseJournal(userSession: $this->createMock(IUserSession::class)),
			dates: $this->caseDates(),
			logger: $logger
		);
	}//end facts()

	/**
	 * A store answering one search and one find, or failing either.
	 *
	 * @param array|\Throwable $rows What a search answers.
	 * @param array|\Throwable|null $found What a find answers.
	 *
	 * @return object
	 */
	private function store(array|\Throwable $rows = [], array|\Throwable|null $found = null): object {
		return new class($rows, $found) {
			/**
			 * Every call, as [method, schema, filters or id].
			 *
			 * @var array<int, array>
			 */
			public array $calls = [];

			public function __construct(
				private array|\Throwable $rows,
				private array|\Throwable|null $found,
			) {
			}//end __construct()

			public function searchObjectsBySlug(string $register, string $schema, array $filters = []): array {
				$this->calls[] = ['search', $schema, $filters];
				if ($this->rows instanceof \Throwable) {
					throw $this->rows;
				}

				return $this->rows;
			}//end searchObjectsBySlug()

			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
				$register = $options?->register;
				$schema = $options?->schema;
				$this->calls[] = ['find', $schema, $id];
				if ($this->found instanceof \Throwable) {
					throw $this->found;
				}

				return $this->found;
			}//end find()
		};
	}//end store()

	/**
	 * The nearest end among the open terms of the case is its deadline.
	 *
	 * @return void
	 */
	public function testTheNearestOpenTermIsTheDeadline(): void {
		$store = $this->store(
			rows: [
				['status' => 'lopend', 'endDateCurrent' => '2026-08-20'],
				['status' => 'paused', 'endDateCurrent' => '2026-08-05'],
				['status' => 'exceeded', 'endDateCurrent' => '2026-08-06'],
				['status' => 'verlengd', 'endDateCurrent' => '2026-08-07'],
				['status' => 'afgerond', 'endDateCurrent' => '2026-07-01'],
				['status' => 'lopend', 'endDateCurrent' => ''],
				['endDateCurrent' => '2026-07-02'],
			]
		);

		$this->assertSame('2026-08-05', $this->facts()->resolveCaseDeadline(objectService: $store, register: 'reg', caseId: 'c1', fallback: '2026-12-31'));
		$this->assertSame([['search', 'term', ['case' => 'c1']]], $store->calls);
	}//end testTheNearestOpenTermIsTheDeadline()

	/**
	 * Primed terms answer every case of the batch without a read of its own; a case without an
	 * open term gets its own deadline, and forgetting the batch reads again.
	 *
	 * @return void
	 */
	public function testPrimedTermsAnswerWithoutAReadPerCase(): void {
		$store = $this->store(
			rows: [
				['case' => 'c1', 'status' => 'lopend', 'endDateCurrent' => '2026-08-20'],
				['case' => 'c1', 'status' => 'verlengd', 'endDateCurrent' => '2026-08-07'],
				['case' => 'c2', 'status' => 'afgerond', 'endDateCurrent' => '2026-07-01'],
			]
		);
		$facts = $this->facts();

		$facts->primeTermDeadlines(objectService: $store, register: 'reg', caseIds: ['c1', 'c2', 'c3', '', 'c1']);

		$this->assertSame(
			expected: '2026-08-07',
			actual: $facts->resolveCaseDeadline(objectService: $store, register: 'reg', caseId: 'c1', fallback: '2026-12-31')
		);
		$this->assertSame(
			expected: '2026-12-31',
			actual: $facts->resolveCaseDeadline(objectService: $store, register: 'reg', caseId: 'c2', fallback: '2026-12-31')
		);
		$this->assertNull(actual: $facts->resolveCaseDeadline(objectService: $store, register: 'reg', caseId: 'c3', fallback: ''));
		$this->assertSame(expected: [['search', 'term', ['case' => ['c1', 'c2', 'c3'], '_limit' => 1000]]], actual: $store->calls);

		$facts->forgetTermDeadlines();
		$facts->resolveCaseDeadline(objectService: $store, register: 'reg', caseId: 'c3', fallback: '');
		$this->assertSame(expected: ['search', 'term', ['case' => 'c3']], actual: $store->calls[1]);
	}//end testPrimedTermsAnswerWithoutAReadPerCase()

	/**
	 * A batch that fails, fills its page or answers a case it did not ask for primes nothing,
	 * so each case reads its own terms; without a term schema nothing is read.
	 *
	 * @return void
	 */
	public function testAnUntrustedBatchLeavesEachCaseItsOwnRead(): void {
		$full = $this->store(rows: array_fill(0, 1000, ['case' => 'c1', 'status' => 'lopend', 'endDateCurrent' => '2026-08-01']));
		$foreign = $this->store(rows: [['case' => 'c9', 'status' => 'lopend', 'endDateCurrent' => '2026-08-01']]);
		$failed = $this->store(rows: new \RuntimeException('down'));
		$unread = $this->store(rows: []);

		foreach ([$full, $foreign, $failed] as $store) {
			$facts = $this->facts();
			$facts->primeTermDeadlines(objectService: $store, register: 'reg', caseIds: ['c1']);
			$facts->resolveCaseDeadline(objectService: $store, register: 'reg', caseId: 'c1', fallback: '');
			$this->assertCount(expectedCount: 2, haystack: $store->calls);
			$this->assertSame(expected: ['search', 'term', ['case' => 'c1']], actual: $store->calls[1]);
		}

		$this->facts(config: [])->primeTermDeadlines(objectService: $unread, register: 'reg', caseIds: ['c1']);
		$this->assertSame(expected: [], actual: $unread->calls);
	}//end testAnUntrustedBatchLeavesEachCaseItsOwnRead()

	/**
	 * No open term, no term schema, no case id or a failed read: the case's own deadline, or none.
	 *
	 * @return void
	 */
	public function testTheCasesOwnDeadlineIsTheFallback(): void {
		$closed = $this->store(rows: [['status' => 'afgerond', 'endDateCurrent' => '2026-07-01']]);
		$failed = $this->store(rows: new \RuntimeException('down'));
		$unread = $this->store(rows: [['status' => 'lopend', 'endDateCurrent' => '2026-07-01']]);

		$this->assertSame('2026-12-31', $this->facts()->resolveCaseDeadline($closed, 'reg', 'c1', '2026-12-31'));
		$this->assertNull($this->facts()->resolveCaseDeadline($closed, 'reg', 'c1', ''));
		$this->assertSame('2026-12-31', $this->facts()->resolveCaseDeadline($failed, 'reg', 'c1', '2026-12-31'));
		$this->assertSame('2026-12-31', $this->facts(config: [])->resolveCaseDeadline($unread, 'reg', 'c1', '2026-12-31'));
		$this->assertSame('2026-12-31', $this->facts()->resolveCaseDeadline($unread, 'reg', '', '2026-12-31'));
		$this->assertSame([], $unread->calls);
		$this->assertSame([], $this->warnings);
	}//end testTheCasesOwnDeadlineIsTheFallback()

	/**
	 * The last activity is the latest of the last save and the journal, as a day; without either
	 * it is the start date, and without that there is none.
	 *
	 * @return void
	 */
	public function testTheLastActivityIsTheLatestMoment(): void {
		$facts   = $this->facts();
		$journal = [['at' => '2026-07-02T09:00:00+00:00'], ['at' => '2026-07-08T09:00:00+00:00'], ['at' => ''], ['at' => 7], ['note' => 'no moment'], ['at' => 'geen datum']];

		$this->assertSame(
			'2026-07-08',
			$facts->lastActivityOf(case: ['@self' => ['updated' => '2026-07-05T09:00:00+00:00'], CaseJournal::FIELD => $journal, 'startDate' => '2026-01-01'])
		);
		$this->assertSame(
			'2026-07-10',
			$facts->lastActivityOf(case: ['@self' => ['updated' => '2026-07-10T09:00:00+00:00'], CaseJournal::FIELD => json_encode($journal)])
		);
		$this->assertSame('2026-01-01', $facts->lastActivityOf(case: ['startDate' => '2026-01-01', CaseJournal::FIELD => 'geen json']));
		$this->assertNull($facts->lastActivityOf(case: ['startDate' => '']));
		$this->assertNull($facts->lastActivityOf(case: []));
	}//end testTheLastActivityIsTheLatestMoment()

	/**
	 * A case names its type by id, or as an object carrying an id or a uuid.
	 *
	 * @return void
	 */
	public function testTheCaseTypeIdIsReadFromEitherShape(): void {
		$facts = $this->facts();

		$this->assertSame('ct-1', $facts->caseTypeIdOf(case: ['caseType' => 'ct-1']));
		$this->assertSame('ct-2', $facts->caseTypeIdOf(case: ['caseType' => ['id' => 'ct-2', 'uuid' => 'other']]));
		$this->assertSame('ct-3', $facts->caseTypeIdOf(case: ['caseType' => ['uuid' => 'ct-3']]));
		$this->assertSame('', $facts->caseTypeIdOf(case: ['caseType' => []]));
		$this->assertSame('', $facts->caseTypeIdOf(case: ['caseType' => ['id' => 7]]));
		$this->assertSame('', $facts->caseTypeIdOf(case: ['caseType' => 7]));
		$this->assertSame('', $facts->caseTypeIdOf(case: []));
	}//end testTheCaseTypeIdIsReadFromEitherShape()

	/**
	 * The case type's own thresholds replace the instance ones where it sets them.
	 *
	 * @return void
	 */
	public function testTheCaseTypeSetsItsOwnThresholds(): void {
		$instance = new UrgencyProfile(criticalDays: 3, warningDays: 7, priorityWeight: 10, idleWeight: 0.5);
		$store    = $this->store(found: ['queueCriticalDays' => 10, 'queueWarningDays' => null]);

		$profile = $this->facts()->profileForCaseType(objectService: $store, register: 'reg', caseTypeId: 'ct-1', profile: $instance);

		$this->assertSame(10, $profile->criticalDays);
		$this->assertSame($instance->priorityWeight, $profile->priorityWeight);
		$this->assertSame($instance->idleWeight, $profile->idleWeight);
		$this->assertSame([['find', 'caseType', 'ct-1']], $store->calls);
	}//end testTheCaseTypeSetsItsOwnThresholds()

	/**
	 * Scoring many cases of one type reads the case type once.
	 *
	 * @return void
	 */
	public function testACaseTypeIsReadOnceForTheWholeQueue(): void {
		$instance = new UrgencyProfile(criticalDays: 3, warningDays: 7, priorityWeight: 10, idleWeight: 0.5);
		$store    = $this->store(found: ['queueCriticalDays' => 10]);
		$facts    = $this->facts();

		$facts->profileForCaseType(objectService: $store, register: 'reg', caseTypeId: 'ct-1', profile: $instance);
		$profile = $facts->profileForCaseType(objectService: $store, register: 'reg', caseTypeId: 'ct-1', profile: $instance);
		$facts->profileForCaseType(objectService: $store, register: 'reg', caseTypeId: 'ct-2', profile: $instance);

		$this->assertSame(expected: 10, actual: $profile->criticalDays);
		$this->assertSame(expected: [['find', 'caseType', 'ct-1'], ['find', 'caseType', 'ct-2']], actual: $store->calls);
	}//end testACaseTypeIsReadOnceForTheWholeQueue()

	/**
	 * The queue's case types are read in one search; scoring then finds each without a find.
	 *
	 * @return void
	 */
	public function testPrimedCaseTypesAnswerWithoutAFindPerType(): void {
		$instance = new UrgencyProfile(criticalDays: 3, warningDays: 7, priorityWeight: 10, idleWeight: 0.5);
		$store    = $this->store(rows: [['id' => 'ct-1', 'queueCriticalDays' => 10], ['id' => 'ct-2', 'queueCriticalDays' => 5]]);
		$facts    = $this->facts();

		$facts->primeCaseTypes(objectService: $store, register: 'reg', caseTypeIds: ['ct-1', 'ct-2', 'ct-1', '']);
		$first  = $facts->profileForCaseType(objectService: $store, register: 'reg', caseTypeId: 'ct-1', profile: $instance);
		$second = $facts->profileForCaseType(objectService: $store, register: 'reg', caseTypeId: 'ct-2', profile: $instance);

		$this->assertSame(expected: 10, actual: $first->criticalDays);
		$this->assertSame(expected: 5, actual: $second->criticalDays);
		$this->assertSame(expected: [['search', 'caseType', ['_ids' => ['ct-1', 'ct-2'], '_limit' => 2]]], actual: $store->calls);
	}//end testPrimedCaseTypesAnswerWithoutAFindPerType()

	/**
	 * A type the batch does not answer keeps its own read, as before priming.
	 *
	 * @return void
	 */
	public function testATypeTheBatchDoesNotAnswerKeepsItsOwnRead(): void {
		$instance = new UrgencyProfile(criticalDays: 3, warningDays: 7, priorityWeight: 10, idleWeight: 0.5);
		$store    = $this->store(rows: [['@self' => ['id' => 'ct-1'], 'queueCriticalDays' => 10]], found: ['queueCriticalDays' => 4]);
		$facts    = $this->facts();

		$facts->primeCaseTypes(objectService: $store, register: 'reg', caseTypeIds: ['ct-1', 'ct-3']);
		$primed = $facts->profileForCaseType(objectService: $store, register: 'reg', caseTypeId: 'ct-1', profile: $instance);
		$missed = $facts->profileForCaseType(objectService: $store, register: 'reg', caseTypeId: 'ct-3', profile: $instance);

		$this->assertSame(expected: 10, actual: $primed->criticalDays);
		$this->assertSame(expected: 4, actual: $missed->criticalDays);
		$this->assertSame(expected: ['find', 'caseType', 'ct-3'], actual: $store->calls[1]);
		$this->assertCount(expectedCount: 2, haystack: $store->calls);
	}//end testATypeTheBatchDoesNotAnswerKeepsItsOwnRead()

	/**
	 * One type, no case type schema or a failed batch: nothing primed, each type read on its own.
	 *
	 * @return void
	 */
	public function testOneTypeOrAFailedBatchLeavesEachTypeItsOwnRead(): void {
		$instance = new UrgencyProfile(criticalDays: 3, warningDays: 7, priorityWeight: 10, idleWeight: 0.5);
		$single   = $this->store(rows: [['id' => 'ct-1']]);
		$this->facts()->primeCaseTypes(objectService: $single, register: 'reg', caseTypeIds: ['ct-1', 'ct-1']);
		$this->facts(config: [])->primeCaseTypes(objectService: $single, register: 'reg', caseTypeIds: ['ct-1', 'ct-2']);
		$this->assertSame(expected: [], actual: $single->calls);

		$failing = $this->store(rows: new \RuntimeException('down'), found: ['queueCriticalDays' => 9]);
		$facts   = $this->facts();
		$facts->primeCaseTypes(objectService: $failing, register: 'reg', caseTypeIds: ['ct-1', 'ct-2']);
		$profile = $facts->profileForCaseType(objectService: $failing, register: 'reg', caseTypeId: 'ct-2', profile: $instance);

		$this->assertSame(expected: 9, actual: $profile->criticalDays);
		$this->assertSame(expected: ['find', 'caseType', 'ct-2'], actual: $failing->calls[1]);
	}//end testOneTypeOrAFailedBatchLeavesEachTypeItsOwnRead()

	/**
	 * No type, no schema, a type that is gone or one that cannot be read: the instance profile,
	 * and only the failed read is said in the log.
	 *
	 * @return void
	 */
	public function testAnUnreadableCaseTypeScoresWithTheInstanceProfile(): void {
		$instance = new UrgencyProfile();
		$found    = $this->store(found: ['queueCriticalDays' => 10]);

		$this->assertSame($instance, $this->facts()->profileForCaseType($found, 'reg', '', $instance));
		$this->assertSame($instance, $this->facts(config: [])->profileForCaseType($found, 'reg', 'ct-1', $instance));
		$this->assertSame([], $found->calls);
		$this->assertSame($instance, $this->facts()->profileForCaseType($this->store(found: null), 'reg', 'ct-1', $instance));
		$this->assertSame([], $this->warnings);

		$this->assertSame($instance, $this->facts()->profileForCaseType($this->store(found: new \RuntimeException('down')), 'reg', 'ct-1', $instance));
		$this->assertSame(
			[['WorkQueue: case type read failed, scoring with the instance thresholds', ['caseType' => 'ct-1', 'error' => 'down']]],
			$this->warnings
		);
	}//end testAnUnreadableCaseTypeScoresWithTheInstanceProfile()
}//end class
