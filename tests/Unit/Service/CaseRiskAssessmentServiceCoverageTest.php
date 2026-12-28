<?php

/**
 * CaseRiskAssessmentService: the impact a level implies, and assessments that are not blocks.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseRiskAssessmentService;
use OCA\Dossiq\Service\CaseTypeResolver;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The paths CaseRiskAssessmentTest does not walk.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseRiskAssessmentService::class)]
class CaseRiskAssessmentServiceCoverageTest extends TestCase {

	/**
	 * An assessment that is not a block reads as none, in describe() and in the mirror.
	 *
	 * @return void
	 */
	public function testAnAssessmentThatIsNotABlockIsNone(): void {
		$service = new CaseRiskAssessmentService();
		$case = ['riskAssessment' => 'high'];

		self::assertSame(
			expected: ['present' => false, 'level' => '', 'ground' => '', 'assessor' => '', 'assessedAt' => '', 'reviewDate' => '', 'dueForReview' => false],
			actual: $service->describe(case: $case)
		);
		self::assertSame(expected: ['riskLevel' => null], actual: $service->resolve(case: $case));
		self::assertSame(expected: '', actual: $service->impactFor(case: $case));
	}//end testAnAssessmentThatIsNotABlockIsNone()

	/**
	 * Each level implies its impact, critical collapsing onto high; no level implies none.
	 *
	 * @return void
	 */
	public function testImpactForEachLevel(): void {
		$service = new CaseRiskAssessmentService();

		self::assertSame(expected: 'low', actual: $service->impactFor(case: ['riskAssessment' => ['level' => 'low']]));
		self::assertSame(expected: 'medium', actual: $service->impactFor(case: ['riskAssessment' => ['level' => 'medium']]));
		self::assertSame(expected: 'high', actual: $service->impactFor(case: ['riskAssessment' => ['level' => 'critical']]));
		self::assertSame(expected: '', actual: $service->impactFor(case: ['riskAssessment' => ['level' => 'extreme']]));
		self::assertSame(expected: '', actual: $service->impactFor(case: []));
	}//end testImpactForEachLevel()

	/**
	 * A case type that declared it gets the impact; one that did not, or no case type, gets none.
	 *
	 * @return void
	 */
	public function testImpactFromRiskFollowsTheCaseTypeDeclaration(): void {
		$resolver = $this->createMock(originalClassName: CaseTypeResolver::class);
		$resolver->method('effectiveCaseType')->willReturnCallback(
			static fn (string $id): array => ['ct-on' => ['impactFromRisk' => true], 'ct-truthy' => ['impactFromRisk' => 1]][$id] ?? []
		);
		$service = new CaseRiskAssessmentService(resolver: $resolver);
		$case = ['riskAssessment' => ['level' => 'critical']];

		self::assertSame(expected: 'high', actual: $service->impactFromRisk(case: $case, caseTypeId: ' ct-on '));
		self::assertSame(expected: '', actual: $service->impactFromRisk(case: $case, caseTypeId: 'ct-truthy'));
		self::assertSame(expected: '', actual: $service->impactFromRisk(case: $case, caseTypeId: 'ct-off'));
		self::assertSame(expected: '', actual: $service->impactFromRisk(case: $case, caseTypeId: '  '));
		self::assertSame(expected: '', actual: $service->impactFromRisk(case: ['riskAssessment' => 'x'], caseTypeId: 'ct-on'));
	}//end testImpactFromRiskFollowsTheCaseTypeDeclaration()

	/**
	 * A case type that cannot be read is logged and reads no impact from risk.
	 *
	 * @return void
	 */
	public function testAnUnreadableCaseTypeReadsNoImpact(): void {
		$resolver = $this->createMock(originalClassName: CaseTypeResolver::class);
		$resolver->method('effectiveCaseType')->willThrowException(new RuntimeException('gone'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('impact from risk'),
			['caseType' => 'ct-1', 'error' => 'gone']
		);

		$service = new CaseRiskAssessmentService(resolver: $resolver, logger: $logger);
		self::assertSame(expected: '', actual: $service->impactFromRisk(case: ['riskAssessment' => ['level' => 'high']], caseTypeId: 'ct-1'));
	}//end testAnUnreadableCaseTypeReadsNoImpact()
}//end class
