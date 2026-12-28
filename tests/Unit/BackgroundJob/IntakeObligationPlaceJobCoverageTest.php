<?php

/**
 * IntakeObligationPlaceJob coverage tests.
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

use OCA\Dossiq\BackgroundJob\IntakeObligationPlaceJob;
use OCA\Dossiq\Service\Obligations\IntakeObligationCase;
use OCA\Dossiq\Service\Obligations\IntakeObligations;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The queued job places a case's intake obligations once, as the system.
 */
#[CoversClass(\OCA\Dossiq\BackgroundJob\IntakeObligationPlaceJob::class)]
class IntakeObligationPlaceJobCoverageTest extends TestCase {

	/**
	 * The obligations placer.
	 *
	 * @var IntakeObligations&MockObject
	 */
	private IntakeObligations $obligations;

	/**
	 * The case reader.
	 *
	 * @var IntakeObligationCase&MockObject
	 */
	private IntakeObligationCase $cases;

	/**
	 * Set up the doubles; asSystem() runs the operation it is handed.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->obligations = $this->createMock(originalClassName: IntakeObligations::class);
		$this->cases       = $this->createMock(originalClassName: IntakeObligationCase::class);
		$this->cases->method('asSystem')->willReturnCallback(
			static fn (callable $operation, mixed $fallback): mixed => $operation()
		);
	}//end setUp()

	/**
	 * Run the job with an argument.
	 *
	 * @param mixed $argument The job argument.
	 *
	 * @return void
	 */
	private function runJob(mixed $argument): void {
		$job = new IntakeObligationPlaceJob(
			time: $this->createMock(originalClassName: ITimeFactory::class),
			obligations: $this->obligations,
			cases: $this->cases
		);
		(new ReflectionMethod(objectOrMethod: $job, method: 'run'))->invoke($job, $argument);
	}//end runJob()

	/**
	 * The case named in the argument is read, trimmed, and its obligations placed.
	 *
	 * @return void
	 */
	public function testPlacesTheObligationsOfTheReadCase(): void {
		$case = ['id' => 'case-1', 'title' => 'Aanvraag'];
		$this->cases->expects($this->once())->method('read')->with('case-1')->willReturn($case);
		$this->obligations->expects($this->once())->method('placeFor')->with($case)->willReturn(2);

		$this->runJob(argument: ['caseId' => '  case-1 ']);
	}//end testPlacesTheObligationsOfTheReadCase()

	/**
	 * A case that cannot be read places nothing.
	 *
	 * @return void
	 */
	public function testUnreadableCasePlacesNothing(): void {
		$this->cases->expects($this->once())->method('read')->with('gone')->willReturn(null);
		$this->obligations->expects($this->never())->method('placeFor');

		$this->runJob(argument: ['caseId' => 'gone']);
	}//end testUnreadableCasePlacesNothing()

	/**
	 * Without a case id, or with a non-array argument, nothing is read.
	 *
	 * @return void
	 */
	public function testMissingCaseIdReadsNothing(): void {
		$this->cases->expects($this->never())->method('read');
		$this->obligations->expects($this->never())->method('placeFor');

		$this->runJob(argument: ['caseId' => '   ']);
		$this->runJob(argument: []);
		$this->runJob(argument: 'case-1');
	}//end testMissingCaseIdReadsNothing()
}//end class
