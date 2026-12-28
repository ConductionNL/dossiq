<?php

/**
 * MunicipalRoleSetCountsTest
 *
 * The offer the 'Rolset van de gemeente' card reads: how many grants each
 * shipped role holds, and who took the set into use by name.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Starter
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Starter;

use OCA\Dossiq\Service\Starter\MunicipalRoleSetService;
use OCA\Dossiq\Service\Starter\RoleSetOfferFacts;
use OCA\Dossiq\Service\Starter\ShippedConfigurationService;
use OCA\Dossiq\Service\Starter\ShippedFingerprint;
use OCA\Dossiq\Service\Starter\ShippedRoleSources;
use OCA\Dossiq\Service\Starter\ShippedSets;
use OCA\Dossiq\Tests\Support\StarterStoreHarness;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The grant count per role and the adopter's display name on the offer.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Starter\MunicipalRoleSetService::class)]
#[CoversClass(\OCA\Dossiq\Service\Starter\RoleSetOfferFacts::class)]
#[UsesClass(\OCA\Dossiq\Service\Starter\ShippedRoleSources::class)]
#[UsesClass(\OCA\Dossiq\Service\Starter\StarterStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Starter\ShippedConfigurationService::class)]
#[UsesClass(\OCA\Dossiq\Service\Starter\ShippedFingerprint::class)]
#[UsesClass(\OCA\Dossiq\Service\Starter\ShippedSets::class)]
#[UsesClass(\OCA\Dossiq\Service\Starter\ShippedLedgerTargets::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\TranslatedText::class)]
#[UsesClass(\OCA\Dossiq\Service\Starter\ShippedRowShape::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\JsonEncodedStringProperties::class)]
#[UsesClass(\OCA\Dossiq\Service\Starter\InstalledSetVersions::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class MunicipalRoleSetCountsTest extends TestCase {

	/**
	 * Build the service over a harness store, signed in as noor.
	 *
	 * @param StarterStoreHarness $harness The store.
	 * @param IUserManager|null   $users   The user manager, or none.
	 *
	 * @return MunicipalRoleSetService The service.
	 */
	private function service(StarterStoreHarness $harness, ?IUserManager $users): MunicipalRoleSetService {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('noor');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new MunicipalRoleSetService(
			shippedRoles: new ShippedRoleSources(
				store: $harness->store,
				shipped: new ShippedConfigurationService(
					store: $harness->store,
					sets: new ShippedSets(),
					fingerprint: new ShippedFingerprint(),
					logger: new NullLogger(),
				),
				sets: new ShippedSets(),
				facts: new RoleSetOfferFacts(users: $users),
			),
			session: $session,
			logger: new NullLogger(),
		);
	}//end service()

	/**
	 * The shipped Behandelaar role type's id.
	 *
	 * @param StarterStoreHarness $harness The store.
	 *
	 * @return string The id.
	 */
	private function behandelaarId(StarterStoreHarness $harness): string {
		foreach ($harness->register->all(schema: 'roleType') as $role) {
			if ($role['name'] === 'Behandelaar') {
				return (string)$role['id'];
			}
		}

		self::fail(message: 'Behandelaar was not seeded');
	}//end behandelaarId()

	/**
	 * Each role carries its own grant count; only the granted role is in use.
	 *
	 * @return void
	 */
	public function testEachRoleCarriesItsGrantCount(): void {
		$harness = new StarterStoreHarness(test: $this);
		$roleSet = $this->service(harness: $harness, users: null);
		$roleSet->seed();
		$roleSet->adopt();

		$id = $this->behandelaarId(harness: $harness);
		foreach (['ahmed', 'bram', 'cor'] as $i => $who) {
			$harness->seed(
				schema: 'role',
				uuid: 'grant-' . $i,
				row: ['id' => 'grant-' . $i, 'roleType' => $id, 'participant' => $who],
			);
		}

		$offer = $roleSet->offer();
		self::assertNotNull(actual: $offer);

		$grants = array_column($offer['roles'], 'grants', 'name');
		self::assertSame(expected: 3, actual: $grants['Behandelaar']);
		self::assertSame(expected: 0, actual: $grants['Lezer']);
		self::assertSame(expected: ['Behandelaar'], actual: $offer['rolesInUse']);
	}//end testEachRoleCarriesItsGrantCount()

	/**
	 * An unreadable grant store is unknown per role and counts as in use.
	 *
	 * @return void
	 */
	public function testAnUnreadableGrantStoreIsUnknownNotZero(): void {
		$harness = new StarterStoreHarness(test: $this);
		$this->service(harness: $harness, users: null)->seed();

		$blind = new StarterStoreHarness(test: $this, unconfigured: ['role_schema']);
		$blind->register->rows = $harness->register->rows;

		$offer = $this->service(harness: $blind, users: null)->offer();
		self::assertNotNull(actual: $offer);

		foreach ($offer['roles'] as $role) {
			self::assertNull(actual: $role['grants'], message: $role['name'] . ' read as counted');
		}

		self::assertCount(expectedCount: count(MunicipalRoleSetService::ROLES_SHIPPED), haystack: $offer['rolesInUse']);
	}//end testAnUnreadableGrantStoreIsUnknownNotZero()

	/**
	 * The offer names the adopter by display name, the id when there is none.
	 *
	 * @return void
	 */
	public function testTheAdopterIsNamedByDisplayName(): void {
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('getDisplayName')->willReturnMap([['noor', 'Noor Yilmaz']]);

		$harness = new StarterStoreHarness(test: $this);
		$roleSet = $this->service(harness: $harness, users: $users);
		$roleSet->seed();
		$roleSet->adopt();

		$offer = $roleSet->offer();
		self::assertNotNull(actual: $offer);
		self::assertSame(expected: 'noor', actual: $offer['adoptedBy']);
		self::assertSame(expected: 'Noor Yilmaz', actual: $offer['adoptedByName']);

		$nameless = $this->createMock(originalClassName: IUserManager::class);
		$nameless->method('getDisplayName')->willReturn(null);
		$offer = $this->service(harness: $harness, users: $nameless)->offer();
		self::assertSame(expected: 'noor', actual: $offer['adoptedByName'] ?? '');
	}//end testTheAdopterIsNamedByDisplayName()

	/**
	 * A dormant set names nobody.
	 *
	 * @return void
	 */
	public function testADormantSetNamesNobody(): void {
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->expects(self::never())->method('getDisplayName');

		$harness = new StarterStoreHarness(test: $this);
		$roleSet = $this->service(harness: $harness, users: $users);
		$roleSet->seed();

		$offer = $roleSet->offer();
		self::assertNotNull(actual: $offer);
		self::assertSame(expected: '', actual: $offer['adoptedByName']);
	}//end testADormantSetNamesNobody()
}//end class
