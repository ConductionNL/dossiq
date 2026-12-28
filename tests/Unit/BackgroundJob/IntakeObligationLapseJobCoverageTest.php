<?php

/**
 * IntakeObligationLapseJob coverage tests.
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
 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\BackgroundJob;

use OCA\Dossiq\BackgroundJob\IntakeObligationLapseJob;
use OCA\Dossiq\Service\Obligations\IntakeObligations;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The daily job lapses every overdue intake obligation.
 */
#[CoversClass(\OCA\Dossiq\BackgroundJob\IntakeObligationLapseJob::class)]
class IntakeObligationLapseJobCoverageTest extends TestCase {

	/**
	 * The job runs daily and lapses the overdue obligations each run.
	 *
	 * @return void
	 */
	public function testRunsDailyAndLapsesTheOverdueObligations(): void {
		$obligations = $this->createMock(originalClassName: IntakeObligations::class);
		$obligations->expects($this->once())->method('lapse');

		$job = new IntakeObligationLapseJob(
			time: $this->createMock(originalClassName: ITimeFactory::class),
			obligations: $obligations
		);
		(new ReflectionMethod(objectOrMethod: $job, method: 'run'))->invoke($job, null);

		$this->assertSame(expected: 86400, actual: $job->getInterval());
	}//end testRunsDailyAndLapsesTheOverdueObligations()
}//end class
