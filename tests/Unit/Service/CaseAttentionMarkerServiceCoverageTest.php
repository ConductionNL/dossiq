<?php

/**
 * CaseAttentionMarkerService: the edges of declaration checking, falling back to the shipped set and standing markers.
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

use DateTimeImmutable;
use OCA\Dossiq\Service\CaseAttentionConditionService;
use OCA\Dossiq\Service\CaseAttentionMarkerService;
use OCA\Dossiq\Service\CaseTypeResolver;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The paths CaseAttentionMarkerTest does not walk.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseAttentionMarkerService::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseAttentionConditionService::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseUnderJudgement::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReferenceId::class)]
class CaseAttentionMarkerServiceCoverageTest extends TestCase {

	/**
	 * A whole declaration.
	 *
	 * @param string $id The marker id.
	 *
	 * @return array<string, string> The declaration.
	 */
	private function whole(string $id): array {
		return [
			'id' => $id,
			'tab' => 'case-data-panel',
			'raiseWhen' => 'term-exceeded',
			'clearWhen' => CaseAttentionMarkerService::CLEAR_CONDITION,
		];
	}//end whole()

	/**
	 * The service over a resolver answering one case type.
	 *
	 * @param array<string, mixed>               $caseType   The effective case type.
	 * @param CaseAttentionConditionService|null $conditions The conditions, null for none.
	 *
	 * @return CaseAttentionMarkerService The service.
	 */
	private function service(array $caseType = [], ?CaseAttentionConditionService $conditions = null): CaseAttentionMarkerService {
		$resolver = $this->createMock(originalClassName: CaseTypeResolver::class);
		$resolver->method('effectiveCaseType')->willReturn($caseType);

		return new CaseAttentionMarkerService(resolver: $resolver, logger: new NullLogger(), conditions: $conditions);
	}//end service()

	/**
	 * The context is the condition service's, and none without one.
	 *
	 * @return void
	 */
	public function testContextForPassesThroughOrAnswersNothing(): void {
		$conditions = $this->createMock(originalClassName: CaseAttentionConditionService::class);
		$conditions->expects($this->once())->method('contextFor')->with('case-9')
			->willReturn(['adviceRequests' => [['status' => 'requested']]]);

		self::assertSame(
			expected: ['adviceRequests' => [['status' => 'requested']]],
			actual: $this->service(conditions: $conditions)->contextFor(caseId: 'case-9')
		);
		self::assertSame(expected: [], actual: $this->service()->contextFor(caseId: 'case-9'));
	}//end testContextForPassesThroughOrAnswersNothing()

	/**
	 * A non-array entry is not a declaration, and a declaration without an id is named by its place.
	 *
	 * @return void
	 */
	public function testANonDeclarationAndAnIdlessOneAreNamedByPlace(): void {
		$problems = $this->service()->validateDeclarations(
			declarations: [
				'just a string',
				['tab' => 'case-data-panel', 'raiseWhen' => 'term-exceeded', 'clearWhen' => CaseAttentionMarkerService::CLEAR_CONDITION],
			]
		);

		self::assertSame(
			expected: ['Marker 1 is not a declaration.', 'The marker 2 has no id.'],
			actual: $problems
		);
	}//end testANonDeclarationAndAnIdlessOneAreNamedByPlace()

	/**
	 * A repeated id is refused as declared twice, once.
	 *
	 * @return void
	 */
	public function testADuplicateIdIsRefused(): void {
		$problems = $this->service()->validateDeclarations(declarations: [$this->whole(id: 'a'), $this->whole(id: 'a')]);
		self::assertSame(expected: ['The marker "a" is declared twice.'], actual: $problems);
	}//end testADuplicateIdIsRefused()

	/**
	 * A case type that cannot be read is logged and the shipped set is used.
	 *
	 * @return void
	 */
	public function testAnUnreadableCaseTypeFallsBackToTheShippedSet(): void {
		$resolver = $this->createMock(originalClassName: CaseTypeResolver::class);
		$resolver->expects($this->once())->method('effectiveCaseType')->with('ct-1')
			->willThrowException(new RuntimeException('gone'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('shipped set'),
			['caseType' => ' ct-1 ', 'error' => 'gone']
		);

		$service = new CaseAttentionMarkerService(resolver: $resolver, logger: $logger);
		self::assertSame(
			expected: CaseAttentionMarkerService::SHIPPED_MARKERS,
			actual: $service->declarationsFor(caseTypeId: ' ct-1 ')
		);
	}//end testAnUnreadableCaseTypeFallsBackToTheShippedSet()

	/**
	 * Non-array and disabled declarations are dropped; whole enabled ones are kept.
	 *
	 * @return void
	 */
	public function testNonArrayAndDisabledDeclarationsAreDropped(): void {
		$disabled = $this->whole(id: 'off');
		$disabled['enabled'] = false;
		$service = $this->service(caseType: ['attentionMarkers' => ['junk', $disabled, $this->whole(id: 'on')]]);

		self::assertSame(
			expected: ['on'],
			actual: array_column($service->declarationsFor(caseTypeId: 'ct-1'), 'id')
		);
	}//end testNonArrayAndDisabledDeclarationsAreDropped()

	/**
	 * Without a condition service a standing marker is kept as it stands, and the rest raise nothing.
	 *
	 * @return void
	 */
	public function testWithoutConditionsAStandingMarkerIsKept(): void {
		$service = $this->service(caseType: ['attentionMarkers' => [$this->whole(id: 'late'), $this->whole(id: 'other')]]);
		$row = ['marker' => 'late', 'tab' => 'case-data-panel', 'reason' => 'x', 'raisedAt' => '2026-01-01T00:00:00+00:00'];
		$case = [
			'caseType' => 'ct-1',
			'attentionMarkers' => ['junk', ['marker' => '', 'raisedAt' => ''], $row],
		];

		self::assertSame(
			expected: ['attentionMarkers' => [$row], 'hasAttentionMarkers' => true],
			actual: $service->resolve(case: $case, now: new DateTimeImmutable('2026-06-01'))
		);
	}//end testWithoutConditionsAStandingMarkerIsKept()

	/**
	 * Markers that are not a list keep nothing and stand nowhere.
	 *
	 * @return void
	 */
	public function testMarkersThatAreNotAListKeepNothing(): void {
		$service = $this->service(caseType: ['attentionMarkers' => [$this->whole(id: 'late')]]);

		self::assertSame(
			expected: ['attentionMarkers' => [], 'hasAttentionMarkers' => false],
			actual: $service->resolve(case: ['caseType' => 'ct-1', 'attentionMarkers' => 'broken'])
		);
	}//end testMarkersThatAreNotAListKeepNothing()

	/**
	 * A standing marker whose raisedAt is empty is restamped with today.
	 *
	 * @return void
	 */
	public function testAStandingMarkerWithoutAMomentIsRestamped(): void {
		$service = $this->service(
			caseType: ['attentionMarkers' => [$this->whole(id: 'late')]],
			conditions: new CaseAttentionConditionService(logger: new NullLogger())
		);
		$now = new DateTimeImmutable('2026-06-01T00:00:00+00:00');
		$case = [
			'caseType' => 'ct-1',
			'deadline' => '2026-01-01',
			'attentionMarkers' => [['marker' => 'late', 'raisedAt' => '']],
		];

		$markers = $service->evaluate(case: $case, now: $now, context: []);
		self::assertSame(expected: ['late'], actual: array_column($markers, 'marker'));
		self::assertSame(expected: $now->format('c'), actual: $markers[0]['raisedAt']);
	}//end testAStandingMarkerWithoutAMomentIsRestamped()
}//end class
