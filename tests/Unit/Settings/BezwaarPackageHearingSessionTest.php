<?php

/**
 * The bezwaar package declares its hearing as a case session.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/tasks.md#2.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Session\SessionDefinitionReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The Bezwaar case type of the bezwaar-beroep package holds its hearing as a
 * declared session (Awb 7:2 to 7:7), and the shipped example hearing names it.
 *
 *
 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/tasks.md#2.2
 */
#[CoversClass(\OCA\Dossiq\Service\Session\SessionDefinitionReader::class)]
#[CoversClass(\OCA\Dossiq\Service\Session\SessionDefinition::class)]
class BezwaarPackageHearingSessionTest extends TestCase {

	/**
	 * The package folder.
	 */
	private const PACKAGE = __DIR__ . '/../../../lib/Settings/packages/bezwaar-beroep/';

	/**
	 * A JSON file of the package, decoded.
	 *
	 * @param string $file The file, relative to the package.
	 *
	 * @return array<string, mixed>
	 */
	private function read(string $file): array {
		$decoded = json_decode((string)file_get_contents(self::PACKAGE . $file), true);
		self::assertIsArray(actual: $decoded, message: $file . ' is not JSON.');

		return $decoded;
	}//end read()

	/**
	 * The package's case type with this title.
	 *
	 * @param string $title The case type title.
	 *
	 * @return array<string, mixed>
	 */
	private function caseType(string $title): array {
		foreach ($this->read(file: 'case-type.json')['caseType'] as $caseType) {
			if (($caseType['title'] ?? '') === $title) {
				return $caseType;
			}
		}

		self::fail(message: 'The package has no case type ' . $title . '.');
	}//end caseType()

	/**
	 * The hearing is a session with the Awb's week of inspection, a waiver and minutes,
	 * inviting only roles the Bezwaar case type declares.
	 *
	 * @return void
	 */
	public function testTheBezwaarHearingIsADeclaredSession(): void {
		$bezwaar = $this->caseType(title: 'Bezwaar');
		$definitions = (new SessionDefinitionReader())->allOf(caseType: $bezwaar);

		self::assertSame(expected: ['hoorzitting'], actual: array_keys($definitions));
		$hearing = $definitions['hoorzitting']->toArray();
		$floor = 'The file is open for inspection a week before the hearing (Awb 7:4).';
		self::assertSame(expected: 7, actual: $hearing['inspectionFloorDays'], message: $floor);
		self::assertTrue(condition: $hearing['waivable'], message: 'The objector may decline to be heard (Awb 7:3).');
		self::assertTrue(condition: $hearing['minutesRequired'], message: 'A hearing has minutes (Awb 7:7).');

		$roles = [];
		foreach ($this->read(file: 'case-type.json')['roleTypes'] as $roleType) {
			if (($roleType['caseType'] ?? '') === $bezwaar['id']) {
				$roles[] = $roleType['name'];
			}
		}

		self::assertContains(needle: 'Bezwaarmaker', haystack: $hearing['inviteeRoles']);
		foreach ($hearing['inviteeRoles'] as $role) {
			self::assertContains(needle: $role, haystack: $roles, message: 'Invitee role ' . $role . ' is no role of the Bezwaar case type.');
		}
	}//end testTheBezwaarHearingIsADeclaredSession()

	/**
	 * The register writes the Bezwaar case type first, on enable, and the package keeps
	 * that row; so the register row carries every key the package declares on it, the
	 * hearing (`sessions`) and the link roles (`relations`) among them.
	 *
	 * @return void
	 */
	public function testTheRegisterRowCarriesWhatThePackageDeclares(): void {
		$fragment = json_decode((string)file_get_contents(self::PACKAGE . '../../register.d/84-woo-bezwaar-case-type.json'), true);
		$bezwaar  = $this->caseType(title: 'Bezwaar');
		$row      = null;
		foreach ($fragment['components']['objects'] as $object) {
			if (($object['id'] ?? '') === $bezwaar['id']) {
				$row = $object;
			}
		}

		self::assertIsArray(actual: $row, message: 'The register no longer seeds the Bezwaar case type.');
		self::assertArrayHasKey(key: 'relations', array: $bezwaar);
		foreach ($bezwaar as $key => $value) {
			if (in_array($key, ['@self', 'uuid'], true) === true) {
				continue;
			}

			self::assertSame(expected: $value, actual: ($row[$key] ?? null), message: 'The register row of Bezwaar differs from the package on ' . $key . '.');
		}
	}//end testTheRegisterRowCarriesWhatThePackageDeclares()

	/**
	 * The Beroep case type holds no hearing of its own: the court hears an appeal.
	 *
	 * @return void
	 */
	public function testBeroepDeclaresNoSession(): void {
		self::assertSame(expected: [], actual: (new SessionDefinitionReader())->allOf(caseType: $this->caseType(title: 'Beroep')));
	}//end testBeroepDeclaresNoSession()

	/**
	 * The shipped example hearing belongs to the declared session, with invitees in declared roles.
	 *
	 * @return void
	 */
	public function testTheExampleHearingNamesTheDeclaredSession(): void {
		$declared = (new SessionDefinitionReader())->allOf(caseType: $this->caseType(title: 'Bezwaar'));

		foreach ($this->read(file: 'examples/50-hearing.json')['rows'] as $row) {
			self::assertArrayHasKey(key: $row['sessionKey'] ?? '', array: $declared);
			foreach ($row['invitees'] as $invitee) {
				self::assertContains(needle: $invitee['role'], haystack: $declared[$row['sessionKey']]->inviteeRoles);
			}
		}
	}//end testTheExampleHearingNamesTheDeclaredSession()
}//end class
