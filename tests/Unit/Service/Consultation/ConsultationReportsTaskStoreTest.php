<?php

/**
 * The department reports read the store the advice_store setting names.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Consultation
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

namespace OCA\Dossiq\Tests\Unit\Service\Consultation;

use DateTimeImmutable;
use OCA\Dossiq\Service\Advice\ConsultationTaskListing;
use OCA\Dossiq\Service\Consultation\ConsultationReports;
use OCA\Dossiq\Service\Consultation\ConsultationRepository;
use OCA\Dossiq\Service\Consultation\ConsultationTerms;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Due-soon and bottlenecks from the advice tasks, or from the rows when the task store does not answer.
 *
 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-department-reports-read-the-store-the-setting-names-req-adv-task-06
 */
#[CoversClass(\OCA\Dossiq\Service\Consultation\ConsultationReports::class)]
#[UsesClass(\OCA\Dossiq\Service\Consultation\ConsultationTerms::class)]
class ConsultationReportsTaskStoreTest extends TestCase {

	/**
	 * The consultation the rows hold.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const ROWS = [
		[
			'id'                 => 'row',
			'parentCase'         => 'case-1',
			'status'             => 'open',
			'latestResponseDate' => '2026-10-25',
			'adviceAuthority'    => 'GGD',
			'createdAt'          => '2026-10-20T09:00:00+00:00',
		],
	];

	/**
	 * The consultation the tasks hold.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const TASKS = [
		[
			'id'                 => 'task',
			'parentCase'         => 'case-2',
			'status'             => 'open',
			'latestResponseDate' => '2026-10-26',
			'adviceAuthority'    => 'Brandweer',
			'createdAt'          => '2026-10-22T09:00:00+00:00',
		],
	];

	/**
	 * The reports over rows holding ROWS and a task listing answering the given consultations.
	 *
	 * @param array<int, array<string, mixed>>|null $fromTasks What the task listing answers; null for not asked.
	 *
	 * @return ConsultationReports
	 */
	private function reports(?array $fromTasks): ConsultationReports {
		$repository = $this->createMock(originalClassName: ConsultationRepository::class);
		$repository->method('getWaitingConsultations')->willReturn(self::ROWS);
		$repository->method('getRecentConsultations')->willReturn(self::ROWS);

		$tasks = $this->createMock(originalClassName: ConsultationTaskListing::class);
		$tasks->method('waiting')->willReturn($fromTasks);
		$tasks->method('recent')->with(ConsultationTerms::BOTTLENECK_WINDOW_DAYS)->willReturn($fromTasks);

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key, string $default = ''): string => $default);

		return new ConsultationReports(
			repository: $repository,
			terms: new ConsultationTerms(settingsService: $settings, today: new DateTimeImmutable(datetime: '2026-10-24')),
			tasks: $tasks,
		);
	}//end reports()

	/**
	 * Both reports are built from the tasks when the task store answers, and the reader filter applies to them.
	 *
	 * @return void
	 */
	public function testBothReportsReadTheTaskStoreWhenItAnswers(): void {
		$reports = $this->reports(fromTasks: self::TASKS);

		self::assertSame(expected: ['task'], actual: array_column($reports->getDueSoonConsultations()['results'], 'id'));
		self::assertSame(expected: ['Brandweer'], actual: array_column($reports->getBottlenecks()['bodies'], 'adviceAuthority'));

		$elsewhere = static fn (array $consultation): bool => $consultation['parentCase'] !== 'case-2';
		$none      = $reports->getDueSoonConsultations(mayRead: $elsewhere);
		self::assertSame(expected: [], actual: $none['results'], message: 'The reader filter applies to the task rows');
	}//end testBothReportsReadTheTaskStoreWhenItAnswers()

	/**
	 * The rows answer when the task store does not (schema store, or the engine away).
	 *
	 * @return void
	 */
	public function testTheRowsAnswerWhenTheTaskStoreDoesNot(): void {
		$reports = $this->reports(fromTasks: null);

		self::assertSame(expected: ['row'], actual: array_column($reports->getDueSoonConsultations()['results'], 'id'));
		self::assertSame(expected: ['GGD'], actual: array_column($reports->getBottlenecks()['bodies'], 'adviceAuthority'));
	}//end testTheRowsAnswerWhenTheTaskStoreDoesNot()
}//end class
