<?php

/**
 * Dossiq ObjectionTriggerRebind test.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Repair\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair\Support;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\TermServiceInterface;
use OCA\Dossiq\Repair\Support\ObjectionTriggerRebind;
use OCA\Dossiq\Service\DecisionDocument\CaseRemedy;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\FlowTimerEngine;
use OCA\Dossiq\Service\TermKind;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * One objection-period trigger handed to the remedy term of its decision.
 *
 *
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
 */
#[CoversClass(\OCA\Dossiq\Repair\Support\ObjectionTriggerRebind::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\FlowTimerEngine::class)]
#[UsesClass(\OCA\Dossiq\Service\TermKind::class)]
final class ObjectionTriggerRebindTest extends TestCase {
	/**
	 * A decision without a remedy term gets one from the announcement day.
	 *
	 * @return void
	 */
	public function testATriggerWithoutARemedyTermIsBound(): void {
		$remedies = $this->createMock(CaseRemedy::class);
		$remedies->expects($this->once())->method('bindTerm')
			->with('case-1', 'dec-1', new DateTimeImmutable('2027-03-01'))
			->willReturn(['id' => 'ti-1']);

		$outcome = $this->rebind(instances: [], remedies: $remedies)->rebind(trigger: $this->trigger());

		$this->assertSame(ObjectionTriggerRebind::BOUND, $outcome);
	}//end testATriggerWithoutARemedyTermIsBound()

	/**
	 * A decision that runs its remedy term already binds nothing new.
	 *
	 * @return void
	 */
	public function testARunningRemedyTermIsKept(): void {
		$remedies = $this->createMock(CaseRemedy::class);
		$remedies->expects($this->never())->method('bindTerm');

		$outcome = $this->rebind(instances: [['kind' => TermKind::REMEDY, 'decision' => 'dec-1']], remedies: $remedies)->rebind(trigger: $this->trigger());

		$this->assertSame(ObjectionTriggerRebind::KEPT, $outcome);
	}//end testARunningRemedyTermIsKept()

	/**
	 * No remedy declared, no decision, no announcement day: the trigger keeps its timer.
	 *
	 * @return void
	 */
	public function testATriggerThatCannotBindIsUnbound(): void {
		$remedies = $this->createMock(CaseRemedy::class);
		$remedies->method('bindTerm')->willReturn(null);
		$rebind = $this->rebind(instances: [['kind' => TermKind::REMEDY, 'decision' => 'dec-other']], remedies: $remedies);

		$this->assertSame(ObjectionTriggerRebind::UNBOUND, $rebind->rebind(trigger: $this->trigger()));
		$this->assertSame(ObjectionTriggerRebind::UNBOUND, $rebind->rebind(trigger: ['announcementDate' => ''] + $this->trigger()));
		$this->assertSame(ObjectionTriggerRebind::UNBOUND, $rebind->rebind(trigger: ['decisionId' => ''] + $this->trigger()));
		$this->assertSame(ObjectionTriggerRebind::UNBOUND, $this->rebind(instances: [], remedies: $remedies, caseId: '')->rebind(trigger: $this->trigger()));
	}//end testATriggerThatCannotBindIsUnbound()

	/**
	 * An active trigger for decision dec-1, announced 1 March 2027.
	 *
	 * @return array<string, mixed>
	 */
	private function trigger(): array {
		return ['id' => 'trg-1', 'decisionId' => 'dec-1', 'announcementDate' => '2027-03-01', 'archiveTriggerActive' => true];
	}//end trigger()

	/**
	 * The handover over these doubles; the timer engine is absent, so a cancel is a no-op.
	 *
	 * @param array<int, array<string, mixed>> $instances The case's term instances.
	 * @param CaseRemedy                       $remedies  The remedy double.
	 * @param string                           $caseId    The case the decision belongs to.
	 *
	 * @return ObjectionTriggerRebind
	 */
	private function rebind(array $instances, CaseRemedy $remedies, string $caseId = 'case-1'): ObjectionTriggerRebind {
		$terms = $this->createMock(TermServiceInterface::class);
		$terms->method('instancesForCase')->willReturn($instances);
		$decisions = $this->createMock(DecisionDocumentRepository::class);
		$decisions->method('find')->willReturn(['id' => 'dec-1', 'caseId' => $caseId]);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getOpenRegisterClass')->willReturn(null);

		return new ObjectionTriggerRebind(
			terms: $terms,
			remedies: $remedies,
			decisions: $decisions,
			timers: new FlowTimerEngine(settingsService: $settings, logger: $this->createMock(LoggerInterface::class), owner: 'test', timer: 'test'),
		);
	}//end rebind()
}//end class
