<?php

/**
 * Dossiq QueryRefusalTest.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\QueryRefusal;
use OCP\AppFramework\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The 400 a report query earns for the first check it fails.
 *
 * @spec openspec/changes/archive/2026-06-13-doorlooptijd-dashboard/tasks.md#T02
 */
#[CoversClass(QueryRefusal::class)]
class QueryRefusalTest extends TestCase {

	/**
	 * Every check reading gives no refusal.
	 *
	 * @return void
	 */
	public function testNoRefusalWhenEveryCheckReads(): void {
		$this->assertNull(actual: (new QueryRefusal())->firstFailed(checks: ['a is bad' => true, 'b is bad' => true]));
		$this->assertNull(actual: (new QueryRefusal())->firstFailed(checks: []));
	}//end testNoRefusalWhenEveryCheckReads()

	/**
	 * The first failed check names the 400, later failures are ignored.
	 *
	 * @return void
	 */
	public function testFirstFailedCheckIsRefused(): void {
		$response = (new QueryRefusal())->firstFailed(checks: ['ok' => true, 'from is bad' => false, 'to is bad' => false]);

		$this->assertNotNull(actual: $response);
		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['message' => 'from is bad'], actual: $response->getData());
	}//end testFirstFailedCheckIsRefused()
}//end class
