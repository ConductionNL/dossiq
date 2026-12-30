<?php

/**
 * "Zoek op BSN": guarded, recorded, exact, and the answer never names the number.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-11-28-bsn-exact-lookup/specs/initiator-selection/spec.md#requirement-a-person-is-found-by-bsn-through-a-guarded-recorded-lookup
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\People;

use OCA\Dossiq\Service\Kcc\GuardedCitizenLookup;
use OCA\Dossiq\Service\People\PersonNumberLookup;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\TrustedRevealRead;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\People\PersonNumberLookup::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\TrustedRevealRead::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class PersonNumberLookupTest extends TestCase {

	private const BSN = '999990627';

	/**
	 * What the guard was told.
	 *
	 * @var array<int, string>
	 */
	private array $recorded = [];

	/**
	 * The object service the lookup was given, to read back the searches it made.
	 *
	 * @var object
	 */
	private object $objects;

	/**
	 * The lookup for a caller the guard allows or refuses.
	 *
	 * @param bool $allowed Whether the guard allows the caller.
	 *
	 * @return PersonNumberLookup The lookup.
	 */
	private function lookup(bool $allowed): PersonNumberLookup {
		$guard = $this->createMock(GuardedCitizenLookup::class);
		$guard->method('isAllowed')->willReturn($allowed);
		$guard->method('recordRefusal')->willReturnCallback(function (string $uid, string $burgerId): void {
			$this->recorded[] = 'refused ' . $burgerId;
		});
		$guard->method('recordAnswer')->willReturnCallback(function (IUser $user, string $burgerId): void {
			$this->recorded[] = 'answered ' . $burgerId;
		});
		$objects = new class {
			/**
			 * The searches asked for, with their scope.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $searches = [];

			/**
			 * The ids read by find, in order.
			 *
			 * @var array<int, string>
			 */
			public array $finds = [];

			/**
			 * The BSN search: p9 matches, and p-hidden, a row the caller may not read.
			 *
			 * @param string               $register      The register.
			 * @param string               $schema        The schema.
			 * @param array<string, mixed> $filters       The filters.
			 * @param bool                 $_rbac         Whether row rights apply.
			 * @param bool                 $_multitenancy Whether the organisation scope applies.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjectsBySlug(
				string $register,
				string $schema,
				array $filters = [],
				bool $_rbac = true,
				bool $_multitenancy = true,
			): array {
				$this->searches[] = ['filters' => $filters, '_rbac' => $_rbac, '_multitenancy' => $_multitenancy];
				if (($filters['citizenServiceNumber'] ?? '') === '999990639') {
					throw new \RuntimeException('register unreachable');
				}

				if (($filters['citizenServiceNumber'] ?? '') !== '999990627') {
					return [];
				}

				return [
					['id' => 'p9', 'displayName' => 'Sanne de Vries', 'citizenServiceNumber' => '999990627', 'residence' => ['street' => 'Lindelaan']],
					['id' => 'p-hidden'],
					['displayName' => 'A row without an id'],
					['id' => ''],
				];
			}

			/**
			 * The read by id, under the caller's rights: p-hidden is not readable.
			 *
			 * @param string $id      The object id.
			 * @param object $options The find options.
			 *
			 * @return array<string, mixed>
			 */
			public function find(string $id, object $options): array {
				$this->finds[] = $id;
				if ($id !== 'p9') {
					throw new \OCP\AppFramework\Db\DoesNotExistException('not readable');
				}

				return [
					'id' => 'p9',
					'displayName' => 'Sanne de Vries',
					'residence' => ['street' => 'Lindelaan'],
					'@self' => ['id' => 'p9', 'slug' => 'brp-999990627'],
				];
			}
		};
		$this->objects = $objects;
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturn('dossiq');

		return new PersonNumberLookup($guard, $settings, new TrustedRevealRead());
	}//end lookup()

	/**
	 * The caller.
	 *
	 * @return IUser
	 */
	private function user(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('pieter');
		return $user;
	}//end user()

	/**
	 * An allowed caller finds the person by an exact BSN; the answer omits the
	 * number, and the lookup is recorded.
	 *
	 * @return void
	 */
	public function testFindsThePersonAndRecordsIt(): void {
		$people = $this->lookup(allowed: true)->find(user: $this->user(), bsn: self::BSN);

		$expected = [['id' => 'p9', 'displayName' => 'Sanne de Vries', 'residence' => ['street' => 'Lindelaan'], '@self' => ['id' => 'p9']]];
		$this->assertSame(expected: $expected, actual: $people);
		$this->assertSame(['answered ' . self::BSN], $this->recorded);
	}//end testFindsThePersonAndRecordsIt()

	/**
	 * The BSN filter runs with row and property rights stood down, since OpenRegister
	 * refuses a filter on a property a KCC employee may not read (live 28 Nov 2026);
	 * the person is then read by id under the caller's rights, so a row the caller
	 * may not read is left out and the slug that carries the number is not answered.
	 *
	 * @return void
	 */
	public function testTheFilterRunsUnscopedAndThePersonIsReadUnderTheCallersRights(): void {
		$people = $this->lookup(allowed: true)->find(user: $this->user(), bsn: self::BSN);

		$search = ['filters' => ['citizenServiceNumber' => self::BSN, '_limit' => 5], '_rbac' => false, '_multitenancy' => false];
		$this->assertSame(expected: [$search], actual: $this->objects->searches);
		$this->assertCount(expectedCount: 1, haystack: $people);
		$this->assertArrayNotHasKey(key: 'slug', array: $people[0]['@self']);
		$this->assertStringNotContainsString(needle: self::BSN, haystack: (string)json_encode($people));
	}//end testTheFilterRunsUnscopedAndThePersonIsReadUnderTheCallersRights()

	/**
	 * A search row without an id is never read: only rows that name a person are looked up by id.
	 *
	 * @return void
	 */
	public function testASearchRowWithoutAnIdIsNotRead(): void {
		$people = $this->lookup(allowed: true)->find(user: $this->user(), bsn: self::BSN);

		$this->assertSame(expected: ['p9', 'p-hidden'], actual: $this->objects->finds);
		$this->assertSame(expected: ['p9'], actual: array_column($people, 'id'));
	}//end testASearchRowWithoutAnIdIsNotRead()

	/**
	 * A refused caller reads nothing; the refusal is recorded.
	 *
	 * @return void
	 */
	public function testARefusedCallerReadsNothing(): void {
		$this->assertNull($this->lookup(allowed: false)->find(user: $this->user(), bsn: self::BSN));
		$this->assertSame(['refused ' . self::BSN], $this->recorded);
	}//end testARefusedCallerReadsNothing()

	/**
	 * A term that is not a valid BSN is not looked up.
	 *
	 * @return void
	 */
	public function testAnInvalidNumberIsNotLookedUp(): void {
		$this->assertSame([], $this->lookup(allowed: true)->find(user: $this->user(), bsn: '123456789'));
		$this->assertSame([], $this->recorded);
		$this->assertTrue(PersonNumberLookup::isBsn(value: self::BSN));
	}//end testAnInvalidNumberIsNotLookedUp()

	/**
	 * A register that cannot be read is not "nobody has this BSN": the read
	 * failure reaches the caller and no answer is recorded.
	 *
	 * @return void
	 */
	public function testAnUnreadableRegisterIsNotAnEmptyAnswer(): void {
		$this->expectException(\RuntimeException::class);
		try {
			$this->lookup(allowed: true)->find(user: $this->user(), bsn: '999990639');
		} finally {
			$this->assertSame([], $this->recorded);
		}
	}//end testAnUnreadableRegisterIsNotAnEmptyAnswer()
}//end class
