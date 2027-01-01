<?php

/**
 * A pause that ends early gives the unused days back, on the case and on the engine.
 *
 * Pins the scenario "Pause and resume keep both clocks equal": a 56-day term
 * started 1 June ends 27 July, a 14-day pause credits it to 10 August, and an
 * answer after 7 days pulls the end back to 3 August while the engine timer is
 * told to resume, so its own projection lands on that same date.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/termijnbewaking-op-engine-timers/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Dossiq\Service\DeadlinePauseService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\ResolvesSchemaStore;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Term\DayCount;
use OCA\Dossiq\Service\Term\TermDefinitions;
use OCA\Dossiq\Service\Term\TermInstanceStore;
use OCA\Dossiq\Service\Term\TermStarts;
use OCA\Dossiq\Service\TermService;
use OCA\Dossiq\Service\TermTimerService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(DeadlinePauseService::class)]
#[UsesClass(TermService::class)]
#[UsesClass(DayCount::class)]
#[UsesClass(TermDefinitions::class)]
#[UsesClass(TermInstanceStore::class)]
#[UsesClass(TermStarts::class)]
#[UsesTrait(ResolvesSchemaStore::class)]
#[UsesTrait(SearchesObjects::class)]
class TermPauseResumeKeepsBothClocksEqualTest extends TestCase {

	/**
	 * The store the services write through.
	 *
	 * @var FakeTermijnStore
	 */
	private FakeTermijnStore $objects;

	/**
	 * Build the store and a term service over it.
	 *
	 * @return TermService
	 */
	private function termService(): TermService {
		$this->objects = new FakeTermijnStore();
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => 'dossiq',
				'termijn_instance_schema' => 'deadlineInstance',
				'termijn_gebeurtenis_schema' => 'termijnGebeurtenis',
				default => '',
			}
		);

		return new TermService(settingsService: $settings, logger: new NullLogger());
	}//end termService()

	/**
	 * A 14-day pause answered after 7 days ends the term on 3 August, and the engine resumes.
	 *
	 * @return void
	 */
	public function testAnEarlyAnswerPullsTheEndBackAndResumesTheEngine(): void {
		$terms = $this->termService();
		$row = $this->objects->seed(
			'deadlineInstance',
			[
				'case'            => 'case-1',
				'status'          => 'paused',
				'endDateCurrent'  => '2026-08-10',
				'pauzeStartDatum' => '2026-06-20',
				'pauzeDuurDagen'  => 14,
			]
		);
		$id = (string)$row['id'];
		$resumed = [];
		$timers = $this->createMock(TermTimerService::class);
		$timers->method('rollTermEndFor')->willReturnArgument(0);
		$timers->expects(self::once())->method('resumeBeslistermijn')->willReturnCallback(
			static function (array $instance, string $reason) use (&$resumed): bool {
				$resumed[] = $instance['id'];
				return true;
			}
		);

		$result = (new DeadlinePauseService(termService: $terms, timerService: $timers))->resumeAfterPauze(
			termInstanceId: $id,
			aanvullingDatum: new DateTimeImmutable('2026-06-27'),
		);

		self::assertSame('2026-08-03', $result['endDateCurrent'], 'the case data ends on 3 August');
		self::assertSame([$id], $resumed, 'the engine timer was told to resume that instance');
		$events = array_values($this->objects->store['termijnGebeurtenis'] ?? []);
		self::assertCount(1, $events);
		self::assertSame('hervat', $events[0]['type']);
		self::assertSame(-7, $events[0]['daysImpact'], 'the 7 unused days are given back');
	}//end testAnEarlyAnswerPullsTheEndBackAndResumesTheEngine()
}//end class
