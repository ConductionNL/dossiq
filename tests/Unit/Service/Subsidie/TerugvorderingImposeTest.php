<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The manager imposes a recovery the settlement proposed.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Subsidie
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Subsidie;

use DateTimeImmutable;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Subsidie\TerugvorderingService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCP\AppFramework\OCS\OCSBadRequestException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Imposing a draft recovery.
 *
 * @covers \OCA\Dossiq\Service\Subsidie\TerugvorderingService
 * @uses   \OCA\Dossiq\Service\Subsidie\SubsidieSchemaLookup
 * @uses   \OCA\Dossiq\Service\Support\SearchesObjects
 * @uses   \OCA\Dossiq\Service\Term\DayCount
 *
 * @spec openspec/changes/grant-cases-from-application-to-settlement/tasks.md#1.2
 */
class TerugvorderingImposeTest extends TestCase {

	private InMemoryRegister $store;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new InMemoryRegister();
	}//end setUp()

	/**
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return TerugvorderingService
	 */
	private function service(?LoggerInterface $logger = null): TerugvorderingService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (['register' => 'dossiq', 'terugvordering_schema' => 'terugvordering'][$key] ?? $default)
		);
		return new TerugvorderingService(settingsService: $settings, logger: ($logger ?? new NullLogger()));
	}//end service()

	/**
	 * A draft the settlement proposed.
	 *
	 * @param string $status The stored status.
	 *
	 * @return void
	 */
	private function seedRecovery(string $status = 'draft'): void {
		$this->store->seed(schema: 'terugvordering', uuid: 'r-1', row: [
			'subsidieuitvoering' => 'u-1',
			'amount' => 5000.0,
			'legalBasis' => 'AWB 4:57',
			'objectionPeriodEnd' => '2026-01-12',
			'paymentTermEnd' => '2026-01-29',
			'paidAmount' => 0,
			'managerGoedgekeurd' => false,
			'status' => $status,
		]);
	}//end seedRecovery()

	/**
	 * The draft becomes imposed and approved, its terms run from the day it is imposed, and the rest stays.
	 *
	 * @return void
	 */
	public function testImposingADraftApprovesItAndRestartsItsTerms(): void {
		$this->seedRecovery();

		$imposed = $this->service()->impose(recoveryId: 'r-1', imposedOn: new DateTimeImmutable('2026-03-02'));

		$this->assertTrue($imposed['managerGoedgekeurd']);
		$this->assertSame('opgelegd', $imposed['status']);
		$this->assertSame('2026-04-13', $imposed['objectionPeriodEnd']);
		$this->assertSame('2026-03-30', $imposed['paymentTermEnd']);
		$this->assertSame(5000.0, $imposed['amount']);
		$this->assertSame('u-1', $imposed['subsidieuitvoering']);
		$this->assertSame($imposed, $this->store->row(schema: 'terugvordering', uuid: 'r-1'));
	}//end testImposingADraftApprovesItAndRestartsItsTerms()

	/**
	 * A recovery that was imposed already, or got further, is refused and left as it is.
	 *
	 * @return void
	 */
	public function testOnlyADraftCanBeImposed(): void {
		foreach (['opgelegd', 'paid'] as $status) {
			$this->store = new InMemoryRegister();
			$this->seedRecovery(status: $status);
			try {
				$this->service()->impose(recoveryId: 'r-1');
				$this->fail('should refuse a recovery that is '.$status);
			} catch (OCSBadRequestException $e) {
				$this->assertSame('Alleen een concept-terugvordering kan worden opgelegd', $e->getMessage());
			}

			$this->assertSame(0, $this->store->writes);
		}
	}//end testOnlyADraftCanBeImposed()

	/**
	 * An unknown recovery is refused before anything is written.
	 *
	 * @return void
	 */
	public function testAnUnknownRecoveryIsRefused(): void {
		$this->expectException(OCSBadRequestException::class);
		$this->expectExceptionMessage('Terugvordering niet gevonden');
		$this->service()->impose(recoveryId: 'missing');
	}//end testAnUnknownRecoveryIsRefused()

	/**
	 * A failed save is logged and refused.
	 *
	 * @return void
	 */
	public function testAFailedSaveIsABadRequest(): void {
		$this->seedRecovery();
		$this->store->refusedSchemas = ['terugvordering'];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('Dossiq subsidie: impose recovery failed: Save refused for terugvordering');

		$this->expectException(OCSBadRequestException::class);
		$this->expectExceptionMessage('Kon terugvordering niet opleggen');
		$this->service(logger: $logger)->impose(recoveryId: 'r-1');
	}//end testAFailedSaveIsABadRequest()
}//end class
