<?php

/**
 * PersonRegistryLookup edge tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\People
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

namespace OCA\Dossiq\Tests\Unit\Service\People;

use OCA\Dossiq\Service\People\PersonRegistryLookup;
use OCA\Dossiq\Service\SettingsService;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Covers the answers PersonRegistryLookupTest does not seed.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\People\PersonRegistryLookup::class)]
class PersonRegistryLookupCoverageTest extends TestCase {

	/**
	 * The lookup over a registry answering the given rows, with no OpenRegister store.
	 *
	 * @param array<string, mixed> $answer The registry's answer.
	 *
	 * @return PersonRegistryLookup
	 */
	private function lookup(array $answer): PersonRegistryLookup {
		$registry = new class ($answer) {
			/**
			 * @param array<string, mixed> $answer The answer.
			 */
			public function __construct(private readonly array $answer) {
			}

			/**
			 * Look a BSN up.
			 *
			 * @param string $bsn The BSN.
			 *
			 * @return array<string, mixed>
			 */
			public function lookupByBsn(string $bsn): array {
				return $this->answer;
			}
		};
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getOpenRegisterClass')->willReturn($registry);
		$settings->method('getObjectService')->willReturn(null);
		$settings->method('getConfigValue')->willReturn('dossiq');
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new PersonRegistryLookup(settingsService: $settings, l10n: $l10n);
	}//end lookup()

	/**
	 * A registry that knows nobody says so.
	 *
	 * @return void
	 */
	public function testNobodyFound(): void {
		$this->assertSame(
			expected: ['results' => [], 'notice' => 'The person registry knows nobody with this BSN.'],
			actual: $this->lookup(answer: ['results' => []])->find(bsn: '999993653')
		);
	}//end testNobodyFound()

	/**
	 * A person found but not storable is reported as not added.
	 *
	 * @return void
	 */
	public function testFoundButNotStorable(): void {
		$this->assertSame(
			expected: ['results' => [], 'notice' => 'The person was found in the registry but could not be added. Try again later.'],
			actual: $this->lookup(answer: ['results' => [['naam' => ['geslachtsnaam' => 'Jansen']]]])->find(bsn: '999993653')
		);
	}//end testFoundButNotStorable()

	/**
	 * A nameless, addressless, secret row is named by its BSN and flagged.
	 *
	 * @return void
	 */
	public function testNamelessSecretPersonIsNamedByBsn(): void {
		$person = PersonRegistryLookup::personOf(
			row: ['naam' => ['voornamen' => ['not', 'scalar']], 'verblijfplaats' => [], 'geheimhoudingPersoonsgegevens' => true],
			bsn: '999993653'
		);

		$this->assertSame(
			expected: [
				'citizenServiceNumber' => '999993653',
				'name' => ['givenNames' => '', 'namePrefix' => '', 'surname' => ''],
				'displayName' => '999993653',
				'indicatieGeheim' => true,
			],
			actual: $person
		);
	}//end testNamelessSecretPersonIsNamedByBsn()
}//end class
