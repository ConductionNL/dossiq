<?php

/**
 * The shipped register marks the fields that hold a person's data (dossiq#5323).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Settings;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

/**
 * An OpenRegister export asked to leave personal data out drops every
 * property carrying `x-openregister-personal: true`. A BSN, a person's name
 * or a personal email address that loses the mark would leak into such an export.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Settings\RegisterFragmentMerger::class)]
final class PersonalDataMarksTest extends TestCase {

	/**
	 * The merged schemas of the shipped register.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function schemas(): array {
		$settings = dirname(__DIR__, 4) . '/lib/Settings';
		$base     = json_decode((string) file_get_contents($settings . '/dossiq_register.json'), true);
		[$merged] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $settings . '/register.d');

		return $merged['components']['schemas'];
	}//end schemas()

	/**
	 * The fields a person's data lives in.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function personalFields(): array {
		return [
			'case requester' => ['case', 'requester'],
			'case subject BSN' => ['case', 'subjectBsn'],
			'BRP person BSN' => ['brpPerson', 'citizenServiceNumber'],
			'BRP person name' => ['brpPerson', 'name'],
			'Berichtenbox BSN' => ['caseBerichtenboxMessage', 'bsn'],
			'WMO BSN' => ['wmoZaak', 'bsn'],
			'youth BSN' => ['jeugdwetZaak', 'jeugdigeBsn'],
			'KCC caller email' => ['customerContact', 'customerEmail'],
			'decision addressee' => ['beschikking', 'addressee'],
		];
	}//end personalFields()

	/**
	 * Each personal field carries the mark.
	 *
	 * @param string $schema   The schema slug.
	 * @param string $property The property name.
	 *
	 * @return void
	 */
	#[DataProvider('personalFields')]
	public function testAPersonalFieldIsMarked(string $schema, string $property): void {
		$definition = (self::schemas()[$schema]['properties'][$property] ?? []);

		$this->assertArrayHasKey('type', $definition, $schema . '.' . $property . ' still exists');
		$this->assertTrue(($definition['x-openregister-personal'] ?? false), $schema . '.' . $property . ' is marked personal');
	}//end testAPersonalFieldIsMarked()

	/**
	 * A plain case field is not marked, so an export without personal data keeps it.
	 *
	 * @return void
	 */
	public function testACaseTitleIsNotMarked(): void {
		$this->assertArrayNotHasKey('x-openregister-personal', self::schemas()['case']['properties']['title']);
	}//end testACaseTitleIsNotMarked()
}//end class
