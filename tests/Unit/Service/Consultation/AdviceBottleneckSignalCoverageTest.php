<?php

/**
 * Dossiq AdviceBottleneckSignalCoverageTest.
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
use OCA\Dossiq\Service\Advice\ConsultationTaskListing;
use OCA\Dossiq\Service\Cases\CaseRebindGate;
use OCA\Dossiq\Service\Consultation\AdviceBottleneckNotice;
use OCA\Dossiq\Service\Consultation\AdviceBottleneckSignal;
use OCA\Dossiq\Service\Consultation\ConsultationRepository;
use OCA\Dossiq\Service\Consultation\ConsultationTerms;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\FlowTimerEngine;
use OCP\IAppConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\Notification\IManager as INotificationManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The bottleneck signal's own figures, its daily timer and a corrupt memory of the last run.
 *
 * @spec openspec/specs/consultation-management/spec.md#requirement-advisory-bodies-past-the-bottleneck-threshold-are-flagged
 */
#[CoversClass(AdviceBottleneckSignal::class)]
#[CoversClass(AdviceBottleneckNotice::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Dossiq\Service\Consultation\AdviceRequestBoard::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Dossiq\Service\Support\FlowTimerEngine::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Dossiq\Service\Term\DayCount::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Dossiq\Service\Consultation\AdviceBodyTallies::class)]
class AdviceBottleneckSignalCoverageTest extends TestCase {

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
	 * Without a task listing the figures come from the stored rows: the report is asked over the current window only, and the earlier window gives the previous average.
	 *
	 * @return void
	 */
	public function testSignalsReadTheRepositoryWithoutATaskListing(): void {
		$recent  = ['adviceAuthority' => 'Brandweer', 'createdAt' => self::day(-6), 'closedAt' => self::day(-1), 'latestResponseDate' => self::day(-3)];
		$earlier = ['adviceAuthority' => 'Brandweer', 'createdAt' => self::day(-45), 'closedAt' => self::day(-43)];

		$repository = $this->createMock(ConsultationRepository::class);
		$repository->expects($this->once())->method('getRecentConsultations')->with(60)->willReturn([$recent, $earlier]);
		$repository->expects($this->once())->method('getWaitingConsultations')->willReturn(
			[
				['adviceAuthority' => 'Brandweer', 'latestResponseDate' => self::day(-2)],
				['adviceAuthority' => 'Brandweer', 'latestResponseDate' => self::day(-8)],
				['adviceAuthority' => 'Brandweer', 'latestResponseDate' => ''],
			]
		);
		$terms = $this->createMock(ConsultationTerms::class);
		$terms->expects($this->once())->method('bottlenecks')->with([$recent])->willReturn(
			['bodies' => [['adviceAuthority' => 'Brandweer', 'total' => 1, 'late' => 1, 'lateShare' => 1.0, 'flagged' => true]]]
		);

		$signal = $this->signal(repository: $repository, terms: $terms);

		self::assertSame(
			expected: [['adviceAuthority' => 'Brandweer', 'overdue' => 2, 'averageDays' => 5.0, 'previousAverageDays' => 2.0, 'rising' => true]],
			actual: $signal->signals()
		);
	}//end testSignalsReadTheRepositoryWithoutATaskListing()

	/**
	 * With a task listing that answers, the stored rows are not read.
	 *
	 * @return void
	 */
	public function testSignalsPreferTheTaskListing(): void {
		$repository = $this->createMock(ConsultationRepository::class);
		$repository->expects($this->never())->method('getRecentConsultations');
		$repository->expects($this->never())->method('getWaitingConsultations');
		$tasks = $this->createMock(ConsultationTaskListing::class);
		$tasks->expects($this->once())->method('recent')->with(60)->willReturn([]);
		$tasks->expects($this->once())->method('waiting')->willReturn([]);
		$terms = $this->createMock(ConsultationTerms::class);
		$terms->method('bottlenecks')->with([])->willReturn(
			['bodies' => [['adviceAuthority' => 'Welstand', 'total' => 0, 'late' => 0, 'lateShare' => 0.0, 'flagged' => false]]]
		);

		self::assertSame(expected: [], actual: $this->signal(repository: $repository, terms: $terms, tasks: $tasks)->signals());
	}//end testSignalsPreferTheTaskListing()

	/**
	 * A stored memory that is not a JSON list counts as no body signalled before, so every flagged body is told again.
	 *
	 * @return void
	 */
	public function testACorruptMemoryOfTheLastRunSignalsEveryBody(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('"Brandweer"');
		$appConfig->expects($this->once())->method('setValueString')->with('dossiq', AdviceBottleneckSignal::SIGNALLED_KEY, '["Brandweer"]');
		$notice = $this->createMock(AdviceBottleneckNotice::class);
		$notice->expects($this->once())->method('tellCoordinators')->with([['adviceAuthority' => 'Brandweer']]);

		$signal = $this->getMockBuilder(AdviceBottleneckSignal::class)
			->setConstructorArgs(
				[
					$this->createMock(ConsultationRepository::class),
					$this->createMock(ConsultationTerms::class),
					$this->createMock(SettingsService::class),
					$notice,
					$appConfig,
					$this->createMock(LoggerInterface::class),
				]
			)
			->onlyMethods(['signals'])
			->getMock();
		$signal->method('signals')->willReturn([['adviceAuthority' => 'Brandweer']]);

		self::assertSame(expected: 1, actual: $signal->run());
	}//end testACorruptMemoryOfTheLastRunSignalsEveryBody()

	/**
	 * Arming cancels the earlier timer and arms one calendar day from midnight, escalating on breach.
	 *
	 * @return void
	 */
	public function testArmReplacesTheDailyTimer(): void {
		$engine = $this->engine();
		$result = $this->signal(engine: $engine)->arm();

		self::assertSame(expected: FlowTimerEngine::ARMED, actual: $result);
		self::assertSame(expected: [AdviceBottleneckSignal::SUBJECT], actual: $engine->cancelled);
		self::assertCount(1, $engine->armed);
		$config = $engine->armed[0];
		self::assertSame(expected: 'object', actual: $config['subjectType']);
		self::assertSame(expected: AdviceBottleneckSignal::SUBJECT, actual: $config['subjectUuid']);
		self::assertSame(expected: 'dossiq', actual: $config['appId']);
		self::assertSame(expected: ['value' => 1, 'unit' => 'calendarDays'], actual: $config['sla']);
		self::assertSame(expected: 'slaBreached', actual: $config['escalationRules'][0]['trigger']);
		self::assertSame(expected: 'advies-knelpunt', actual: $config['escalationRules'][0]['message']);
		self::assertSame(expected: 'advice_bottleneck_check', actual: $config['anchorEvent']);
		self::assertSame(expected: (new DateTimeImmutable('today'))->format('c'), actual: $config['anchorEventAt']->format('c'));
		self::assertSame(expected: ['source' => AdviceBottleneckSignal::METADATA_SOURCE], actual: $config['metadata']);
	}//end testArmReplacesTheDailyTimer()

	/**
	 * When the earlier timer cannot be cancelled no second one is armed.
	 *
	 * @return void
	 */
	public function testARefusedCancelArmsNothing(): void {
		$engine = $this->engine(refuseCancel: true);

		self::assertSame(expected: FlowTimerEngine::UNAVAILABLE, actual: $this->signal(engine: $engine)->arm());
		self::assertSame(expected: [], actual: $engine->armed);
	}//end testARefusedCancelArmsNothing()

	/**
	 * Without the engine the timer is unavailable.
	 *
	 * @return void
	 */
	public function testWithoutTheEngineArmIsUnavailable(): void {
		self::assertSame(expected: FlowTimerEngine::UNAVAILABLE, actual: $this->signal()->arm());
	}//end testWithoutTheEngineArmIsUnavailable()

	/**
	 * A notification that cannot be sent is logged and the other coordinators are still told.
	 *
	 * @return void
	 */
	public function testANotificationThatFailsIsLoggedAndTheRunGoesOn(): void {
		$group = $this->createMock(IGroup::class);
		$group->method('getUsers')->willReturn([$this->user(uid: 'coord-a'), $this->user(uid: 'coord-b')]);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->with(CaseRebindGate::COORDINATOR_GROUP)->willReturn($group);
		$notifications = $this->createMock(INotificationManager::class);
		$notifications->expects($this->exactly(2))->method('createNotification')->willThrowException(new RuntimeException('down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logged = [];
		$logger->expects($this->exactly(2))->method('warning')->willReturnCallback(
			static function (string $message, array $context) use (&$logged): void {
				$logged[] = $context;
			}
		);

		(new AdviceBottleneckNotice(groups: $groups, notifications: $notifications, logger: $logger))
			->tellCoordinators(signals: [['adviceAuthority' => 'Brandweer']]);

		self::assertSame(
			expected: [
				['user' => 'coord-a', 'body' => 'Brandweer', 'error' => 'down'],
				['user' => 'coord-b', 'body' => 'Brandweer', 'error' => 'down'],
			],
			actual: $logged
		);
	}//end testANotificationThatFailsIsLoggedAndTheRunGoesOn()

	/**
	 * A user with the given uid.
	 *
	 * @param string $uid The uid.
	 *
	 * @return IUser
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return $user;
	}//end user()

	/**
	 * The signal under test.
	 *
	 * @param ConsultationRepository|null  $repository The stored requests.
	 * @param ConsultationTerms|null       $terms      The terms.
	 * @param ConsultationTaskListing|null $tasks      The task listing.
	 * @param object|null                  $engine     The flow timer engine, null when absent.
	 *
	 * @return AdviceBottleneckSignal
	 */
	private function signal(
		?ConsultationRepository $repository=null,
		?ConsultationTerms $terms=null,
		?ConsultationTaskListing $tasks=null,
		?object $engine=null
	): AdviceBottleneckSignal {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getOpenRegisterClass')->with(FlowTimerEngine::ENGINE_CLASS)->willReturn($engine);

		return new AdviceBottleneckSignal(
			repository: ($repository ?? $this->createMock(ConsultationRepository::class)),
			terms: ($terms ?? $this->createMock(ConsultationTerms::class)),
			settingsService: $settings,
			notice: $this->createMock(AdviceBottleneckNotice::class),
			appConfig: $this->createMock(IAppConfig::class),
			logger: $this->createMock(LoggerInterface::class),
			tasks: $tasks
		);
	}//end signal()

	/**
	 * A flow timer engine that records what it cancels and arms.
	 *
	 * @param bool $refuseCancel Whether cancelling throws.
	 *
	 * @return object
	 */
	private function engine(bool $refuseCancel=false): object {
		return new class($refuseCancel) {

			/**
			 * The subjects cancelled.
			 *
			 * @var array<int, string>
			 */
			public array $cancelled = [];

			/**
			 * The configs armed.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $armed = [];

			/**
			 * Constructor.
			 *
			 * @param bool $refuseCancel Whether cancelling throws.
			 */
			public function __construct(private readonly bool $refuseCancel) {
			}//end __construct()

			/**
			 * Cancel a subject's timers.
			 *
			 * @param object $subject The subject.
			 * @param object $change  Why.
			 *
			 * @return void
			 */
			public function cancelForSubject(object $subject, object $change): void {
				if ($this->refuseCancel === true) {
					throw new RuntimeException('refused');
				}

				$this->cancelled[] = $subject->uuid;
			}//end cancelForSubject()

			/**
			 * Arm a timer.
			 *
			 * @param array<string, mixed> $config The config.
			 * @param mixed                $actor  The actor.
			 *
			 * @return void
			 */
			public function arm(array $config, mixed $actor): void {
				$this->armed[] = $config;
			}//end arm()
		};
	}//end engine()
}//end class
