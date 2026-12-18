<?php

/**
 * Unit tests for IntakeLogView.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\IntakeLogView;
use OCA\Dossiq\Kernel\Contracts\FilterPipelineInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeLogInterface;
use OCA\Dossiq\Kernel\Contracts\JunkRulesInterface;
use PHPUnit\Framework\TestCase;

/**
 * Tests one page of the intake log.
 */
final class IntakeLogViewTest extends TestCase {

	/**
	 * A page with no narrowing asks only for the page size, and carries the filter order and the junk rules.
	 *
	 * @return void
	 */
	public function testAnUnnarrowedPageAsksOnlyForThePageSize(): void {
		$log = $this->createMock(originalClassName: IntakeLogInterface::class);
		$log->expects($this->once())->method('search')->with(['_limit' => 100])->willReturn([]);
		$pipeline = $this->createMock(originalClassName: FilterPipelineInterface::class);
		$pipeline->method('declaredOrder')->willReturn(['auth']);
		$junkRules = $this->createMock(originalClassName: JunkRulesInterface::class);
		$junkRules->method('rules')->willReturn([]);

		$page = (new IntakeLogView(log: $log, pipeline: $pipeline, junkRules: $junkRules))->page(sender: '', outcome: '');

		self::assertSame(expected: ['results' => [], 'filterOrder' => ['auth'], 'junkRules' => []], actual: $page);
	}//end testAnUnnarrowedPageAsksOnlyForThePageSize()

	/**
	 * A sender narrows to its bare lower-case address, and an outcome narrows as given.
	 *
	 * @return void
	 */
	public function testASenderAndAnOutcomeNarrowTheSearch(): void {
		$log = $this->createMock(originalClassName: IntakeLogInterface::class);
		$log->expects($this->once())->method('search')
			->with(['_limit' => 100, 'sender' => 'jan@example.nl', 'outcome' => 'junk'])
			->willReturn([['id' => 'm-1']]);
		$pipeline = $this->createMock(originalClassName: FilterPipelineInterface::class);
		$pipeline->method('declaredOrder')->willReturn([]);
		$junkRules = $this->createMock(originalClassName: JunkRulesInterface::class);
		$junkRules->method('rules')->willReturn([]);

		$page = (new IntakeLogView(log: $log, pipeline: $pipeline, junkRules: $junkRules))
			->page(sender: 'Jan Jansen <JAN@Example.nl>', outcome: 'junk');

		self::assertSame(expected: [['id' => 'm-1']], actual: $page['results']);
	}//end testASenderAndAnOutcomeNarrowTheSearch()
}//end class
