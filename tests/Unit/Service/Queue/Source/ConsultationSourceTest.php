<?php

/**
 * Unit tests for ConsultationSource: each consultation still waiting on the
 * reader becomes a queue row that opens its parent case.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Queue\Source;

use OCA\Dossiq\Service\Advice\AdviceTaskStore;
use OCA\Dossiq\Service\Queue\Source\ConsultationSource;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Task\EngineTaskInbox;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[UsesClass(\OCA\Dossiq\Service\Queue\Source\RegisterBackedSource::class)]
#[UsesClass(\OCA\Dossiq\Service\Queue\QueueItem::class)]
#[UsesClass(\OCA\Dossiq\Service\Queue\Source\WaitingRequestRows::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[CoversClass(\OCA\Dossiq\Service\Queue\Source\ConsultationSource::class)]
class ConsultationSourceTest extends TestCase {
	use PersonalSourcesL10n;

	/**
	 * The source over a store answering the given rows.
	 *
	 * @param list<mixed> $rows  The consultation rows.
	 * @param object|null $store Set to the store, for its recorded searches.
	 */
	private function source(array $rows, ?object &$store = null): ConsultationSource {
		$store = new class($rows) {
			/** @var list<array<int|string, mixed>> */
			public array $searches = [];

			public function __construct(private array $rows) {
			}

			public function searchObjectsBySlug(string $register, string $schema, array $filters): array {
				$this->searches[] = [$register, $schema, $filters];
				return $this->rows;
			}
		};
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key, string $default = ''): string => ['register' => 'dossiq'][$key] ?? $default);

		return new ConsultationSource($settings, $this->l10n());
	}//end source()

	public function testWaitingConsultationsBecomeRowsThatOpenTheirCase(): void {
		$source = $this->source(
			[
				['id' => 'con-1', 'subject' => 'Welstandsadvies', 'parentCase' => ' case-1 ', 'priority' => 'high', 'latestResponseDate' => '2026-12-01', 'deadline' => '2026-11-01'],
				['id' => 'con-2', 'status' => 'Beantwoord'],
				['id' => 'con-3', 'status' => 'requested'],
				['id' => 'con-4', 'status' => 'vervallen'],
			],
			$store
		);

		$items = $source->itemsFor('bob');

		$this->assertSame([['dossiq', 'consultation', ['assignee' => 'bob', '_limit' => 100]]], $store->searches);
		$this->assertSame(['consultations:consultation:con-1', 'consultations:consultation:con-3'], array_map(static fn ($item): string => $item->identity(), $items));
		$this->assertSame(['Welstandsadvies', 'high', '2026-12-01'], [$items[0]->title, $items[0]->priority, $items[0]->dueAt], 'due by the latest response date, not the deadline');
		$this->assertSame(['name' => 'CaseDetail', 'params' => ['id' => 'case-1']], $items[0]->route, 'the case itself, no tab');
		$this->assertSame(['con-3', '', null, ['name' => 'Cases']], [$items[1]->title, $items[1]->priority, $items[1]->dueAt, $items[1]->route]);
	}//end testWaitingConsultationsBecomeRowsThatOpenTheirCase()

	public function testAnAdviceStatusDoesNotCloseAConsultation(): void {
		$items = $this->source([['id' => 'con-1', 'status' => 'received'], ['id' => 'con-2', 'status' => 'ingetrokken'], ['id' => 'con-3', 'status' => 'afgerond']])->itemsFor('bob');

		$this->assertSame(['con-1'], array_map(static fn ($item): string => $item->subjectId, $items), 'a status this source does not know keeps the work waiting');
	}//end testAnAdviceStatusDoesNotCloseAConsultation()

	/**
	 * The source with advice read from tasks (or not) and an inbox answering the given tasks.
	 *
	 * @param boolean     $tasks Whether `advice_store` is `task`.
	 * @param list<mixed> $rows  The inbox rows.
	 * @param string      $error The inbox's last error.
	 * @param object|null $store Set to the row store, for its recorded searches.
	 *
	 * @return ConsultationSource The source.
	 */
	private function taskSource(bool $tasks, array $rows, string $error='', ?object &$store=null): ConsultationSource {
		// Only for the row store it leaves in $store: one waiting consultation.
		$this->source(rows: [['id' => 'con-1', 'subject' => 'Row', 'status' => 'requested']], store: $store);
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->expects($this->any())->method(constraint: 'getObjectService')->willReturn(value: $store);
		$config = static fn (string $key, string $default=''): string => ['register' => 'dossiq'][$key] ?? $default;
		$settings->expects($this->any())->method(constraint: 'getConfigValue')->willReturnCallback(callback: $config);
		$adviceTasks = $this->createMock(originalClassName: AdviceTaskStore::class);
		$adviceTasks->expects($this->any())->method(constraint: 'writesTasks')->willReturn(value: $tasks);
		$inbox = $this->createMock(originalClassName: EngineTaskInbox::class);
		$inbox->expects($this->any())->method(constraint: 'openForAssignee')->willReturn(value: $rows);
		$inbox->expects($this->any())->method(constraint: 'lastError')->willReturn(value: $error);

		return new ConsultationSource(settings: $settings, l10n: $this->l10n(), adviceTasks: $adviceTasks, inbox: $inbox);
	}//end taskSource()

	/**
	 * Under the task store the reader's open advice tasks are the group.
	 *
	 * @return void
	 */
	public function testUnderTheTaskStoreTheReadersOpenAdviceTasksAreTheGroup(): void {
		$rows  = [
			['id' => 'task-1', 'title' => 'Welstandsadvies', 'priority' => 'high', 'dueDate' => '2026-12-01', 'kind' => 'advice'],
			['id' => 'task-2', 'title' => 'Bel aanvrager', 'kind' => ''],
			['id' => 'task-3', 'title' => '', 'dueDate' => ' ', 'kind' => 'advice'],
			['id' => '', 'kind' => 'advice'],
		];
		$items = $this->taskSource(tasks: true, rows: $rows, store: $store)->itemsFor(userId: 'bob');

		$this->assertSame(expected: [], actual: $store->searches, message: 'the consultation rows are not read');
		$identities = array_map(static fn ($item): string => $item->identity(), $items);
		$this->assertSame(expected: ['consultations:task:task-1', 'consultations:task:task-3'], actual: $identities);
		$this->assertSame(expected: ['Welstandsadvies', 'high', '2026-12-01'], actual: [$items[0]->title, $items[0]->priority, $items[0]->dueAt]);
		$route = ['name' => 'TaskDetail', 'params' => ['id' => 'task-1']];
		$this->assertSame(expected: $route, actual: $items[0]->route, message: 'an advice task opens the task');
		$this->assertSame(expected: ['task-3', null], actual: [$items[1]->title, $items[1]->dueAt]);
	}//end testUnderTheTaskStoreTheReadersOpenAdviceTasksAreTheGroup()

	/**
	 * Under the schema store the consultation rows stay the group.
	 *
	 * @return void
	 */
	public function testUnderTheSchemaStoreTheRowsStayTheGroup(): void {
		$items = $this->taskSource(tasks: false, rows: [['id' => 'task-1', 'kind' => 'advice']], store: $store)->itemsFor(userId: 'bob');

		$this->assertSame(expected: ['consultations:consultation:con-1'], actual: array_map(static fn ($item): string => $item->identity(), $items));
		$this->assertCount(expectedCount: 1, haystack: $store->searches);
	}//end testUnderTheSchemaStoreTheRowsStayTheGroup()

	/**
	 * An inbox that could not be read fails the group instead of showing it empty.
	 *
	 * @return void
	 */
	public function testAnInboxThatCouldNotBeReadFailsTheGroup(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'the task store is unreachable');

		$this->taskSource(tasks: true, rows: [], error: ' the task store is unreachable ')->itemsFor(userId: 'bob');
	}//end testAnInboxThatCouldNotBeReadFailsTheGroup()

	public function testTheSourceDescribesItself(): void {
		$source = $this->source([]);

		$this->assertSame('consultations', $source->name());
		$this->assertSame('Advice asked of you', $source->label());
		$this->assertSame('A consultation leaves when you answer it, or when it is withdrawn.', $source->closesWhen());
		$this->assertSame(['notification:onCreate', 'flow:DossiqEnsureCommitteeNode'], $source->mechanisms());
	}//end testTheSourceDescribesItself()
}//end class
