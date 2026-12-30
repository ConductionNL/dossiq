<?php

/**
 * Structural guard: dossiq keeps no decision table evaluator of its own.
 *
 * The unary-test grammar and the hit policies belong to OpenRegister's
 * DecisionTableStore. A second implementation here would answer the same table
 * differently the first time one of them changes, and nobody would see it.
 * dossiq names a stored table and asks the engine, and the hit policy a table
 * declares is data in that table.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Architecture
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
 * @spec openspec/specs/dmn-decision-tables/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use OCA\Dossiq\Service\Dmn\StoredDecisionTables;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

#[CoversNothing]
class NoDmnEvaluatorOfItsOwnTest extends TestCase {
	/**
	 * The repository root.
	 *
	 * @var string
	 */
	private const ROOT = __DIR__.'/../../..';

	/**
	 * What only an evaluator of the hit policies or of the engine's refusals writes.
	 *
	 * @var array<int, string>
	 */
	private const EVALUATOR_MARKS = [
		"'COLLECT'",
		"'PRIORITY'",
		"'OUTPUT ORDER'",
		'hit_policy_not_implemented',
		'multiple_rules_matched',
	];

	/**
	 * The files under lib/ that carry one of the evaluator marks.
	 *
	 * @return array<int, string> The paths.
	 */
	private function filesCarryingAMark(): array {
		$hits     = [];
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::ROOT.'/lib'));
		foreach ($iterator as $file) {
			if ($file->isFile() === false || $file->getExtension() !== 'php') {
				continue;
			}

			$source = (string) file_get_contents($file->getPathname());
			foreach (self::EVALUATOR_MARKS as $mark) {
				if (str_contains($source, $mark) === true) {
					$hits[] = substr($file->getPathname(), strlen(self::ROOT) + 1).' ('.$mark.')';
				}
			}
		}

		sort($hits);
		return $hits;
	}//end filesCarryingAMark()

	/**
	 * No class under lib/ resolves the hit policies or the unary-test grammar itself.
	 *
	 * @return void
	 */
	public function testNoClassUnderLibImplementsTheHitPolicies(): void {
		$this->assertSame(expected: [], actual: $this->filesCarryingAMark());
	}//end testNoClassUnderLibImplementsTheHitPolicies()

	/**
	 * The one evaluation path dossiq has is the engine's store.
	 *
	 * @return void
	 */
	public function testEvaluationIsResolvedFromOpenRegister(): void {
		$this->assertSame(expected: '\\OCA\\OpenRegister\\Service\\Dmn\\DecisionTableStore', actual: StoredDecisionTables::STORE);
	}//end testEvaluationIsResolvedFromOpenRegister()
}//end class
