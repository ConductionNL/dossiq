<?php

/**
 * The term notice migration creates its table once.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Migration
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

namespace OCA\Dossiq\Tests\Unit\Migration;

use OCA\Dossiq\Migration\Version0Date20261007190000;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * A rerun on an instance that already has the table changes nothing.
 * (Creating the columns is not asserted here: Doctrine's Table class is
 * not available to the unit suite.)
 */
class Version0Date20261007190000Test extends TestCase {

	/**
	 * An existing table is left alone and no schema change is returned.
	 *
	 * @return void
	 */
	public function testAnExistingTableIsLeftAlone(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('dossiq_term_notices')->willReturn(true);
		$schema->expects($this->never())->method('createTable');

		$this->assertNull((new Version0Date20261007190000())->changeSchema($this->createMock(IOutput::class), static fn (): ISchemaWrapper => $schema, []));
	}//end testAnExistingTableIsLeftAlone()

}//end class
