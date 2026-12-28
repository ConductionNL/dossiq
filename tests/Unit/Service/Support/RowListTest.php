<?php

/**
 * RowList reads a list of rows from an array or a JSON string and drops what is not a row.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Service\Support\RowList;
use PHPUnit\Framework\TestCase;

class RowListTest extends TestCase {

	public function testOnlyArrayEntriesOfAListAreRows(): void {
		$this->assertSame([['a' => 1], ['b' => 2]], (new RowList())->from([['a' => 1], 'x', 3, null, ['b' => 2]]));
	}

	public function testAJsonStringIsDecodedFirst(): void {
		$this->assertSame([['a' => 1]], (new RowList())->from('[{"a":1},"x"]'));
	}

	public function testAnythingElseGivesNoRows(): void {
		$list = new RowList();

		$this->assertSame([], $list->from('not json'));
		$this->assertSame([], $list->from('"text"'));
		$this->assertSame([], $list->from(null));
		$this->assertSame([], $list->from(5));
	}
}
