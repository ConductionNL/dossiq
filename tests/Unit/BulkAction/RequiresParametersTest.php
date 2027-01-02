<?php

/**
 * RequiresParameters — the text parameters a bulk action job must carry.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\BulkAction;

use InvalidArgumentException;
use OCA\Dossiq\BulkAction\RequiresParameters;
use PHPUnit\Framework\TestCase;

/**
 * A present parameter comes back trimmed; a missing or blank one is refused by name.
 *
 * @covers \OCA\Dossiq\BulkAction\RequiresParameters
 */
final class RequiresParametersTest extends TestCase {

	/**
	 * A class exposing the trait's check.
	 *
	 * @return object
	 */
	private function subject(): object {
		return new class() {
			use RequiresParameters {
				requireText as public;
			}
		};
	}//end subject()

	/**
	 * The text is returned without the spaces around it.
	 *
	 * @return void
	 */
	public function testReturnsTheTrimmedText(): void {
		$result = $this->subject()->requireText(parameters: ['reason' => '  court order '], name: 'reason');

		self::assertSame(expected: 'court order', actual: $result);
	}//end testReturnsTheTrimmedText()

	/**
	 * A missing parameter is refused with its name.
	 *
	 * @return void
	 */
	public function testRefusesAMissingParameter(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'reason is required');

		$this->subject()->requireText(parameters: [], name: 'reason');
	}//end testRefusesAMissingParameter()

	/**
	 * A blank parameter is refused and the hint follows the message.
	 *
	 * @return void
	 */
	public function testRefusesABlankParameterAndAppendsTheHint(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'target is required: name the version');

		$this->subject()->requireText(parameters: ['target' => '   '], name: 'target', hint: ': name the version');
	}//end testRefusesABlankParameterAndAppendsTheHint()
}//end class
