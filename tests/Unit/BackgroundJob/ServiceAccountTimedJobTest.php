<?php

/**
 * ServiceAccountTimedJob: the shared shell runs a job's work as the service account.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\BackgroundJob;

use OCA\Dossiq\BackgroundJob\ServiceAccountTimedJob;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\Dossiq\Tests\Support\MakesBackgroundServiceAccount;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;

/**
 * The work of a subclass runs once per run, as the configured account, and not at all without one.
 *
 * @covers \OCA\Dossiq\BackgroundJob\ServiceAccountTimedJob
 * @uses   \OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount
 * @uses   \OCA\Dossiq\Service\ServiceAccount\ServiceAccount
 */
final class ServiceAccountTimedJobTest extends TestCase {
	use MakesBackgroundServiceAccount;

	/**
	 * A job whose work records who was signed in when it ran.
	 *
	 * @param BackgroundServiceAccount $account The account to run as.
	 * @param array<int, ?string>      $seen    Receives the signed-in uid of each run.
	 * @param int                      $seconds The interval to set.
	 *
	 * @return ServiceAccountTimedJob The job.
	 */
	private function job(BackgroundServiceAccount $account, array &$seen, int $seconds = 600): ServiceAccountTimedJob {
		$test = $this;

		return new class($this->createStub(originalClassName: ITimeFactory::class), $account, $seconds, $seen, $test) extends ServiceAccountTimedJob {
			/**
			 * Build the job.
			 *
			 * @param ITimeFactory             $time    The time factory.
			 * @param BackgroundServiceAccount $account The account.
			 * @param int                      $seconds The interval.
			 * @param array<int, ?string>      $seen    Where the runs are noted.
			 * @param object                   $test    The test, asked who is signed in.
			 */
			public function __construct(
				ITimeFactory $time,
				BackgroundServiceAccount $account,
				int $seconds,
				private array &$seen,
				private readonly object $test
			) {
				parent::__construct(time: $time, serviceAccount: $account, intervalSeconds: $seconds);
			}//end __construct()

			/**
			 * Note who is signed in while the work runs.
			 *
			 * @return void
			 */
			protected function work(): void {
				$this->seen[] = $this->test->actingUid();
			}//end work()
		};
	}//end job()

	/**
	 * With the account available, the work runs once and as that account.
	 *
	 * @return void
	 */
	public function testTheWorkRunsOnceAsTheServiceAccount(): void {
		$seen = [];
		$job = $this->job(account: $this->backgroundAccount(), seen: $seen);

		$this->runJobOnce(job: $job);

		$this->assertSame(expected: ['dossiq-achtergrond'], actual: $seen);
		$this->assertNull(actual: $this->acting, message: 'The job left the service account signed in.');
	}//end testTheWorkRunsOnceAsTheServiceAccount()

	/**
	 * With no usable account the work does not run and the admins are told.
	 *
	 * @return void
	 */
	public function testNothingRunsWithoutAUsableAccount(): void {
		$this->configuredAccount = 'no-such-account';
		$seen = [];
		$job = $this->job(account: $this->backgroundAccount(), seen: $seen);

		$this->runJobOnce(job: $job);

		$this->assertSame(expected: [], actual: $seen);
		$this->assertGreaterThan(expected: 0, actual: $this->adminNotices);
	}//end testNothingRunsWithoutAUsableAccount()

	/**
	 * The interval the subclass asks for is the one the job is scheduled with.
	 *
	 * @return void
	 */
	public function testTheIntervalIsTheOneAskedFor(): void {
		$seen = [];
		$job = $this->job(account: $this->backgroundAccount(), seen: $seen, seconds: 1234);

		$this->assertSame(expected: 1234, actual: $job->getInterval());
	}//end testTheIntervalIsTheOneAskedFor()
}//end class
