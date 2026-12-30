<?php

/**
 * HouseStyleColours unit tests
 *
 * The colour replacements of a starting document: each declared colour gets
 * the house style's primary colour, or its darker hover or lighter light step.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseDocuments
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-management/spec.md#requirement-a-starting-document-can-follow-the-organisations-house-style
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Service\CaseDocuments\HouseStyleColours;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for HouseStyleColours.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseDocuments\HouseStyleColours::class)]
class HouseStyleColoursTest extends TestCase {

	/**
	 * A house style with the given primary colour.
	 *
	 * @param string $primary Six hex digits, or ''.
	 *
	 * @return array{name: string, primary: string, logo: string}
	 */
	private function house(string $primary): array {
		return ['name' => 'Zuiddrecht', 'primary' => $primary, 'logo' => ''];
	}//end house()

	/**
	 * Each role maps to the primary, the primary with 20% black, and the primary with 90% white.
	 *
	 * @return void
	 */
	public function testEachRoleMixesThePrimaryColour(): void {
		$style = [
			'colours' => [
				'#1a2b3c' => 'primary',
				'00ff00' => 'primary-hover',
				'#ABCDEF' => 'primary-light',
			],
		];

		$result = (new HouseStyleColours())->replacements(style: $style, house: $this->house('804020'));

		// 0x80=128, 0x40=64, 0x20=32. Hover: x*0.8 -> 102, 51, 26. Light: x*0.1 + 229.5 -> 242, 236, 233.
		$this->assertSame(
			[
				'1A2B3C' => '804020',
				'00FF00' => '66331A',
				'ABCDEF' => 'F2ECE9',
			],
			$result
		);
	}//end testEachRoleMixesThePrimaryColour()

	/**
	 * Without a primary colour there is nothing to replace.
	 *
	 * @return void
	 */
	public function testNoPrimaryColourReplacesNothing(): void {
		$result = (new HouseStyleColours())->replacements(
			style: ['colours' => ['112233' => 'primary']],
			house: $this->house('')
		);

		$this->assertSame([], $result);
	}//end testNoPrimaryColourReplacesNothing()

	/**
	 * A colour that is not six hex digits, or a role that does not exist, is skipped.
	 *
	 * @return void
	 */
	public function testInvalidColoursAndUnknownRolesAreSkipped(): void {
		$style = [
			'colours' => [
				'#fff' => 'primary',
				'GGGGGG' => 'primary',
				'1234567' => 'primary',
				'123456' => 'accent',
				'654321' => 'primary',
			],
		];

		$result = (new HouseStyleColours())->replacements(style: $style, house: $this->house('FFFFFF'));

		$this->assertSame(['654321' => 'FFFFFF'], $result);
	}//end testInvalidColoursAndUnknownRolesAreSkipped()

	/**
	 * A declaration without colours answers no replacements.
	 *
	 * @return void
	 */
	public function testMissingColoursAnswerNothing(): void {
		$this->assertSame([], (new HouseStyleColours())->replacements(style: [], house: $this->house('000000')));
	}//end testMissingColoursAnswerNothing()

	/**
	 * Black darkened stays black, black lightened goes to 90% white.
	 *
	 * @return void
	 */
	public function testMixingRoundsToTheNearestChannelValue(): void {
		$result = (new HouseStyleColours())->replacements(
			style: ['colours' => ['111111' => 'primary-hover', '222222' => 'primary-light']],
			house: $this->house('000000')
		);

		// 255 * 0.9 = 229.5, rounded to 230 = E6.
		$this->assertSame(['111111' => '000000', '222222' => 'E6E6E6'], $result);
	}//end testMixingRoundsToTheNearestChannelValue()
}//end class
