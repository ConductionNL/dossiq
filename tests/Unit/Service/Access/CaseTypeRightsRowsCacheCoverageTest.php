<?php

/**
 * CaseTypeRightsRowsCache tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Access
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Access;

use OCA\Dossiq\Service\Access\CaseTypeRightsRowsCache;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The shared cache of case type rights rows.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Access\CaseTypeRightsRowsCache::class)]
class CaseTypeRightsRowsCacheCoverageTest extends TestCase {

	/**
	 * The distributed cache.
	 *
	 * @var ICache&MockObject
	 */
	private ICache&MockObject $cache;

	/**
	 * The cache under test.
	 *
	 * @var CaseTypeRightsRowsCache
	 */
	private CaseTypeRightsRowsCache $rows;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->cache = $this->createMock(originalClassName: ICache::class);
		$factory = $this->createMock(originalClassName: ICacheFactory::class);
		$factory->expects($this->once())->method('createDistributed')->with('dossiq_rights')->willReturn($this->cache);
		$this->rows = new CaseTypeRightsRowsCache(cacheFactory: $factory);
	}//end setUp()

	/**
	 * A stored list is answered as is.
	 *
	 * @return void
	 */
	public function testGetAnswersStoredRows(): void {
		$this->cache->method('get')->with('case-type-rows')->willReturn([['id' => 'ct-1']]);

		$this->assertSame(expected: [['id' => 'ct-1']], actual: $this->rows->get());
	}//end testGetAnswersStoredRows()

	/**
	 * A miss, or anything that is not a list, is null.
	 *
	 * @return void
	 */
	public function testGetMissIsNull(): void {
		$this->cache->method('get')->willReturnOnConsecutiveCalls(null, 'garbage');

		$this->assertNull(actual: $this->rows->get());
		$this->assertNull(actual: $this->rows->get());
	}//end testGetMissIsNull()

	/**
	 * Remember stores the rows for the TTL; forget removes them.
	 *
	 * @return void
	 */
	public function testRememberAndForget(): void {
		$this->cache->expects($this->once())->method('set')->with('case-type-rows', [['id' => 'ct-2']], CaseTypeRightsRowsCache::TTL);
		$this->cache->expects($this->once())->method('remove')->with('case-type-rows');

		$this->rows->remember(rows: [['id' => 'ct-2']]);
		$this->rows->forget();
	}//end testRememberAndForget()
}//end class
