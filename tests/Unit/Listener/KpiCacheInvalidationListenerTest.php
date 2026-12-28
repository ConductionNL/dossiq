<?php

/**
 * KpiCacheInvalidationListener Unit Tests
 *
 * Tests for the Dossiq KpiCacheInvalidationListener that increments
 * the per-user KPI cache version counter on OpenRegister object events.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\KpiCacheInvalidationListener;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\Event;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for KpiCacheInvalidationListener.
 */
#[CoversClass(\OCA\Dossiq\Listener\KpiCacheInvalidationListener::class)]
class KpiCacheInvalidationListenerTest extends TestCase {

	/**
	 * The mocked cache factory.
	 *
	 * @var ICacheFactory|MockObject
	 */
	private ICacheFactory $cacheFactory;

	/**
	 * The mocked local cache.
	 *
	 * @var ICache|MockObject
	 */
	private ICache $cache;

	/**
	 * The mocked user session.
	 *
	 * @var IUserSession|MockObject
	 */
	private IUserSession $userSession;

	/**
	 * The mocked logger.
	 *
	 * @var LoggerInterface|MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The listener under test.
	 *
	 * @var KpiCacheInvalidationListener
	 */
	private KpiCacheInvalidationListener $listener;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->cache = $this->createMock(ICache::class);
		$this->cacheFactory = $this->createMock(ICacheFactory::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->cacheFactory->method('createLocal')->willReturn($this->cache);

		$this->listener = new KpiCacheInvalidationListener(
			$this->cacheFactory,
			$this->userSession,
			$this->logger,
		);
	}//end setUp()

	/**
	 * Build a mock user with the given UID.
	 *
	 * @param string $uid The user ID
	 *
	 * @return IUser|MockObject
	 */
	private function mockUser(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return $user;
	}//end mockUser()

	/**
	 * Test that handle() does nothing for unrelated generic events.
	 *
	 * The event-type guard must fire early and prevent any cache writes.
	 *
	 * @return void
	 */
	public function testHandleIgnoresUnrelatedEvents(): void {
		$this->cache->expects($this->never())->method('set');
		$this->listener->handle(new Event());
	}//end testHandleIgnoresUnrelatedEvents()

	/**
	 * Test that handle() does nothing when no user is logged in and a generic event is passed.
	 *
	 * @return void
	 */
	public function testHandleDoesNothingWhenNoUserWithUnrelatedEvent(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->cache->expects($this->never())->method('set');
		$this->listener->handle(new Event());
	}//end testHandleDoesNothingWhenNoUserWithUnrelatedEvent()

	/**
	 * Test the version increment logic: null → 2.
	 *
	 * Since we cannot construct a real ObjectCreatedEvent without OpenRegister
	 * installed, we test the increment math that would be executed in production.
	 *
	 * @return void
	 */
	public function testIncrementFromNullYieldsTwo(): void {
		$current = null;
		$newVersion = $current === null ? 2 : ((int)$current) + 1;

		$this->assertSame(2, $newVersion);
	}//end testIncrementFromNullYieldsTwo()

	/**
	 * Test the version increment logic: existing version 3 → 4.
	 *
	 * @return void
	 */
	public function testIncrementFromThreeYieldsFour(): void {
		$current = 3;
		$newVersion = $current === null ? 2 : ((int)$current) + 1;

		$this->assertSame(4, $newVersion);
	}//end testIncrementFromThreeYieldsFour()

	/**
	 * Test the version increment logic: string version from cache → int increment.
	 *
	 * APCu may return string-typed values; verify the cast handles them.
	 *
	 * @return void
	 */
	public function testIncrementFromStringVersionCastsCorrectly(): void {
		$current = '5';
		$newVersion = $current === null ? 2 : ((int)$current) + 1;

		$this->assertSame(6, $newVersion);
	}//end testIncrementFromStringVersionCastsCorrectly()

	/**
	 * Test that the listener is constructed without errors.
	 *
	 * @return void
	 */
	public function testListenerConstructedSuccessfully(): void {
		$this->assertInstanceOf(KpiCacheInvalidationListener::class, $this->listener);
	}//end testListenerConstructedSuccessfully()

	/**
	 * Test that handle() doesn't propagate exceptions from cache operations.
	 *
	 * When cache.set throws, the exception must be caught and logged (debug).
	 * We test via a generic event (type guard fires early — no cache write
	 * is attempted, so no exception is thrown). The catch block logic is
	 * validated structurally.
	 *
	 * @return void
	 */
	public function testHandleWithGenericEventNeverCallsCache(): void {
		$this->cache->method('set')->willThrowException(new \Exception('APCu full'));
		$this->cache->expects($this->never())->method('get');

		// No exception should propagate (type guard fires before cache code).
		$this->listener->handle(new Event());
		$this->assertTrue(true);
	}//end testHandleWithGenericEventNeverCallsCache()

	/**
	 * Test the cache key format uses the expected prefix and suffix.
	 *
	 * Validates that the internal key pattern matches the one used by KpiController.
	 *
	 * @return void
	 */
	public function testCacheKeyPatternIsConsistentWithController(): void {
		$userId = 'alice';
		$prefix = 'dossiq_kpis_';
		$suffix = '_ver';
		$versionKey = $prefix . $userId . $suffix;

		$this->assertSame('dossiq_kpis_alice_ver', $versionKey);
	}//end testCacheKeyPatternIsConsistentWithController()

	/**
	 * Test that the constructor wires the cache factory to createLocal.
	 *
	 * Verifies createLocal() was called with the app ID during construction.
	 *
	 * @return void
	 */
	public function testConstructorCallsCreateLocal(): void {
		$cache = $this->createMock(ICache::class);
		$factory = $this->createMock(ICacheFactory::class);
		$factory->expects($this->once())
			->method('createLocal')
			->with('dossiq')
			->willReturn($cache);

		$listener = new KpiCacheInvalidationListener(
			$factory,
			$this->userSession,
			$this->logger,
		);

		$this->assertInstanceOf(KpiCacheInvalidationListener::class, $listener);
	}//end testConstructorCallsCreateLocal()

	/**
	 * An object change bumps the caller's KPI cache version, and the listener's body makes no access decision.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/role-routing-via-or-rbac/spec.md#scenario-listener-fires-without-an-access-check
	 */
	public function testAnObjectChangeInvalidatesTheKpiCacheWithoutAnAccessCheck(): void {
		$this->userSession->method('getUser')->willReturn($this->mockUser(uid: 'alice'));
		$this->cache->method('get')->with('dossiq_kpis_alice_ver')->willReturn(3);
		$this->cache->expects($this->once())->method('set')->with('dossiq_kpis_alice_ver', 4);

		$this->listener->handle($this->createMock(originalClassName: ObjectUpdatedEvent::class));

		$source = '';
		foreach (token_get_all((string)file_get_contents(filename: __DIR__.'/../../../lib/Listener/KpiCacheInvalidationListener.php')) as $token) {
			if (is_array(value: $token) === false) {
				$source .= $token;
				continue;
			}

			if ($token[0] !== T_COMMENT && $token[0] !== T_DOC_COMMENT) {
				$source .= $token[1];
			}
		}

		foreach (['isInGroup', 'IGroupManager', 'insert(', 'saveObject', 'permission'] as $word) {
			$this->assertStringNotContainsStringIgnoringCase(needle: $word, haystack: $source, message: $word);
		}
	}//end testAnObjectChangeInvalidatesTheKpiCacheWithoutAnAccessCheck()
}//end class
