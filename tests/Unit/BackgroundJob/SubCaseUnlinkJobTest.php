<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/deelzaak-support/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\BackgroundJob;

use OCA\Dossiq\BackgroundJob\SubCaseUnlinkJob;
use OCA\Dossiq\Kernel\Contracts\SubCaseServiceInterface;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\Dossiq\Service\ServiceAccount\ServiceAccountUnavailableException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * A large sub-case unlink runs outside the request, as the background service account (#793).
 */
class SubCaseUnlinkJobTest extends TestCase {

	/**
	 * The job's argument.
	 *
	 * @var array<string, string>
	 */
	private const ARGUMENT = ['parentCaseId' => 'parent-1', 'requestedBy' => 'anna'];

	/**
	 * The run detaches the parent's sub-cases inside the service account.
	 *
	 * @return void
	 */
	public function testTheRunDetachesTheSubCasesAsTheServiceAccount(): void {
		$subCases = $this->createMock(SubCaseServiceInterface::class);
		$subCases->expects($this->once())->method('unlinkSubCases')->with('parent-1')
			->willReturn(['unlinked' => 30, 'failed' => 0, 'total' => 30, 'complete' => true]);
		$account = $this->createMock(BackgroundServiceAccount::class);
		$account->expects($this->once())->method('runAs')->willReturnCallback(static fn (callable $operation): mixed => $operation());
		$jobs = $this->createMock(IJobList::class);
		$jobs->expects($this->never())->method('add');

		$this->runJob(job: $this->job(subCases: $subCases, jobs: $jobs, account: $account), argument: self::ARGUMENT);
	}//end testTheRunDetachesTheSubCasesAsTheServiceAccount()

	/**
	 * Without the service account nothing is written and the same argument is queued again.
	 *
	 * @return void
	 */
	public function testWithoutTheServiceAccountTheUnlinkWaits(): void {
		$subCases = $this->createMock(SubCaseServiceInterface::class);
		$subCases->expects($this->never())->method('unlinkSubCases');
		$account = $this->createMock(BackgroundServiceAccount::class);
		$account->method('runAs')->willThrowException(new ServiceAccountUnavailableException('no account'));
		$jobs = $this->createMock(IJobList::class);
		$jobs->expects($this->once())->method('add')->with(SubCaseUnlinkJob::class, self::ARGUMENT);

		$this->runJob(job: $this->job(subCases: $subCases, jobs: $jobs, account: $account), argument: self::ARGUMENT);
	}//end testWithoutTheServiceAccountTheUnlinkWaits()

	/**
	 * An argument without a parent does nothing.
	 *
	 * @return void
	 */
	public function testAnArgumentWithoutAParentDoesNothing(): void {
		$account = $this->createMock(BackgroundServiceAccount::class);
		$account->expects($this->never())->method('runAs');

		$this->runJob(
			job: $this->job(subCases: $this->createMock(SubCaseServiceInterface::class), jobs: $this->createMock(IJobList::class), account: $account),
			argument: []
		);
	}//end testAnArgumentWithoutAParentDoesNothing()

	/**
	 * The job.
	 *
	 * @param SubCaseServiceInterface  $subCases The sub-case service.
	 * @param IJobList                 $jobs     The job list.
	 * @param BackgroundServiceAccount $account  The service account.
	 *
	 * @return SubCaseUnlinkJob The job.
	 */
	private function job(SubCaseServiceInterface $subCases, IJobList $jobs, BackgroundServiceAccount $account): SubCaseUnlinkJob {
		return new SubCaseUnlinkJob(
			time: $this->createMock(ITimeFactory::class),
			subCases: $subCases,
			jobList: $jobs,
			logger: $this->createMock(LoggerInterface::class),
			serviceAccount: $account
		);
	}//end job()

	/**
	 * Run the job's protected run().
	 *
	 * @param SubCaseUnlinkJob     $job      The job.
	 * @param array<string, mixed> $argument The argument.
	 *
	 * @return void
	 */
	private function runJob(SubCaseUnlinkJob $job, array $argument): void {
		(new ReflectionMethod($job, 'run'))->invoke($job, $argument);
	}//end runJob()
}//end class
