<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The manager imposes a recovery the settlement proposed.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Grant
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Grant;

use DateTimeImmutable;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Grant\TerugvorderingService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCP\AppFramework\OCS\OCSBadRequestException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * Imposing a draft recovery.
 *
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
 */
#[CoversClass(\OCA\Dossiq\Service\Grant\TerugvorderingService::class)]
#[UsesClass(\OCA\Dossiq\Service\Grant\GrantSchemaLookup::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\DayCount::class)]
class TerugvorderingImposeTest extends TestCase {

	/**
	 * The in-memory register the service writes to.
	 *
	 * @var InMemoryRegister
	 */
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
		$settings->method('getObjectService')->willReturn(value: $this->store);
		$config   = ['register' => 'dossiq', 'terugvordering_schema' => 'terugvordering'];
		$settings->method('getConfigValue')->willReturnCallback(
			callback: static fn (string $key, string $default = ''): string => ($config[$key] ?? $default)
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

		$imposed = $this->service()->impose(recoveryId: 'r-1', imposedOn: new DateTimeImmutable(datetime: '2026-03-02'));

		$this->assertTrue(condition: $imposed['managerGoedgekeurd']);
		$this->assertSame(expected: 'opgelegd', actual: $imposed['status']);
		$this->assertSame(expected: '2026-04-13', actual: $imposed['objectionPeriodEnd']);
		$this->assertSame(expected: '2026-03-30', actual: $imposed['paymentTermEnd']);
		$this->assertSame(expected: 5000.0, actual: $imposed['amount']);
		$this->assertSame(expected: 'u-1', actual: $imposed['subsidieuitvoering']);
		$this->assertSame(expected: $imposed, actual: $this->store->row(schema: 'terugvordering', uuid: 'r-1'));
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
				$this->fail(message: 'should refuse a recovery that is '.$status);
			} catch (OCSBadRequestException $e) {
				$this->assertSame(expected: 'Alleen een concept-terugvordering kan worden opgelegd', actual: $e->getMessage());
			}

			$this->assertSame(expected: 0, actual: $this->store->writes);
		}
	}//end testOnlyADraftCanBeImposed()

	/**
	 * An unknown recovery is refused before anything is written.
	 *
	 * @return void
	 */
	public function testAnUnknownRecoveryIsRefused(): void {
		$this->expectException(exception: OCSBadRequestException::class);
		$this->expectExceptionMessage(message: 'Terugvordering niet gevonden');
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
		$logger->expects(matcher: $this->once())->method('error')->with('Dossiq subsidie: impose recovery failed: Save refused for terugvordering');

		$this->expectException(exception: OCSBadRequestException::class);
		$this->expectExceptionMessage(message: 'Kon terugvordering niet opleggen');
		$this->service(logger: $logger)->impose(recoveryId: 'r-1');
	}//end testAFailedSaveIsABadRequest()
}//end class
