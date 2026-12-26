<?php

/**
 * The meta line of an end-of-day row: the case number and status of a case,
 * the number and title of the case a task is on, and the time of a note.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Queue
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-each-row-names-its-case
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Queue;

use OCA\Dossiq\Service\Queue\EndOfDayRowMeta;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Task\EngineTaskGateway;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * Tests for {@see EndOfDayRowMeta}.
 */
class EndOfDayRowMetaTest extends TestCase {

	/**
	 * The ids the fake ObjectService was asked to find one by one, in order.
	 *
	 * @var list<string>
	 */
	private array $finds = [];

	/**
	 * The ids of each search the fake ObjectService answered, in order.
	 *
	 * @var list<list<string>>
	 */
	private array $searches = [];

	/**
	 * The meta reader over register objects by uuid and engine tasks by id.
	 *
	 * @param array<string, array<string, mixed>> $objects Register objects by uuid (cases and status types).
	 * @param array<string, array<string, mixed>> $tasks   Engine tasks by id.
	 * @param bool                                $loose   Whether a search answers every object, asked or not.
	 *
	 * @return EndOfDayRowMeta The reader.
	 */
	private function meta(array $objects, array $tasks=[], bool $loose=false): EndOfDayRowMeta {
		$this->finds = [];
		$this->searches = [];
		$objectService = new class($objects, $this->finds, $this->searches, $loose) {
			/**
			 * @param array<string, array<string, mixed>> $objects  Objects by uuid.
			 * @param list<string>                        $finds    The ids found one by one, in order.
			 * @param list<list<string>>                  $searches The ids of each search, in order.
			 * @param bool                                $loose    Whether a search answers every object.
			 */
			public function __construct(private array $objects, private array &$finds, private array &$searches, private bool $loose) {
			}

			/**
			 * The slug search: the objects named by `_ids` that exist, as rows.
			 *
			 * @param string               $register The register slug.
			 * @param string               $schema   The schema slug.
			 * @param array<string, mixed> $filters  The filters.
			 *
			 * @return list<array<string, mixed>>
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters=[]): array {
				$ids = ($filters['_ids'] ?? []);
				$this->searches[] = $ids;
				if ($this->loose === true) {
					$ids = array_keys($this->objects);
				}

				$rows = [];
				foreach ($ids as $id) {
					if (isset($this->objects[$id]) === true) {
						$rows[] = ['id' => $id] + $this->objects[$id];
					}
				}

				return $rows;
			}

			/**
			 * @param string $id       The uuid.
			 * @param string $register The register.
			 * @param string $schema   The schema.
			 *
			 * @return object The object.
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): object {
				$this->finds[] = $id;
				$register = $options?->register;
				$schema = $options?->schema;
				if (isset($this->objects[$id]) === false) {
					throw new DoesNotExistException('not found');
				}

				$data = $this->objects[$id];
				return new class($data) {
					/**
					 * @param array<string, mixed> $data The object's data.
					 */
					public function __construct(private array $data) {
					}

					/**
					 * @return array<string, mixed>
					 */
					public function jsonSerialize(): array {
						return $this->data;
					}
				};
			}
		};

		$gateway = $this->createMock(originalClassName: EngineTaskGateway::class);
		$gateway->method('find')->willReturnCallback(
			static fn (string $taskId): ?array => ($tasks[$taskId] ?? null)
		);

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default=''): string => $default
		);

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf($text, array_values($parameters))
		);

		return new EndOfDayRowMeta(settings: $settings, tasks: $gateway, l10n: $l10n, logger: new NullLogger());
	}//end meta()

	/**
	 * A case reads its number and the name of its status; a recorded case
	 * its number and the time of the note.
	 *
	 * @return void
	 */
	public function testACaseNamesItsNumberAndStatus(): void {
		$meta = $this->meta(
			objects: [
				'c1' => ['identifier' => '2026-4836', 'title' => 'Bezwaar parkeerboete Havenstraat', 'status' => 's1'],
				's1' => ['name' => 'In behandeling'],
			]
		);

		$facts = $meta->factsOf(item: ['subjectType' => 'case', 'subjectId' => 'c1']);

		$this->assertSame(expected: '2026-4836 · In behandeling', actual: $meta->openLine(facts: $facts));
		$this->assertSame(expected: '2026-4836 · 15:40', actual: $meta->recordedLine(facts: $facts, time: '15:40'));
	}//end testACaseNamesItsNumberAndStatus()

	/**
	 * Primed rows read their cases in one search and the cases' statuses in a
	 * second, and the row lines then read nothing one by one; a case the
	 * search did not answer is still read by itself.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-each-row-names-its-case
	 */
	public function testPrimedRowsReadTheirCasesAndStatusesInTwoSearches(): void {
		$c1 = '11111111-1111-4111-8111-111111111111';
		$c2 = '22222222-2222-4222-8222-222222222222';
		$gone = '33333333-3333-4333-8333-333333333333';
		$s1 = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
		$meta = $this->meta(
			objects: [
				$c1 => ['identifier' => '2026-0001', 'title' => 'Eerste', 'status' => $s1],
				$c2 => ['identifier' => '2026-0002', 'title' => 'Tweede', 'status' => $s1],
				$s1 => ['name' => 'In behandeling'],
			],
			tasks: ['t1' => ['objectUuid' => $c2]]
		);
		$items = [
			['subjectType' => 'case', 'subjectId' => $c1],
			['subjectType' => 'task', 'subjectId' => 't1'],
			['subjectType' => 'case', 'subjectId' => $gone],
		];

		$meta->prime(items: $items);
		$lines = array_map(fn (array $item): string => $meta->openLine(facts: $meta->factsOf(item: $item)), $items);

		$this->assertSame(expected: [[$c1, $c2, $gone], [$s1]], actual: $this->searches);
		$this->assertSame(expected: [$gone], actual: $this->finds);
		$this->assertSame(expected: ['2026-0001 · In behandeling', 'at 2026-0002 Tweede', ''], actual: $lines);
	}//end testPrimedRowsReadTheirCasesAndStatusesInTwoSearches()

	/**
	 * A second prime does not search again for objects the first one read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-each-row-names-its-case
	 */
	public function testASecondPrimeSearchesNothingAlreadyRead(): void {
		$c1 = '11111111-1111-4111-8111-111111111111';
		$s1 = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
		$meta = $this->meta(objects: [$c1 => ['identifier' => '2026-0001', 'status' => $s1], $s1 => ['name' => 'Open']]);
		$items = [['subjectType' => 'case', 'subjectId' => $c1]];

		$meta->prime(items: $items);
		$meta->prime(items: $items);

		$this->assertSame(expected: [[$c1], [$s1]], actual: $this->searches);
	}//end testASecondPrimeSearchesNothingAlreadyRead()

	/**
	 * A search that answers objects it was not asked for primes only the
	 * asked ones: the others are read by their own row when a row needs them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-each-row-names-its-case
	 */
	public function testAPrimeKeepsOnlyTheObjectsItAskedFor(): void {
		$c1 = '11111111-1111-4111-8111-111111111111';
		$c2 = '22222222-2222-4222-8222-222222222222';
		$s1 = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
		$s2 = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
		$meta = $this->meta(
			objects: [
				$c1 => ['identifier' => '2026-0001', 'status' => $s1],
				$c2 => ['identifier' => '2026-0002', 'status' => $s2],
				$s1 => ['name' => 'Open'],
				$s2 => ['name' => 'Dicht'],
			],
			loose: true
		);

		$meta->prime(items: [['subjectType' => 'case', 'subjectId' => $c1]]);

		$this->assertSame(expected: [[$c1], [$s1]], actual: $this->searches);
	}//end testAPrimeKeepsOnlyTheObjectsItAskedFor()

	/**
	 * Rows naming no uuid prime nothing: no search is sent for an empty list.
	 *
	 * @return void
	 */
	public function testRowsWithoutAUuidPrimeNoSearch(): void {
		$meta = $this->meta(objects: ['c1' => ['identifier' => '2026-0001']]);

		$meta->prime(items: [['subjectType' => 'case', 'subjectId' => 'c1'], ['subjectType' => 'case']]);

		$this->assertSame(expected: [], actual: $this->searches);
		$this->assertSame(expected: [], actual: $this->finds);
	}//end testRowsWithoutAUuidPrimeNoSearch()

	/**
	 * A status name stored as a language map reads as its Dutch text, not "Array".
	 *
	 * @spec openspec/changes/archive/2026-11-25-translatable-titles-read-as-text/specs/case-types/spec.md
	 *
	 * @return void
	 */
	public function testAStatusNameStoredAsALanguageMapReadsAsText(): void {
		$meta = $this->meta(
			objects: [
				'c1' => ['identifier' => '2026-4836', 'title' => 'Bezwaar parkeerboete Havenstraat', 'status' => 's1'],
				's1' => ['name' => ['en' => 'In progress', 'nl' => 'In behandeling']],
			]
		);

		$facts = $meta->factsOf(item: ['subjectType' => 'case', 'subjectId' => 'c1']);

		$this->assertSame(expected: '2026-4836 · In behandeling', actual: $meta->openLine(facts: $facts));
	}//end testAStatusNameStoredAsALanguageMapReadsAsText()

	/**
	 * A task names the number and title of the case it is on.
	 *
	 * @return void
	 */
	public function testATaskNamesTheCaseItIsOn(): void {
		$meta = $this->meta(
			objects: ['c9' => ['identifier' => '2026-4839', 'title' => 'Kapvergunning essen Parkweg', 'status' => 's1']],
			tasks: ['t1' => ['id' => 'engine-t1', 'objectUuid' => 'c9']]
		);

		$facts = $meta->factsOf(item: ['subjectType' => 'task', 'subjectId' => 't1']);

		$this->assertSame(expected: 'at 2026-4839 Kapvergunning essen Parkweg', actual: $meta->openLine(facts: $facts));
		$this->assertSame(expected: 'at 2026-4839 · 11:15', actual: $meta->recordedLine(facts: $facts, time: '11:15'));
	}//end testATaskNamesTheCaseItIsOn()

	/**
	 * What cannot be read is left out: a case without a readable status reads
	 * its number, a task on no case reads nothing but the time.
	 *
	 * @return void
	 */
	public function testWhatCannotBeReadIsLeftOut(): void {
		$meta = $this->meta(
			objects: ['c1' => ['identifier' => '2026-4836', 'status' => 'gone']],
			tasks: ['t1' => ['id' => 'engine-t1', 'objectUuid' => '']]
		);

		$case = $meta->factsOf(item: ['subjectType' => 'case', 'subjectId' => 'c1']);
		$task = $meta->factsOf(item: ['subjectType' => 'task', 'subjectId' => 't1']);
		$missing = $meta->factsOf(item: ['subjectType' => 'case', 'subjectId' => 'nope']);

		$this->assertSame(expected: '2026-4836', actual: $meta->openLine(facts: $case));
		$this->assertSame(expected: '', actual: $meta->openLine(facts: $task));
		$this->assertSame(expected: '11:15', actual: $meta->recordedLine(facts: $task, time: '11:15'));
		$this->assertSame(expected: '', actual: $meta->openLine(facts: $missing));
	}//end testWhatCannotBeReadIsLeftOut()

	/**
	 * A task whose engine read throws is left without a case rather than
	 * taking the error up: the row names only the time, and the fault is
	 * logged at debug.
	 *
	 * @return void
	 */
	public function testATaskWhoseEngineReadThrowsNamesNoCase(): void {
		$gateway = $this->createMock(originalClassName: EngineTaskGateway::class);
		$gateway->method('find')->willThrowException(new \RuntimeException('engine down'));

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default=''): string => $default
		);

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf($text, array_values($parameters))
		);

		$meta = new EndOfDayRowMeta(settings: $settings, tasks: $gateway, l10n: $l10n, logger: new NullLogger());

		$facts = $meta->factsOf(item: ['subjectType' => 'task', 'subjectId' => 't-broken']);

		$this->assertSame(expected: '', actual: $facts['number']);
		$this->assertSame(expected: '', actual: $meta->openLine(facts: $facts));
	}//end testATaskWhoseEngineReadThrowsNamesNoCase()
}//end class
