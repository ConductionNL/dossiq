<?php

/**
 * FirstRunReadiness: the shipped manifest's tour steps are judged once per manifest file.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Setup
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/first-time-setup/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Setup;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Setup\FirstRunReadiness;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The cache is read, filled and keyed by the manifest file; without one the steps are judged every time.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Setup\FirstRunReadiness::class)]
#[UsesClass(\OCA\Dossiq\Service\Setup\ShippedManifestCache::class)]
class FirstRunReadinessTourStepsCacheTest extends TestCase {

	/**
	 * The key the shipped manifest has on disk now.
	 *
	 * @return string The key.
	 */
	private static function key(): string {
		$path = __DIR__ . '/../../../../src/manifest.json';

		return 'tour-steps-' . filemtime(filename: $path) . '-' . filesize(filename: $path);
	}//end key()

	/**
	 * A reader over a cache holding these entries.
	 *
	 * @param ICache|null $cache The cache, or null for none.
	 *
	 * @return FirstRunReadiness
	 */
	private function readiness(?ICache $cache): FirstRunReadiness {
		$factory = null;
		if ($cache !== null) {
			$factory = $this->createMock(originalClassName: ICacheFactory::class);
			$factory->method('createLocal')->with('dossiq_setup')->willReturn(value: $cache);
		}

		return new FirstRunReadiness(
			settingsService: $this->createMock(originalClassName: SettingsService::class),
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
			cacheFactory: $factory
		);
	}//end readiness()

	/**
	 * A cached answer for the manifest on disk is returned without judging again.
	 *
	 * @return void
	 */
	public function testACachedAnswerIsReturned(): void {
		$cached = [['tour' => 't', 'step' => 's', 'surface' => 'Gone', 'kind' => 'page', 'state' => 'missing']];
		$cache = $this->createMock(originalClassName: ICache::class);
		$cache->expects($this->once())->method('get')->with(self::key())->willReturn(value: $cached);
		$cache->expects($this->never())->method('set');

		$this->assertSame(expected: $cached, actual: $this->readiness(cache: $cache)->brokenTourSteps());
	}//end testACachedAnswerIsReturned()

	/**
	 * Without an entry the steps are judged and stored under the manifest's key, the same as without a cache.
	 *
	 * @return void
	 */
	public function testAMissIsJudgedAndStored(): void {
		$expected = $this->readiness(cache: null)->brokenTourSteps();
		$cache = $this->createMock(originalClassName: ICache::class);
		$cache->method('get')->willReturn(value: null);
		$cache->expects($this->once())->method('set')->with(self::key(), $expected, 86400);

		$this->assertSame(expected: $expected, actual: $this->readiness(cache: $cache)->brokenTourSteps());
	}//end testAMissIsJudgedAndStored()

	/**
	 * A manifest handed in is judged as given and never cached.
	 *
	 * @return void
	 */
	public function testAGivenManifestBypassesTheCache(): void {
		$cache = $this->createMock(originalClassName: ICache::class);
		$cache->expects($this->never())->method('get');
		$cache->expects($this->never())->method('set');
		$step = ['id' => 's', 'target' => ['kind' => 'page', 'ref' => 'Gone']];
		$manifest = ['pages' => [['id' => 'Here']], 'walkthrough' => ['tours' => [['id' => 't', 'steps' => [$step]]]]];

		$broken = $this->readiness(cache: $cache)->brokenTourSteps(manifest: $manifest);

		$this->assertSame(expected: 'missing', actual: $broken[0]['state']);
	}//end testAGivenManifestBypassesTheCache()
}//end class
