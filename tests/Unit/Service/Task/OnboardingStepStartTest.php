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

namespace OCA\Dossiq\Tests\Unit\Service\Task;

use OCA\Dossiq\Service\Task\OnboardingStepStart;
use PHPUnit\Framework\TestCase;

/**
 * The start keeps the four things an onboarding step opens with apart.
 *
 * @spec openspec/specs/tenant-onboarding/spec.md
 */
final class OnboardingStepStartTest extends TestCase {
	/**
	 * Each value lands in its own field.
	 *
	 * @return void
	 */
	public function testEachValueKeepsItsOwnField(): void {
		$start = new OnboardingStepStart(tenantId: 'tenant-a', step: 'contract', status: 'done', metadata: ['onboardingRow' => 'row-1']);

		$this->assertSame(expected: 'tenant-a', actual: $start->tenantId);
		$this->assertSame(expected: 'contract', actual: $start->step);
		$this->assertSame(expected: 'done', actual: $start->status);
		$this->assertSame(expected: ['onboardingRow' => 'row-1'], actual: $start->metadata);
	}//end testEachValueKeepsItsOwnField()

	/**
	 * A step with nothing to carry has empty metadata.
	 *
	 * @return void
	 */
	public function testMetadataDefaultsToNothing(): void {
		$start = new OnboardingStepStart(tenantId: 't', step: 's', status: 'pending');

		$this->assertSame(expected: [], actual: $start->metadata);
	}//end testMetadataDefaultsToNothing()
}//end class
