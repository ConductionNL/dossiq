<?php

/**
 * Unit tests for AskPersonConfigCheck: the refusals of an askPerson step nobody could answer.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/method-decomposition/tasks.md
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
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new AskPersonConfigCheck(l10n: $l10n);
	}//end check()

	public function testAStepWithAQuestionAndAnAssigneePasses(): void {
		$this->check()->check(config: ['question' => 'Vul uw aanvraag aan', 'assignee' => 'alice']);

		$this->addToAssertionCount(1);
	}//end testAStepWithAQuestionAndAnAssigneePasses()

	public function testAStepWithoutAQuestionIsRefused(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('Say what is being asked');

		$this->check()->check(config: ['question' => '  ', 'assignee' => 'alice']);
	}//end testAStepWithoutAQuestionIsRefused()

	public function testAStepWithoutAnAssigneeIsRefused(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('Say who is being asked');

		$this->check()->check(config: ['question' => 'Vul uw aanvraag aan']);
	}//end testAStepWithoutAnAssigneeIsRefused()

	public function testAFormDeclarationWithoutTheEnginesReaderIsRefused(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('This step declares a form');

		$this->check()->check(
			config: ['question' => 'Vul uw aanvraag aan', 'assignee' => 'alice', 'formKind' => 'fields']
		);
	}//end testAFormDeclarationWithoutTheEnginesReaderIsRefused()

	public function testEmptyFormKeysDeclareNoForm(): void {
		$this->check()->check(
			config: ['question' => 'Vul uw aanvraag aan', 'assignee' => 'alice', 'formKind' => '', 'formFields' => []]
		);

		$this->addToAssertionCount(1);
	}//end testEmptyFormKeysDeclareNoForm()
}//end class
