<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Session;

use OCA\Dossiq\Service\Session\SessionPlan;
use OCA\Dossiq\Service\Session\SessionWaiver;
use PHPUnit\Framework\TestCase;

/**
 * The session plan and the waiver keep the values of one request apart.
 *
 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-planning-a-session-keeps-the-inspection-floor-and-the-invitee-roles-req-css-2
 */
final class SessionRequestsTest extends TestCase {
	/**
	 * Each value of a plan lands in its own field.
	 *
	 * @return void
	 */
	public function testAPlanKeepsEachValueInItsOwnField(): void {
		$plan = new SessionPlan(
			caseId: 'case-1',
			sessionKey: 'hearing',
			scheduledDate: '2026-10-20T10:00:00+00:00',
			chairpersonId: 'pieter',
			plan: ['invitees' => []]
		);

		$this->assertSame(expected: 'case-1', actual: $plan->caseId);
		$this->assertSame(expected: 'hearing', actual: $plan->sessionKey);
		$this->assertSame(expected: '2026-10-20T10:00:00+00:00', actual: $plan->scheduledDate);
		$this->assertSame(expected: 'pieter', actual: $plan->chairpersonId);
		$this->assertSame(expected: ['invitees' => []], actual: $plan->plan);
	}//end testAPlanKeepsEachValueInItsOwnField()

	/**
	 * Each value of a waiver lands in its own field, and the payload defaults to nothing.
	 *
	 * @return void
	 */
	public function testAWaiverKeepsEachValueInItsOwnField(): void {
		$waiver = new SessionWaiver(caseId: 'case-1', sessionKey: 'hearing', chairpersonId: 'pieter', reason: 'Afgezien');

		$this->assertSame(expected: 'case-1', actual: $waiver->caseId);
		$this->assertSame(expected: 'hearing', actual: $waiver->sessionKey);
		$this->assertSame(expected: 'pieter', actual: $waiver->chairpersonId);
		$this->assertSame(expected: 'Afgezien', actual: $waiver->reason);
		$this->assertSame(expected: [], actual: $waiver->payload);
	}//end testAWaiverKeepsEachValueInItsOwnField()
}//end class
