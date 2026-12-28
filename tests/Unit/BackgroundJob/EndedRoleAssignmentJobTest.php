<?php

/**
 * EndedRoleAssignmentJob tests.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\BackgroundJob;

use DateTime;
use OCA\Dossiq\BackgroundJob\EndedRoleAssignmentJob;
use OCA\Dossiq\BackgroundJob\RoleHandoverJob;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\Dossiq\Service\SettingsService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * The daily sweep queues the handover of every role whose assignment ended yesterday.
 */
#[UsesClass(\OCA\Dossiq\Service\Mandate\EndedRoleAssignments::class)]
#[UsesClass(\OCA\Dossiq\Service\Mandate\DayRange::class)]
#[CoversClass(\OCA\Dossiq\BackgroundJob\EndedRoleAssignmentJob::class)]
class EndedRoleAssignmentJobTest extends TestCase {

	/**
	 * The job, with a clock at 27 December 2026 and a service account that answers or fails.
	 *
	 * @param BackgroundServiceAccount $account The service account.
	 * @param IJobList                 $jobList The job list.
	 * @param LoggerInterface          $logger  The logger.
	 * @param SettingsService|null     $settings The settings, holding the last day swept; none swept yet when omitted.
	 *
	 * @return EndedRoleAssignmentJob The job.
	 */
	private function job(BackgroundServiceAccount $account, IJobList $jobList, LoggerInterface $logger, ?SettingsService $settings = null): EndedRoleAssignmentJob {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturnCallback(
			static fn (string $when = 'now'): DateTime => (new DateTime('2026-12-27 10:00:00'))->modify($when === 'yesterday' ? '-1 day' : '+0 days')
		);

		return new EndedRoleAssignmentJob(
			time: $time,
			serviceAccount: $account,
			settings: ($settings ?? $this->createMock(SettingsService::class)),
			jobList: $jobList,
			logger: $logger
		);
	}//end job()

	/**
	 * The roles the sweep finds for yesterday each get a handover, and the job runs daily.
	 *
	 * @return void
	 */
	public function testEachRoleThatEndedYesterdayIsHandedOver(): void {
		$account = $this->createMock(BackgroundServiceAccount::class);
		$account->method('runAs')->willReturn(['rol-manager', 'rol-hoofd-vv']);
		$queued  = [];
		$jobList = $this->createMock(IJobList::class);
		$jobList->method('add')->willReturnCallback(
			static function (string $job, mixed $argument) use (&$queued): void {
				$queued[] = [$job, $argument];
			}
		);

		$job = $this->job(account: $account, jobList: $jobList, logger: $this->createMock(LoggerInterface::class));
		(new ReflectionMethod(objectOrMethod: $job, method: 'run'))->invoke($job, null);

		self::assertSame(
			expected: [[RoleHandoverJob::class, ['roleId' => 'rol-manager']], [RoleHandoverJob::class, ['roleId' => 'rol-hoofd-vv']]],
			actual: $queued
		);
		self::assertSame(expected: 86400, actual: $job->getInterval());
	}//end testEachRoleThatEndedYesterdayIsHandedOver()

	/**
	 * Settings that remember the last day swept, and record what the sweep writes.
	 *
	 * @param string             $lastSwept The last day swept, Y-m-d, or '' for none.
	 * @param array<string>|null $written   Receives the day the sweep stores.
	 *
	 * @return SettingsService The settings.
	 */
	private function settingsSweptUntil(string $lastSwept, ?array &$written = null): SettingsService {
		$written  = [];
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ($key === 'ended_assignment_swept_until' ? $lastSwept : $default)
		);
		$settings->method('setConfigValue')->willReturnCallback(
			static function (string $key, string $value) use (&$written): void {
				$written[$key] = $value;
			}
		);

		return $settings;
	}//end settingsSweptUntil()

	/**
	 * A sweep that follows a skipped night starts the day after the last one swept, and a failed one stays where it was.
	 *
	 * @return void
	 */
	public function testASkippedNightIsCaughtUpFromTheLastSweptDay(): void {
		$account = $this->createMock(BackgroundServiceAccount::class);
		$account->method('runAs')->willThrowException(new RuntimeException('down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Dossiq ended-assignment sweep failed: down',
			['app' => 'dossiq', 'day' => '2026-12-26', 'firstDay' => '2026-12-24']
		);

		$written = [];
		$job     = $this->job(
			account: $account,
			jobList: $this->createMock(IJobList::class),
			logger: $logger,
			settings: $this->settingsSweptUntil(lastSwept: '2026-12-23', written: $written)
		);
		(new ReflectionMethod(objectOrMethod: $job, method: 'run'))->invoke($job, null);

		self::assertSame(expected: [], actual: $written, message: 'a failed sweep keeps the last swept day');
	}//end testASkippedNightIsCaughtUpFromTheLastSweptDay()

	/**
	 * A day already swept is not swept again, and the sweep stores yesterday once it has queued.
	 *
	 * @return void
	 */
	public function testADaySweptYesterdayIsSweptOnce(): void {
		$account = $this->createMock(BackgroundServiceAccount::class);
		$account->method('runAs')->willThrowException(new RuntimeException('down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Dossiq ended-assignment sweep failed: down',
			['app' => 'dossiq', 'day' => '2026-12-26', 'firstDay' => '2026-12-26']
		);

		$job = $this->job(
			account: $account,
			jobList: $this->createMock(IJobList::class),
			logger: $logger,
			settings: $this->settingsSweptUntil(lastSwept: '2026-12-25')
		);
		(new ReflectionMethod(objectOrMethod: $job, method: 'run'))->invoke($job, null);

		$written = [];
		$okAccount = $this->createMock(BackgroundServiceAccount::class);
		$okAccount->method('runAs')->willReturn([]);
		$okJob = $this->job(
			account: $okAccount,
			jobList: $this->createMock(IJobList::class),
			logger: $this->createMock(LoggerInterface::class),
			settings: $this->settingsSweptUntil(lastSwept: '2026-12-25', written: $written)
		);
		(new ReflectionMethod(objectOrMethod: $okJob, method: 'run'))->invoke($okJob, null);

		self::assertSame(expected: ['ended_assignment_swept_until' => '2026-12-26'], actual: $written);
	}//end testADaySweptYesterdayIsSweptOnce()

	/**
	 * A first run, an unreadable stored day and a stored day long ago start at yesterday or at the catch-up limit.
	 *
	 * @return void
	 */
	public function testAFirstRunAndAStaleDayAreBounded(): void {
		$cases = [
			'first run'   => ['', '2026-12-26'],
			'garbage'     => ['not a day', '2026-12-26'],
			'in the future' => ['2026-12-30', '2026-12-26'],
			'long ago'    => ['2025-01-01', '2026-11-26'],
		];

		foreach ($cases as $name => [$lastSwept, $expectedFirst]) {
			$account = $this->createMock(BackgroundServiceAccount::class);
			$account->method('runAs')->willThrowException(new RuntimeException('down'));
			$logger = $this->createMock(LoggerInterface::class);
			$logger->expects($this->once())->method('error')->with(
				'Dossiq ended-assignment sweep failed: down',
				['app' => 'dossiq', 'day' => '2026-12-26', 'firstDay' => $expectedFirst]
			);

			$job = $this->job(
				account: $account,
				jobList: $this->createMock(IJobList::class),
				logger: $logger,
				settings: $this->settingsSweptUntil(lastSwept: $lastSwept)
			);
			(new ReflectionMethod(objectOrMethod: $job, method: 'run'))->invoke($job, null);
		}
	}//end testAFirstRunAndAStaleDayAreBounded()

	/**
	 * A sweep that cannot read logs the day it missed and queues nothing.
	 *
	 * @return void
	 */
	public function testASweepThatCannotReadQueuesNothing(): void {
		$account = $this->createMock(BackgroundServiceAccount::class);
		$account->method('runAs')->willThrowException(new RuntimeException('no service account'));
		$jobList = $this->createMock(IJobList::class);
		$jobList->expects($this->never())->method('add');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Dossiq ended-assignment sweep failed: no service account',
			['app' => 'dossiq', 'day' => '2026-12-26', 'firstDay' => '2026-12-26']
		);

		$job = $this->job(account: $account, jobList: $jobList, logger: $logger);
		(new ReflectionMethod(objectOrMethod: $job, method: 'run'))->invoke($job, null);
	}//end testASweepThatCannotReadQueuesNothing()
}//end class
