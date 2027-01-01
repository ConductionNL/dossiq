<?php

/**
 * The refusal grounds as other apps read them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Disclosure
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/woo-refusal-grounds/spec.md#requirement-other-apps-read-the-list-through-one-named-method-req-wrg-007
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Disclosure;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\RefusalGroundStore;
use OCA\Dossiq\Disclosure\DisclosureRefusalGrounds;
use OCA\Dossiq\Disclosure\DisclosureRefusalGroundsUnavailable;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * REQ-WRG-007 over the seeded rows of the real fragment.
 */
#[CoversClass(\OCA\Dossiq\Disclosure\DisclosureRefusalGrounds::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class DisclosureRefusalGroundsTest extends TestCase {

	/**
	 * The grounds service over a store.
	 *
	 * @param RefusalGroundStore $store The store.
	 *
	 * @return DisclosureRefusalGrounds The service.
	 */
	private function grounds(RefusalGroundStore $store): DisclosureRefusalGrounds {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);

		return new DisclosureRefusalGrounds(settingsService: $settings, logger: new NullLogger());
	}//end grounds()

	/**
	 * Every active ground, in code order, with every key, read as the system.
	 *
	 * @return void
	 */
	public function testItAnswersActiveGroundsWithAllTenKeys(): void {
		$store = RefusalGroundStore::seeded();
		$list = $this->grounds(store: $store)->list();

		$this->assertCount(25, $list);
		foreach ($list as $ground) {
			$this->assertSame(expected: DisclosureRefusalGrounds::KEYS, actual: array_keys($ground));
		}

		$codes = array_column($list, 'code');
		$this->assertSame('5.1', $codes[0]);
		$this->assertLessThan(array_search('5.1.2.e', $codes, true), array_search('5.1.1.e', $codes, true));
		$this->assertLessThan(array_search('5.4', $codes, true), array_search('5.2.2', $codes, true));
		$this->assertSame(['rbac' => false, 'multitenancy' => false], $store->reads[0]);
	}//end testItAnswersActiveGroundsWithAllTenKeys()

	/**
	 * A retired ground is left out unless asked for, and byCode still finds it.
	 *
	 * @return void
	 */
	public function testRetiredGroundsOnlyOnRequest(): void {
		$store = RefusalGroundStore::seeded();
		foreach ($store->rows as $index => $row) {
			if ($row['code'] === '5.1.6') {
				$store->rows[$index]['status'] = 'retired';
			}
		}

		$grounds = $this->grounds(store: $store);

		$this->assertNotContains('5.1.6', array_column($grounds->list(), 'code'));
		$this->assertContains('5.1.6', array_column($grounds->listWithRetired(), 'code'));
		$this->assertSame('retired', $grounds->byCode(code: '5.1.6')['status']);
		$this->assertNull($grounds->byCode(code: '5.2.5'));
	}//end testRetiredGroundsOnlyOnRequest()

	/**
	 * A failed read throws; so does an empty register. Neither answers [].
	 *
	 * @return void
	 */
	public function testAFailedReadThrowsAndNeverAnswersEmpty(): void {
		$store = RefusalGroundStore::seeded();
		$store->fails = true;

		try {
			$this->grounds(store: $store)->list();
			$this->fail('a failed read answered a list');
		} catch (DisclosureRefusalGroundsUnavailable $e) {
			$this->assertStringContainsString('cannot be read', $e->getMessage());
		}

		$this->expectException(exception: DisclosureRefusalGroundsUnavailable::class);
		$this->grounds(store: new RefusalGroundStore())->list();
	}//end testAFailedReadThrowsAndNeverAnswersEmpty()

	/**
	 * A narrower ground names its broader one, up to the top of the tree.
	 *
	 * @return void
	 */
	public function testANarrowerGroundSitsUnderABroaderOne(): void {
		$grounds = $this->grounds(store: RefusalGroundStore::seeded());

		$this->assertSame('5.1.2', $grounds->byCode(code: '5.1.2.e')['parent']);
		$this->assertSame('5.1', $grounds->byCode(code: '5.1.2')['parent']);
		$this->assertNull($grounds->byCode(code: '5.1')['parent']);
	}//end testANarrowerGroundSitsUnderABroaderOne()
	/**
	 * Without OpenRegister the list throws and says why, rather than answering [].
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheListThrows(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);
		$grounds = new DisclosureRefusalGrounds(settingsService: $settings, logger: new NullLogger());

		$this->expectException(exception: DisclosureRefusalGroundsUnavailable::class);
		$this->expectExceptionMessage(message: 'OpenRegister is not available');
		$grounds->listWithRetired();
	}//end testWithoutOpenRegisterTheListThrows()

	/**
	 * A stored row without a code is no ground: it is left out of every answer, retired ones included.
	 *
	 * @return void
	 */
	public function testARowWithoutACodeIsLeftOut(): void {
		$store = RefusalGroundStore::seeded();
		$count = count($this->grounds(store: $store)->listWithRetired());
		$blank = $store->rows[0];
		$blank['code'] = '   ';
		$store->rows[] = $blank;

		$codes = array_column($this->grounds(store: $store)->listWithRetired(), 'code');

		$this->assertCount(expectedCount: $count, haystack: $codes);
		$this->assertNotContains(needle: '', haystack: $codes);
		$this->assertNull(actual: $this->grounds(store: $store)->byCode(code: ' '));
	}//end testARowWithoutACodeIsLeftOut()
}//end class
