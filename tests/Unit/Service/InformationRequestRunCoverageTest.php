<?php

/**
 * InformationRequestRun construction test.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 * @spec openspec/specs/termijn-pause-extension/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\InformationRequestRun;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A request starts on the case's running term, named by the term's id.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\InformationRequestRun::class)]
class InformationRequestRunCoverageTest extends TestCase {

	/**
	 * The run keeps the case and the term, and reads the term's id; no term gives no id.
	 *
	 * @return void
	 */
	public function testARunStartsOnTheRunningTerm(): void {
		$run = new InformationRequestRun(caseId: 'case-1', instance: ['id' => 'term-7', 'status' => 'lopend']);

		$this->assertSame(expected: 'case-1', actual: $run->caseId);
		$this->assertSame(expected: ['id' => 'term-7', 'status' => 'lopend'], actual: $run->instance);
		$this->assertSame(expected: 'term-7', actual: $run->instanceId);
		$this->assertNull(actual: $run->moment);
		$this->assertSame(expected: '', actual: (new InformationRequestRun(caseId: 'case-1', instance: []))->instanceId);
	}//end testARunStartsOnTheRunningTerm()
}//end class
