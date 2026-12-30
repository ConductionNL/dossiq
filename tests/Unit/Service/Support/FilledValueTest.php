<?php

/**
 * What counts as a filled answer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Service\Support\FilledValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Support\FilledValue::class)]
class FilledValueTest extends TestCase {

	/**
	 * Blank strings and empty lists are not filled; everything else is, including false and 0.
	 *
	 * @return void
	 */
	public function testWhatCountsAsFilled(): void {
		$this->assertFalse(condition: (new FilledValue())->isFilled(value: ''));
		$this->assertFalse(condition: (new FilledValue())->isFilled(value: "  \t\n"));
		$this->assertFalse(condition: (new FilledValue())->isFilled(value: []));

		$this->assertTrue(condition: (new FilledValue())->isFilled(value: ' x '));
		$this->assertTrue(condition: (new FilledValue())->isFilled(value: '0'));
		$this->assertTrue(condition: (new FilledValue())->isFilled(value: ['']));
		$this->assertTrue(condition: (new FilledValue())->isFilled(value: 0));
		$this->assertTrue(condition: (new FilledValue())->isFilled(value: false));
		$this->assertTrue(condition: (new FilledValue())->isFilled(value: null));
	}//end testWhatCountsAsFilled()
}//end class
