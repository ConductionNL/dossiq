<?php

/**
 * TermRungFire unit tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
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

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\TermRungFire;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for TermRungFire.
 */
#[CoversClass(\OCA\Dossiq\Listener\TermRungFire::class)]
class TermRungFireTest extends TestCase {

	/**
	 * Every property reads back what the constructor was given.
	 *
	 * @return void
	 */
	public function testPropertiesReadBack(): void {
		$value = new TermRungFire(
			rungKey: 'preBreach:5:businessDays',
			instance: ['status' => 'running'],
			instanceId: 'instance-1'
		);

		$this->assertSame(expected: 'preBreach:5:businessDays', actual: $value->rungKey);
		$this->assertSame(expected: ['status' => 'running'], actual: $value->instance);
		$this->assertSame(expected: 'instance-1', actual: $value->instanceId);
	}//end testPropertiesReadBack()
}//end class
