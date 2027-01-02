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

namespace OCA\Dossiq\Service\Task;

/**
 * One onboarding step to put on the engine: whose it is, which step, the status it starts in and what it carries.
 *
 * @spec openspec/specs/tenant-onboarding/spec.md
 */
final class OnboardingStepStart {
	/**
	 * Constructor.
	 *
	 * @param string               $tenantId The Organisation's uuid.
	 * @param string               $step     The step.
	 * @param string               $status   The onboarding status it starts in.
	 * @param array<string, mixed> $metadata Anything the step carries along.
	 */
	public function __construct(
		public readonly string $tenantId,
		public readonly string $step,
		public readonly string $status,
		public readonly array $metadata = [],
	) {
	}//end __construct()
}//end class
