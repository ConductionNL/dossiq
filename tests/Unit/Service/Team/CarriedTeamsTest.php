<?php

/**
 * Tests for CarriedTeams.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Team
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/page-renders-without-openregister-reads/specs/my-team/spec.md#requirement-the-page-carries-the-teams-without-reading-openregister
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Team;

use OCA\Dossiq\Service\Team\CarriedTeams;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The per-user cache of the GET /api/me/team answer.
 */
#[CoversClass(\OCA\Dossiq\Service\Team\CarriedTeams::class)]
final class CarriedTeamsTest extends TestCase {

	/**
	 * An answer kept for a user comes back for that user only, with a bounded lifetime.
	 *
	 * @return void
	 */
	public function testAKeptAnswerComesBackForThatUser(): void {
		$stored = [];
		$cache  = $this->createMock(ICache::class);
		$cache->expects($this->once())->method('set')
			->with('pieter', ['groupId' => 'woo'], CarriedTeams::TTL)
			->willReturnCallback(
				static function (string $key, mixed $value) use (&$stored): bool {
					$stored[$key] = $value;
					return true;
				}
			);
		$cache->method('get')->willReturnCallback(
			static function (string $key) use (&$stored): mixed {
				return ($stored[$key] ?? null);
			}
		);

		$carried = new CarriedTeams(cacheFactory: $this->factory(cache: $cache));
		$carried->remember(userId: 'pieter', answer: ['groupId' => 'woo']);

		$this->assertSame(expected: ['groupId' => 'woo'], actual: $carried->recalled(userId: 'pieter'));
		$this->assertNull(actual: $carried->recalled(userId: 'marieke'));
	}//end testAKeptAnswerComesBackForThatUser()

	/**
	 * Without a cache nothing is kept and nothing comes back.
	 *
	 * @return void
	 */
	public function testWithoutACacheNothingIsKept(): void {
		$carried = new CarriedTeams(cacheFactory: $this->factory(cache: null));
		$carried->remember(userId: 'pieter', answer: ['groupId' => 'woo']);

		$this->assertNull(actual: $carried->recalled(userId: 'pieter'));
	}//end testWithoutACacheNothingIsKept()

	/**
	 * A cache factory over the given cache, or an unavailable one.
	 *
	 * @param ICache|null $cache The cache, or null for none.
	 *
	 * @return ICacheFactory The factory.
	 */
	private function factory(?ICache $cache): ICacheFactory {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn($cache !== null);
		if ($cache !== null) {
			$factory->method('createDistributed')->with('dossiq-me-team')->willReturn($cache);
		}

		return $factory;
	}//end factory()
}//end class
