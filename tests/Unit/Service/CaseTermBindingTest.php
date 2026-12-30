<?php

/**
 * Unit tests for CaseTermBinding: the state of binding one case's clocks.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Dossiq\Service\CaseTermBinding;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A binding starts with its case and start moment and nothing declared or planned.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseTermBinding::class)]
class CaseTermBindingTest extends TestCase {

	/**
	 * The case and the start are kept; the rest starts empty.
	 *
	 * @return void
	 */
	public function testABindingStartsWithItsCaseAndStartOnly(): void {
		$start = new DateTimeImmutable('2026-12-10T09:00:00+01:00');

		$binding = new CaseTermBinding(caseId: 'case-1', start: $start);

		$this->assertSame('case-1', $binding->caseId);
		$this->assertSame($start, $binding->start);
		$this->assertSame([], $binding->declared);
		$this->assertSame('', $binding->plannedStart);
		$this->assertNull($binding->plannedDefinition);
	}//end testABindingStartsWithItsCaseAndStartOnly()
}//end class
