<?php

/**
 * PhaseTermService guard, stop-filter and chain-split edge tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Dossiq\Service\CaseTermsService;
use OCA\Dossiq\Service\ChainTermSplitter;
use OCA\Dossiq\Service\PhaseTermService;
use OCA\Dossiq\Service\TermDeclarationReader;
use OCA\Dossiq\Service\TermService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Edges of entering a phase, stopping phase clocks and splitting a chain term.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\PhaseTermService::class)]
#[UsesClass(\OCA\Dossiq\Service\ChainTermSplitter::class)]
#[UsesClass(\OCA\Dossiq\Service\TermKind::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\DayCount::class)]
class PhaseTermServiceCoverageTest extends TestCase {

	/**
	 * The term store.
	 *
	 * @var TermService&MockObject
	 */
	private TermService $termService;

	/**
	 * The declarations.
	 *
	 * @var TermDeclarationReader&MockObject
	 */
	private TermDeclarationReader $declarations;

	/**
	 * The service under test.
	 *
	 * @var PhaseTermService
	 */
	private PhaseTermService $phases;

	/**
	 * Wire the service against mocked stores and the real splitter.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->termService = $this->createMock(originalClassName: TermService::class);
		$this->declarations = $this->createMock(originalClassName: TermDeclarationReader::class);
		$this->declarations->method('phasesOf')->willReturn(
			[
				['id' => 'st1', 'termDays' => 0, 'share' => 25.0, 'order' => 1, 'name' => 'Stap 1'],
				['id' => 'st2', 'termDays' => 0, 'share' => 25.0, 'order' => 2, 'name' => 'Stap 2'],
				['id' => 'st3', 'termDays' => 0, 'share' => 25.0, 'order' => 3, 'name' => 'Stap 3'],
				['id' => 'st4', 'termDays' => 0, 'share' => 25.0, 'order' => 4, 'name' => 'Stap 4'],
			]
		);

		$this->phases = new PhaseTermService(
			termService: $this->termService,
			terms: $this->createMock(originalClassName: CaseTermsService::class),
			declarations: $this->declarations,
			splitter: new ChainTermSplitter(),
			logger: new NullLogger(),
		);
	}//end setUp()

	/**
	 * Entering a phase without a case or a phase does nothing.
	 *
	 * @return void
	 */
	public function testEnterPhaseWithoutIdsDoesNothing(): void {
		$this->termService->expects($this->never())->method('instancesForCase');

		$this->assertNull(actual: $this->phases->enterPhase(caseId: '', caseTypeId: 'ct1', statusTypeId: 'st1'));
		$this->assertNull(actual: $this->phases->enterPhase(caseId: 'c1', caseTypeId: 'ct1', statusTypeId: ''));
	}//end testEnterPhaseWithoutIdsDoesNothing()

	/**
	 * Only running phase clocks are stopped; a completed one and the kept phase stay.
	 *
	 * @return void
	 */
	public function testOnlyRunningPhaseClocksAreStopped(): void {
		$this->termService->method('instancesForCase')->with('c1')->willReturn(
			[
				['id' => 'done', 'kind' => 'phase', 'statusType' => 'st1', 'status' => 'completed'],
				['id' => 'keep', 'kind' => 'phase', 'statusType' => 'st3', 'status' => 'lopend'],
				['id' => 'run', 'kind' => 'phase', 'statusType' => 'st2', 'status' => 'paused'],
			]
		);
		$this->termService->expects($this->once())
			->method('updateTermijnInstance')
			->with('run', ['status' => 'completed', 'voltooiDatum' => '2026-03-02']);

		$stopped = $this->phases->stopRunningPhases(caseId: 'c1', when: new DateTimeImmutable('2026-03-02'), except: 'st3');

		$this->assertSame(expected: 1, actual: $stopped);
	}//end testOnlyRunningPhaseClocksAreStopped()

	/**
	 * A phase the case type does not declare is planned as the first one.
	 *
	 * @return void
	 */
	public function testUndeclaredPhaseIsPlannedFirst(): void {
		$this->termService->method('instancesForCase')->willReturn([]);

		$plan = $this->phases->chainPlan(caseId: 'c1', caseTypeId: 'ct1', chainTermDays: 40, statusTypeId: 'unknown');

		$this->assertSame(expected: 40, actual: $plan['remainingDays']);
		$this->assertSame(expected: 10, actual: $plan['days']);
		$this->assertCount(expectedCount: 4, haystack: $plan['steps']);
	}//end testUndeclaredPhaseIsPlannedFirst()

	/**
	 * Rows that are not phases, are unfinished or carry unreadable dates spend nothing.
	 *
	 * @return void
	 */
	public function testUnreadablePhaseRowsSpendNothing(): void {
		$this->termService->method('instancesForCase')->willReturn(
			[
				['kind' => 'statutory', 'statusType' => 'st1', 'startDate' => '2026-01-01', 'voltooiDatum' => '2026-01-31'],
				['kind' => 'phase', 'statusType' => 'st1', 'startDate' => '2026-01-01', 'voltooiDatum' => ''],
				['kind' => 'phase', 'statusType' => 'st2', 'startDate' => 'not a date', 'voltooiDatum' => '2026-01-31'],
			]
		);

		$plan = $this->phases->chainPlan(caseId: 'c1', caseTypeId: 'ct1', chainTermDays: 40, statusTypeId: 'st3');

		$this->assertSame(expected: 40, actual: $plan['remainingDays']);
		$this->assertSame(expected: 20, actual: $plan['days']);
		$this->assertSame(expected: 40, actual: array_sum($plan['steps']));
	}//end testUnreadablePhaseRowsSpendNothing()
}//end class
