<?php

/**
 * WOZ adapter unit tests (brk-woz-register-adapters).
 *
 * The config-tier default and the dormant log adapter. The test and live
 * tiers go through integriq: see IntegriqWozAdapterTest and WozContractTest.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\External\Woz
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/archive/2026-07-14-brk-woz-register-adapters/proposal.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\External\Woz;

use OCA\Dossiq\Service\External\IntegrationMode;
use OCA\Dossiq\Service\External\Woz\LogWozAdapter;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\External\Woz\LogWozAdapter::class)]
#[CoversClass(\OCA\Dossiq\Service\External\Woz\WozLookupResult::class)]
#[UsesClass(\OCA\Dossiq\Service\External\IntegrationMode::class)]
class WozAdapterTest extends TestCase {
	/**
	 * Build an IntegrationMode over a config map.
	 *
	 * @param array<string,string> $config integration.<x>.<y> => value.
	 *
	 * @return IntegrationMode
	 */
	private function mode(array $config): IntegrationMode {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($config): string {
				return $config[$key] ?? $default;
			}
		);

		return new IntegrationMode(appConfig: $appConfig);
	}//end mode()

	/**
	 * Fresh install (unset mode) resolves to `log` — the dormant adapter's
	 * tier, never `test`/`live`.
	 *
	 * @return void
	 */
	public function testModeDefaultsToLog(): void {
		$this->assertSame('log', $this->mode([])->resolve('woz', [IntegrationMode::TEST, IntegrationMode::LIVE]));
	}//end testModeDefaultsToLog()

	/**
	 * The dormant LogWozAdapter never calls out and always defers, for
	 * all three lookup shapes.
	 *
	 * @return void
	 */
	public function testLogAdapterDefersAndIsDormant(): void {
		$adapter = new LogWozAdapter(logger: $this->createMock(LoggerInterface::class));

		$addressResult = $adapter->lookupAddress(postcode: '1234AB', houseNumber: '10');
		$this->assertSame('LOOKUP_DEFERRED', $addressResult->lookupStatus);
		$this->assertTrue($addressResult->dormant);

		$addressDesignationResult = $adapter->lookupByNummeraanduiding(addressDesignationId: '0518010000123456');
		$this->assertSame('LOOKUP_DEFERRED', $addressDesignationResult->lookupStatus);

		$objectResult = $adapter->lookupByWozObjectNummer(wozobjectnummer: '05180000001234');
		$this->assertSame('LOOKUP_DEFERRED', $objectResult->lookupStatus);
		$this->assertTrue($objectResult->dormant);
	}//end testLogAdapterDefersAndIsDormant()
}//end class
