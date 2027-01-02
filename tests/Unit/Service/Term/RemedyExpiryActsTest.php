<?php

/**
 * Dossiq RemedyExpiryActs test.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Term
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use OCA\Dossiq\Service\DecisionLifecycleService;
use OCA\Dossiq\Service\DecisionDocument\CaseRemedy;
use OCA\Dossiq\Service\Term\RemedyExpiryActs;
use OCA\Dossiq\Service\TermKind;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A remedy term that runs out runs the acts its case type declares, and nothing else.
 *
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
 */
#[CoversClass(\OCA\Dossiq\Service\Term\RemedyExpiryActs::class)]
#[UsesClass(\OCA\Dossiq\Service\TermKind::class)]
final class RemedyExpiryActsTest extends TestCase {
	/**
	 * A decision nobody objected to is archived.
	 *
	 * @spec openspec/specs/decision-generation/spec.md#scenario-a-decision-is-archived-after-the-objection-term-expires
	 *
	 * @return void
	 */
	public function testADeclaredArchiveArchivesTheDecision(): void {
		$decisions = $this->createMock(DecisionLifecycleService::class);
		$decisions->expects($this->once())->method('archive')->with('dec-1')->willReturn([]);

		$ran = $this->acts(onExpiry: ['archiveDecision'], decisions: $decisions)->onBreach(instance: $this->remedyTerm());

		$this->assertSame(['archiveDecision'], $ran);
	}//end testADeclaredArchiveArchivesTheDecision()

	/**
	 * No declaration, another kind, or a term naming no decision runs nothing.
	 *
	 * @return void
	 */
	public function testNothingRunsWithoutADeclarationOrOnAnotherTerm(): void {
		$decisions = $this->createMock(DecisionLifecycleService::class);
		$decisions->expects($this->never())->method('archive');

		$this->assertSame([], $this->acts(onExpiry: [], decisions: $decisions)->onBreach(instance: $this->remedyTerm()));
		$this->assertSame([], $this->acts(onExpiry: ['archiveDecision'], decisions: $decisions)->onBreach(instance: ['kind' => TermKind::STATUTORY] + $this->remedyTerm()));
		$this->assertSame([], $this->acts(onExpiry: ['archiveDecision'], decisions: $decisions)->onBreach(instance: ['decision' => ''] + $this->remedyTerm()));
	}//end testNothingRunsWithoutADeclarationOrOnAnotherTerm()

	/**
	 * A refused archive is logged and runs nothing.
	 *
	 * @return void
	 */
	public function testFailuresAreLogged(): void {
		$decisions = $this->createMock(DecisionLifecycleService::class);
		$decisions->method('archive')->willThrowException(new RuntimeException('refused'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');

		$this->assertSame([], $this->acts(onExpiry: ['archiveDecision'], decisions: $decisions, logger: $logger)->onBreach(instance: $this->remedyTerm()));
	}//end testFailuresAreLogged()

	/**
	 * An unreadable remedy throws on to the listener, which logs the failed acts; nothing is archived.
	 *
	 * @return void
	 */
	public function testAnUnreadableRemedyThrowsOn(): void {
		$decisions = $this->createMock(DecisionLifecycleService::class);
		$decisions->expects($this->never())->method('archive');
		$remedies = $this->createMock(CaseRemedy::class);
		$remedies->method('declarationOf')->willThrowException(new RuntimeException('no case type'));

		$this->expectException(RuntimeException::class);
		(new RemedyExpiryActs(remedies: $remedies, decisions: $decisions, logger: $this->createMock(LoggerInterface::class)))->onBreach(instance: $this->remedyTerm());
	}//end testAnUnreadableRemedyThrowsOn()

	/**
	 * A remedy term bound for decision dec-1 of case case-1.
	 *
	 * @return array<string, mixed> The instance.
	 */
	private function remedyTerm(): array {
		return ['id' => 'ti-1', 'case' => 'case-1', 'kind' => TermKind::REMEDY, 'decision' => 'dec-1', 'status' => 'exceeded'];
	}//end remedyTerm()

	/**
	 * The acts over a case type declaring these expiry acts.
	 *
	 * @param array<int, string>   $onExpiry  The declared acts.
	 * @param DecisionLifecycleService   $decisions The decision service.
	 * @param LoggerInterface|null $logger    The logger.
	 *
	 * @return RemedyExpiryActs The acts.
	 */
	private function acts(array $onExpiry, DecisionLifecycleService $decisions, ?LoggerInterface $logger = null): RemedyExpiryActs {
		$remedies = $this->createMock(CaseRemedy::class);
		$remedies->method('declarationOf')->with('case-1')->willReturn(['onExpiry' => $onExpiry]);

		return new RemedyExpiryActs(remedies: $remedies, decisions: $decisions, logger: ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end acts()
}//end class
