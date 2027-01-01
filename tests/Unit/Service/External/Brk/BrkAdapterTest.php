<?php

/**
 * BRK adapter unit tests (brk-woz-register-adapters).
 *
 * The config-tier default and the dormant log adapter. The test and live
 * tiers go through integriq: see IntegriqBrkAdapterTest and BrkContractTest.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\External\Brk
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/archive/2026-07-14-brk-woz-register-adapters/proposal.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\External\Brk;

use OCA\Dossiq\Service\External\Brk\LogBrkAdapter;
use OCA\Dossiq\Service\External\IntegrationMode;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\External\Brk\LogBrkAdapter::class)]
#[CoversClass(\OCA\Dossiq\Service\External\Brk\BrkLookupResult::class)]
#[UsesClass(\OCA\Dossiq\Service\External\IntegrationMode::class)]
class BrkAdapterTest extends TestCase {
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
		$this->assertSame('log', $this->mode([])->resolve('brk', [IntegrationMode::TEST, IntegrationMode::LIVE]));
	}//end testModeDefaultsToLog()

	/**
	 * The dormant LogBrkAdapter never calls out and always defers.
	 *
	 * @return void
	 */
	public function testLogAdapterDefersAndIsDormant(): void {
		$adapter = new LogBrkAdapter(logger: $this->createMock(LoggerInterface::class));

		$searchResult = $adapter->lookupByKadastraleAanduiding(municipalityCode: 'VBSTD', section: 'A', perceelnummer: '1234');
		$this->assertSame('LOOKUP_DEFERRED', $searchResult->lookupStatus);
		$this->assertTrue($searchResult->dormant);
		$this->assertSame([], $searchResult->parcel);

		$objectResult = $adapter->lookupObject(id: '10280123450000');
		$this->assertSame('LOOKUP_DEFERRED', $objectResult->lookupStatus);
		$this->assertTrue($objectResult->dormant);
	}//end testLogAdapterDefersAndIsDormant()
}//end class
