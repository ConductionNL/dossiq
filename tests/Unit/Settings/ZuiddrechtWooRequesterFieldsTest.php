<?php

/**
 * Every example Woo request carries the three fields its case type requires
 * (Onderwerp, Naam verzoeker, E-mail verzoeker) as answers in `properties[]`,
 * the array the case form reads. Without them the Edit case dialog keeps Save
 * disabled on every seeded Woo case, because the empty required fields sit
 * below the fold (live-dossiq-1, 25 Nov; PERF-HANDOFF). The answers repeat what
 * the request itself says in `wooRequest`, and every name and address is
 * quoted from the cast.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://conduction.nl
 * @spec exclude example set data; the case type's isRequired fields are the requirement, this pins the seed to them
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The seeded Woo requests answer their case type's required fields.
 */
class ZuiddrechtWooRequesterFieldsTest extends TestCase {

	/**
	 * The required fields of the Woo request case type, by answer name.
	 */
	private const REQUIRED = ['onderwerp', 'verzoekerNaam', 'verzoekerEmail'];

	/**
	 * Every Woo request case of the set, from the main file and its fragments.
	 *
	 * @return array<string, array<string, mixed>> The case objects by key.
	 */
	private function wooRequests(): array {
		$folder = __DIR__.'/../../../lib/Settings/example-sets';
		$fragments = glob($folder.'/zuiddrecht.d/*.json');
		if ($fragments === false) {
			$fragments = [];
		}

		$files = array_merge([$folder.'/zuiddrecht.json'], $fragments);
		$cases  = [];
		foreach ($files as $file) {
			$set = json_decode((string) file_get_contents($file), true);
			foreach (($set['objects'] ?? []) as $object) {
				$caseType = ($object['lookups']['caseType']['where']['identifier'] ?? '');
				if (($object['schema'] ?? '') === 'case' && $caseType === 'woo-verzoek' && isset($object['data']['wooRequest']) === true) {
					$cases[(string) $object['key']] = $object;
				}
			}
		}

		return $cases;
	}//end wooRequests()

	/**
	 * The set seeds Woo requests at all, so the checks below are not vacuous.
	 *
	 * @return void
	 */
	public function testTheSetSeedsWooRequests(): void {
		$this->assertGreaterThanOrEqual(expected: 10, actual: count($this->wooRequests()));
	}//end testTheSetSeedsWooRequests()

	/**
	 * Each Woo request answers the three required fields with a value.
	 *
	 * @return void
	 */
	public function testEveryWooRequestAnswersItsRequiredFields(): void {
		foreach ($this->wooRequests() as $key => $case) {
			$answers = array_column(($case['data']['properties'] ?? []), 'value', 'name');
			foreach (self::REQUIRED as $name) {
				$this->assertNotSame(expected: '', actual: trim((string) ($answers[$name] ?? '')), message: $key.' has no '.$name);
			}
		}
	}//end testEveryWooRequestAnswersItsRequiredFields()

	/**
	 * Each answer names its definition through a lookup on the case's own case type.
	 *
	 * @return void
	 */
	public function testEachAnswerPointsAtItsCaseTypesDefinition(): void {
		foreach ($this->wooRequests() as $key => $case) {
			foreach (($case['data']['properties'] ?? []) as $answer) {
				$found = preg_match('/^\{\{lookup:([A-Za-z]+)\}\}$/', (string) $answer['propertyDefinition'], $match);
				$this->assertSame(expected: 1, actual: $found, message: $key);
				$lookup = ($case['lookups'][$match[1]] ?? []);
				$this->assertSame(expected: 'propertyDefinition', actual: ($lookup['schema'] ?? ''), message: $key);
				$this->assertSame(
					expected: ['caseType' => '{{lookup:caseType}}', 'name' => $answer['name']],
					actual: ($lookup['where'] ?? []),
					message: $key
				);
			}
		}
	}//end testEachAnswerPointsAtItsCaseTypesDefinition()

	/**
	 * The answers say what the request says, and the requester is quoted from the cast.
	 *
	 * @return void
	 */
	public function testTheAnswersRepeatTheRequestAndQuoteTheCast(): void {
		foreach ($this->wooRequests() as $key => $case) {
			$answers = array_column(($case['data']['properties'] ?? []), 'value', 'name');
			$request = $case['data']['wooRequest'];
			foreach (self::REQUIRED as $name) {
				$this->assertSame(expected: ($request[$name] ?? null), actual: ($answers[$name] ?? null), message: $key.' '.$name);
			}

			$this->assertMatchesRegularExpression(pattern: '/^\{\{cast:[a-z]+\.(displayName|name)\}\}$/', string: $answers['verzoekerNaam'], message: $key);
			$this->assertMatchesRegularExpression(pattern: '/^\{\{cast:[a-z]+\.email\}\}$/', string: $answers['verzoekerEmail'], message: $key);
		}
	}//end testTheAnswersRepeatTheRequestAndQuoteTheCast()
}//end class
