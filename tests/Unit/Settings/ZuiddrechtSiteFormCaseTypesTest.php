<?php

/**
 * The two dossiq case types the Zuiddrecht portal's whole-page forms file
 * into: Buurtfeest (board FormMap) and Woo-verzoek via de website (board
 * FormSignIn).
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-intake-destination/spec.md#requirement-a-case-type-may-say-what-its-intake-does-to-a-received-case
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Intake\CaseTypeIntake;
use PHPUnit\Framework\TestCase;

/**
 * Buurtfeest and woo-verzoek-site: derived types whose intake keeps the form's answers.
 */
class ZuiddrechtSiteFormCaseTypesTest extends TestCase {

	private const FRAGMENT = __DIR__.'/../../../lib/Settings/example-sets/zuiddrecht.d/71-site-form-case-types.json';

	private const REGISTER = __DIR__.'/../../../lib/Settings/dossiq_register.json';

	private const FRAGMENTS = __DIR__.'/../../../lib/Settings/register.d';

	/**
	 * The fields each portaliq form asks (portaliq zuiddrecht.d/50-form-boards.json),
	 * except a file and a signature, which are stored as documents, not answers.
	 */
	private const FORM_FIELDS = [
		'buurtfeest' => ['datum', 'tijden', 'omschrijving', 'plek', 'bewoners'],
		'woo-verzoek-site' => ['onderwerp', 'periode', 'email'],
	];

	/**
	 * The fragment's objects by key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function objects(): array {
		$part = json_decode((string)file_get_contents(self::FRAGMENT), true);
		$this->assertIsArray(actual: $part);

		return array_column($part['objects'], null, 'key');
	}//end objects()

	/**
	 * The schema's properties after every register fragment is merged on top.
	 *
	 * @param string $schema The schema key.
	 *
	 * @return array<string, mixed>
	 */
	private function propertiesOf(string $schema): array {
		$base       = json_decode((string)file_get_contents(self::REGISTER), true);
		$properties = $base['components']['schemas'][$schema]['properties'];
		foreach ((array)glob(self::FRAGMENTS.'/*.json') as $file) {
			$part       = json_decode((string)file_get_contents((string)$file), true);
			$properties = array_merge($properties, (array)($part['components']['schemas'][$schema]['properties'] ?? []));
		}

		return $properties;
	}//end propertiesOf()

	/**
	 * The case type with an identifier, from the fragment.
	 *
	 * @param string $identifier The identifier.
	 *
	 * @return array<string, mixed>
	 */
	private function caseType(string $identifier): array {
		foreach ($this->objects() as $object) {
			if ($object['schema'] === 'caseType' && $object['data']['identifier'] === $identifier) {
				return $object;
			}
		}

		$this->fail(message: 'No case type '.$identifier);
	}//end caseType()

	/**
	 * Each form's typeValue is a case type that derives from a shipped one.
	 *
	 * @return void
	 */
	public function testEachFormTypeIsADerivedCaseType(): void {
		$buurtfeest = $this->caseType(identifier: 'buurtfeest');
		$this->assertSame(expected: ['identifier' => 'evenementenvergunning'], actual: $buurtfeest['lookups']['parent']['where']);

		$woo = $this->caseType(identifier: 'woo-verzoek-site');
		$this->assertSame(expected: ['identifier' => 'woo-verzoek', 'version' => 2], actual: $woo['lookups']['parent']['where']);

		foreach ([$buurtfeest, $woo] as $type) {
			$this->assertSame(expected: '{{lookup:parent}}', actual: $type['data']['parentCaseType']);
			$this->assertFalse(condition: $type['data']['isDraft']);
		}
	}//end testEachFormTypeIsADerivedCaseType()

	/**
	 * Every answer the form asks is a property definition of its type, and no more.
	 *
	 * @return void
	 */
	public function testEveryFormAnswerIsAPropertyDefinition(): void {
		foreach (self::FORM_FIELDS as $identifier => $fields) {
			$names = [];
			foreach ($this->objects() as $object) {
				if ($object['schema'] === 'propertyDefinition' && $object['lookups']['parent']['where'] === ['identifier' => $identifier]) {
					$names[] = $object['data']['name'];
					$this->assertSame(expected: '{{lookup:parent}}', actual: $object['data']['caseType']);
				}
			}

			$this->assertSame(expected: $fields, actual: $names, message: $identifier);
		}
	}//end testEveryFormAnswerIsAPropertyDefinition()

	/**
	 * Every field written is one its schema declares, case.intakeAnswers included.
	 *
	 * @return void
	 */
	public function testTheRowsMatchTheirSchemas(): void {
		$schemas = [
			'caseType' => $this->propertiesOf(schema: 'caseType'),
			'propertyDefinition' => $this->propertiesOf(schema: 'propertyDefinition'),
		];
		foreach ($this->objects() as $key => $object) {
			foreach (array_keys($object['data']) as $field) {
				$this->assertArrayHasKey(key: $field, array: $schemas[$object['schema']], message: $key.': '.$field);
			}

			if ($object['schema'] === 'propertyDefinition') {
				$this->assertContains(needle: $object['data']['propertyType'], haystack: $schemas['propertyDefinition']['propertyType']['enum'], message: $key);
			}
		}

		$case = $this->propertiesOf(schema: 'case');
		$this->assertSame(expected: 'object', actual: $case['intakeAnswers']['type']);
	}//end testTheRowsMatchTheirSchemas()

	/**
	 * A received Buurtfeest case keeps its answers as property entries, with origin portal and the resident's party.
	 *
	 * @return void
	 */
	public function testAReceivedBuurtfeestKeepsTheAnswersAsProperties(): void {
		$intake = new CaseTypeIntake();
		$config = $intake->configOf(caseType: $this->caseType(identifier: 'buurtfeest')['data']);
		$case   = [
			'description' => 'Muziek en een springkussen',
			'portalSubject' => 'sanne',
			'intakeAnswers' => [
				'datum' => '2027-06-12',
				'tijden' => 'van 14:00 tot 22:00 uur',
				'plek' => ['address' => 'Lindelaan 14'],
				'bewoners' => [['naam' => 'Henk', 'adres' => 'Lindelaan 12'], ['naam' => 'Linda', 'adres' => 'Lindelaan 16']],
			],
		];

		$asked   = [];
		$changes = $intake->changesFor(
			case: $case,
			config: $config,
			propertiesOf: static function (array $answers) use (&$asked): array {
				$asked = $answers;
				return [['propertyDefinition' => 'd-datum', 'name' => 'datum', 'value' => (string)$answers['datum']]];
			}
		);

		$this->assertSame(expected: 'portal', actual: $changes['intakeAnswers']['origin']);
		$this->assertSame(expected: 'Muziek en een springkussen', actual: $changes['intakeAnswers']['omschrijving']);
		$this->assertSame(expected: 'subject:sanne', actual: $changes['portalParty']);
		$this->assertSame(expected: 'Lindelaan 14', actual: $asked['plek']['address']);
		$this->assertSame(expected: [['propertyDefinition' => 'd-datum', 'name' => 'datum', 'value' => '2027-06-12']], actual: $changes['properties']);
	}//end testAReceivedBuurtfeestKeepsTheAnswersAsProperties()

	/**
	 * A Woo request from a visitor who did not sign in still keeps its answers; no party is named.
	 *
	 * @return void
	 */
	public function testAWooRequestWithoutSignInKeepsItsAnswers(): void {
		$intake  = new CaseTypeIntake();
		$config  = $intake->configOf(caseType: $this->caseType(identifier: 'woo-verzoek-site')['data']);
		$changes = $intake->changesFor(
			case: ['title' => 'Bomenkap Lindelaan', 'intakeAnswers' => ['periode' => '2026', 'email' => 'bezoeker@example.org']],
			config: $config,
			propertiesOf: static fn (array $answers): array => []
		);

		$this->assertSame(expected: 'Bomenkap Lindelaan', actual: $changes['intakeAnswers']['onderwerp']);
		$this->assertSame(expected: 'portal', actual: $changes['intakeAnswers']['origin']);
		$this->assertArrayNotHasKey(key: 'portalParty', array: $changes);
	}//end testAWooRequestWithoutSignInKeepsItsAnswers()
}//end class
