<?php

/**
 * A decision document block refuses an incomplete validity rule.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\DecisionDocument
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/decision-document/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use InvalidArgumentException;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDefinition;
use PHPUnit\Framework\TestCase;

/**
 * The rule check of DecisionDocumentDefinition, through its constructor.
 */
class DecisionDocumentDefinitionRulesTest extends TestCase {
	/**
	 * A rule with an id and a condition is kept.
	 *
	 * @return void
	 */
	public function testACompleteRuleIsKept(): void {
		$rule       = ['id' => 'r1', 'when' => ['==' => [1, 1]], 'message' => 'Ok'];
		$definition = new DecisionDocumentDefinition(kind: 'permit', block: $this->block(rules: [$rule]));

		$this->assertSame(expected: 'r1', actual: $definition->rules[0]['id']);
	}//end testACompleteRuleIsKept()

	/**
	 * A rule without an id is refused, naming the kind.
	 *
	 * @return void
	 */
	public function testARuleWithoutAnIdIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Decision document permit declares a rule without an id or a condition.');

		new DecisionDocumentDefinition(kind: 'permit', block: $this->block(rules: [['when' => true, 'message' => 'x']]));
	}//end testARuleWithoutAnIdIsRefused()

	/**
	 * A rule without a condition is refused.
	 *
	 * @return void
	 */
	public function testARuleWithoutAConditionIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'declares a rule without an id or a condition');

		new DecisionDocumentDefinition(kind: 'permit', block: $this->block(rules: [['id' => 'r1', 'message' => 'x']]));
	}//end testARuleWithoutAConditionIsRefused()

	/**
	 * A block that passes the other checks, with the given rules.
	 *
	 * @param array<int, array<string, mixed>> $rules The rules.
	 *
	 * @return array<string, mixed> The block.
	 */
	private function block(array $rules): array {
		return ['template' => 'permit.docx', 'remedyClause' => 'You may object within six weeks.', 'rules' => $rules];
	}//end block()
}//end class
