<?php

/**
 * MigrateSchemaApplicationId old-id read failure coverage tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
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
 * @spec exclude No canonical spec covers the procest -> dossiq schema application-id repair.
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\MigrateSchemaApplicationId;
use OCP\DB\Exception;
use OCP\DB\IResult;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Schemas under the old application id that cannot be read leave nothing to move.
 */
#[CoversClass(\OCA\Dossiq\Repair\MigrateSchemaApplicationId::class)]
class MigrateSchemaApplicationIdCoverageTest extends TestCase {

	/**
	 * The old-id read failing is logged and answered as nothing to do; nothing is written.
	 *
	 * @return void
	 */
	public function testUnreadableOldSchemasAreLoggedAndNothingMoves(): void {
		$underNew = $this->createMock(originalClassName: IResult::class);
		$underNew->method('fetchAll')->willReturn([['slug' => 'case']]);
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('executeQuery')->willReturnCallback(
			static function (string $sql, array $params) use ($underNew): IResult {
				if ($params === [MigrateSchemaApplicationId::OLD_APP_ID]) {
					throw new Exception('old table locked');
				}

				return $underNew;
			}
		);
		$db->expects($this->never())->method('executeStatement');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'MigrateSchemaApplicationId: could not read schemas on the old application id; skipping.',
			['exception' => 'old table locked']
		);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with(
			'MigrateSchemaApplicationId: no schemas on the old application id; nothing to do.'
		);

		(new MigrateSchemaApplicationId(db: $db, logger: $logger))->run(output: $output);
	}//end testUnreadableOldSchemasAreLoggedAndNothingMoves()
}//end class
