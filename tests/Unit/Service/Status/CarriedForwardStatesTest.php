<?php
/**
 * A reconciled lifecycle keeps the states the projector wrote, read by an instance
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Status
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
 * @spec openspec/changes/method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Status;

use OCA\Dossiq\Service\Status\CarriedForwardStates;
use OCA\Dossiq\Service\Status\CaseStateFieldRuleProjector;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Service\Status\CarriedForwardStates
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */
final class CarriedForwardStatesTest extends TestCase {
	/**
	 * Only a declared lifecycle array takes the live states; a declared block that is no array passes through.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function testOnlyADeclaredLifecycleTakesTheLiveStates(): void {
		$carry = new CarriedForwardStates();
		$live = ['states' => ['uuid-1' => ['readOnly' => ['title']]]];
		$this->assertSame(
			expected: ['initial' => 'new', 'states' => $live['states']],
			actual: $carry->carryForwardStates(annotationKey: CaseStateFieldRuleProjector::LIFECYCLE_KEY, declared: ['initial' => 'new'], live: $live)
		);
		$this->assertSame(
			expected: 'not-a-block',
			actual: $carry->carryForwardStates(annotationKey: CaseStateFieldRuleProjector::LIFECYCLE_KEY, declared: 'not-a-block', live: $live)
		);
	}//end testOnlyADeclaredLifecycleTakesTheLiveStates()
}//end class
