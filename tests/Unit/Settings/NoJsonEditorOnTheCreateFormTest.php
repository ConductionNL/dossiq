<?php

/**
 * No case type asks a handler to type JSON on the New case form.
 *
 * The New case form renders one field per property definition of the chosen
 * case type, and an object- or json-typed definition renders as a raw JSON
 * editor (dossiq#5328). Such a definition is filled by an import, an
 * integration or the case page, so it is kept off the create form with
 * `hideOnCreate` and never required there.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/friendly-case-create-form/spec.md#requirement-req-fcf-006-the-dialog-reads-as-a-form-not-a-schema
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class NoJsonEditorOnTheCreateFormTest extends TestCase {

	/**
	 * The property types the form renders as a JSON editor.
	 *
	 * @var array<int, string>
	 */
	private const JSON_TYPES = ['object', 'json'];

	/**
	 * Every shipped case type file that declares property definitions.
	 *
	 * @return array<string, array{0: string}> The files, keyed by their path under lib/Settings.
	 */
	public static function caseTypeFiles(): array {
		$root = dirname(__DIR__, 3).'/lib/Settings/';
		$out = [];
		foreach ([$root.'packages/*/case-type.json', $root.'templates/*.json'] as $pattern) {
			foreach ((array)glob($pattern) as $file) {
				$out[substr((string)$file, strlen($root))] = [(string)$file];
			}
		}

		return $out;
	}//end caseTypeFiles()

	/**
	 * An object- or json-typed definition is hidden on create and not required there.
	 *
	 * @param string $file The case type file.
	 *
	 * @return void
	 */
	#[DataProvider('caseTypeFiles')]
	public function testNoDefinitionAsksForJsonOnCreate(string $file): void {
		$decoded = json_decode((string)file_get_contents($file), true);
		$this->assertIsArray(actual: $decoded, message: $file.' is not JSON');

		$asked = [];
		foreach (($decoded['propertyDefinitions'] ?? []) as $definition) {
			if (in_array(($definition['propertyType'] ?? ''), self::JSON_TYPES, true) === false) {
				continue;
			}

			if (($definition['hideOnCreate'] ?? false) !== true || ($definition['isRequired'] ?? false) === true) {
				$asked[] = (string)($definition['name'] ?? '?');
			}
		}

		$this->assertSame(expected: [], actual: $asked, message: 'shown as a JSON editor on the New case form');
	}//end testNoDefinitionAsksForJsonOnCreate()

	/**
	 * The social domain case types still refuse a case without its special categories, through the case's own field.
	 *
	 * @return void
	 */
	public function testTheSocialDomainStillRequiresTheCategories(): void {
		$root = dirname(__DIR__, 3).'/lib/Settings/packages/';
		foreach (['wmo-melding', 'jeugdwet', 'bijstandsaanvraag'] as $package) {
			$decoded = json_decode((string)file_get_contents($root.$package.'/case-type.json'), true);
			$this->assertTrue(condition: ($decoded['caseType']['requiresSpecialCategory'] ?? false), message: $package);
		}
	}//end testTheSocialDomainStillRequiresTheCategories()
}//end class
