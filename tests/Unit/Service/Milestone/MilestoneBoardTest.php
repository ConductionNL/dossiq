<?php

/**
 * Tests for the Dashboard's milestone progress figures.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Milestone
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/milestone-tracking/spec.md#requirement-dashboard-must-show-milestone-based-kpis
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Milestone;

use OCA\Dossiq\Controller\MilestoneBoardController;
use OCA\Dossiq\Kernel\Contracts\MilestoneBoardInterface;
use OCA\Dossiq\Service\Milestone\MilestoneBoard;
use OCA\Dossiq\Service\Milestone\MilestoneBoardFigures;
use OCA\Dossiq\Service\Milestone\StalledCaseDetector;
use OCA\Dossiq\Service\SettingsService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Cases per milestone, on schedule against late, and the pile-up.
 *
 * @spec openspec/specs/milestone-tracking/spec.md#requirement-dashboard-must-show-milestone-based-kpis
 */
class MilestoneBoardTest extends TestCase {

	/**
	 * Counts per milestone in first-seen order, late cases, on-time share and the pile-up.
	 *
	 * @return void
	 */
	public function testFiguresCountCasesPerMilestoneAndMarkThePileUp(): void {
		$figures = (new MilestoneBoardFigures())->compute(
			waiting: [
				$this->waiting(identifier: 'received', label: 'Ontvangen', daysOverdue: -3),
				$this->waiting(identifier: 'complete', label: 'Documenten compleet', daysOverdue: 4),
				$this->waiting(identifier: 'received', label: 'Ontvangen', daysOverdue: 1),
				$this->waiting(identifier: 'complete', label: 'Documenten compleet', daysOverdue: 2),
				$this->waiting(identifier: 'decided', label: 'Besluit', daysOverdue: 0),
			]
		);

		$this->assertSame(expected: [5, 2, 3, 40], actual: [$figures['cases'], $figures['onSchedule'], $figures['late'], $figures['onTimePercent']]);
		$this->assertSame(expected: ['Ontvangen', 'Documenten compleet', 'Besluit'], actual: array_column($figures['milestones'], 'label'));
		$this->assertSame(expected: [2, 2, 1], actual: array_column($figures['milestones'], 'count'));
		$this->assertSame(expected: [1, 2, 0], actual: array_column($figures['milestones'], 'late'));
		$this->assertSame(expected: [false, true, false], actual: array_column($figures['milestones'], 'pileUp'));
	}//end testFiguresCountCasesPerMilestoneAndMarkThePileUp()

	/**
	 * No case waiting answers no share and no milestones; no late case marks no pile-up.
	 *
	 * @return void
	 */
	public function testNothingWaitingAndNothingLate(): void {
		$empty = (new MilestoneBoardFigures())->compute(waiting: []);
		$this->assertSame(
			expected: ['cases' => 0, 'onSchedule' => 0, 'late' => 0, 'onTimePercent' => null, 'milestones' => []],
			actual: $empty
		);

		$onTime = (new MilestoneBoardFigures())->compute(waiting: [$this->waiting(identifier: 'a', label: 'A', daysOverdue: -1)]);
		$this->assertSame(expected: 100, actual: $onTime['onTimePercent']);
		$this->assertFalse(condition: $onTime['milestones'][0]['pileUp']);
	}//end testNothingWaitingAndNothingLate()

	/**
	 * The service reads the open cases as the reader and asks the detector what each waits on.
	 *
	 * @return void
	 */
	public function testTheServiceAsksTheDetectorPerOpenCase(): void {
		$store = new class() {
			/**
			 * The queries asked.
			 *
			 * @var list<array<string, mixed>>
			 */
			public array $queries = [];

			/**
			 * Answers two open cases.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return list<array<string, mixed>> The cases.
			 */
			public function searchObjects(array $query): array {
				$this->queries[] = $query;

				return [['id' => 'c-1'], ['id' => 'c-2']];
			}
		};
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ['register' => '1', 'case_schema' => '2'][$key] ?? $default
		);
		$detector = $this->createMock(originalClassName: StalledCaseDetector::class);
		$detector->method('waitingOn')->willReturnCallback(
			fn (array $case): ?array => match ($case['id']) {
				'c-1' => $this->waiting(identifier: 'received', label: 'Ontvangen', daysOverdue: 2),
				default => null,
			}
		);

		$board = (new MilestoneBoard(settingsService: $settings, detector: $detector))->board();

		$this->assertSame(expected: [1, 1], actual: [$board['cases'], $board['late']]);
		$this->assertFalse(condition: $store->queries[0]['isFinalStatus']);
		$this->assertFalse(condition: $store->queries[0]['isDraft']);
	}//end testTheServiceAsksTheDetectorPerOpenCase()

	/**
	 * Without OpenRegister the board is empty, not an error.
	 *
	 * @return void
	 */
	public function testWithoutTheObjectStoreTheBoardIsEmpty(): void {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);
		$detector = $this->createMock(originalClassName: StalledCaseDetector::class);

		$board = (new MilestoneBoard(settingsService: $settings, detector: $detector))->board();

		$this->assertSame(expected: 0, actual: $board['cases']);
		$this->assertSame(expected: [], actual: $board['milestones']);
	}//end testWithoutTheObjectStoreTheBoardIsEmpty()

	/**
	 * The controller answers a reader and refuses a caller without a session.
	 *
	 * @return void
	 */
	public function testTheControllerAnswersAReaderOnly(): void {
		$board = $this->createMock(originalClassName: MilestoneBoardInterface::class);
		$board->method('board')->willReturn(['cases' => 3]);

		$signedIn = $this->createMock(originalClassName: IUserSession::class);
		$signedIn->method('getUser')->willReturn($this->createMock(originalClassName: IUser::class));
		$answer = (new MilestoneBoardController(request: $this->createMock(originalClassName: IRequest::class), userSession: $signedIn, board: $board))->index();
		$this->assertSame(expected: [Http::STATUS_OK, 3], actual: [$answer->getStatus(), $answer->getData()['cases']]);

		$anonymous = $this->createMock(originalClassName: IUserSession::class);
		$anonymous->method('getUser')->willReturn(null);
		$refused = (new MilestoneBoardController(request: $this->createMock(originalClassName: IRequest::class), userSession: $anonymous, board: $board))->index();
		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $refused->getStatus());
	}//end testTheControllerAnswersAReaderOnly()

	/**
	 * What a case waits on, as the detector answers it.
	 *
	 * @param string $identifier  The milestone's identifier.
	 * @param string $label       Its label.
	 * @param int    $daysOverdue Days past its deadline; zero or less when not late.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function waiting(string $identifier, string $label, int $daysOverdue): array {
		return ['caseId' => 'c', 'milestoneIdentifier' => $identifier, 'milestoneLabel' => $label, 'deadline' => '2026-12-01', 'daysOverdue' => $daysOverdue];
	}//end waiting()
}//end class
