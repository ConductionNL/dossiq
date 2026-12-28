<?php

/**
 * Tests for ConsultationTaskListing.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Advice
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

namespace OCA\Dossiq\Tests\Unit\Service\Advice;

use OCA\Dossiq\Service\Advice\AdviceTaskStore;
use OCA\Dossiq\Service\Advice\ConsultationTaskListing;
use OCA\Dossiq\Service\Advice\ConsultationTaskReader;
use OCA\Dossiq\Service\Task\EngineInboxQuery;
use OCA\Dossiq\Service\Task\EngineTaskKeyedGateway;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The department's consultations read from their advice tasks across every case.
 *
 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-department-reports-read-the-store-the-setting-names-req-adv-task-06
 */
#[UsesClass(\OCA\Dossiq\Service\Advice\ConsultationTaskReader::class)]
#[CoversClass(\OCA\Dossiq\Service\Advice\ConsultationTaskListing::class)]
class ConsultationTaskListingTest extends TestCase {

	/**
	 * The criteria the inbox was last asked with.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $asked = null;

	/**
	 * A listing over an inbox that answers the given rows.
	 *
	 * @param boolean                          $writesTasks Whether advice_store is task.
	 * @param array<int, array<string, mixed>> $rows        The inbox rows.
	 * @param string                           $error       The inbox's last error.
	 * @param string                           $sortCreated What the criteria class names its created sort.
	 *
	 * @return ConsultationTaskListing
	 */
	private function listing(bool $writesTasks = true, array $rows = [], string $error = '', string $sortCreated = 'created'): ConsultationTaskListing {
		$store = $this->createMock(originalClassName: AdviceTaskStore::class);
		$store->method('writesTasks')->willReturn($writesTasks);

		$inbox = $this->createMock(originalClassName: EngineInboxQuery::class);
		$inbox->method('scope')->willReturnCallback(
			static fn (string $name): string => ['SCOPE_ALL' => 'all', 'SORT_CREATED' => $sortCreated][$name] ?? ''
		);
		$inbox->method('rows')->willReturnCallback(
			function (array $criteria) use ($rows): array {
				$this->asked = $criteria;

				return $rows;
			}
		);
		$inbox->method('lastError')->willReturn($error);

		$reader = new ConsultationTaskReader(store: $store, tasks: $this->createMock(originalClassName: EngineTaskKeyedGateway::class));

		return new ConsultationTaskListing(store: $store, reader: $reader, inbox: $inbox);
	}//end listing()

	/**
	 * An inbox row of an advice task, as the inbox serialises a task.
	 *
	 * @param string               $legacyRef The row the task stands for.
	 * @param array<string, mixed> $fields    Fields to override.
	 *
	 * @return array<string, mixed>
	 */
	private function row(string $legacyRef = 'consultation/row-1', array $fields = []): array {
		return $fields + [
			'uuid'       => 'task-1',
			'title'      => 'Brandveiligheid',
			'kind'       => 'advice',
			'state'      => 'available',
			'isTerminal' => false,
			'assignee'   => null,
			'dueAt'      => '2026-11-20T00:00:00+00:00',
			'created'    => date('Y-m-d') . 'T09:00:00+00:00',
			'objectUuid' => 'case-1',
			'metadata'   => ['legacyRef' => $legacyRef, 'adviceAuthority' => 'Brandweer', 'mandatory' => true],
		];
	}//end row()

	/**
	 * Under the schema store nothing is asked of the engine and the caller reads the rows.
	 *
	 * @return void
	 */
	public function testTheSchemaStoreAnswersNull(): void {
		$listing = $this->listing(writesTasks: false, rows: [$this->row()]);

		self::assertNull(actual: $listing->waiting());
		self::assertNull(actual: $listing->recent(days: 30));
		self::assertNull(actual: $this->asked, message: 'The engine is not asked under the schema store');
	}//end testTheSchemaStoreAnswersNull()

	/**
	 * An engine that cannot be asked answers null, so the rows answer.
	 *
	 * @return void
	 */
	public function testAnEngineThatCannotBeAskedAnswersNull(): void {
		$listing = $this->listing(rows: [], error: 'the task engine is not available');

		self::assertNull(actual: $listing->waiting());
		self::assertNull(actual: $listing->recent(days: 30));
	}//end testAnEngineThatCannotBeAskedAnswersNull()

	/**
	 * The waiting consultations: open advice tasks across every case, each as its consultation row.
	 *
	 * @return void
	 */
	public function testWaitingReadsTheOpenAdviceTasksOfEveryCase(): void {
		$rows = [
			$this->row(),
			$this->row(legacyRef: 'adviesAanvraag/row-2', fields: ['uuid' => 'task-2']),
			$this->row(legacyRef: 'consultation/row-3', fields: ['uuid' => 'task-3', 'kind' => 'review']),
		];

		$waiting = $this->listing(rows: $rows)->waiting();

		self::assertSame(
			expected: ['uid' => 'dossiq', 'isAdmin' => true, 'scope' => 'all', 'kind' => 'advice', 'isTerminal' => false],
			actual: $this->asked
		);
		self::assertCount(expectedCount: 1, haystack: $waiting, message: 'Only an advice task standing for a consultation row is listed');
		self::assertSame(expected: 'row-1', actual: $waiting[0]['id']);
		self::assertSame(expected: 'task-1', actual: $waiting[0]['task']);
		$why = 'The case is the task\'s object, so the reader filter can ask about it';
		self::assertSame(expected: 'case-1', actual: $waiting[0]['parentCase'], message: $why);
		self::assertSame(expected: '2026-11-20', actual: $waiting[0]['latestResponseDate']);
		self::assertSame(expected: 'Brandweer', actual: $waiting[0]['adviceAuthority']);
		self::assertSame(expected: 'open', actual: $waiting[0]['status']);
		self::assertSame(expected: date('Y-m-d') . 'T09:00:00+00:00', actual: $waiting[0]['createdAt']);
	}//end testWaitingReadsTheOpenAdviceTasksOfEveryCase()

	/**
	 * The recent consultations: tasks created inside the window, newest first.
	 *
	 * @return void
	 */
	public function testRecentKeepsTheTasksCreatedInsideTheWindow(): void {
		$old = date(format: 'Y-m-d', timestamp: strtotime(datetime: '-40 days')) . 'T09:00:00+00:00';
		$rows = [
			$this->row(),
			$this->row(legacyRef: 'consultation/row-old', fields: ['uuid' => 'task-old', 'created' => $old, 'state' => 'completed', 'isTerminal' => true]),
		];

		$recent = $this->listing(rows: $rows)->recent(days: 30);

		self::assertSame(
			expected: ['uid' => 'dossiq', 'isAdmin' => true, 'scope' => 'all', 'kind' => 'advice', 'sort' => 'created', 'sortDescending' => true],
			actual: $this->asked
		);
		self::assertSame(expected: ['row-1'], actual: array_column($recent, 'id'));
	}//end testRecentKeepsTheTasksCreatedInsideTheWindow()

	/**
	 * An OpenRegister without the created sort is asked without an order.
	 *
	 * @return void
	 */
	public function testRecentWithoutTheCreatedSortAsksNoOrder(): void {
		$this->listing(rows: [$this->row()], sortCreated: '')->recent(days: 30);

		self::assertSame(expected: ['uid' => 'dossiq', 'isAdmin' => true, 'scope' => 'all', 'kind' => 'advice'], actual: $this->asked);
	}//end testRecentWithoutTheCreatedSortAsksNoOrder()
}//end class
