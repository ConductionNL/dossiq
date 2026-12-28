<?php
/**
 * The handling team rules are written again by a sweep, not only by a save event.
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-04-case-access-card-lists-team-and-group-grants/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\BackgroundJob;

use OCA\Dossiq\BackgroundJob\CaseTeamAccessProjectionJob;
use OCA\Dossiq\Kernel\Contracts\CaseTeamAccessProjectorInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 *
 * @spec openspec/changes/archive/2026-12-04-case-access-card-lists-team-and-group-grants/tasks.md
 */
#[CoversClass(\OCA\Dossiq\BackgroundJob\CaseTeamAccessProjectionJob::class)]
class CaseTeamAccessProjectionJobTest extends TestCase {
	/**
	 * A run asks the projector to write the rules again.
	 *
	 * @return void
	 */
	public function testARunReappliesTheProjection(): void {
		$projector = $this->createMock(originalClassName: CaseTeamAccessProjectorInterface::class);
		$projector->expects($this->once())->method('reapply')->willReturn(true);

		$job = new CaseTeamAccessProjectionJob(time: $this->createMock(originalClassName: ITimeFactory::class), projector: $projector);
		$run = new ReflectionMethod(objectOrMethod: $job, method: 'run');
		$run->invoke($job, null); // phpcs:ignore
	}//end testARunReappliesTheProjection()

	/**
	 * A run with nothing to change is quiet: the projector decides, the job does not throw.
	 *
	 * @return void
	 */
	public function testARunWithNothingToWriteEndsQuietly(): void {
		$projector = $this->createMock(originalClassName: CaseTeamAccessProjectorInterface::class);
		$projector->expects($this->once())->method('reapply')->willReturn(false);

		$job = new CaseTeamAccessProjectionJob(time: $this->createMock(originalClassName: ITimeFactory::class), projector: $projector);
		$run = new ReflectionMethod(objectOrMethod: $job, method: 'run');
		$run->invoke($job, null); // phpcs:ignore
	}//end testARunWithNothingToWriteEndsQuietly()

	/**
	 * The job runs every quarter of an hour and is registered with Nextcloud.
	 *
	 * @return void
	 */
	public function testItRunsEveryQuarterOfAnHourAndIsRegistered(): void {
		$job = new CaseTeamAccessProjectionJob(
			time: $this->createMock(originalClassName: ITimeFactory::class),
			projector: $this->createMock(originalClassName: CaseTeamAccessProjectorInterface::class)
		);
		$this->assertSame(expected: 900, actual: $job->getInterval());

		$infoXml = (string) file_get_contents(filename: dirname(path: __DIR__, levels: 3).'/appinfo/info.xml');
		$this->assertStringContainsString(needle: '<job>OCA\Dossiq\BackgroundJob\CaseTeamAccessProjectionJob</job>', haystack: $infoXml);
	}//end testItRunsEveryQuarterOfAnHourAndIsRegistered()
}//end class
