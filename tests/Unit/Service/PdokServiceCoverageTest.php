<?php

/**
 * PdokService lookup and degraded-mode edge tests.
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
 * @spec openspec/changes/archive/2026-06-14-migrate-pdok-to-openconnector/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Pdok\PdokLocatieserverService;
use OCA\Dossiq\Service\PdokService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Covers the branches PdokServiceTest leaves out.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\PdokService::class)]
#[UsesClass(\OCA\Dossiq\Support\FleetAppId::class)]
class PdokServiceCoverageTest extends TestCase {

	/**
	 * The locatieserver client.
	 *
	 * @var PdokLocatieserverService&MockObject
	 */
	private PdokLocatieserverService&MockObject $locatieserver;

	/**
	 * The app config.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $appConfig;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->locatieserver = $this->createMock(originalClassName: PdokLocatieserverService::class);
		$this->appConfig = $this->createMock(originalClassName: IAppConfig::class);
	}//end setUp()

	/**
	 * The service with integriq installed.
	 *
	 * @return PdokService
	 */
	private function service(): PdokService {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('isInstalled')->willReturnCallback(static fn (string $app): bool => $app === 'integriq');

		return new PdokService(
			appManager: $appManager,
			appConfig: $this->appConfig,
			locatieserver: $this->locatieserver,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end service()

	/**
	 * A failing lookup answers null and leaves an unavailable warning.
	 *
	 * @return void
	 */
	public function testFailingLookupIsDegraded(): void {
		$this->locatieserver->method('lookup')->with('adr-1')->willThrowException(new RuntimeException('connection refused'));
		$service = $this->service();

		$this->assertNull(actual: $service->lookupAddress(id: 'adr-1'));
		$this->assertSame(expected: ['messageKey' => 'pdok.unavailable', 'status' => 0], actual: $service->lastWarning());
	}//end testFailingLookupIsDegraded()

	/**
	 * A lookup that finds nothing answers null without a warning.
	 *
	 * @return void
	 */
	public function testLookupWithoutDocsIsNull(): void {
		$this->locatieserver->method('lookup')->willReturn(['response' => ['docs' => ['not-a-doc']]]);
		$service = $this->service();

		$this->assertNull(actual: $service->lookupAddress(id: 'adr-2'));
		$this->assertNull(actual: $service->lastWarning());
	}//end testLookupWithoutDocsIsNull()

	/**
	 * A 404 from integriq means the shim is missing.
	 *
	 * @return void
	 */
	public function testHttp404MeansIntegriqMissing(): void {
		$this->locatieserver->method('suggest')->willThrowException(new RuntimeException('upstream status 404'));
		$service = $this->service();

		$this->assertSame(expected: [], actual: $service->searchAddress(query: 'Stadhuis'));
		$this->assertSame(expected: ['messageKey' => 'pdok.integriq_missing', 'status' => 404], actual: $service->lastWarning());
	}//end testHttp404MeansIntegriqMissing()

	/**
	 * An unreadable feature flag reads as off.
	 *
	 * @return void
	 */
	public function testUnreadableFlagReadsAsOff(): void {
		$this->appConfig->method('getValueString')->willThrowException(new RuntimeException('config down'));

		$status = $this->service()->getServiceStatus();

		$this->assertTrue(condition: $status['integriqInstalled']);
		$this->assertFalse(condition: $status['featureFlagActive']);
	}//end testUnreadableFlagReadsAsOff()
}//end class
