<?php

/**
 * LegacyStepRows coverage tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Onboarding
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
 * @spec openspec/specs/tenant-onboarding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Onboarding;

use OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser;
use OCA\Dossiq\Service\Onboarding\LegacyStepRows;
use OCA\Dossiq\Service\Task\OnboardingSteps;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Legacy onboarding rows carried with their completion fields; unknown steps and unreadable stores skipped.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Onboarding\LegacyStepRows::class)]
#[UsesClass(\OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser::class)]
class LegacyStepRowsCoverageTest extends TestCase {

	/**
	 * A row's completion fields travel as metadata; an unknown step is skipped.
	 *
	 * @return void
	 */
	public function testCompletionFieldsAreCarriedAndUnknownStepsSkipped(): void {
		$steps = $this->createMock(originalClassName: OnboardingSteps::class);
		$steps->expects($this->once())->method('open')->with(
			'tenant-a',
			'contract',
			'contract',
			'done',
			'anna',
			['onboardingRow' => 'row-1', 'completedBy' => 'piet', 'completedAt' => '2026-11-01']
		)->willReturn('task-1');
		$store = new class {
			/**
			 * Find.
			 *
			 * @param array<string, mixed> $config The query.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $config): array {
				return [
					['uuid' => 'row-2', 'tenantRef' => 'tenant-a', 'step' => 'not-a-step'],
					[
						'uuid'          => 'row-1',
						'tenantRef'     => 'tenant-a',
						'step'          => 'contract',
						'status'        => 'done',
						'completedBy'   => 'piet',
						'completedAt'   => '2026-11-01',
						'blockedReason' => '',
					],
				];
			}//end findAll()
		};

		$carrier = new LegacyStepRows(
			steps: $steps,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			rowNormaliser: new OpenRegisterRowNormaliser()
		);

		$this->assertSame(expected: 1, actual: $carrier->carry(objectService: $store, tenantId: 'tenant-a', actor: 'anna'));
	}//end testCompletionFieldsAreCarriedAndUnknownStepsSkipped()

	/**
	 * A store that cannot be read is logged and carries nothing.
	 *
	 * @return void
	 */
	public function testUnreadableStoreIsLoggedAndCarriesNothing(): void {
		$steps = $this->createMock(originalClassName: OnboardingSteps::class);
		$steps->expects($this->never())->method('open');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Dossiq: could not read the legacy onboarding rows',
			['tenantId' => 'tenant-a', 'exception' => 'register gone']
		);
		$store = new class {
			/**
			 * Fail.
			 *
			 * @param array<string, mixed> $config The query.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $config): array {
				throw new RuntimeException('register gone');
			}//end findAll()
		};

		$carrier = new LegacyStepRows(steps: $steps, logger: $logger, rowNormaliser: new OpenRegisterRowNormaliser());

		$this->assertSame(expected: 0, actual: $carrier->carry(objectService: $store, tenantId: 'tenant-a', actor: 'anna'));
	}//end testUnreadableStoreIsLoggedAndCarriesNothing()
}//end class
