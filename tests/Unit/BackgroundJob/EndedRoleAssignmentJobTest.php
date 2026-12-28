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
#[CoversClass(\OCA\Dossiq\BackgroundJob\EndedRoleAssignmentJob::class)]
#[UsesClass(\OCA\Dossiq\Service\Mandate\EndedRoleAssignments::class)]
class EndedRoleAssignmentJobTest extends TestCase {

	/**
	 * The job, with a clock at 27 December 2026 and a service account that answers or fails.
	 *
	 * @param BackgroundServiceAccount $account The service account.
	 * @param IJobList                 $jobList The job list.
	 * @param LoggerInterface          $logger  The logger.
	 *
	 * @return EndedRoleAssignmentJob The job.
	 */
	private function job(BackgroundServiceAccount $account, IJobList $jobList, LoggerInterface $logger): EndedRoleAssignmentJob {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturnCallback(
			static fn (string $when = 'now'): DateTime => (new DateTime('2026-12-27 10:00:00'))->modify($when === 'yesterday' ? '-1 day' : '+0 days')
		);

		return new EndedRoleAssignmentJob(
			time: $time,
			serviceAccount: $account,
			settings: $this->createMock(SettingsService::class),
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
			['app' => 'dossiq', 'day' => '2026-12-26']
		);

		$job = $this->job(account: $account, jobList: $jobList, logger: $logger);
		(new ReflectionMethod(objectOrMethod: $job, method: 'run'))->invoke($job, null);
	}//end testASweepThatCannotReadQueuesNothing()
}//end class
