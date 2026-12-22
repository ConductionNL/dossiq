<?php

/**
 * Bakkerij De Gouden Korst in the KvK set carries the facts board kvk/PtCompany draws.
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
 * @spec openspec/specs/kvk-register/spec.md#requirement-the-company-record-keeps-the-facts-a-portal-shows-of-it
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The seeded company writes the board's facts, and every key it writes is declared on kvkCompany.
 *
 * OpenRegister's magic tables drop an undeclared property on save without an error, so a key the
 * schema does not declare would be lost silently.
 *
 * @spec openspec/specs/kvk-register/spec.md#requirement-the-company-record-keeps-the-facts-a-portal-shows-of-it
 */
class KvkCompanyRecordDetailsTest extends TestCase {

	/**
	 * The seeded Gouden Korst record.
	 *
	 * @return array<string, mixed>
	 */
	private function goudenKorst(): array {
		$set = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/example-sets/kvk.json'), true);
		foreach ($set['objects'] as $object) {
			if (($object['key'] ?? '') === 'bedrijf-goudenkorst') {
				return $object['data'];
			}
		}

		self::fail(message: 'bedrijf-goudenkorst is missing from the kvk set');
	}

	/**
	 * The kvkCompany schema's properties.
	 *
	 * @return array<string, mixed>
	 */
	private function companyProperties(): array {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/25-brp-kvk.json'), true);
		$found = null;
		$stack = [$register];
		while ($stack !== []) {
			$node = array_pop($stack);
			if (is_array($node) === false) {
				continue;
			}

			if (($node['slug'] ?? null) === 'kvkCompany' && isset($node['properties']) === true) {
				$found = $node['properties'];
				break;
			}

			foreach ($node as $child) {
				$stack[] = $child;
			}
		}

		self::assertIsArray(actual: $found, message: 'kvkCompany is not declared in 25-brp-kvk.json');
		return $found;
	}

	/**
	 * The record writes the facts the board draws.
	 *
	 * @return void
	 */
	public function testTheRecordWritesTheBoardFacts(): void {
		$data = $this->goudenKorst();

		self::assertSame(expected: ['{{cast:goudenkorst.name}}', 'De Gouden Korst Banket'], actual: $data['tradeNames']);
		self::assertSame(expected: 'Online via Mijn KVK, afgerond op KVK-kantoor Utrecht', actual: $data['registrationChannel']);
		self::assertStringStartsWith(prefix: 'het bakken en verkopen van brood', string: $data['activityDescription']);
		self::assertSame(expected: 'HR-2026-0431', actual: $data['pendingChange']['caseReference']);
		self::assertSame(expected: 'www.degoudenkorst.example', actual: $data['contactDetails']['website']);
		self::assertSame(expected: '{{datetime:0 09:14}}', actual: $data['lastChangedAt']);
		self::assertSame(expected: '{{date:-5}}', actual: $data['incorporatedOn']);
		self::assertSame(expected: '{{date:-3}}', actual: $data['registeredOn']);
		self::assertSame(expected: 3, actual: $data['employees']);
		self::assertSame(expected: ['10.71', '47.24', '47.81'], actual: array_column($data['activityCodes'], 'code'));
		self::assertCount(expectedCount: 1, haystack: $data['establishments']);
		self::assertSame(expected: 'Nee, dit is ook je winkeladres', actual: $data['establishments'][0]['addressShielding']);
	}

	/**
	 * Every key the record writes, also inside its activity codes and establishments, is declared.
	 *
	 * @return void
	 */
	public function testEveryWrittenKeyIsDeclared(): void {
		$data       = $this->goudenKorst();
		$properties = $this->companyProperties();

		foreach (array_keys($data) as $key) {
			self::assertArrayHasKey(key: $key, array: $properties, message: "kvkCompany does not declare $key");
		}

		foreach (['contactDetails', 'pendingChange'] as $object) {
			foreach (array_keys($data[$object]) as $key) {
				self::assertArrayHasKey(key: $key, array: $properties[$object]['properties'], message: "kvkCompany.{$object} does not declare $key");
			}
		}

		foreach (['activityCodes', 'establishments'] as $list) {
			foreach ($data[$list] as $row) {
				foreach (array_keys($row) as $key) {
					self::assertArrayHasKey(key: $key, array: $properties[$list]['items']['properties'], message: "kvkCompany.{$list} item does not declare $key");
				}
			}
		}
	}

	/**
	 * The seed writes the company's phone number, and kvkCompany declares it as a string, so a read returns it.
	 *
	 * @return void
	 */
	public function testTheSeedWritesTheCompanysPhoneNumber(): void {
		$data       = $this->goudenKorst();
		$properties = $this->companyProperties();

		self::assertSame(expected: '033 123 45 67 (voorbeeldnummer)', actual: $data['contactDetails']['phone']);
		self::assertSame(expected: 'string', actual: $properties['contactDetails']['properties']['phone']['type']);
		self::assertSame(expected: 'date-time', actual: $properties['lastChangedAt']['format']);
	}

	/**
	 * A record with only its number, trade name and legal form validates: none of the added facts is required.
	 *
	 * @spec openspec/specs/kvk-register/spec.md#requirement-a-company-record-says-when-the-register-last-changed-it
	 *
	 * @return void
	 */
	public function testARecordWithOnlyItsIdentityValidates(): void {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/25-brp-kvk.json'), true);
		$required = null;
		$stack    = [$register];
		while ($stack !== [] && $required === null) {
			$node = array_pop($stack);
			if (is_array($node) === false) {
				continue;
			}

			if (($node['slug'] ?? null) === 'kvkCompany' && isset($node['properties']) === true) {
				$required = ($node['required'] ?? []);
				continue;
			}

			foreach ($node as $child) {
				$stack[] = $child;
			}
		}

		self::assertIsArray(actual: $required);
		self::assertSame(expected: [], actual: array_values(array_diff($required, ['kvkNumber', 'tradeName', 'legalForm'])));
		self::assertNotContains(needle: 'lastChangedAt', haystack: $required);
		self::assertNotContains(needle: 'contactDetails', haystack: $required);
	}
}
