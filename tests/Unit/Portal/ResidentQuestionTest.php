<?php

/**
 * A resident's portal question is complete only with subject, case, id and title, each trimmed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Portal
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-an-aanvullingsverzoek-is-a-task-in-the-residents-portal-req-avr-06
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\ResidentQuestion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Portal\ResidentQuestion::class)]
class ResidentQuestionTest extends TestCase {

	/**
	 * A full question.
	 *
	 * @return array<string, mixed>
	 */
	private static function full(): array {
		return ['portalSubject' => ' u-anna ', 'case' => ' c1', 'id' => 'q1 ', 'title' => ' Wanneer hoor ik iets? ', 'other' => 'kept'];
	}

	/**
	 * The fields are read trimmed and the question is kept as given.
	 *
	 * @return void
	 */
	public function testFieldsAreReadTrimmed(): void {
		$question = new ResidentQuestion(self::full());

		$this->assertSame('u-anna', $question->subject);
		$this->assertSame('c1', $question->case);
		$this->assertSame('q1', $question->id);
		$this->assertSame('Wanneer hoor ik iets?', $question->title);
		$this->assertSame(self::full(), $question->question);
		$this->assertTrue($question->isComplete());
	}

	/**
	 * Each of the four fields missing, blank or whitespace makes the question incomplete.
	 *
	 * @return void
	 */
	public function testAnyMissingFieldMakesItIncomplete(): void {
		foreach (['portalSubject', 'case', 'id', 'title'] as $field) {
			$missing = self::full();
			unset($missing[$field]);
			$this->assertFalse((new ResidentQuestion($missing))->isComplete(), $field.' missing');

			$blank = self::full();
			$blank[$field] = '   ';
			$this->assertFalse((new ResidentQuestion($blank))->isComplete(), $field.' blank');
		}
	}
}
