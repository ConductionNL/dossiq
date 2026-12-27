<?php

/**
 * The merge rule as the shipped `case` schema declares it.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Cases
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Cases;

use OCA\Dossiq\Service\Cases\CaseMergeRule;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;

/**
 * Reading the declared rule and its relink pairs.
 *
 * @spec openspec/specs/case-management/spec.md
 */
#[CoversClass(\OCA\Dossiq\Service\Cases\CaseMergeRule::class)]
class CaseMergeRuleTest extends TestCase {

	/**
	 * The shipped rule declares the relink pairs, each a schema and a field.
	 *
	 * @return void
	 */
	public function testTheShippedRuleDeclaresRelinkPairs(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$rule = new CaseMergeRule(logger: $logger);

		self::assertSame('merged', $rule->rule()['mergedStatus']);
		$pairs = $rule->relinkDeclarations();
		self::assertSame(['schema' => 'role', 'field' => 'case'], $pairs[0]);
		self::assertContains(['schema' => 'caseDocument', 'field' => 'case'], $pairs);
	}//end testTheShippedRuleDeclaresRelinkPairs()

	/**
	 * A relink declaration that is not a list relinks nothing; stray entries are dropped.
	 *
	 * @return void
	 */
	public function testAMalformedRelinkDeclarationRelinksNothing(): void {
		$rule = new CaseMergeRule(logger: $this->createMock(originalClassName: LoggerInterface::class));
		$cached = new ReflectionProperty(CaseMergeRule::class, 'rule');

		$cached->setValue($rule, ['x-dossiq-relink' => 'role:case']);
		self::assertSame([], $rule->relinkDeclarations());

		$cached->setValue($rule, ['x-dossiq-relink' => ['nonsense', ['schema' => 'role', 'field' => 'case'], 7]]);
		self::assertSame([['schema' => 'role', 'field' => 'case']], $rule->relinkDeclarations());
	}//end testAMalformedRelinkDeclarationRelinksNothing()

	/**
	 * A register that cannot be read gives no rule, says why once, and is not read again.
	 *
	 * @return void
	 */
	public function testAnUnreadableRegisterGivesNoRuleAndIsReadOnce(): void {
		require_once __DIR__ . '/../../../Support/function-shadows.php';
		$reads = 0;
		FunctionShadow::override(
			'file_get_contents',
			static function () use (&$reads): string {
				$reads++;
				throw new \RuntimeException('disk gone');
			}
		);

		try {
			$logger = $this->createMock(originalClassName: LoggerInterface::class);
			$logger->expects($this->once())->method('warning')->with('Dossiq: the case merge rule could not be read: disk gone');

			$rule = new CaseMergeRule(logger: $logger);

			self::assertSame([], $rule->rule());
			self::assertSame([], $rule->relinkDeclarations());
			self::assertSame(1, $reads, 'the failed read is cached as an empty rule');
		} finally {
			FunctionShadow::reset();
		}
	}//end testAnUnreadableRegisterGivesNoRuleAndIsReadOnce()
}//end class
