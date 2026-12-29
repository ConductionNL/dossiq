<?php

/**
 * AdviceService: the case's advice read follows advice_store, the closing guard reads the rows.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Advice\AdviceAuthorizationGuard;
use OCA\Dossiq\Service\Advice\AdviceNotifier;
use OCA\Dossiq\Service\Advice\AdviceRepository;
use OCA\Dossiq\Service\Advice\AdviceRequestFiling;
use OCA\Dossiq\Service\Advice\AdviceTaskStore;
use OCA\Dossiq\Service\AdviceDelegationService;
use OCA\Dossiq\Service\AdviceService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The case's advice read follows advice_store; the closing guard keeps reading the rows (advice-onto-task 4.3).
 */
final class AdviceServiceCaseReadTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * A service whose task store answers the given rows and whose repository answers its own.
	 *
	 * @param array<int, array<string, mixed>>|null $tasks The task store's answer; null for not asked.
	 * @param array<int, array<string, mixed>>|null $rows  The repository's rows; null for the two default rows.
	 *
	 * @return AdviceService
	 */
	private function service(?array $tasks, ?array $rows=null): AdviceService {
		$store = $this->createMock(AdviceTaskStore::class);
		$this->lookupOf($store)->method('onCase')->with('case-1')->willReturn($tasks);
		$settings   = $this->createMock(SettingsService::class);
		$repository = $this->createMock(AdviceRepository::class);
		$rows ??= [['id' => 'row-1', 'status' => 'requested'], ['id' => 'row-2', 'status' => 'received']];
		$repository->method('findForCase')->with('case-1')->willReturn($rows);

		return new AdviceService(
			settingsService: $settings,
			userSession: $this->createMock(IUserSession::class),
			logger: $this->createMock(LoggerInterface::class),
			filing: new AdviceRequestFiling(
				delegation: $this->createMock(AdviceDelegationService::class),
				settingsService: $settings,
				logger: $this->createMock(LoggerInterface::class),
				taskStore: $store
			),
			repository: $repository,
			guard: $this->createMock(AdviceAuthorizationGuard::class),
			notifier: $this->createMock(AdviceNotifier::class),
			dates: $this->caseDates(),
		);
	}//end service()

	/**
	 * Under the task store the case's advice comes from the tasks; when it is not asked, from the rows.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-case-advice-card-reads-the-store-the-setting-names-req-adv-task-04
	 */
	public function testTheCasesAdviceFollowsTheStore(): void {
		$fromTasks = [['id' => 'row-1', 'task' => 'task-1', 'status' => 'received']];

		$this->assertSame(expected: $fromTasks, actual: $this->service(tasks: $fromTasks)->getAdviceForCase(caseId: 'case-1'));
		$this->assertSame(expected: ['row-1', 'row-2'], actual: array_column($this->service(tasks: null)->getAdviceForCase(caseId: 'case-1'), 'id'));
	}//end testTheCasesAdviceFollowsTheStore()

	/**
	 * The case's advice comes newest first from either store, rows without a request date last.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-case-advice-card-reads-the-store-the-setting-names-req-adv-task-04
	 */
	public function testTheCasesAdviceComesNewestFirst(): void {
		$fromTasks = [
			['id' => 'old', 'task' => 'task-1', 'requestedAt' => '2026-11-01T09:00:00+00:00'],
			['id' => 'undated', 'task' => 'task-2', 'requestedAt' => null],
			['id' => 'new', 'task' => 'task-3', 'requestedAt' => '2026-12-04T09:00:00+00:00'],
			['id' => 'mid', 'task' => 'task-4', 'requestedAt' => '2026-11-20T09:00:00+00:00'],
		];

		$this->assertSame(
			expected: ['new', 'mid', 'old', 'undated'],
			actual: array_column($this->service(tasks: $fromTasks)->getAdviceForCase(caseId: 'case-1'), 'id')
		);
		$rows = [['id' => 'row-1', 'requestedAt' => '2026-10-01'], ['id' => 'row-2', 'requestedAt' => '2026-10-02']];
		$this->assertSame(
			expected: ['row-2', 'row-1'],
			actual: array_column($this->service(tasks: null, rows: $rows)->getAdviceForCase(caseId: 'case-1'), 'id')
		);
	}//end testTheCasesAdviceComesNewestFirst()

	/**
	 * The closing guard reads the rows even under the task store: an external advice's task stays open after its row is received.
	 *
	 * @return void
	 */
	public function testTheGuardReadsTheRows(): void {
		$pending = $this->service(tasks: [['id' => 'row-2', 'task' => 'task-2', 'status' => 'requested']])->applyWorkflowGuard(caseId: 'case-1');

		$this->assertSame(expected: ['row-1'], actual: array_column($pending, 'id'));
	}//end testTheGuardReadsTheRows()

	/**
	 * A task-reads double wired as the store's lookup.
	 *
	 * @param \PHPUnit\Framework\MockObject\MockObject $store The store double.
	 *
	 * @return \PHPUnit\Framework\MockObject\MockObject The lookup double.
	 */
	private function lookupOf(\PHPUnit\Framework\MockObject\MockObject $store): \PHPUnit\Framework\MockObject\MockObject {
		$lookup = $this->createMock(\OCA\Dossiq\Service\Advice\AdviceTaskLookup::class);
		$store->method('lookup')->willReturn($lookup);

		return $lookup;
	}//end lookupOf()
}//end class
