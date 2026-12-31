<?php

/**
 * AcknowledgementDispatchJob without OpenRegister's system scope.
 *
 * When no object service with runAsSystem() is there, the job still runs its
 * work, as it is, instead of dropping the acknowledgement.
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
 * @link https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/burger-notifications/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\BackgroundJob;

use OCA\Dossiq\BackgroundJob\AcknowledgementDispatchJob;
use OCA\Dossiq\Kernel\Contracts\AcknowledgementServiceInterface;
use OCA\Dossiq\Service\SettingsService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\Dossiq\BackgroundJob\AcknowledgementDispatchJob::class)]
class AcknowledgementDispatchJobWithoutOpenRegisterTest extends TestCase {

	/**
	 * The job over an acknowledgement double and the given object service.
	 *
	 * @param AcknowledgementServiceInterface $acknowledgement The acknowledgement double.
	 * @param object|null                     $objectService   What getObjectService() answers.
	 *
	 * @return AcknowledgementDispatchJob The job.
	 */
	private function job(AcknowledgementServiceInterface $acknowledgement, ?object $objectService): AcknowledgementDispatchJob {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);

		return new AcknowledgementDispatchJob(
			$this->createMock(ITimeFactory::class),
			$acknowledgement,
			$this->createMock(IJobList::class),
			new NullLogger(),
			$settings,
			$this->createMock(IUserSession::class),
		);
	}//end job()

	/**
	 * Run the job once with an argument.
	 *
	 * @param AcknowledgementDispatchJob $job      The job.
	 * @param mixed                      $argument The job argument.
	 *
	 * @return void
	 */
	private function runOnce(AcknowledgementDispatchJob $job, mixed $argument): void {
		(new \ReflectionMethod($job, 'run'))->invoke($job, $argument);
	}//end runOnce()

	/**
	 * Without an object service the acknowledgement is still delivered, once.
	 *
	 * @return void
	 */
	public function testWithoutAnObjectServiceTheWorkRunsAsItIs(): void {
		$acknowledgement = $this->createMock(AcknowledgementServiceInterface::class);
		$acknowledgement->expects($this->once())->method('acknowledge')->with('case-1', 2);

		$this->runOnce(job: $this->job(acknowledgement: $acknowledgement, objectService: null), argument: ['caseId' => 'case-1', 'attempt' => 2]);
	}//end testWithoutAnObjectServiceTheWorkRunsAsItIs()

	/**
	 * An object service without runAsSystem() is passed by: the work runs as it is.
	 *
	 * @return void
	 */
	public function testAnObjectServiceWithoutASystemScopeIsPassedBy(): void {
		$acknowledgement = $this->createMock(AcknowledgementServiceInterface::class);
		$acknowledgement->expects($this->once())->method('acknowledge')->with('case-2', 1);

		$this->runOnce(job: $this->job(acknowledgement: $acknowledgement, objectService: new \stdClass()), argument: ['caseId' => 'case-2']);
	}//end testAnObjectServiceWithoutASystemScopeIsPassedBy()
}//end class
