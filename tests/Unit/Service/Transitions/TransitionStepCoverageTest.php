<?php

/**
 * TransitionStep refusal and copy tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Transitions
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
 * @spec openspec/specs/status-transition-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Transitions;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Transitions\GuardFailedException;
use OCA\Dossiq\Service\Transitions\TransitionAsk;
use OCA\Dossiq\Service\Transitions\TransitionStep;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Service\Transitions\TransitionStep
 * @uses   \OCA\Dossiq\Service\Transitions\TransitionAsk
 * @uses   \OCA\Dossiq\Service\Transitions\GuardFailedException
 * @uses   \OCA\Dossiq\Exception\RefusedException
 */
class TransitionStepCoverageTest extends TestCase {

	/**
	 * A step from status s-1 to s-2.
	 *
	 * @return TransitionStep The step.
	 */
	private function step(): TransitionStep {
		return new TransitionStep(
			ask: new TransitionAsk(caseId: 'c-1', transitionId: 't-1', userId: 'anna', resultTypeId: null),
			caseData: ['status' => 's-1'],
			transition: ['fromStatus' => 's-1', 'toStatus' => 's-2'],
		);
	}//end step()

	/**
	 * The copy keeps the ask and the transition and carries the new case.
	 *
	 * @return void
	 */
	public function testWithCaseDataCarriesTheNewCase(): void {
		$step = $this->step();
		$copy = $step->withCaseData(caseData: ['status' => 's-9', 'version' => 4]);

		$this->assertNotSame(expected: $step, actual: $copy);
		$this->assertSame(expected: $step->ask, actual: $copy->ask);
		$this->assertSame(expected: $step->transition, actual: $copy->transition);
		$this->assertSame(expected: 's-9', actual: $copy->currentId());
		$this->assertSame(expected: 4, actual: $copy->readVersion());
		$this->assertSame(expected: 's-1', actual: $step->currentId());
	}//end testWithCaseDataCarriesTheNewCase()

	/**
	 * An authorized user passes the group check.
	 *
	 * @return void
	 */
	public function testAuthorizedUserPasses(): void {
		$this->step()->assertGroupAuthorized(authorized: true);
		$this->addToAssertionCount(count: 1);
	}//end testAuthorizedUserPasses()

	/**
	 * A user outside the groups is refused as forbidden.
	 *
	 * @return void
	 */
	public function testUnauthorizedUserIsForbidden(): void {
		try {
			$this->step()->assertGroupAuthorized(authorized: false);
			$this->fail(message: 'Expected a refusal.');
		} catch (RefusedException $e) {
			$this->assertSame(expected: 'transition-unauthorized', actual: $e->getRule());
			$this->assertSame(expected: 'You are not in a group this move is open to.', actual: $e->getSentence());
			$this->assertSame(expected: RefusedException::STATUS_FORBIDDEN, actual: $e->getStatus());
		}
	}//end testUnauthorizedUserIsForbidden()

	/**
	 * No failed guards lets the move through.
	 *
	 * @return void
	 */
	public function testNoFailedGuardsPasses(): void {
		$this->step()->assertGuardsPassed(failed: []);
		$this->addToAssertionCount(count: 1);
	}//end testNoFailedGuardsPasses()

	/**
	 * Any failed guard refuses the move and carries the failures.
	 *
	 * @return void
	 */
	public function testFailedGuardsRefuse(): void {
		$failed = [['type' => 'required_field', 'passed' => false]];
		try {
			$this->step()->assertGuardsPassed(failed: $failed);
			$this->fail(message: 'Expected guard failure.');
		} catch (GuardFailedException $e) {
			$this->assertSame(expected: $failed, actual: $e->getFailedGuards());
			$this->assertSame(expected: 'guard_failed', actual: $e->getMessage());
		}
	}//end testFailedGuardsRefuse()
}//end class
