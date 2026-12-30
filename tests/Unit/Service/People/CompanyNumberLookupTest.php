<?php

/**
 * The exact KvK lookup: the register first, then the live registry, and a
 * notice instead of an empty list when no registry is connected.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\People;

use OCA\Dossiq\Service\People\CompanyNumberLookup;
use OCA\Dossiq\Service\People\RegistryPropertySource;
use OCA\Dossiq\Service\SettingsService;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\People\CompanyNumberLookup::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class CompanyNumberLookupTest extends TestCase {

	/**
	 * The object service the lookup was given.
	 *
	 * @var object
	 */
	private object $objects;

	/**
	 * The numbers the registry was asked for.
	 *
	 * @var array<int, string>
	 */
	private array $asked = [];

	/**
	 * A lookup over a register holding `$known` and a registry answering `$registry`.
	 *
	 * @param array<int, array<string, mixed>> $known    The companies in the register.
	 * @param array<string, mixed>|null        $registry The registry's answer; null for no lookup at all.
	 *
	 * @return CompanyNumberLookup
	 */
	private function lookup(array $known, ?array $registry, ?RegistryPropertySource $propertySource = null): CompanyNumberLookup {
		$this->objects = new class($known) {
			/**
			 * The saves asked for, with their scope.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $saved = [];

			/**
			 * The filters each search asked with.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $searched = [];

			/**
			 * Constructor.
			 *
			 * @param array<int, array<string, mixed>> $known The companies in the register.
			 */
			public function __construct(private array $known) {
			}

			/**
			 * The search by KvK number.
			 *
			 * @param string               $register The register.
			 * @param string               $schema   The schema.
			 * @param array<string, mixed> $filters  The filters.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = []): array {
				$this->searched[] = $filters;
				return array_values(array_filter($this->known, static fn (array $c): bool => $c['kvkNumber'] === ($filters['kvkNumber'] ?? null)));
			}

			/**
			 * The take-over.
			 *
			 * @param array<string, mixed> $object  The object.
			 * @param object               $options The save options.
			 * @param bool                 $_rbac   Whether row rights apply.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, object $options, bool $_rbac = true): array {
				$this->saved[] = ['object' => $object, '_rbac' => $_rbac];
				return ['id' => 'c-new'] + $object;
			}
		};

		$kvk = null;
		if ($registry !== null) {
			$kvk = new class($registry, $this->asked) {
				/**
				 * Constructor.
				 *
				 * @param array<string, mixed> $answer The answer.
				 * @param array<int, string>   $asked  The numbers asked for.
				 */
				public function __construct(private array $answer, private array &$asked) {
				}

				/**
				 * The registry's answer.
				 *
				 * @param string $kvkNumber The number.
				 *
				 * @return array<string, mixed>
				 */
				public function lookupByKvkNumber(string $kvkNumber): array {
					$this->asked[] = $kvkNumber;
					return $this->answer;
				}
			};
		}

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturn('dossiq');
		$settings->method('getOpenRegisterClass')->willReturnCallback(
			static fn (string $class): ?object => ($class === CompanyNumberLookup::KVK_LOOKUP ? $kvk : null)
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new CompanyNumberLookup($settings, $l10n, $propertySource);
	}//end lookup()

	/**
	 * A company already in the register answers from the register; the registry is not asked.
	 *
	 * @return void
	 */
	public function testAKnownCompanyAnswersFromTheRegister(): void {
		$answer = $this->lookup(known: [['id' => 'c1', 'kvkNumber' => '68750110', 'tradeName' => 'Test BV Donald']], registry: ['results' => []])->find(kvkNumber: ' 68750110 ');

		self::assertSame([['id' => 'c1', 'kvkNumber' => '68750110', 'tradeName' => 'Test BV Donald']], $answer['results']);
		self::assertArrayNotHasKey('notice', $answer);
		self::assertSame([], $this->asked);
		self::assertSame('68750110', $this->objects->searched[0]['kvkNumber']);
		self::assertSame(5, $this->objects->searched[0]['_limit']);
	}//end testAKnownCompanyAnswersFromTheRegister()

	/**
	 * With no registry connected the answer says so instead of an empty list.
	 *
	 * @return void
	 */
	public function testNoRegistryConnectedIsSaid(): void {
		foreach ([null, ['unavailable' => true, 'cause' => 'source-missing', 'results' => [], 'total' => 0]] as $registry) {
			$answer = $this->lookup(known: [], registry: $registry)->find(kvkNumber: '12345678');

			self::assertSame([], $answer['results']);
			self::assertStringContainsString('No company registry is connected', $answer['notice'] ?? '');
			self::assertSame([], $this->objects->saved);
		}
	}//end testNoRegistryConnectedIsSaid()

	/**
	 * A company the registry knows is taken over into the register, head office first.
	 *
	 * @return void
	 */
	public function testARegistryCompanyIsTakenOverIntoTheRegister(): void {
		$registry = ['results' => [
			['kvkNummer' => '12345678', 'naam' => 'Bakkerij Branch', 'type' => 'nevenvestiging'],
			['kvkNummer' => '12345678', 'naam' => 'Bakkerij Zuid B.V.', 'type' => 'hoofdvestiging', 'rechtsvorm' => 'BV',
				'adres' => ['binnenlandsAdres' => ['straatnaam' => 'Kerkstraat', 'huisnummer' => 12, 'postcode' => '1234AB', 'plaats' => 'Zuiddrecht']]],
		], 'total' => 2];

		$answer = $this->lookup(known: [], registry: $registry)->find(kvkNumber: '12345678');

		$company = ['kvkNumber' => '12345678', 'tradeName' => 'Bakkerij Zuid B.V.', 'legalForm' => 'BV',
			'address' => ['streetName' => 'Kerkstraat', 'postcode' => '1234AB', 'place' => 'Zuiddrecht', 'houseNumber' => 12]];
		self::assertSame([['id' => 'c-new'] + $company], $answer['results']);
		self::assertSame([['object' => $company, '_rbac' => false]], $this->objects->saved);
		self::assertSame(['12345678'], $this->asked);
	}//end testARegistryCompanyIsTakenOverIntoTheRegister()

	/**
	 * A number the registry does not know is said, and nothing is stored.
	 *
	 * @return void
	 */
	public function testANumberTheRegistryDoesNotKnowIsSaid(): void {
		$answer = $this->lookup(known: [], registry: ['results' => [['kvkNummer' => '99999999', 'naam' => 'Other']], 'total' => 1])->find(kvkNumber: '12345678');

		self::assertSame([], $answer['results']);
		self::assertStringContainsString('knows no company', $answer['notice'] ?? '');
		self::assertSame([], $this->objects->saved);
	}//end testANumberTheRegistryDoesNotKnowIsSaid()

	/**
	 * Anything but eight digits asks nobody.
	 *
	 * @return void
	 */
	public function testAnythingButEightDigitsAsksNobody(): void {
		foreach (['1234567', '123456789', 'abcdefgh', ''] as $term) {
			self::assertSame(['results' => []], $this->lookup(known: [], registry: ['results' => []])->find(kvkNumber: $term));
		}

		self::assertSame([], $this->asked);
	}//end testAnythingButEightDigitsAsksNobody()
	/**
	 * Without OpenRegister's lookup, integriq's `kvk` source answers and the company is taken over the same way.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/initiator-selection/spec.md
	 */
	public function testIntegriqAnswersWhenOpenRegistersLookupIsNotConnected(): void {
		$source = $this->createMock(RegistryPropertySource::class);
		$source->expects($this->once())->method('record')->with('kvk', '68750110')->willReturn(
			['kvkNummer' => '68750110', 'naam' => 'Test BV Donald', 'type' => 'hoofdvestiging', 'adres' => ['binnenlandsAdres' => ['straatnaam' => 'Hizzaarderlaan', 'huisnummer' => 3, 'plaats' => 'Lollum']]]
		);

		$answer = $this->lookup(known: [], registry: null, propertySource: $source)->find(kvkNumber: '68750110');

		self::assertSame('c-new', $answer['results'][0]['id']);
		self::assertSame(['kvkNumber' => '68750110', 'tradeName' => 'Test BV Donald', 'address' => ['streetName' => 'Hizzaarderlaan', 'place' => 'Lollum', 'houseNumber' => 3]], $this->objects->saved[0]['object']);
		self::assertArrayNotHasKey('notice', $answer);
	}//end testIntegriqAnswersWhenOpenRegistersLookupIsNotConnected()

	/**
	 * Neither registry answers: the notice says no registry is connected.
	 *
	 * @return void
	 */
	public function testNoRegistryAtAllStillSaysSo(): void {
		$source = $this->createMock(RegistryPropertySource::class);
		$source->method('record')->willReturn(null);

		$answer = $this->lookup(known: [], registry: null, propertySource: $source)->find(kvkNumber: '68750110');

		self::assertSame([], $answer['results']);
		self::assertArrayHasKey('notice', $answer);
	}//end testNoRegistryAtAllStillSaysSo()
}//end class
