<?php

/**
 * Tests for QueueCaseTypeRows: case type rows read once per request, primed in one search.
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
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Queue;

use OCA\Dossiq\Service\Queue\QueueCaseTypeRows;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Queue\QueueCaseTypeRows::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
final class QueueCaseTypeRowsTest extends TestCase {

	/**
	 * A store answering one search and every find, recording each call.
	 *
	 * @param array|\Throwable $rows  What a search answers.
	 * @param array|null       $found What a find answers.
	 *
	 * @return object The store.
	 */
	private function store(array|\Throwable $rows = [], ?array $found = null): object {
		return new class($rows, $found) {
			/** @var array<int, array> */
			public array $calls = [];

			/**
			 * @param array|\Throwable $rows  What a search answers.
			 * @param array|null       $found What a find answers.
			 */
			public function __construct(
				private array|\Throwable $rows,
				private ?array $found,
			) {
			}//end __construct()

			/**
			 * @param string $register The register.
			 * @param string $schema   The schema.
			 * @param array  $filters  The filters.
			 *
			 * @return array The rows.
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = []): array {
				$this->calls[] = ['search', $schema, $filters];
				if ($this->rows instanceof \Throwable) {
					throw $this->rows;
				}

				return $this->rows;
			}//end searchObjectsBySlug()

			/**
			 * @param string                 $id      The id.
			 * @param ObjectFindOptions|null $options Where.
			 *
			 * @return array|null The row.
			 */
			public function find(string $id, ?ObjectFindOptions $options = null): ?array {
				$this->calls[] = ['find', $options?->schema, $id];
				return $this->found;
			}//end find()
		};
	}//end store()

	/**
	 * Two primed types answer without a find, and a row is read once.
	 *
	 * @return void
	 */
	public function testPrimedRowsNeedNoFind(): void {
		$store = $this->store(rows: [['id' => 'a', 'n' => 1], ['@self' => ['id' => 'b'], 'n' => 2], ['id' => 'stranger']]);
		$rows  = new QueueCaseTypeRows();

		$rows->prime(objectService: $store, register: 'reg', schema: 'caseType', ids: ['a', 'b', 'a', '']);

		$this->assertSame(expected: 1, actual: $rows->row(objectService: $store, register: 'reg', schema: 'caseType', id: 'a')['n']);
		$this->assertSame(expected: 2, actual: $rows->row(objectService: $store, register: 'reg', schema: 'caseType', id: 'b')['n']);
		$this->assertSame(expected: [['search', 'caseType', ['_ids' => ['a', 'b'], '_limit' => 2]]], actual: $store->calls);
	}//end testPrimedRowsNeedNoFind()

	/**
	 * An id the search does not answer, a single id or a failed search: each row its own find, once.
	 *
	 * @return void
	 */
	public function testWhatThePrimeDoesNotAnswerIsFoundOnItsOwnOnce(): void {
		$store = $this->store(rows: new \RuntimeException('down'), found: ['n' => 3]);
		$rows  = new QueueCaseTypeRows();

		$rows->prime(objectService: $store, register: 'reg', schema: 'caseType', ids: ['c']);
		$rows->prime(objectService: $store, register: 'reg', schema: 'caseType', ids: ['c', 'd']);
		$first  = $rows->row(objectService: $store, register: 'reg', schema: 'caseType', id: 'c');
		$second = $rows->row(objectService: $store, register: 'reg', schema: 'caseType', id: 'c');

		$this->assertSame(expected: ['n' => 3], actual: $first);
		$this->assertSame(expected: $first, actual: $second);
		$this->assertSame(
			expected: [['search', 'caseType', ['_ids' => ['c', 'd'], '_limit' => 2]], ['find', 'caseType', 'c']],
			actual: $store->calls
		);
	}//end testWhatThePrimeDoesNotAnswerIsFoundOnItsOwnOnce()

	/**
	 * A row the search answers but nobody asked for is not kept: it is found on its own.
	 *
	 * @return void
	 */
	public function testARowNotAskedForIsNotKept(): void {
		$store = $this->store(rows: [['id' => 'a'], ['id' => 'b'], ['id' => 'stranger', 'n' => 1]], found: ['n' => 9]);
		$rows  = new QueueCaseTypeRows();

		$rows->prime(objectService: $store, register: 'reg', schema: 'caseType', ids: ['a', 'b']);

		$this->assertSame(expected: ['n' => 9], actual: $rows->row(objectService: $store, register: 'reg', schema: 'caseType', id: 'stranger'));
		$this->assertSame(expected: ['find', 'caseType', 'stranger'], actual: $store->calls[1]);
	}//end testARowNotAskedForIsNotKept()

	/**
	 * A second prime asks only for the types the first one did not read.
	 *
	 * @return void
	 */
	public function testASecondPrimeSkipsWhatIsRead(): void {
		$store = $this->store(rows: [['id' => 'a'], ['id' => 'b']]);
		$rows  = new QueueCaseTypeRows();

		$rows->prime(objectService: $store, register: 'reg', schema: 'caseType', ids: ['a', 'b']);
		$rows->prime(objectService: $store, register: 'reg', schema: 'caseType', ids: ['a', 'b', 'c', 'd']);

		$this->assertSame(expected: ['search', 'caseType', ['_ids' => ['c', 'd'], '_limit' => 2]], actual: $store->calls[1]);
	}//end testASecondPrimeSkipsWhatIsRead()
}//end class
