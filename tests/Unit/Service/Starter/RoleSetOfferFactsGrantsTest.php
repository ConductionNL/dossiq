<?php

/**
 * Grant counts per shipped role in the municipal role set offer.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Starter
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Starter;

use OCA\Dossiq\Service\Starter\RoleSetOfferFacts;
use OCA\Dossiq\Service\Starter\StarterStore;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A role row without an id has no grants to count, so the store is not asked about it.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Starter\RoleSetOfferFacts::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\TranslatedText::class)]
class RoleSetOfferFactsGrantsTest extends TestCase {

	/**
	 * A role without an id counts no grants; the others count theirs, or null when unreadable.
	 *
	 * @return void
	 */
	public function testARoleWithoutAnIdCountsNoGrantsAndIsNotLookedUp(): void {
		$store = $this->createMock(originalClassName: StarterStore::class);
		$store->method('idOf')->willReturnCallback(static fn (?array $row): string => (string)($row['id'] ?? ''));
		$asked = [];
		$store->method('rows')->willReturnCallback(
			static function (string $configKey, array $filters = []) use (&$asked): ?array {
				$asked[] = [$configKey, $filters];
				return ($filters['roleType'] === 'r-1' ? [['id' => 'g-1'], ['id' => 'g-2']] : null);
			}
		);

		$counts = (new RoleSetOfferFacts())->grantsPerRole(store: $store, roles: ['a' => ['id' => 'r-1'], 'b' => ['title' => 'Zonder id'], 'c' => ['id' => 'r-2']]);

		self::assertSame([2, 0, null], $counts);
		self::assertSame([['role_schema', ['roleType' => 'r-1']], ['role_schema', ['roleType' => 'r-2']]], $asked);
	}//end testARoleWithoutAnIdCountsNoGrantsAndIsNotLookedUp()
}//end class
