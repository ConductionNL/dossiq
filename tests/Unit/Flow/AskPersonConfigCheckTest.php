<?php

/**
 * Unit tests for AskPersonConfigCheck: the refusals of an askPerson step nobody could answer.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 * @spec openspec/specs/case-flow-human-steps/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Flow;

use OCA\Dossiq\Flow\AskPersonConfigCheck;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * @covers \OCA\Dossiq\Flow\AskPersonConfigCheck
 */
class AskPersonConfigCheckTest extends TestCase {

	/**
	 * The check without OpenRegister's form reader.
	 *
	 * @return AskPersonConfigCheck The check.
	 */
	private function check(): AskPersonConfigCheck {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new AskPersonConfigCheck(l10n: $l10n);
	}//end check()

	/**
	 * A step with a question and an assignee passes.
	 *
	 * @return void
	 */
	public function testAStepWithAQuestionAndAnAssigneePasses(): void {
		$this->check()->check(config: ['question' => 'Vul uw aanvraag aan', 'assignee' => 'alice']);

		$this->addToAssertionCount(count: 1);
	}//end testAStepWithAQuestionAndAnAssigneePasses()

	/**
	 * A step without a question is refused.
	 *
	 * @return void
	 */
	public function testAStepWithoutAQuestionIsRefused(): void {
		$this->expectException(exception: UnexpectedValueException::class);
		$this->expectExceptionMessage(message: 'Say what is being asked');

		$this->check()->check(config: ['question' => '  ', 'assignee' => 'alice']);
	}//end testAStepWithoutAQuestionIsRefused()

	/**
	 * A step without an assignee is refused.
	 *
	 * @return void
	 */
	public function testAStepWithoutAnAssigneeIsRefused(): void {
		$this->expectException(exception: UnexpectedValueException::class);
		$this->expectExceptionMessage(message: 'Say who is being asked');

		$this->check()->check(config: ['question' => 'Vul uw aanvraag aan']);
	}//end testAStepWithoutAnAssigneeIsRefused()

	/**
	 * A form declaration without the engines reader is refused.
	 *
	 * @return void
	 */
	public function testAFormDeclarationWithoutTheEnginesReaderIsRefused(): void {
		$this->expectException(exception: UnexpectedValueException::class);
		$this->expectExceptionMessage(message: 'This step declares a form');

		$this->check()->check(
			config: ['question' => 'Vul uw aanvraag aan', 'assignee' => 'alice', 'formKind' => 'fields']
		);
	}//end testAFormDeclarationWithoutTheEnginesReaderIsRefused()

	/**
	 * Empty form keys declare no form.
	 *
	 * @return void
	 */
	public function testEmptyFormKeysDeclareNoForm(): void {
		$this->check()->check(
			config: ['question' => 'Vul uw aanvraag aan', 'assignee' => 'alice', 'formKind' => '', 'formFields' => []]
		);

		$this->addToAssertionCount(count: 1);
	}//end testEmptyFormKeysDeclareNoForm()
}//end class
