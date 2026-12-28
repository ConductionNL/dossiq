<?php

/**
 * The installed version of each shipped set, read from the ledger.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Starter
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Starter;

use OCA\Dossiq\Service\Starter\InstalledSetVersions;
use OCA\Dossiq\Service\Starter\StarterStore;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A ledger row that names no set is no version of any set.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Starter\InstalledSetVersions::class)]
class InstalledSetVersionsBlankSetTest extends TestCase {

	/**
	 * The highest version per set wins; a row without a set is left out, not filed under ''.
	 *
	 * @return void
	 */
	public function testALedgerRowWithoutASetIsNoVersion(): void {
		$store = $this->createMock(originalClassName: StarterStore::class);
		$store->expects($this->once())->method('rows')->willReturn(
			[
				['setVersion' => '9.0'],
				['set' => 'roles', 'setVersion' => '1.2'],
				['set' => 'roles', 'setVersion' => '1.10'],
			]
		);

		$versions = new InstalledSetVersions();

		self::assertSame('1.10', $versions->versionOf(store: $store, ledgerKey: 'ledger_schema', set: 'roles'));
		self::assertSame('', $versions->versionOf(store: $store, ledgerKey: 'ledger_schema', set: ''));
	}//end testALedgerRowWithoutASetIsNoVersion()
}//end class
