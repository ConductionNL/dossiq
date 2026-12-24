<?php

/**
 * Dossiq AdviceRequestBoardCoverageTest.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Consultation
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Consultation;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\PrimaryTeamServiceInterface;
use OCA\Dossiq\Service\Advice\ConsultationTaskListing;
use OCA\Dossiq\Service\Consultation\AdviceRequestBoard;
use OCA\Dossiq\Service\Consultation\ConsultationRepository;
use OCA\Dossiq\Service\Consultation\ConsultationTerms;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The board and inbox read through the instance: the reader filter, the task listing and the coordinator figures.
 *
 * @spec openspec/specs/consultation-management/spec.md#requirement-dashboard-must-show-consultation-kpis
 */
#[CoversClass(AdviceRequestBoard::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Dossiq\Service\Term\DayCount::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Dossiq\Service\Consultation\AdviceBodyTallies::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Dossiq\Service\Consultation\AdviceInboxRows::class)]
class AdviceRequestBoardCoverageTest extends TestCase {

	/**
	 * A day relative to today, as Y-m-d.
	 *
	 * @param int $offset Days from today, negative for the past.
	 *
	 * @return string The day.
	 */
	private static function day(int $offset): string {
		return (new DateTimeImmutable('today'))->modify(sprintf('%+d days', $offset))->format('Y-m-d');
	}//end day()

	/**
	 * A plain reader without coordinator rights gets the team figures and no body figures; the rows come from the repository and pass the reader filter.
	 *
	 * @return void
	 */
	public function testAReaderSeesOnlyTheTeamFiguresOfReadableRequests(): void {
		$repository = $this->createMock(ConsultationRepository::class);
		$repository->method('getWaitingConsultations')->willReturn(
			[
				['id' => 'a', 'adviceAuthority' => 'Brandweer', 'latestResponseDate' => self::day(-1)],
				['id' => 'b', 'adviceAuthority' => 'Brandweer', 'latestResponseDate' => self::day(5), 'secret' => true],
				['id' => 'c', 'adviceAuthority' => 'Brandweer', 'latestResponseDate' => self::day(3)],
			]
		);
		$repository->expects($this->never())->method('getRecentConsultations');
		$terms = $this->createMock(ConsultationTerms::class);
		$terms->expects($this->never())->method('bottlenecks');

		$board  = new AdviceRequestBoard(repository: $repository, terms: $terms, teams: $this->teams());
		$answer = $board->board(
			user: $this->createMock(IUser::class),
			mayRead: static fn (array $request): bool => (($request['secret'] ?? false) === false),
			coordinator: false
		);

		self::assertSame(expected: ['Brandweer'], actual: $answer['teams']);
		self::assertSame(expected: 2, actual: $answer['open']);
		self::assertSame(expected: 1, actual: $answer['overdue']);
		self::assertSame(expected: ['a', 'c'], actual: array_column($answer['nearest'], 'id'));
		self::assertFalse($answer['coordinator']);
		self::assertSame(expected: [], actual: $answer['bodies']);
		self::assertSame(expected: [], actual: $answer['bottlenecks']);
		self::assertFalse($answer['hasBottleneck']);
	}//end testAReaderSeesOnlyTheTeamFiguresOfReadableRequests()

	/**
	 * A coordinator gets per body figures over the recent window and a bottleneck signal; the task listing is read before the repository.
	 *
	 * @return void
	 */
	public function testACoordinatorGetsBodyFiguresAndTheBottleneckSignalFromTheTasks(): void {
		$repository = $this->createMock(ConsultationRepository::class);
		$repository->expects($this->never())->method('getWaitingConsultations');
		$repository->expects($this->never())->method('getRecentConsultations');

		$recentRequest  = ['id' => 'r1', 'adviceAuthority' => 'Brandweer', 'createdAt' => self::day(-10).'T09:00:00', 'closedAt' => self::day(-2), 'latestResponseDate' => self::day(-5)];
		$earlierRequest = ['id' => 'r0', 'adviceAuthority' => 'Brandweer', 'createdAt' => self::day(-50), 'closedAt' => self::day(-46), 'latestResponseDate' => self::day(-40)];

		$tasks = $this->createMock(ConsultationTaskListing::class);
		$tasks->method('waiting')->willReturn(
			[
				['id' => 'w1', 'adviceAuthority' => 'Brandweer', 'latestResponseDate' => self::day(-1)],
				['id' => 'w2', 'adviceAuthority' => 'Brandweer', 'latestResponseDate' => self::day(4)],
			]
		);
		$tasks->expects($this->once())->method('recent')->with(60)->willReturn([$recentRequest, $earlierRequest]);

		$terms = $this->createMock(ConsultationTerms::class);
		$terms->expects($this->once())->method('bottlenecks')->with([$recentRequest])->willReturn(
			[
				'bodies' => [
					['adviceAuthority' => 'Welstand', 'total' => 1, 'late' => 0, 'lateShare' => 0.0, 'flagged' => false],
					['adviceAuthority' => 'Brandweer', 'total' => 1, 'late' => 1, 'lateShare' => 1.0, 'flagged' => true],
				],
			]
		);

		$board  = new AdviceRequestBoard(repository: $repository, terms: $terms, teams: $this->teams(), tasks: $tasks);
		$answer = $board->board(user: $this->createMock(IUser::class), mayRead: null, coordinator: true);

		self::assertTrue($answer['coordinator']);
		self::assertSame(expected: 2, actual: $answer['open']);
		self::assertSame(expected: ['Brandweer', 'Welstand'], actual: array_column($answer['bodies'], 'adviceAuthority'), message: 'flagged first');
		self::assertSame(expected: 8.0, actual: $answer['bodies'][0]['averageDays']);
		self::assertSame(expected: 0, actual: $answer['bodies'][0]['onTimePercent']);
		self::assertSame(expected: 100, actual: $answer['bodies'][0]['lateSharePercent']);
		self::assertSame(
			expected: [['adviceAuthority' => 'Brandweer', 'overdue' => 1, 'averageDays' => 8.0, 'previousAverageDays' => 4.0, 'rising' => true]],
			actual: $answer['bottlenecks']
		);
		self::assertTrue($answer['hasBottleneck']);
	}//end testACoordinatorGetsBodyFiguresAndTheBottleneckSignalFromTheTasks()

	/**
	 * A coordinator with no flagged body has no bottleneck.
	 *
	 * @return void
	 */
	public function testACoordinatorWithoutAFlaggedBodyHasNoBottleneck(): void {
		$repository = $this->createMock(ConsultationRepository::class);
		$repository->method('getWaitingConsultations')->willReturn([]);
		$repository->expects($this->once())->method('getRecentConsultations')->with(60)->willReturn([]);
		$terms = $this->createMock(ConsultationTerms::class);
		$terms->method('bottlenecks')->willReturn(['bodies' => [['adviceAuthority' => 'Welstand', 'total' => 0, 'late' => 0, 'lateShare' => 0.0, 'flagged' => false]]]);

		$answer = (new AdviceRequestBoard(repository: $repository, terms: $terms, teams: $this->teams()))
			->board(user: $this->createMock(IUser::class), mayRead: null, coordinator: true);

		self::assertSame(expected: ['Welstand'], actual: array_column($answer['bodies'], 'adviceAuthority'));
		self::assertSame(expected: [], actual: $answer['bottlenecks']);
		self::assertFalse($answer['hasBottleneck']);
	}//end testACoordinatorWithoutAFlaggedBodyHasNoBottleneck()

	/**
	 * The inbox drops requests the reader may not read, and sorting on the deadline column keeps the nearest deadline order.
	 *
	 * @return void
	 */
	public function testTheInboxFiltersByReaderAndSortsOnTheDeadlineColumn(): void {
		$repository = $this->createMock(ConsultationRepository::class);
		$repository->method('getWaitingConsultations')->willReturn(
			[
				['id' => 'a', 'parentCase' => 'case-1', 'adviceAuthority' => 'Brandweer', 'subject' => 'A', 'latestResponseDate' => self::day(9)],
				['id' => 'b', 'parentCase' => 'case-2', 'adviceAuthority' => 'Brandweer', 'subject' => 'Z', 'latestResponseDate' => self::day(2)],
				['id' => 'c', 'parentCase' => 'case-3', 'adviceAuthority' => 'Brandweer', 'subject' => 'M', 'latestResponseDate' => self::day(1)],
			]
		);
		$repository->method('caseIdentifier')->willReturnCallback(static fn (string $caseId): string => 'Z-'.$caseId);

		$board = new AdviceRequestBoard(repository: $repository, terms: $this->createMock(ConsultationTerms::class), teams: $this->teams());
		$page  = $board->inbox(
			user: $this->createMock(IUser::class),
			mayRead: static fn (array $request): bool => $request['id'] !== 'c',
			query: ['orderField' => 'latestResponseDate', 'orderDirection' => 'desc']
		);

		self::assertSame(expected: 2, actual: $page['total']);
		self::assertSame(expected: ['a', 'b'], actual: array_column($page['results'], 'consultationId'), message: 'deadline order reversed, not subject order');
		self::assertSame(expected: ['Z-case-1', 'Z-case-2'], actual: array_column($page['results'], 'caseIdentifier'));
	}//end testTheInboxFiltersByReaderAndSortsOnTheDeadlineColumn()

	/**
	 * The reader's one team, Brandweer.
	 *
	 * @return PrimaryTeamServiceInterface
	 */
	private function teams(): PrimaryTeamServiceInterface {
		$teams = $this->createMock(PrimaryTeamServiceInterface::class);
		$teams->method('teamsOf')->willReturn([['groupId' => 'brandweer-group', 'name' => 'Brandweer']]);
		return $teams;
	}//end teams()
}//end class
