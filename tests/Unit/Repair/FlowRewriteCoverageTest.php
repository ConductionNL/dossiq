<?php

/**
 * FlowRewrite value-object tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\FlowRewrite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The rewrite of one stored flow.
 */
#[CoversClass(\OCA\Dossiq\Repair\FlowRewrite::class)]
class FlowRewriteCoverageTest extends TestCase {

	/**
	 * A stored flow stand-in.
	 *
	 * @return object
	 */
	private function flow(): object {
		return new class {
			/**
			 * The flow name.
			 *
			 * @return string
			 */
			public function getName(): string {
				return 'Ontvangst';
			}

			/**
			 * The flow uuid.
			 *
			 * @return string
			 */
			public function getUuid(): string {
				return 'f-1';
			}
		};
	}//end flow()

	/**
	 * The label names the flow and its uuid; the graph is kept as given.
	 *
	 * @return void
	 */
	public function testLabelAndGraph(): void {
		$rewrite = new FlowRewrite(flow: $this->flow(), nodes: [['id' => 'n1']], edges: [['from' => 'n1']], changes: []);

		$this->assertSame(expected: '"Ontvangst" (f-1)', actual: $rewrite->label());
		$this->assertSame(expected: [['id' => 'n1']], actual: $rewrite->nodes);
		$this->assertSame(expected: [['from' => 'n1']], actual: $rewrite->edges);
	}//end testLabelAndGraph()

	/**
	 * A rewrite saves nothing only when every change is unmappable.
	 *
	 * @return void
	 */
	public function testSavesNothingOnlyWhenEveryChangeIsUnmappable(): void {
		$none = new FlowRewrite(flow: $this->flow(), nodes: [], edges: [], changes: [['outcome' => 'unmappable'], ['outcome' => 'unmappable']]);
		$some = new FlowRewrite(flow: $this->flow(), nodes: [], edges: [], changes: [['outcome' => 'unmappable'], ['outcome' => 'rewritten']]);

		$this->assertTrue(condition: $none->savesNothing());
		$this->assertFalse(condition: $some->savesNothing());
	}//end testSavesNothingOnlyWhenEveryChangeIsUnmappable()
}//end class
