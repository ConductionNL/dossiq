<?php

/**
 * ObjectionTriggerRebind failure-path tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair\Support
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair\Support;

use OCA\Dossiq\Kernel\Contracts\TermServiceInterface;
use OCA\Dossiq\Repair\Support\ObjectionTriggerRebind;
use OCA\Dossiq\Service\DecisionDocument\CaseRemedy;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\FlowTimerEngine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A decision or a remedy that throws.
 */
#[CoversClass(\OCA\Dossiq\Repair\Support\ObjectionTriggerRebind::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\FlowTimerEngine::class)]
final class ObjectionTriggerRebindCoverageTest extends TestCase {

	/**
	 * The rebind over the given decision repository and remedy.
	 *
	 * @param DecisionDocumentRepository $decisions The decisions.
	 * @param CaseRemedy                 $remedies  The remedies.
	 *
	 * @return ObjectionTriggerRebind
	 */
	private function rebind(DecisionDocumentRepository $decisions, CaseRemedy $remedies): ObjectionTriggerRebind {
		$terms = $this->createMock(originalClassName: TermServiceInterface::class);
		$terms->method('instancesForCase')->willReturn([]);
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getOpenRegisterClass')->willReturn(null);

		return new ObjectionTriggerRebind(
			terms: $terms,
			remedies: $remedies,
			decisions: $decisions,
			timers: new FlowTimerEngine(
				settingsService: $settings,
				logger: $this->createMock(originalClassName: LoggerInterface::class),
				owner: 'test',
				timer: 'test'
			),
		);
	}//end rebind()

	/**
	 * A decision that cannot be read leaves the trigger unbound without binding anything.
	 *
	 * @return void
	 */
	public function testAnUnreadableDecisionIsUnbound(): void {
		$decisions = $this->createMock(originalClassName: DecisionDocumentRepository::class);
		$decisions->method('find')->willThrowException(new RuntimeException('store down'));
		$remedies = $this->createMock(originalClassName: CaseRemedy::class);
		$remedies->expects($this->never())->method('bindTerm');

		$outcome = $this->rebind(decisions: $decisions, remedies: $remedies)
			->rebind(trigger: ['id' => 'trg-1', 'decisionId' => 'dec-1', 'announcementDate' => '2027-03-01']);

		$this->assertSame(expected: ObjectionTriggerRebind::UNBOUND, actual: $outcome);
	}//end testAnUnreadableDecisionIsUnbound()

	/**
	 * A remedy that throws while binding leaves the trigger unbound.
	 *
	 * @return void
	 */
	public function testAFailingBindIsUnbound(): void {
		$decisions = $this->createMock(originalClassName: DecisionDocumentRepository::class);
		$decisions->method('find')->willReturn(['id' => 'dec-1', 'caseId' => 'case-1']);
		$remedies = $this->createMock(originalClassName: CaseRemedy::class);
		$remedies->expects($this->once())->method('bindTerm')->willThrowException(new RuntimeException('engine down'));

		$outcome = $this->rebind(decisions: $decisions, remedies: $remedies)
			->rebind(trigger: ['id' => 'trg-1', 'decisionId' => 'dec-1', 'announcementDate' => '2027-03-01']);

		$this->assertSame(expected: ObjectionTriggerRebind::UNBOUND, actual: $outcome);
	}//end testAFailingBindIsUnbound()
}//end class
