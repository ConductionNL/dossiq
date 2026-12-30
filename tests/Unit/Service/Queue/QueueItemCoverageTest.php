<?php

/**
 * QueueItem cover tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Queue
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/handler-vervanging-waarneming/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Queue;

use OCA\Dossiq\Service\Queue\QueueItem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Queue\QueueItem::class)]
class QueueItemCoverageTest extends TestCase {

	/**
	 * The copy carries the name and the end of the cover; the original is untouched.
	 *
	 * @return void
	 */
	public function testWithCoverNamesTheAbsentColleague(): void {
		$item = new QueueItem(fields: ['source' => 'cases', 'subjectType' => 'case', 'subjectId' => 'c-1', 'title' => 'Case', 'coveredFor' => 'piet']);
		$copy = $item->withCover(name: 'Piet Jansen', until: '2026-12-31');

		$this->assertNotSame(expected: $item, actual: $copy);
		$this->assertSame(expected: 'Piet Jansen', actual: $copy->coveredForName());
		$this->assertSame(expected: '2026-12-31', actual: $copy->coveredUntil());
		$this->assertSame(expected: 'piet', actual: $item->coveredForName());
		$this->assertNull(actual: $item->coveredUntil());

		$wire = $copy->jsonSerialize();
		$this->assertTrue(condition: $wire['covered']);
		$this->assertSame(expected: 'Piet Jansen', actual: $wire['coveredForName']);
		$this->assertSame(expected: '2026-12-31', actual: $wire['coveredUntil']);
	}//end testWithCoverNamesTheAbsentColleague()

	/**
	 * The reader's own work has no cover name or end, even after withCover().
	 *
	 * @return void
	 */
	public function testOwnWorkHasNoCover(): void {
		$item = (new QueueItem(fields: ['source' => 'cases', 'subjectType' => 'case', 'subjectId' => 'c-1', 'title' => 'Case', 'coveredFor' => '  ']))
			->withCover(name: 'Piet', until: '2026-12-31');

		$this->assertFalse(condition: $item->isCovered());
		$this->assertNull(actual: $item->coveredForName());
		$this->assertNull(actual: $item->coveredUntil());
		$this->assertArrayNotHasKey(key: 'coveredUntil', array: $item->jsonSerialize());
	}//end testOwnWorkHasNoCover()
}//end class
