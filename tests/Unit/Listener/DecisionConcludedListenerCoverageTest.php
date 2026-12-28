<?php

/**
 * DecisionConcludedListener non-conforming event tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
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
 * @spec openspec/specs/contract-decision-delegation/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\AdvisoryCommitteeServiceInterface;
use OCA\Dossiq\Kernel\Contracts\BesluitMaterialisationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\FlowDecisionSubjectInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\DecisionConcludedListener;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An event that is not a concluded decision, or carries no status, materialises nothing.
 */
#[CoversClass(\OCA\Dossiq\Listener\DecisionConcludedListener::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\ConcludedDecisionRecord::class)]
#[UsesClass(\OCA\Dossiq\Service\Flow\WaitingRunResumer::class)]
class DecisionConcludedListenerCoverageTest extends TestCase {

	/**
	 * A plain event, and a flow event without a status, never reach the register.
	 *
	 * @return void
	 */
	public function testEventsWithoutASourceOrStatusAreIgnored(): void {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->expects($this->never())->method('getObjectService');
		$materialiser = $this->createMock(originalClassName: BesluitMaterialisationServiceInterface::class);
		$materialiser->expects($this->never())->method($this->anything());
		$flowDecisions = $this->createMock(originalClassName: FlowDecisionSubjectInterface::class);
		$flowDecisions->expects($this->once())->method('caseIdOf')->willReturn('case-1');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$listener = new DecisionConcludedListener(
			settingsService: $settings,
			decisionMaterialiser: $materialiser,
			bacService: $this->createMock(originalClassName: AdvisoryCommitteeServiceInterface::class),
			logger: $logger,
			flowDecisions: $flowDecisions
		);

		$listener->handle(event: new Event());
		$listener->handle(
			event: new class extends Event {
				/**
				 * Another app.
				 *
				 * @return string
				 */
				public function getSourceApp(): string {
					return 'decidiq';
				}
			}
		);
	}//end testEventsWithoutASourceOrStatusAreIgnored()
}//end class
