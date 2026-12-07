<?php

/**
 * Unit tests for MandaatVerifier: a beschikking approval asks decidiq's check
 * for the act its case type declares for that kind of decision, with the levy
 * in cents; an undeclared act, an unreadable case type and an unreachable
 * register refuse, and an act decidiq does not authorise is an insufficient
 * mandate.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Service\DecisionDocument\MandaatVerifier;
use OCA\Dossiq\Service\Mandate\DecidiqMandates;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\Dossiq\Service\DecisionDocument\MandaatVerifier
 *
 * @uses \OCA\Dossiq\Exception\RefusedException
 */
class MandaatVerifierTest extends TestCase {

	private DecidiqMandates&MockObject $mandates;

	private CaseStatusStore&MockObject $cases;

	private CaseTypeResolverInterface&MockObject $caseTypes;

	protected function setUp(): void {
		parent::setUp();
		$this->mandates  = $this->createMock(DecidiqMandates::class);
		$this->cases     = $this->createMock(CaseStatusStore::class);
		$this->caseTypes = $this->createMock(CaseTypeResolverInterface::class);
		$this->cases->method('loadCase')->willReturnCallback(
			static fn (string $id): ?array => ($id === 'case-1' ? ['caseType' => 'ct-1'] : null)
		);
	}//end setUp()

	private function verifier(): MandaatVerifier {
		return new MandaatVerifier($this->mandates, $this->cases, $this->caseTypes, $this->createMock(LoggerInterface::class));
	}//end verifier()

	/**
	 * @param array<string, mixed> $acts The case type's decisionActs.
	 */
	private function caseTypeDeclares(array $acts): void {
		$this->caseTypes->method('effectiveCaseType')->with('ct-1')->willReturn(['title' => 'Vergunning', 'decisionActs' => $acts]);
	}//end caseTypeDeclares()

	/**
	 * @return array<string, mixed>
	 */
	private function decision(array $extra = []): array {
		return $extra + ['caseId' => 'case-1', 'decisionType' => 'toekenning', 'feeAmount' => 12.34];
	}//end decision()

	public function testAnAuthorisedApprovalCarriesTheActAndAllocation(): void {
		$this->caseTypeDeclares(['toekenning' => 'vergunning-toekennen', 'rejection' => 'vergunning-weigeren']);
		$this->mandates->expects($this->once())->method('check')
			->with('jan', 'vergunning-toekennen', 1234)
			->willReturn(['authorised' => true, 'allocation' => 'deleg-7', 'reason' => '']);

		$this->assertSame(
			['act' => 'vergunning-toekennen', 'allocation' => 'deleg-7'],
			$this->verifier()->grantFor($this->decision(), 'jan')
		);
	}//end testAnAuthorisedApprovalCarriesTheActAndAllocation()

	public function testADecisionWithoutALevyAsksWithoutAnAmount(): void {
		$this->caseTypeDeclares(['rejection' => 'vergunning-weigeren']);
		$this->mandates->expects($this->once())->method('check')
			->with('jan', 'vergunning-weigeren', null)
			->willReturn(['authorised' => true, 'allocation' => 'deleg-8', 'reason' => '']);

		$grant = $this->verifier()->grantFor($this->decision(['decisionType' => 'rejection', 'feeAmount' => null]), 'jan');
		$this->assertSame('vergunning-weigeren', $grant['act']);
	}//end testADecisionWithoutALevyAsksWithoutAnAmount()

	public function testAnActDecidiqDoesNotAuthoriseIsAnInsufficientMandate(): void {
		$this->caseTypeDeclares(['toekenning' => 'vergunning-toekennen']);
		$this->mandates->method('check')->willReturn(['authorised' => false, 'allocation' => '', 'reason' => 'over-ceiling']);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('mandaat_insufficient');
		$this->verifier()->grantFor($this->decision(), 'jan');
	}//end testAnActDecidiqDoesNotAuthoriseIsAnInsufficientMandate()

	public function testAnUnreachableRegisterRefusesAsUndetermined(): void {
		$this->caseTypeDeclares(['toekenning' => 'vergunning-toekennen']);
		$this->mandates->method('check')->willReturn(null);

		try {
			$this->verifier()->grantFor($this->decision(), 'jan');
			$this->fail('An unreachable register answered.');
		} catch (RefusedException $e) {
			$this->assertSame('mandate-register-unreadable', $e->getRule());
			$this->assertSame(RefusedException::STATUS_INDETERMINATE, $e->getStatus());
		}
	}//end testAnUnreachableRegisterRefusesAsUndetermined()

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
	public function testAnUndeclaredActRefusesWithoutAskingDecidiq(array $acts, array $extra): void {
		$this->caseTypeDeclares($acts);
		$this->mandates->expects($this->never())->method('check');

		try {
			$this->verifier()->grantFor($this->decision($extra), 'jan');
			$this->fail('An undeclared act was checked.');
		} catch (RefusedException $e) {
			$this->assertSame('mandate-act-undeclared', $e->getRule());
			$this->assertSame(RefusedException::STATUS_REFUSED, $e->getStatus());
		}
	}//end testAnUndeclaredActRefusesWithoutAskingDecidiq()

	public function testAnUnreadableCaseTypeRefusesAsUndetermined(): void {
		$this->caseTypes->method('effectiveCaseType')->willThrowException(new RuntimeException('index down'));
		$this->mandates->expects($this->never())->method('check');

		try {
			$this->verifier()->grantFor($this->decision(), 'jan');
			$this->fail('An unreadable case type answered.');
		} catch (RefusedException $e) {
			$this->assertSame('mandate-act-unreadable', $e->getRule());
			$this->assertSame(RefusedException::STATUS_INDETERMINATE, $e->getStatus());
		}
	}//end testAnUnreadableCaseTypeRefusesAsUndetermined()
}//end class
