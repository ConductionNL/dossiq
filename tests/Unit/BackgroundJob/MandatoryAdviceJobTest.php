<?php

/**
 * The job that places a received case's mandatory advice requests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\BackgroundJob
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
 * @spec openspec/specs/consultation-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\BackgroundJob;

use DateTimeImmutable;
use OCA\Dossiq\BackgroundJob\MandatoryAdviceJob;
use OCA\Dossiq\Kernel\Contracts\MandatoryAdviceRequestsInterface;
use OCA\Dossiq\Service\SettingsService;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * Unit tests for MandatoryAdviceJob.
 */
#[CoversClass(\OCA\Dossiq\BackgroundJob\MandatoryAdviceJob::class)]
class MandatoryAdviceJobTest extends TestCase {

	/**
	 * Whether the object service ran the work as the system.
	 *
	 * @var bool
	 */
	private bool $ranAsSystem = false;

	/**
	 * Run the job's work with one argument.
	 *
	 * @param MandatoryAdviceRequestsInterface $requests The placing.
	 * @param LoggerInterface                  $logger   The logger.
	 * @param mixed                            $argument The queued argument.
	 *
	 * @return void
	 */
	private function runJob(MandatoryAdviceRequestsInterface $requests, LoggerInterface $logger, mixed $argument): void {
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('now')->willReturn(new DateTimeImmutable('2026-12-07T10:00:00Z'));

		$objectService = new class($this->ranAsSystem) {
			/**
			 * Constructor.
			 *
			 * @param bool $ran Set when the work runs as the system.
			 */
			public function __construct(private bool &$ran) {
			}//end __construct()

			/**
			 * Run as the system.
			 *
			 * @param callable $operation The work.
			 *
			 * @return mixed What it answers.
			 */
			public function runAsSystem(callable $operation): mixed {
				$this->ran = true;

				return $operation();
			}//end runAsSystem()
		};
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);

		$job = new MandatoryAdviceJob(time: $time, requests: $requests, settings: $settings, logger: $logger);
		(new ReflectionMethod(objectOrMethod: $job, method: 'run'))->invoke($job, $argument);
	}//end runJob()

	/**
	 * The requests are placed as the system, for the named case and type, from the clock's today.
	 *
	 * @return void
	 */
	public function testTheRequestsArePlacedAsTheSystem(): void {
		$requests = $this->createMock(originalClassName: MandatoryAdviceRequestsInterface::class);
		$requests->expects($this->once())->method('placeFor')
			->with('case-1', 'ct-1', new DateTimeImmutable('2026-12-07T10:00:00Z'))
			->willReturn(['Brandveiligheid']);

		$this->runJob(
			requests: $requests,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			argument: ['caseId' => 'case-1', 'caseTypeId' => 'ct-1']
		);

		self::assertTrue(condition: $this->ranAsSystem);
	}//end testTheRequestsArePlacedAsTheSystem()

	/**
	 * A job without a case or type places nothing and says so; a failed placing is logged, not thrown.
	 *
	 * @return void
	 */
	public function testABadArgumentOrAFailureIsLogged(): void {
		$requests = $this->createMock(originalClassName: MandatoryAdviceRequestsInterface::class);
		$requests->expects($this->once())->method('placeFor')->willThrowException(new RuntimeException(message: 'decidesk is down'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$logger->expects($this->once())->method('error')->with(self::stringContains(string: 'failed'), self::arrayHasKey(key: 'case'));

		$this->runJob(requests: $requests, logger: $logger, argument: ['caseId' => 'case-1']);
		$this->runJob(requests: $requests, logger: $logger, argument: ['caseId' => 'case-1', 'caseTypeId' => 'ct-1']);
	}//end testABadArgumentOrAFailureIsLogged()

	/**
	 * Without an object service the requests are placed in the job's own context; a non-array argument names nothing.
	 *
	 * @return void
	 */
	public function testWithoutAnObjectServiceTheRequestsArePlacedDirectly(): void {
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('now')->willReturn(new DateTimeImmutable('2026-12-07T10:00:00Z'));
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);
		$requests = $this->createMock(originalClassName: MandatoryAdviceRequestsInterface::class);
		$requests->expects($this->once())->method('placeFor')
			->with('case-2', 'ct-2', new DateTimeImmutable('2026-12-07T10:00:00Z'))
			->willReturn([]);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(self::stringContains(string: 'names no case'));
		$logger->expects($this->never())->method('error');

		$job = new MandatoryAdviceJob(time: $time, requests: $requests, settings: $settings, logger: $logger);
		$run = new ReflectionMethod(objectOrMethod: $job, method: 'run');
		$run->invoke($job, 'not-an-array');
		$run->invoke($job, ['caseId' => 'case-2', 'caseTypeId' => 'ct-2']);

		self::assertFalse(condition: $this->ranAsSystem);
	}//end testWithoutAnObjectServiceTheRequestsArePlacedDirectly()
}//end class
