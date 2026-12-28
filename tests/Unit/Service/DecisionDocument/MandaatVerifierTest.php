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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDefinition::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentStatuses::class)]
#[CoversClass(\OCA\Dossiq\Service\DecisionDocument\MandaatVerifier::class)]
class MandaatVerifierTest extends TestCase {

	/**
	 * The case store: case-1 has case type ct-1, every other case is unknown.
	 *
	 * @var CaseStatusStore&MockObject
	 */
	private CaseStatusStore&MockObject $cases;

	/**
	 * The case-type resolver.
	 *
	 * @var CaseTypeResolverInterface&MockObject
	 */
	private CaseTypeResolverInterface&MockObject $caseTypes;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->cases     = $this->createMock(originalClassName: CaseStatusStore::class);
		$this->caseTypes = $this->createMock(originalClassName: CaseTypeResolverInterface::class);
		$this->cases->method('loadCase')->willReturnCallback(
			static function (string $id): ?array {
				if ($id === 'case-1') {
					return ['caseType' => 'ct-1'];
				}

				return null;
			}
		);
	}//end setUp()

	/**
	 * The verifier under test.
	 *
	 * @return MandaatVerifier
	 */
	private function verifier(): MandaatVerifier {
		return new MandaatVerifier(cases: $this->cases, caseTypes: $this->caseTypes, logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end verifier()

	/**
	 * Let case type ct-1 declare these acts and properties.
	 *
	 * @param array<string, mixed> $acts  The case type's decisionActs.
	 * @param array<string, mixed> $extra Further case-type properties.
	 *
	 * @return void
	 */
	private function caseTypeDeclares(array $acts, array $extra = []): void {
		$this->caseTypes->method('effectiveCaseType')->with('ct-1')->willReturn($extra + ['title' => 'Vergunning', 'decisionActs' => $acts]);
	}//end caseTypeDeclares()

	/**
	 * A toekenning on case-1 with a levy.
	 *
	 * @param array<string, mixed> $extra Overrides on the beschikking.
	 *
	 * @return array<string, mixed>
	 */
	private function decision(array $extra = []): array {
		return $extra + ['caseId' => 'case-1', 'decisionType' => 'toekenning', 'feeAmount' => 12.34];
	}//end decision()

	/**
	 * The act is the one the case type declares for the decision's kind, trimmed.
	 *
	 * @return void
	 */
	public function testTheActIsTheOneDeclaredForTheKindOfDecision(): void {
		$this->caseTypeDeclares(acts: ['toekenning' => 'vergunning-toekennen', 'rejection' => ' vergunning-weigeren ']);

		$this->assertSame(expected: 'vergunning-toekennen', actual: $this->verifier()->actFor(decision: $this->decision()));
		$this->assertSame(
			expected: 'vergunning-weigeren',
			actual: $this->verifier()->actFor(decision: $this->decision(extra: ['decisionType' => 'rejection']))
		);
	}//end testTheActIsTheOneDeclaredForTheKindOfDecision()

	/**
	 * Without a block, the beschikking kind keeps the approval rules it had before the core.
	 *
	 * @return void
	 */
	public function testWithoutABlockTheBeschikkingKeepsItsApprovalRules(): void {
		$this->caseTypeDeclares(acts: ['toekenning' => 'vergunning-toekennen']);

		$definition = $this->verifier()->definitionFor(decision: $this->decision());

		$this->assertSame(expected: 'beschikking', actual: $definition->kind);
		$this->assertTrue(condition: $definition->authorityRequired, message: 'A beschikking is approved under mandate or not at all.');
		$this->assertFalse(condition: $definition->remedyRequired);
		$this->assertSame(expected: 'approved-mandate', actual: $definition->storedStatus(status: 'approved'));
		$this->assertSame(expected: 'approved', actual: $definition->genericStatus(stored: 'approved-mandate'));
		$this->assertSame(expected: 'signed', actual: $definition->storedStatus(status: 'signed'));
		$this->assertSame(expected: 'vergunning-toekennen', actual: $definition->actFor(document: $this->decision()));
		$this->assertSame(expected: '', actual: $definition->actFor(document: $this->decision(extra: ['decisionType' => 'rejection'])));
		$this->assertSame(expected: '', actual: $definition->series, message: 'A beschikking is numbered at birth, not again at signing.');
		$this->assertSame(expected: 'sent', actual: $definition->genericStatus(stored: 'received-confirmation'));
	}//end testWithoutABlockTheBeschikkingKeepsItsApprovalRules()

	/**
	 * The case type's own block wins key by key; what it does not name stays the default.
	 *
	 * @return void
	 */
	public function testTheCaseTypesBlockWinsKeyByKey(): void {
		$this->caseTypeDeclares(
			acts: ['toekenning' => 'vergunning-toekennen'],
			extra: ['decisionDocuments' => ['beschikking' => ['authorityAct' => 'beschikken', 'decisionActs' => ['rejection' => 'weigeren']]]]
		);

		$definition = $this->verifier()->definitionFor(decision: $this->decision());

		$this->assertSame(
			expected: 'beschikken',
			actual: $definition->actFor(document: $this->decision()),
			message: 'The block\'s own acts replace the case type\'s.'
		);
		$this->assertSame(expected: 'weigeren', actual: $definition->actFor(document: $this->decision(extra: ['decisionType' => 'rejection'])));
		$this->assertSame(
			expected: 'approved-mandate',
			actual: $definition->storedStatus(status: 'approved'),
			message: 'Defaults the block does not name stay.'
		);
	}//end testTheCaseTypesBlockWinsKeyByKey()

	/**
	 * A block that requires a remedy clause and names none refuses as misconfigured.
	 *
	 * @return void
	 */
	public function testAnIncompleteBlockRefusesAsMisconfigured(): void {
		$this->caseTypeDeclares(acts: [], extra: ['decisionDocuments' => ['beschikking' => ['remedyRequired' => true]]]);

		try {
			$this->verifier()->definitionFor(decision: $this->decision());
			$this->fail(message: 'An incomplete block was read.');
		} catch (RefusedException $e) {
			$this->assertSame(expected: 'decision-document-misconfigured', actual: $e->getRule());
			$this->assertSame(expected: RefusedException::STATUS_REFUSED, actual: $e->getStatus());
		}
	}//end testAnIncompleteBlockRefusesAsMisconfigured()

	/**
	 * Case types and decisions that name no act.
	 *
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
	 * An act the case type does not declare refuses.
	 *
	 * @param array<string, mixed> $acts  The case type's decisionActs.
	 * @param array<string, mixed> $extra Overrides on the beschikking.
	 *
	 * @return void
	 */
	#[DataProvider('undeclared')]
	public function testAnUndeclaredActRefuses(array $acts, array $extra): void {
		$this->caseTypeDeclares(acts: $acts);

		try {
			$this->verifier()->actFor(decision: $this->decision(extra: $extra));
			$this->fail(message: 'An undeclared act was answered.');
		} catch (RefusedException $e) {
			$this->assertSame(expected: 'mandate-act-undeclared', actual: $e->getRule());
			$this->assertSame(expected: RefusedException::STATUS_REFUSED, actual: $e->getStatus());
		}
	}//end testAnUndeclaredActRefuses()

	/**
	 * A case type that cannot be read refuses as undetermined, for the act and for the kind.
	 *
	 * @return void
	 */
	public function testAnUnreadableCaseTypeRefusesAsUndetermined(): void {
		$this->caseTypes->method('effectiveCaseType')->willThrowException(new RuntimeException('index down'));

		$reads = [
			'actFor' => fn () => $this->verifier()->actFor(decision: $this->decision()),
			'definitionFor' => fn () => $this->verifier()->definitionFor(decision: $this->decision()),
		];
		foreach ($reads as $method => $read) {
			try {
				$read();
				$this->fail(message: 'An unreadable case type answered ' . $method . '.');
			} catch (RefusedException $e) {
				$this->assertSame(expected: 'mandate-act-unreadable', actual: $e->getRule());
				$this->assertSame(expected: RefusedException::STATUS_INDETERMINATE, actual: $e->getStatus());
			}
		}
	}//end testAnUnreadableCaseTypeRefusesAsUndetermined()
}//end class
