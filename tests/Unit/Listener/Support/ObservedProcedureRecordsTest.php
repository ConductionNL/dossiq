<?php

/**
 * The procedure records the narrowed listener observes are schemas the register ships.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener\Support;

use OCA\Dossiq\Listener\Support\ObservedProcedureRecords;
use PHPUnit\Framework\TestCase;

/**
 * A slug the register does not declare is never written, so the listener's
 * guard would wait on it forever and observe nothing.
 */
class ObservedProcedureRecordsTest extends TestCase {

	/**
	 * Every observed slug is a schema in the register or one of its fragments, once.
	 *
	 * @return void
	 */
	public function testEveryObservedRecordIsAShippedSchema(): void {
		$root    = dirname(__DIR__, 4) . '/lib/Settings';
		$files   = array_merge([$root . '/dossiq_register.json'], (glob($root . '/register.d/*.json') ?: []));
		$schemas = [];
		foreach ($files as $file) {
			$register = json_decode((string)file_get_contents($file), true);
			$this->assertIsArray($register, $file . ' is not JSON');
			$schemas = array_merge($schemas, array_keys((array)($register['components']['schemas'] ?? [])));
		}

		$this->assertNotSame([], ObservedProcedureRecords::SCHEMAS);
		$this->assertSame(ObservedProcedureRecords::SCHEMAS, array_values(array_unique(ObservedProcedureRecords::SCHEMAS)));
		$this->assertSame([], array_values(array_diff(ObservedProcedureRecords::SCHEMAS, $schemas)));
	}//end testEveryObservedRecordIsAShippedSchema()
}//end class
