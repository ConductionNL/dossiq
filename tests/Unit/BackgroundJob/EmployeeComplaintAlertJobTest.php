<?php

/**
 * EmployeeComplaintAlertJob tests.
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
 * @spec openspec/specs/complaint-management/spec.md#scenario-employee-complaint-threshold-alert
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\BackgroundJob;

use OCA\Dossiq\BackgroundJob\EmployeeComplaintAlertJob;
use OCA\Dossiq\Service\Complaint\EmployeeComplaintAlert;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The daily job runs the employee complaint threshold alert.
 */
#[CoversClass(\OCA\Dossiq\BackgroundJob\EmployeeComplaintAlertJob::class)]
class EmployeeComplaintAlertJobTest extends TestCase {

	/**
	 * The job runs daily and runs the alert each run, keyed with the instance secret.
	 *
	 * @return void
	 */
	public function testRunsDailyAndRunsTheAlert(): void {
		$alert = $this->createMock(originalClassName: EmployeeComplaintAlert::class);
		$alert->expects($this->once())->method('run')->with('instance-secret');
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getSystemValueString')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ['secret' => 'instance-secret'][$key] ?? $default
		);

		$job = new EmployeeComplaintAlertJob(
			time: $this->createMock(originalClassName: ITimeFactory::class),
			alert: $alert,
			config: $config
		);
		(new ReflectionMethod(objectOrMethod: $job, method: 'run'))->invoke($job, null);

		$this->assertSame(expected: 86400, actual: $job->getInterval());
	}//end testRunsDailyAndRunsTheAlert()
}//end class
