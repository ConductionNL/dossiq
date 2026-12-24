<?php

/**
 * Tests for RoleHandoverJob.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\BackgroundJob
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
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-follows-the-mandate-holders
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\BackgroundJob;

use OCA\Dossiq\BackgroundJob\RoleHandoverJob;
use OCA\Dossiq\Service\Mandate\MandateDecisionPools;
use OCA\Dossiq\Tests\Support\MakesBackgroundServiceAccount;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The handover runs as the service account, and waits for one when there is none.
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-follows-the-mandate-holders
 *
 * @uses \OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount
 * @uses \OCA\Dossiq\Service\ServiceAccount\ServiceAccount
 */
class RoleHandoverJobTest extends TestCase {
	use MakesBackgroundServiceAccount;

	/**
	 * The acting uid of every refresh asked.
	 *
	 * @var array<int, string|null>
	 */
	private array $handovers = [];

	/**
	 * Whether the refresh fails.
	 *
	 * @var bool
	 */
	private bool $failing = false;

	/**
	 * Every job the run queued: [class, argument].
	 *
	 * @var array<int, array{0: string, 1: mixed}>
	 */
	private array $queued = [];

	/**
	 * Every error the run logged.
	 *
	 * @var array<int, string>
	 */
	private array $errors = [];

	/**
	 * The logger, recording errors.
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	/**
	 * Build the recording logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->logger->method('error')->willReturnCallback(
			function (string $message): void {
				$this->errors[] = $message;
			}
		);
	}//end setUp()

	/**
	 * The job over a recording refresh and job list.
	 *
	 * @return RoleHandoverJob
	 */
	private function job(): RoleHandoverJob {
		$escalations = $this->createMock(MandateDecisionPools::class);
		$escalations->method('refresh')->willReturnCallback(
			function (): int {
				if ($this->failing === true) {
					throw new RuntimeException('the mandate register could not be read');
				}

				$this->handovers[] = $this->actingUid();
				return 1;
			}
		);
		$jobList = $this->createMock(IJobList::class);
		$jobList->method('add')->willReturnCallback(
			function (string $job, mixed $argument): void {
				$this->queued[] = [$job, $argument];
			}
		);

		return $this->buildWith(
			RoleHandoverJob::class,
			[
				'time' => $this->createMock(ITimeFactory::class),
				'serviceAccount' => $this->backgroundAccount(),
				'handover' => $escalations,
				'jobList' => $jobList,
				'logger' => $this->logger,
			]
		);
	}//end job()

	/**
	 * The open decisions are refreshed as the service account.
	 *
	 * @return void
	 */
	public function testTheHandoverRunsAsTheServiceAccount(): void {
		$this->runJobOnce(job: $this->job(), argument: ['roleId' => ' rol-manager ']);

		self::assertSame(['dossiq-achtergrond'], $this->handovers);
		self::assertSame([], $this->queued);
	}//end testTheHandoverRunsAsTheServiceAccount()

	/**
	 * Without an account nothing is handed over and the argument is queued again.
	 *
	 * @return void
	 */
	public function testWithoutAnAccountTheJobWaits(): void {
		$this->configuredAccount = '';

		$this->runJobOnce(job: $this->job(), argument: ['roleId' => 'rol-manager']);

		self::assertSame([], $this->handovers);
		self::assertSame([[RoleHandoverJob::class, ['roleId' => 'rol-manager']]], $this->queued);
	}//end testWithoutAnAccountTheJobWaits()

	/**
	 * A refresh that cannot read is logged, not retried in a loop and not reported as done.
	 *
	 * @return void
	 */
	public function testAnUnreadableHandoverIsLogged(): void {
		$this->failing = true;
		$this->runJobOnce(job: $this->job(), argument: ['roleId' => 'rol-manager']);

		self::assertSame(['Dossiq role handover failed: the mandate register could not be read'], $this->errors);
		self::assertSame([], $this->queued);
	}//end testAnUnreadableHandoverIsLogged()

	/**
	 * A job naming no role does nothing.
	 *
	 * @return void
	 */
	public function testAJobNamingNoRoleDoesNothing(): void {
		$this->runJobOnce(job: $this->job(), argument: []);
		$this->runJobOnce(job: $this->job(), argument: 'rol-manager');

		self::assertSame([], $this->handovers);
		self::assertSame([], $this->queued);
	}//end testAJobNamingNoRoleDoesNothing()
}//end class
