<?php

/**
 * Dossiq ArmAdviceBottleneckTimerTest.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\ArmAdviceBottleneckTimer;
use OCA\Dossiq\Service\Consultation\AdviceBottleneckSignal;
use OCA\Dossiq\Service\Support\FlowTimerEngine;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The repair step that arms the daily advice bottleneck timer.
 *
 * @spec openspec/specs/consultation-management/spec.md#requirement-advisory-bodies-past-the-bottleneck-threshold-are-flagged
 */
#[CoversClass(ArmAdviceBottleneckTimer::class)]
class ArmAdviceBottleneckTimerTest extends TestCase {

	/**
	 * The step names what it does.
	 *
	 * @return void
	 */
	public function testTheStepIsNamed(): void {
		self::assertSame(
			expected: 'Arm the daily OpenRegister engine timer for the advice bottleneck signal',
			actual: $this->step(armed: FlowTimerEngine::ARMED)->getName()
		);
	}//end testTheStepIsNamed()

	/**
	 * An armed timer is reported as info.
	 *
	 * @return void
	 */
	public function testAnArmedTimerIsReported(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('Advice bottleneck signal armed for tomorrow.');
		$output->expects($this->never())->method('warning');

		$this->step(armed: FlowTimerEngine::ARMED)->run(output: $output);
	}//end testAnArmedTimerIsReported()

	/**
	 * Without the engine the step warns and reports nothing armed.
	 *
	 * @return void
	 */
	public function testAnUnavailableEngineIsAWarning(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')
			->with('OpenRegister\'s timer engine is not available. The advice bottleneck signal is not armed.');
		$output->expects($this->never())->method('info');

		$this->step(armed: FlowTimerEngine::UNAVAILABLE)->run(output: $output);
	}//end testAnUnavailableEngineIsAWarning()

	/**
	 * The step over a signal whose arm() answers the given word.
	 *
	 * @param string $armed What arm() answers.
	 *
	 * @return ArmAdviceBottleneckTimer
	 */
	private function step(string $armed): ArmAdviceBottleneckTimer {
		$signal = $this->createMock(AdviceBottleneckSignal::class);
		$signal->method('arm')->willReturn($armed);

		return new ArmAdviceBottleneckTimer(signal: $signal);
	}//end step()
}//end class
