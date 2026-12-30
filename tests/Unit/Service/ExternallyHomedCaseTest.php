<?php

/**
 * A case homed in another application, and the acts dossiq stops offering on it.
 *
 * 🔑 THE MUTATION THIS FILE IS BUILT AGAINST. Before the change, a case homed
 * elsewhere still offered every lifecycle act, and a handler who took one moved
 * a status here that the specialist application would never hear about. Two
 * systems then disagree about the same case and neither knows it. So the test
 * that matters is not "the flag is set": it is that `execute()` REFUSES, so the
 * block cannot be a suggestion a client ignores.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Cases\ExternalHome;
use OCA\Dossiq\Service\Status\StatusDeclarations;
use OCA\Dossiq\Service\Transitions\CaseDeclarations;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use OCA\Dossiq\Service\Transitions\OfferedTransitions;
use OCA\Dossiq\Service\Transitions\StatusChecklist;
use OCA\Dossiq\Service\Transitions\TransitionDeclarations;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The declaration, and the moves it refuses.
 *
 * @spec openspec/specs/case-management/spec.md
 */
#[CoversClass(\OCA\Dossiq\Service\Cases\ExternalHome::class)]
#[CoversClass(\OCA\Dossiq\Service\Transitions\CaseDeclarations::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
class ExternallyHomedCaseTest extends TestCase {

	/**
	 * A case whose work happens in a specialist application.
	 *
	 * @var array<string, mixed>
	 */
	private const HOMED_ELSEWHERE = [
		'id' => 'case-1',
		'title' => 'Bijstandsaanvraag',
		'status' => 'st-in-behandeling',
		'externalApplication' => 'Suite4Sociaal Domein',
		'externalIdentifier' => 'SD-2026-4417',
		'externalUrl' => 'https://suite.example.org/zaken/SD-2026-4417',
	];

	/**
	 * A generic case dossiq handles itself.
	 *
	 * @var array<string, mixed>
	 */
	private const HANDLED_HERE = [
		'id' => 'case-2',
		'title' => 'Dakkapel',
		'status' => 'st-in-behandeling',
	];

	/**
	 * The declaration names the application, the identifier and the link.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-case-may-be-homed-in-another-application-req-hand-04
	 */
	public function testTheCasePointsAtItsHome(): void {
		$home = new ExternalHome();

		self::assertTrue($home->isHomedElsewhere(case: self::HOMED_ELSEWHERE));
		self::assertSame(
			[
				'application' => 'Suite4Sociaal Domein',
				'identifier' => 'SD-2026-4417',
				'url' => 'https://suite.example.org/zaken/SD-2026-4417',
			],
			$home->declarationOn(case: self::HOMED_ELSEWHERE),
		);
		self::assertStringContainsString('SD-2026-4417', $home->whereTheWorkIs(case: self::HOMED_ELSEWHERE));
	}//end testTheCasePointsAtItsHome()

	/**
	 * A generic case is not externally homed, and neither is a stray reference.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-case-may-be-homed-in-another-application-req-hand-04
	 */
	public function testAStrayReferenceDoesNotStrandACase(): void {
		$home = new ExternalHome();

		self::assertFalse($home->isHomedElsewhere(case: self::HANDLED_HERE));
		self::assertFalse(
			$home->isHomedElsewhere(case: ['id' => 'case-3', 'externalIdentifier' => 'SD-1']),
			'An identifier with no application names a system nobody can ask about; disabling the lifecycle for it '
				. 'would strand the work here with no way to get it back.',
		);
		self::assertSame('', $home->whereTheWorkIs(case: self::HANDLED_HERE));
	}//end testAStrayReferenceDoesNotStrandACase()

	/**
	 * Taking a move on a case handled elsewhere is refused, with the sentence that says where the work is.
	 *
	 * The guard OpenRegister runs on every move of a case asks this, so no
	 * client can move the status here behind the specialist application's back.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-case-may-be-homed-in-another-application-req-hand-04
	 */
	public function testTakingAMoveOnACaseHandledElsewhereIsRefused(): void {
		try {
			$this->declarations()->assertOpen(transition: ['id' => 't1'], case: self::HOMED_ELSEWHERE, caseId: 'case-1', userId: 'jan');
			self::fail('A move on a case homed elsewhere must be refused.');
		} catch (RefusedException $refused) {
			self::assertSame(CaseDeclarations::RULE_HANDLED_ELSEWHERE, $refused->getRule());
			self::assertStringContainsString('SD-2026-4417', $refused->getSentence());
			self::assertSame(RefusedException::STATUS_REFUSED, $refused->getStatus());
		}
	}//end testTakingAMoveOnACaseHandledElsewhereIsRefused()

	/**
	 * A generic case keeps its moves.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-case-may-be-homed-in-another-application-req-hand-04
	 */
	public function testAGenericCaseKeepsItsMoves(): void {
		$this->declarations()->assertOpen(transition: ['id' => 't1'], case: self::HANDLED_HERE, caseId: 'case-2', userId: 'jan');
		$this->addToAssertionCount(1);
	}//end testAGenericCaseKeepsItsMoves()

	/**
	 * Every offered move of a case handled elsewhere is blocked with the sentence, not hidden.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-case-may-be-homed-in-another-application-req-hand-04
	 */
	public function testTheOfferedMovesAreGreyedWithWhereTheWorkIs(): void {
		$offered = $this->createMock(OfferedTransitions::class);
		$offered->method('from')->willReturn([
			'transitions' => [['id' => 't1', 'guardsPassed' => true, 'failedGuards' => []]],
			'withheld' => [],
		]);

		$elsewhere = $this->declarations(offered: $offered)->offered(transitions: [], case: self::HOMED_ELSEWHERE, currentId: 'st-in-behandeling', userId: 'jan');
		self::assertCount(1, $elsewhere['transitions']);
		self::assertFalse($elsewhere['transitions'][0]['guardsPassed']);
		self::assertSame(CaseDeclarations::RULE_HANDLED_ELSEWHERE, $elsewhere['transitions'][0]['failedGuards'][0]['type']);
		self::assertStringContainsString('SD-2026-4417', $elsewhere['transitions'][0]['failedGuards'][0]['failureMessage']);

		$here = $this->declarations(offered: $offered)->offered(transitions: [], case: self::HANDLED_HERE, currentId: 'st-in-behandeling', userId: 'jan');
		self::assertTrue($here['transitions'][0]['guardsPassed']);
	}//end testTheOfferedMovesAreGreyedWithWhereTheWorkIs()

	/**
	 * A move's own failed guards follow the handled-elsewhere guard; a failedGuards
	 * value that is not a list counts as none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-case-may-be-homed-in-another-application-req-hand-04
	 */
	public function testAMovesOwnFailedGuardsFollowTheElsewhereGuard(): void {
		$own = ['type' => 'checklist', 'passed' => false, 'failureMessage' => 'Checklist open'];
		$offered = $this->createMock(OfferedTransitions::class);
		$offered->method('from')->willReturn([
			'transitions' => [
				['id' => 't1', 'guardsPassed' => false, 'failedGuards' => ['own' => $own]],
				['id' => 't2', 'guardsPassed' => true, 'failedGuards' => 'not a list'],
				['id' => 't3', 'guardsPassed' => true],
			],
			'withheld' => [],
		]);

		$elsewhere = $this->declarations(offered: $offered)->offered(transitions: [], case: self::HOMED_ELSEWHERE, currentId: 'st-in-behandeling', userId: 'jan');

		self::assertSame(
			[CaseDeclarations::RULE_HANDLED_ELSEWHERE, 'checklist'],
			array_column($elsewhere['transitions'][0]['failedGuards'], 'type'),
			'the elsewhere guard leads, the move\'s own guard follows as a list entry.'
		);
		self::assertSame([0, 1], array_keys($elsewhere['transitions'][0]['failedGuards']));
		foreach ([1, 2] as $index) {
			self::assertFalse($elsewhere['transitions'][$index]['guardsPassed']);
			self::assertCount(1, $elsewhere['transitions'][$index]['failedGuards']);
			self::assertSame(CaseDeclarations::RULE_HANDLED_ELSEWHERE, $elsewhere['transitions'][$index]['failedGuards'][0]['type']);
		}
	}//end testAMovesOwnFailedGuardsFollowTheElsewhereGuard()

	/**
	 * The declarations with nothing withheld, no four eyes and no payment rule, and the real external home.
	 *
	 * @param OfferedTransitions|null $offered The offered-moves reader, a bare mock when null.
	 *
	 * @return CaseDeclarations
	 */
	private function declarations(?OfferedTransitions $offered = null): CaseDeclarations {
		return new CaseDeclarations(
			statuses: $this->createMock(StatusDeclarations::class),
			moves: $this->createMock(TransitionDeclarations::class),
			offered: ($offered ?? $this->createMock(OfferedTransitions::class)),
			checklist: $this->createMock(StatusChecklist::class),
			store: $this->createMock(CaseStatusStore::class),
			externalHome: new ExternalHome(),
		);
	}//end declarations()
}//end class
