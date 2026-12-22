<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A malformed report query is refused with the first check it fails.
 *
 * @spec openspec/changes/archive/2026-06-13-doorlooptijd-dashboard/tasks.md#T02
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\QueryRefusal;
use OCP\AppFramework\Http;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Controller\Support\QueryRefusal
 */
class QueryRefusalTest extends TestCase {

	/**
	 * Every check reading gives no refusal.
	 *
	 * @return void
	 */
	public function testNoRefusalWhenEveryCheckReads(): void {
		$this->assertNull((new QueryRefusal())->firstFailed(['a' => true, 'b' => true]));
		$this->assertNull((new QueryRefusal())->firstFailed([]));
	}//end testNoRefusalWhenEveryCheckReads()

	/**
	 * The first failed check, in order, is the refusal.
	 *
	 * @return void
	 */
	public function testFirstFailedCheckIsRefused(): void {
		$response = (new QueryRefusal())->firstFailed(['ok' => true, 'bad range' => false, 'bad unit' => false]);

		$this->assertNotNull($response);
		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['message' => 'bad range'], $response->getData());
	}//end testFirstFailedCheckIsRefused()
}//end class
