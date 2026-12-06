<?php

/**
 * Unit tests for CaseEdgeGuard.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Lifecycle;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Lifecycle\CaseEdgeGuard;
use OCA\Dossiq\Lifecycle\ClosingEdgeInputs;
use OCA\Dossiq\Service\Transitions\CaseDeclarations;
use OCA\Dossiq\Service\Transitions\GuardFailedException;
use OCA\Dossiq\Service\Transitions\GuardRegistry;
use OCA\Dossiq\Service\Transitions\TransitionAuthorizer;
use OCA\Dossiq\Service\Transitions\TransitionDeclarations;
use OCA\Dossiq\Service\Transitions\TransitionSpecReader;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Lifecycle\LifecycleGuardContext;
use OCP\IL10N;
use OCA\Dossiq\Service\WorkflowTemplateLoader;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * CaseEdgeGuard runs dossiq's pre-move checks in order and answers the first refusal.
 */
class CaseEdgeGuardTest extends TestCase {

	private const CASE_DATA = ['id' => 'case-1', 'caseType' => 'ct-1', 'status' => 'st-ontvangen'];

	private const EDGE = ['id' => 'edge-start', 'fromStatus' => 'st-ontvangen', 'toStatus' => 'st-behandeling', 'guards' => [['type' => 'requiredField', 'field' => 'title']]];

	private WorkflowTemplateLoader&MockObject $templates;

	private CaseDeclarations&MockObject $declarations;

	private TransitionAuthorizer&MockObject $authorizer;

	private GuardRegistry&MockObject $guards;

	private TransitionSpecReader&MockObject $specReader;

	protected function setUp(): void {
		$this->templates = $this->createMock(WorkflowTemplateLoader::class);
		$this->declarations = $this->createMock(CaseDeclarations::class);
		$this->authorizer = $this->createMock(TransitionAuthorizer::class);
		$this->guards = $this->createMock(GuardRegistry::class);
		$this->specReader = $this->createMock(TransitionSpecReader::class);
		$this->specReader->method('guardsWithImplicit')->willReturnCallback(static fn (array $transition): array => $transition['guards']);
	}

	private function guard(): CaseEdgeGuard {
		return new CaseEdgeGuard(
			templates: $this->templates,
			declarations: $this->declarations,
			authorizer: $this->authorizer,
			guardRegistry: $this->guards,
			specReader: $this->specReader,
		);
	}

	/**
	 * An edge the case's template does not list is refused, and nothing else is asked.
	 */
	public function testEdgeOutsideTheTemplateIsRefused(): void {
		$this->templates->method('getTransitionForCase')->willReturn(null);
		$this->authorizer->expects($this->never())->method('isTransitionGroupAuthorized');

		$result = $this->guard()->check(object: self::CASE_DATA, action: 'edge-unknown', userId: 'behandelaar');

		$this->assertFalse($result->isAllowed());
		$this->assertSame(CaseEdgeGuard::NOT_IN_ROUTES, $result->getMessage());
	}

	/**
	 * A withheld edge (dependency, four eyes, payment) answers the declaration's own sentence.
	 */
	public function testDeclarationRefusalKeepsItsSentence(): void {
		$this->templates->method('getTransitionForCase')->willReturn(self::EDGE);
		$this->declarations->method('assertOpen')->willThrowException(
			new RefusedException(rule: 'transition-withheld', sentence: 'De zienswijze is nog niet binnen.', status: RefusedException::STATUS_REFUSED)
		);
		$this->authorizer->expects($this->never())->method('isTransitionGroupAuthorized');

		$result = $this->guard()->check(object: self::CASE_DATA, action: 'edge-start', userId: 'behandelaar');

		$this->assertFalse($result->isAllowed());
		$this->assertSame('De zienswijze is nog niet binnen.', $result->getMessage());
	}

	/**
	 * The declarations get the case id from the object, so the four-eyes rule reads the right chain.
	 */
	public function testDeclarationsAreAskedWithTheCaseAndUser(): void {
		$this->templates->method('getTransitionForCase')->willReturn(self::EDGE);
		$this->declarations->expects($this->once())->method('assertOpen')->with(self::EDGE, self::CASE_DATA, 'case-1', 'behandelaar');
		$this->authorizer->method('isTransitionGroupAuthorized')->willReturn(true);
		$this->guards->method('evaluateAll')->willReturn([]);

		$this->assertTrue($this->guard()->check(object: self::CASE_DATA, action: 'edge-start', userId: 'behandelaar')->isAllowed());
	}

	/**
	 * A caller outside the edge's groups and roles is refused before any guard runs.
	 */
	public function testUnauthorizedCallerIsRefused(): void {
		$this->templates->method('getTransitionForCase')->willReturn(self::EDGE);
		$this->authorizer->method('isTransitionGroupAuthorized')->willReturn(false);
		$this->guards->expects($this->never())->method('evaluateAll');

		$result = $this->guard()->check(object: self::CASE_DATA, action: 'edge-start', userId: 'stagiair');

		$this->assertFalse($result->isAllowed());
		$this->assertSame(CaseEdgeGuard::NOT_AUTHORIZED, $result->getMessage());
	}

	/**
	 * The first failing guard's message is the refusal.
	 */
	public function testFirstFailingGuardIsTheRefusal(): void {
		$this->templates->method('getTransitionForCase')->willReturn(self::EDGE);
		$this->authorizer->method('isTransitionGroupAuthorized')->willReturn(true);
		$this->guards->expects($this->once())->method('evaluateAll')->with(self::EDGE['guards'], self::CASE_DATA, 'behandelaar')->willReturn([
			['type' => 'checklist', 'passed' => true, 'failureMessage' => null],
			['type' => 'requiredField', 'passed' => false, 'failureMessage' => 'Vul eerst de titel in.'],
			['type' => 'capacity', 'passed' => false, 'failureMessage' => 'De status zit vol.'],
		]);

		$result = $this->guard()->check(object: self::CASE_DATA, action: 'edge-start', userId: 'behandelaar');

		$this->assertFalse($result->isAllowed());
		$this->assertSame('Vul eerst de titel in.', $result->getMessage());
	}

	/**
	 * A failed guard without a message still refuses, with the generic sentence.
	 */
	public function testFailedGuardWithoutMessageRefusesGenerically(): void {
		$this->templates->method('getTransitionForCase')->willReturn(self::EDGE);
		$this->authorizer->method('isTransitionGroupAuthorized')->willReturn(true);
		$this->guards->method('evaluateAll')->willReturn([['type' => 'roleGuard', 'passed' => false, 'failureMessage' => null]]);

		$this->assertSame(CaseEdgeGuard::GUARD_FAILED, $this->guard()->check(object: self::CASE_DATA, action: 'edge-start', userId: 'behandelaar')->getMessage());
	}

	/**
	 * All checks holding allows the edge.
	 */
	public function testAllChecksHoldingAllows(): void {
		$this->templates->method('getTransitionForCase')->willReturn(self::EDGE);
		$this->authorizer->method('isTransitionGroupAuthorized')->willReturn(true);
		$this->guards->method('evaluateAll')->willReturn([['type' => 'requiredField', 'passed' => true, 'failureMessage' => null]]);

		$this->assertTrue($this->guard()->check(object: self::CASE_DATA, action: 'edge-start', userId: 'behandelaar')->isAllowed());
	}

	/**
	 * The case id is read from @self when OpenRegister passes a rendered object.
	 */
	public function testCaseIdIsReadFromSelf(): void {
		$case = ['@self' => ['id' => 'case-9'], 'caseType' => 'ct-1', 'status' => 'st-ontvangen'];
		$this->templates->method('getTransitionForCase')->willReturn(self::EDGE);
		$this->declarations->expects($this->once())->method('assertOpen')->with(self::EDGE, $case, 'case-9', '');
		$this->authorizer->method('isTransitionGroupAuthorized')->willReturn(true);
		$this->guards->method('evaluateAll')->willReturn([]);

		$this->guard()->check(object: $case, action: 'edge-start', userId: '');
	}

	/**
	 * refusal() answers today's typed shapes: 403 for an unauthorized caller.
	 */
	public function testRefusalForUnauthorizedIsForbidden(): void {
		$this->templates->method('getTransitionForCase')->willReturn(self::EDGE);
		$this->authorizer->method('isTransitionGroupAuthorized')->willReturn(false);

		$refusal = $this->guard()->refusal(object: self::CASE_DATA, action: 'edge-start', userId: 'stagiair');

		$this->assertInstanceOf(RefusedException::class, $refusal);
		$this->assertSame(CaseEdgeGuard::RULE_NOT_AUTHORIZED, $refusal->getRule());
		$this->assertSame(RefusedException::STATUS_FORBIDDEN, $refusal->getStatus());
	}

	/**
	 * refusal() lists every failed guard, as the case page shows them.
	 */
	public function testRefusalListsEveryFailedGuard(): void {
		$this->templates->method('getTransitionForCase')->willReturn(self::EDGE);
		$this->authorizer->method('isTransitionGroupAuthorized')->willReturn(true);
		$this->guards->method('evaluateAll')->willReturn([
			['type' => 'checklist', 'passed' => true, 'failureMessage' => null],
			['type' => 'requiredField', 'passed' => false, 'failureMessage' => 'Vul eerst de titel in.'],
			['type' => 'capacity', 'passed' => false, 'failureMessage' => 'De status zit vol.'],
		]);

		$refusal = $this->guard()->refusal(object: self::CASE_DATA, action: 'edge-start', userId: 'behandelaar');

		$this->assertInstanceOf(GuardFailedException::class, $refusal);
		$this->assertSame(['requiredField', 'capacity'], array_column($refusal->getFailedGuards(), 'type'));
	}

	/**
	 * refusal() passes a declaration's own refusal through unchanged, and is null when everything holds.
	 */
	public function testRefusalPassesDeclarationThroughAndIsNullWhenAllowed(): void {
		$withheld = new RefusedException(rule: 'transition-withheld', sentence: 'De zienswijze is nog niet binnen.', status: RefusedException::STATUS_REFUSED);
		$this->templates->method('getTransitionForCase')->willReturn(self::EDGE);
		$this->declarations->method('assertOpen')->willReturnOnConsecutiveCalls($this->throwException($withheld), null);
		$this->authorizer->method('isTransitionGroupAuthorized')->willReturn(true);
		$this->guards->method('evaluateAll')->willReturn([]);

		$this->assertSame($withheld, $this->guard()->refusal(object: self::CASE_DATA, action: 'edge-start', userId: 'behandelaar'));
		$this->assertNull($this->guard()->refusal(object: self::CASE_DATA, action: 'edge-start', userId: 'behandelaar'));
	}

	/**
	 * judge() keeps every evaluated guard, passed or not, for the status record.
	 */
	public function testJudgeKeepsEveryEvaluationWhenTheMoveMayGo(): void {
		$evaluated = [
			['type' => 'checklist', 'passed' => true, 'failureMessage' => null],
			['type' => 'requiredField', 'passed' => true, 'failureMessage' => null],
		];
		$this->authorizer->method('isTransitionGroupAuthorized')->willReturn(true);
		$this->guards->method('evaluateAll')->willReturn($evaluated);
		$this->templates->expects($this->never())->method('getTransitionForCase');

		$judgement = $this->guard()->judge(transition: self::EDGE, object: self::CASE_DATA, caseId: 'case-1', userId: 'behandelaar');

		$this->assertNull($judgement->refusal);
		$this->assertSame($evaluated, $judgement->evaluatedGuards);
	}

	/**
	 * judge() answers a failed guard with only the failures, and keeps all evaluations beside it.
	 */
	public function testJudgeSeparatesFailuresFromEvaluations(): void {
		$evaluated = [
			['type' => 'checklist', 'passed' => true, 'failureMessage' => null],
			['type' => 'requiredField', 'passed' => false, 'failureMessage' => 'Vul eerst de titel in.'],
		];
		$this->authorizer->method('isTransitionGroupAuthorized')->willReturn(true);
		$this->guards->method('evaluateAll')->willReturn($evaluated);

		$judgement = $this->guard()->judge(transition: self::EDGE, object: self::CASE_DATA, caseId: 'case-1', userId: 'behandelaar');

		$this->assertInstanceOf(GuardFailedException::class, $judgement->refusal);
		$this->assertSame([$evaluated[1]], $judgement->refusal->getFailedGuards());
		$this->assertSame($evaluated, $judgement->evaluatedGuards);
	}

	/**
	 * judge() hands the declarations the case id it is given, not one read from the object.
	 */
	public function testJudgeUsesTheGivenCaseId(): void {
		$this->declarations->expects($this->once())->method('assertOpen')->with(self::EDGE, self::CASE_DATA, 'asked-id', 'behandelaar');
		$this->authorizer->method('isTransitionGroupAuthorized')->willReturn(false);

		$judgement = $this->guard()->judge(transition: self::EDGE, object: self::CASE_DATA, caseId: 'asked-id', userId: 'behandelaar');

		$this->assertInstanceOf(RefusedException::class, $judgement->refusal);
		$this->assertSame([], $judgement->evaluatedGuards);
	}

	/**
	 * OpenRegister hands the incoming data, already at the target status; the guard judges the case as stored.
	 *
	 * @return void
	 */
	public function testATransitionIsJudgedOnTheStoredCase(): void {
		$stored = new ObjectEntity();
		$stored->setUuid('case-1');
		$stored->setObject(['caseType' => 'ct-1', 'status' => 'st-ontvangen']);
		$incoming = ['id' => 'case-1', 'caseType' => 'ct-1', 'status' => 'st-behandeling'];

		$this->templates->method('getTransitionForCase')->willReturn(self::EDGE);
		$this->authorizer->method('isTransitionGroupAuthorized')->willReturn(true);
		$this->guards->expects($this->once())->method('evaluateAll')->with(
			self::EDGE['guards'],
			$this->callback(callback: static fn (array $case): bool => $case['status'] === 'st-ontvangen' && $case['id'] === 'case-1'),
			'behandelaar'
		)->willReturn([['type' => 'statusChecklist', 'passed' => true, 'failureMessage' => null]]);

		$result = $this->guard()->checkTransition(
			context: new LifecycleGuardContext(object: $incoming, stored: $stored, action: 'edge-start', userId: 'behandelaar')
		);

		$this->assertTrue(condition: $result->isAllowed());
	}

	/**
	 * The guard as OpenRegister's inputs source, over the given closing choice.
	 *
	 * @param array<string, mixed> $choice What TransitionDeclarations answers for the edge.
	 */
	private function inputsGuard(array $choice): CaseEdgeGuard {
		$moves = $this->createMock(TransitionDeclarations::class);
		$moves->method('closingChoice')->with(self::EDGE, self::CASE_DATA)->willReturn($choice);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'nl:' . $text);

		return new CaseEdgeGuard(
			templates: $this->templates,
			declarations: $this->declarations,
			authorizer: $this->authorizer,
			guardRegistry: $this->guards,
			specReader: $this->specReader,
			inputs: new ClosingEdgeInputs(moves: $moves, l10n: $l10n),
		);
	}

	/**
	 * A closing edge asks for the result, required, out of the case type's results.
	 */
	public function testAClosingEdgeAsksForTheResultOutOfTheCaseTypesResults(): void {
		$this->templates->method('getTransitionForCase')->with(self::CASE_DATA, 'edge-start')->willReturn(self::EDGE);

		$inputs = $this->inputsGuard(['closesCase' => true, 'resultTypes' => [['id' => 'rt-1', 'name' => 'Toegekend'], ['id' => 'rt-2', 'name' => 'Afgewezen']]])
			->inputsFor(object: self::CASE_DATA, action: 'edge-start', userId: 'behandelaar');

		$this->assertSame(
			[['field' => 'resultType', 'required' => true, 'label' => 'nl:Result', 'options' => [['value' => 'rt-1', 'label' => 'Toegekend'], ['value' => 'rt-2', 'label' => 'Afgewezen']]]],
			$inputs
		);
	}

	/**
	 * A closing edge of a case type without results still asks for one, without options.
	 */
	public function testAClosingEdgeWithoutResultsStillAsksForOne(): void {
		$this->templates->method('getTransitionForCase')->willReturn(self::EDGE);

		$this->assertSame(
			[['field' => 'resultType', 'required' => true, 'label' => 'nl:Result']],
			$this->inputsGuard(['closesCase' => true, 'resultTypes' => []])->inputsFor(object: self::CASE_DATA, action: 'edge-start', userId: '')
		);
	}

	/**
	 * Any other edge asks for nothing.
	 */
	public function testAnOrdinaryEdgeAsksForNothing(): void {
		$this->templates->method('getTransitionForCase')->willReturn(self::EDGE);

		$this->assertSame([], $this->inputsGuard(['closesCase' => false, 'resultTypes' => []])->inputsFor(object: self::CASE_DATA, action: 'edge-start', userId: ''));
	}

	/**
	 * An edge the case's template does not list asks for nothing; without the declarations reader the declared inputs stay.
	 */
	public function testAnUnlistedEdgeAsksForNothingAndNoReaderKeepsTheDeclaredInputs(): void {
		$this->templates->method('getTransitionForCase')->willReturn(null);

		$this->assertSame([], $this->inputsGuard(['closesCase' => true, 'resultTypes' => []])->inputsFor(object: self::CASE_DATA, action: 'edge-gone', userId: ''));
		$this->assertNull($this->guard()->inputsFor(object: self::CASE_DATA, action: 'edge-start', userId: ''));
	}
}
