<?php

/**
 * Unit tests for MandaatVerifier: it reads the act a beschikking's case type
 * declares for its kind of decision, and the beschikking as a decision-document
 * kind (defaults under the case type's own block); an undeclared act and an
 * unreadable case type refuse, and an incomplete block refuses as
 * misconfigured. Whether the approver holds the act is decidiq's answer,
 * asked by the decision-document core.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Service\DecisionDocument\MandaatVerifier;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\Dossiq\Service\DecisionDocument\MandaatVerifier
 *
 * @uses \OCA\Dossiq\Exception\RefusedException
 * @uses \OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDefinition
 */
class MandaatVerifierTest extends TestCase {

	private CaseStatusStore&MockObject $cases;

	private CaseTypeResolverInterface&MockObject $caseTypes;

	protected function setUp(): void {
		parent::setUp();
		$this->cases     = $this->createMock(CaseStatusStore::class);
		$this->caseTypes = $this->createMock(CaseTypeResolverInterface::class);
		$this->cases->method('loadCase')->willReturnCallback(
			static fn (string $id): ?array => ($id === 'case-1' ? ['caseType' => 'ct-1'] : null)
		);
	}//end setUp()

	private function verifier(): MandaatVerifier {
		return new MandaatVerifier(cases: $this->cases, caseTypes: $this->caseTypes, logger: $this->createMock(LoggerInterface::class));
	}//end verifier()

	/**
	 * @param array<string, mixed> $acts  The case type's decisionActs.
	 * @param array<string, mixed> $extra Further case-type properties.
	 */
	private function caseTypeDeclares(array $acts, array $extra = []): void {
		$this->caseTypes->method('effectiveCaseType')->with('ct-1')->willReturn($extra + ['title' => 'Vergunning', 'decisionActs' => $acts]);
	}//end caseTypeDeclares()

	/**
	 * @return array<string, mixed>
	 */
	private function decision(array $extra = []): array {
		return $extra + ['caseId' => 'case-1', 'decisionType' => 'toekenning', 'feeAmount' => 12.34];
	}//end decision()

	public function testTheActIsTheOneDeclaredForTheKindOfDecision(): void {
		$this->caseTypeDeclares(acts: ['toekenning' => 'vergunning-toekennen', 'rejection' => ' vergunning-weigeren ']);

		$this->assertSame('vergunning-toekennen', $this->verifier()->actFor(decision: $this->decision()));
		$this->assertSame('vergunning-weigeren', $this->verifier()->actFor(decision: $this->decision(extra: ['decisionType' => 'rejection'])));
	}//end testTheActIsTheOneDeclaredForTheKindOfDecision()

	public function testWithoutABlockTheBeschikkingKeepsItsApprovalRules(): void {
		$this->caseTypeDeclares(acts: ['toekenning' => 'vergunning-toekennen']);

		$definition = $this->verifier()->definitionFor(decision: $this->decision());

		$this->assertSame('beschikking', $definition->kind);
		$this->assertTrue($definition->authorityRequired, 'A beschikking is approved under mandate or not at all.');
		$this->assertFalse($definition->remedyRequired);
		$this->assertSame('approved-mandate', $definition->storedStatus(status: 'approved'));
		$this->assertSame('approved', $definition->genericStatus(stored: 'approved-mandate'));
		$this->assertSame('signed', $definition->storedStatus(status: 'signed'));
		$this->assertSame('vergunning-toekennen', $definition->actFor(document: $this->decision()));
		$this->assertSame('', $definition->actFor(document: $this->decision(extra: ['decisionType' => 'rejection'])));
		$this->assertSame('beschikking', $definition->series);
		$this->assertSame('B', $definition->defaultPrefix);
	}//end testWithoutABlockTheBeschikkingKeepsItsApprovalRules()

	public function testTheCaseTypesBlockWinsKeyByKey(): void {
		$this->caseTypeDeclares(
			acts: ['toekenning' => 'vergunning-toekennen'],
			extra: ['decisionDocuments' => ['beschikking' => ['authorityAct' => 'beschikken', 'decisionActs' => ['rejection' => 'weigeren']]]]
		);

		$definition = $this->verifier()->definitionFor(decision: $this->decision());

		$this->assertSame('beschikken', $definition->actFor(document: $this->decision()), 'The block\'s own acts replace the case type\'s.');
		$this->assertSame('weigeren', $definition->actFor(document: $this->decision(extra: ['decisionType' => 'rejection'])));
		$this->assertSame('approved-mandate', $definition->storedStatus(status: 'approved'), 'Defaults the block does not name stay.');
	}//end testTheCaseTypesBlockWinsKeyByKey()

	public function testAnIncompleteBlockRefusesAsMisconfigured(): void {
		$this->caseTypeDeclares(acts: [], extra: ['decisionDocuments' => ['beschikking' => ['remedyRequired' => true]]]);

		try {
			$this->verifier()->definitionFor(decision: $this->decision());
			$this->fail('An incomplete block was read.');
		} catch (RefusedException $e) {
			$this->assertSame('decision-document-misconfigured', $e->getRule());
			$this->assertSame(RefusedException::STATUS_REFUSED, $e->getStatus());
		}
	}//end testAnIncompleteBlockRefusesAsMisconfigured()

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}>
	 */
	public static function undeclared(): array {
		return [
			'kind not in the map'    => [['rejection' => 'vergunning-weigeren'], []],
			'empty act'              => [['toekenning' => '  '], []],
			'act is not a string'    => [['toekenning' => ['x']], []],
			'decision names no kind' => [['toekenning' => 'vergunning-toekennen'], ['decisionType' => '']],
			'case without case type' => [['toekenning' => 'vergunning-toekennen'], ['caseId' => 'case-2']],
			'decision without case'  => [['toekenning' => 'vergunning-toekennen'], ['caseId' => '']],
		];
	}//end undeclared()

	/**
	 * @dataProvider undeclared
	 *
	 * @param array<string, mixed> $acts  The case type's decisionActs.
	 * @param array<string, mixed> $extra Overrides on the beschikking.
	 */
	public function testAnUndeclaredActRefuses(array $acts, array $extra): void {
		$this->caseTypeDeclares(acts: $acts);

		try {
			$this->verifier()->actFor(decision: $this->decision(extra: $extra));
			$this->fail('An undeclared act was answered.');
		} catch (RefusedException $e) {
			$this->assertSame('mandate-act-undeclared', $e->getRule());
			$this->assertSame(RefusedException::STATUS_REFUSED, $e->getStatus());
		}
	}//end testAnUndeclaredActRefuses()

	public function testAnUnreadableCaseTypeRefusesAsUndetermined(): void {
		$this->caseTypes->method('effectiveCaseType')->willThrowException(new RuntimeException('index down'));

		foreach (['actFor', 'definitionFor'] as $method) {
			try {
				$this->verifier()->$method(decision: $this->decision());
				$this->fail('An unreadable case type answered ' . $method . '.');
			} catch (RefusedException $e) {
				$this->assertSame('mandate-act-unreadable', $e->getRule());
				$this->assertSame(RefusedException::STATUS_INDETERMINATE, $e->getStatus());
			}
		}
	}//end testAnUnreadableCaseTypeRefusesAsUndetermined()
}//end class
