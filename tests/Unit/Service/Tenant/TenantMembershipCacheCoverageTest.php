<?php

/**
 * TenantMembershipCache read, keep and drop tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Tenant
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
 * @spec openspec/specs/multi-tenancy/spec.md#req-005-tenant-membership-and-status-helpers-for-middleware
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Tenant;

use OCA\Dossiq\Service\Tenant\TenantMembershipCache;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A user's tenant ids, kept for a minute in the distributed cache.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Tenant\TenantMembershipCache::class)]
class TenantMembershipCacheCoverageTest extends TestCase {

	/**
	 * The distributed cache segment.
	 *
	 * @var ICache&MockObject
	 */
	private ICache $cache;

	/**
	 * The cache under test.
	 *
	 * @var TenantMembershipCache
	 */
	private TenantMembershipCache $membership;

	/**
	 * Build the cache over a mocked segment.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->cache = $this->createMock(originalClassName: ICache::class);
		$factory = $this->createMock(originalClassName: ICacheFactory::class);
		$factory->expects($this->once())
			->method('createDistributed')
			->with('dossiq_tenant_members')
			->willReturn($this->cache);

		$this->membership = new TenantMembershipCache(cacheFactory: $factory);
	}//end setUp()

	/**
	 * Nothing kept reads as null, not as an empty membership.
	 *
	 * @return void
	 */
	public function testNothingKeptReadsAsNull(): void {
		$this->cache->expects($this->once())->method('get')->with('u.' . md5('alice'))->willReturn(null);

		$this->assertNull(actual: $this->membership->get(userId: 'alice'));
	}//end testNothingKeptReadsAsNull()

	/**
	 * Kept ids come back as a list of strings.
	 *
	 * @return void
	 */
	public function testKeptIdsComeBackAsAStringList(): void {
		$this->cache->method('get')->willReturn(['a' => 7, 'b' => 'tenant-2']);

		$this->assertSame(expected: ['7', 'tenant-2'], actual: $this->membership->get(userId: 'alice'));
	}//end testKeptIdsComeBackAsAStringList()

	/**
	 * Remembering keeps the ids as a list for the TTL under the user's hashed key.
	 *
	 * @return void
	 */
	public function testRememberKeepsTheIdsForTheTtl(): void {
		$this->cache->expects($this->once())
			->method('set')
			->with('u.' . md5('bob'), ['t1', 't2'], TenantMembershipCache::TTL);

		$this->membership->remember(userId: 'bob', tenantIds: [3 => 't1', 9 => 't2']);
	}//end testRememberKeepsTheIdsForTheTtl()

	/**
	 * Forgetting removes the user's key.
	 *
	 * @return void
	 */
	public function testForgetRemovesTheUsersKey(): void {
		$this->cache->expects($this->once())->method('remove')->with('u.' . md5('bob'));

		$this->membership->forget(userId: 'bob');
	}//end testForgetRemovesTheUsersKey()
}//end class
