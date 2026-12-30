<?php

/**
 * "Zoek op BSN" in the live registry: asked only when the register knows
 * nobody, a person it knows is taken over, and no registry is said.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\People;

use OCA\Dossiq\Service\Kcc\GuardedCitizenLookup;
use OCA\Dossiq\Service\People\PersonNumberLookup;
use OCA\Dossiq\Service\People\PersonRegistryLookup;
use OCA\Dossiq\Service\People\RegistryPropertySource;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\TrustedRevealRead;
use OCP\IL10N;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\People\PersonRegistryLookup::class)]
#[CoversClass(\OCA\Dossiq\Service\People\PersonNumberLookup::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\TrustedRevealRead::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class PersonRegistryLookupTest extends TestCase {

	/**
	 * A valid fictitious BSN the register does not hold.
	 */
	private const BSN = '999993653';

	/**
	 * The object service.
	 *
	 * @var object
	 */
	private object $objects;

	/**
	 * A lookup over an empty register and a registry answering `$registry`.
	 *
	 * @param array<string, mixed>|null $registry The registry's answer; null for no BRP lookup.
	 * @param bool                      $allowed  Whether the guard allows the caller.
	 *
	 * @return PersonNumberLookup
	 */
	private function lookup(?array $registry, bool $allowed = true, ?RegistryPropertySource $propertySource = null): PersonNumberLookup {
		$this->objects = new class {
			/**
			 * The saves.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $saved = [];

			/**
			 * The BSN search finds nobody.
			 *
			 * @param string               $register      The register.
			 * @param string               $schema        The schema.
			 * @param array<string, mixed> $filters       The filters.
			 * @param bool                 $_rbac         Row rights.
			 * @param bool                 $_multitenancy Organisation scope.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = [], bool $_rbac = true, bool $_multitenancy = true): array {
				return [];
			}

			/**
			 * The take-over.
			 *
			 * @param array<string, mixed> $object  The object.
			 * @param object               $options The options.
			 * @param bool                 $_rbac   Row rights.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, object $options, bool $_rbac = true): array {
				$this->saved[] = $object;
				return ['id' => 'p-new', '@self' => ['id' => 'p-new', 'slug' => 'brp-' . $object['citizenServiceNumber']]] + $object;
			}
		};
		$brp = null;
		if ($registry !== null) {
			$brp = new class($registry) {
				/**
				 * Constructor.
				 *
				 * @param array<string, mixed> $answer The answer.
				 */
				public function __construct(private array $answer) {
				}

				/**
				 * The registry's answer.
				 *
				 * @param string $bsn The BSN.
				 *
				 * @return array<string, mixed>
				 */
				public function lookupByBsn(string $bsn): array {
					return $this->answer;
				}
			};
		}

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturn('dossiq');
		$settings->method('getOpenRegisterClass')->willReturnCallback(
			static fn (string $class): ?object => ($class === PersonRegistryLookup::BRP_LOOKUP ? $brp : null)
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$guard = $this->createMock(GuardedCitizenLookup::class);
		$guard->method('isAllowed')->willReturn($allowed);

		return new PersonNumberLookup($guard, $settings, new TrustedRevealRead(), new PersonRegistryLookup($settings, $l10n, $propertySource));
	}//end lookup()

	/**
	 * A person the registry knows is taken over, and the answer never names the number.
	 *
	 * @return void
	 */
	public function testARegistryPersonIsTakenOverWithoutTheNumberInTheAnswer(): void {
		$row = [
			'burgerservicenummer' => self::BSN,
			'naam' => ['voornamen' => 'Fenna', 'voorvoegsel' => 'van', 'geslachtsnaam' => 'Dijk'],
			'geboorte' => ['datum' => ['datum' => '1990-02-01']],
			'verblijfplaats' => ['verblijfadres' => ['officieleStraatnaam' => 'Lindelaan', 'huisnummer' => 14, 'postcode' => '1234AB', 'woonplaats' => 'Zuiddrecht']],
		];
		$answer = $this->lookup(registry: ['results' => [$row], 'total' => 1])->findWithRegistry(user: $this->createMock(IUser::class), bsn: self::BSN);

		self::assertSame([[
			'citizenServiceNumber' => self::BSN,
			'name' => ['givenNames' => 'Fenna', 'namePrefix' => 'van', 'surname' => 'Dijk'],
			'displayName' => 'Fenna van Dijk',
			'birth' => ['date' => '1990-02-01'],
			'residence' => ['street' => 'Lindelaan', 'houseNumber' => 14, 'postcode' => '1234AB', 'city' => 'Zuiddrecht'],
		]], $this->objects->saved);
		self::assertCount(1, $answer['results']);
		self::assertSame('Fenna van Dijk', $answer['results'][0]['displayName']);
		self::assertStringNotContainsString(self::BSN, (string)json_encode($answer));
	}//end testARegistryPersonIsTakenOverWithoutTheNumberInTheAnswer()

	/**
	 * With no registry connected the answer says so.
	 *
	 * @return void
	 */
	public function testNoRegistryConnectedIsSaid(): void {
		foreach ([null, ['unavailable' => true, 'cause' => 'source-missing', 'results' => [], 'total' => 0]] as $registry) {
			$answer = $this->lookup(registry: $registry)->findWithRegistry(user: $this->createMock(IUser::class), bsn: self::BSN);

			self::assertSame([], $answer['results']);
			self::assertStringContainsString('No person registry is connected', $answer['notice'] ?? '');
		}
	}//end testNoRegistryConnectedIsSaid()

	/**
	 * A refused caller reaches no registry, and a malformed number asks nobody.
	 *
	 * @return void
	 */
	public function testARefusedCallerOrAMalformedNumberAsksNoRegistry(): void {
		// OCP\IUser::getUID() declares no return type on every supported server, so an unstubbed mock answers null.
		$refused = $this->createMock(IUser::class);
		$refused->method('getUID')->willReturn('handler');
		self::assertNull($this->lookup(registry: ['results' => []], allowed: false)->findWithRegistry(user: $refused, bsn: self::BSN));
		self::assertSame(['results' => []], $this->lookup(registry: null)->findWithRegistry(user: $this->createMock(IUser::class), bsn: '123456789'));
	}//end testARefusedCallerOrAMalformedNumberAsksNoRegistry()
	/**
	 * Without OpenRegister's lookup, integriq's `brp` source answers and the person is taken over the same way.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/initiator-selection/spec.md
	 */
	public function testIntegriqAnswersWhenOpenRegistersLookupIsNotConnected(): void {
		$source = $this->createMock(RegistryPropertySource::class);
		$source->expects($this->once())->method('record')->with('brp', self::BSN)->willReturn([
			'burgerservicenummer' => self::BSN,
			'naam' => ['voornamen' => 'Fenna', 'geslachtsnaam' => 'Dijk'],
		]);

		$answer = $this->lookup(registry: null, propertySource: $source)->findWithRegistry(user: $this->createMock(IUser::class), bsn: self::BSN);

		self::assertSame('Fenna Dijk', $this->objects->saved[0]['displayName']);
		self::assertCount(1, $answer['results']);
		self::assertArrayNotHasKey('notice', $answer);
	}//end testIntegriqAnswersWhenOpenRegistersLookupIsNotConnected()

	/**
	 * The guard still comes first: a caller it refuses never reaches integriq.
	 *
	 * @return void
	 */
	public function testTheGuardStillComesBeforeIntegriq(): void {
		$source = $this->createMock(RegistryPropertySource::class);
		$source->expects($this->never())->method('record');

		try {
			$this->lookup(registry: null, allowed: false, propertySource: $source)->findWithRegistry(user: $this->createMock(IUser::class), bsn: self::BSN);
		} catch (\Throwable $e) {
			// A refusal is the guard's answer; integriq was not asked either way.
		}

		self::assertSame([], $this->objects->saved);
	}//end testTheGuardStillComesBeforeIntegriq()
}//end class
