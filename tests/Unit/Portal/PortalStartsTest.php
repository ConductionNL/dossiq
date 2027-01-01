<?php

/**
 * PortalStarts unit tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\CitizenManifest;
use OCA\Dossiq\Portal\PortalStarts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Portal\PortalStarts::class)]
#[UsesClass(\OCA\Dossiq\Listener\CasePortalThemeListener::class)]
#[UsesClass(\OCA\Dossiq\Portal\CitizenManifest::class)]
#[UsesClass(\OCA\Dossiq\Portal\CitizenCaseCollection::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalConversation::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalThemes::class)]
#[UsesClass(\OCA\Dossiq\Portal\SharedCaseCollection::class)]
#[UsesClass(\OCA\Dossiq\Portal\CaseTypeTheme::class)]
class PortalStartsTest extends TestCase {

	/**
	 * The case types the permits fragment ships, by identifier.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function shippedCaseTypes(): array {
		$fragment = json_decode(json: (string)file_get_contents(filename: __DIR__.'/../../../lib/Settings/register.d/85-permits.json'), associative: true);
		$types = [];
		foreach ($fragment['components']['objects'] as $object) {
			if ($object['@self']['schema'] === 'caseType') {
				$types[$object['identifier']] = $object;
			}
		}

		return $types;
	}//end shippedCaseTypes()

	/**
	 * The two parking case types the board's "Wat kan ik regelen" offers start from the portal, on Parkeren.
	 *
	 * @return void
	 */
	public function testTheShippedParkingTypesStartFromTheParkingPage(): void {
		$actions = array_column(
			array: (new PortalStarts())->actions(caseTypes: array_values(array: $this->shippedCaseTypes()), filing: ['schema' => 'case']),
			column_key: null,
			index_key: 'id'
		);

		$this->assertSame(expected: ['startParkeervergunningBewoners', 'startBezoekersurenKopen'], actual: array_keys(array: $actions));
		$apply = $actions['startParkeervergunningBewoners'];
		$this->assertSame(expected: 'Parkeervergunning aanvragen', actual: $apply['label']);
		$this->assertSame(expected: 'Voor bewoners en bedrijven in de binnenstad.', actual: $apply['summary']);
		$this->assertSame(expected: 'parkeren', actual: $apply['theme']);
		$this->assertSame(expected: 'create', actual: $apply['type']);
		$this->assertSame(expected: 'case', actual: $apply['schema']);
		$this->assertSame(expected: ['caseType' => '5e7a1000-0000-4000-a000-000000000001', 'intakeChannel' => 'website'], actual: $apply['defaults']);
		$this->assertSame(expected: 'Bezoekersuren kopen', actual: $actions['startBezoekersurenKopen']['label']);
		$this->assertSame(expected: 'parkeren', actual: $actions['startBezoekersurenKopen']['theme']);
		// The tiles draw the board's car and clock before their labels.
		$this->assertStringStartsWith(prefix: 'M5,11L6.5,6.5H17.5L19,11', string: $apply['iconPath']);
		$this->assertStringStartsWith(prefix: 'M12,20A8,8', string: $actions['startBezoekersurenKopen']['iconPath']);
	}//end testTheShippedParkingTypesStartFromTheParkingPage()

	/**
	 * The shipped melding openbare ruimte offers "Melding doen" with the board's pin (MyOverview, "Wat kan ik regelen").
	 *
	 * @return void
	 */
	public function testTheShippedReportTypeOffersMeldingDoen(): void {
		$register = json_decode(json: (string)file_get_contents(filename: __DIR__.'/../../../lib/Settings/dossiq_register.json'), associative: true);
		$found = array_values(
			array: array_filter(
				array: $register['components']['objects'],
				callback: static fn (array $object): bool => ($object['@self']['schema'] ?? '') === 'caseType'
					&& ($object['identifier'] ?? '') === 'melding-openbare-ruimte'
			)
		);
		$this->assertCount(expectedCount: 1, haystack: $found);
		// The seed refers to itself by slug; installed it carries an id.
		$caseType = $found[0] + ['id' => 'melding-openbare-ruimte-id'];
		// A changed seed object raises its version, or an upgrade keeps the old one.
		$this->assertSame(expected: '1.2.0', actual: $caseType['@self']['version']);

		$actions = (new PortalStarts())->actions(caseTypes: [$caseType], filing: ['schema' => 'case']);

		$this->assertCount(expectedCount: 1, haystack: $actions);
		$start = $actions[0];
		$this->assertSame(expected: 'startMeldingOpenbareRuimte', actual: $start['id']);
		$this->assertSame(expected: 'Melding doen', actual: $start['label']);
		$this->assertSame(expected: ['caseType' => 'melding-openbare-ruimte-id', 'intakeChannel' => 'website'], actual: $start['defaults']);
		$this->assertSame(expected: 'Wat wilt u melden?', actual: $start['fieldConfigs']['title']['label']);
		$this->assertArrayNotHasKey(key: 'theme', array: $start);
		$this->assertStringStartsWith(prefix: 'M12,11.5A2.5,2.5', string: $start['iconPath']);
	}//end testTheShippedReportTypeOffersMeldingDoen()

	/**
	 * A type without a theme starts without one; a type without a label or summary offers nothing.
	 *
	 * @return void
	 */
	public function testOnlyACompleteStartIsOffered(): void {
		$caseTypes = [
			['id' => 'ct-1', 'identifier' => 'melding-openbare-ruimte', 'portalStart' => ['label' => 'Melding doen', 'summary' => 'Iets kapot op straat?']],
			['id' => 'ct-2', 'identifier' => 'zonder-regel', 'portalStart' => ['label' => 'Iets']],
			['id' => '', 'identifier' => 'zonder-id', 'portalStart' => ['label' => 'Iets', 'summary' => 'Iets']],
		];

		$actions = (new PortalStarts())->actions(caseTypes: $caseTypes, filing: []);

		$this->assertCount(expectedCount: 1, haystack: $actions);
		$this->assertSame(expected: 'startMeldingOpenbareRuimte', actual: $actions[0]['id']);
		$this->assertArrayNotHasKey(key: 'theme', array: $actions[0]);
		$this->assertArrayNotHasKey(key: 'iconPath', array: $actions[0]);
		$this->assertSame(expected: 'Waar gaat het over?', actual: $actions[0]['fieldConfigs']['title']['label']);
		$this->assertSame(expected: 'Vertel ons meer', actual: $actions[0]['fieldConfigs']['description']['label']);
	}//end testOnlyACompleteStartIsOffered()

	/**
	 * A case type that declares its own form starts with those questions, steps and draft instead of title and description.
	 *
	 * @return void
	 */
	public function testACaseTypeStartsWithAFormOfItsOwn(): void {
		$package = json_decode(json: (string)file_get_contents(filename: __DIR__.'/../../../lib/Settings/packages/burgerzaken/case-type.json'), associative: true);
		$extract = array_values(array_filter($package['caseType'], fn (array $type): bool => $type['identifier'] === 'uittreksel-bevolkingsregister'));

		$actions = (new PortalStarts())->actions(caseTypes: $extract, filing: ['schema' => 'case']);

		$this->assertCount(expectedCount: 1, haystack: $actions);
		$start = $actions[0];
		$this->assertSame(expected: 'startUittrekselBevolkingsregister', actual: $start['id']);
		$this->assertSame(expected: 'Uittreksel bevolkingsregister', actual: $start['label']);
		$this->assertSame(expected: ['voorWie', 'soortUittreksel', 'doel', 'ontvangst'], actual: $start['fields']);
		$this->assertSame(expected: ['voorWie', 'soortUittreksel', 'ontvangst'], actual: $start['requiredFields']);
		$this->assertArrayNotHasKey(key: 'title', array: $start['fieldConfigs']);
		// Four parts with questions, then the review (board frankendesk/PtOverview: "2 van 4 onderdelen").
		$this->assertCount(expectedCount: 4, haystack: array_filter($start['steps'], fn (array $step): bool => ($step['fields'] ?? []) !== []));
		$this->assertSame(expected: ['retentionDays' => 30], actual: $start['draft']);
		$this->assertSame(expected: 'intakeAnswers.soortUittreksel', actual: $start['fieldMap']['soortUittreksel']);
		// The case type and the channel stay stamped; the form adds the title.
		$this->assertSame(expected: ['title' => 'Uittreksel bevolkingsregister', 'caseType' => 'cf5e3dc2-9ad7-5881-b958-70dd228cd78b', 'intakeChannel' => 'website'], actual: $start['defaults']);
		$this->assertSame(expected: 'Aanvraag versturen', actual: $start['submitLabel']);
	}//end testACaseTypeStartsWithAFormOfItsOwn()

	/**
	 * A form without fields is ignored: the start keeps the title and description form.
	 *
	 * @return void
	 */
	public function testAFormWithoutFieldsKeepsTheDefaultForm(): void {
		$caseTypes = [['id' => 'ct-1', 'identifier' => 'iets', 'portalStart' => ['label' => 'Iets', 'summary' => 'Iets', 'form' => ['fields' => [], 'draft' => ['retentionDays' => 3]]]]];

		$start = (new PortalStarts())->actions(caseTypes: $caseTypes, filing: [])[0];

		$this->assertSame(expected: ['title', 'description', 'attachments'], actual: $start['fields']);
		$this->assertArrayNotHasKey(key: 'draft', array: $start);
	}//end testAFormWithoutFieldsKeepsTheDefaultForm()

	/**
	 * The manifest offers the start actions it is handed, and none without them.
	 *
	 * @return void
	 */
	public function testTheManifestOffersTheStarts(): void {
		$with = new CitizenManifest(startCaseTypes: array_values(array: $this->shippedCaseTypes()));
		$ids = array_column(array: $with->actions(), column_key: 'id');

		$this->assertContains(needle: 'startParkeervergunningBewoners', haystack: $ids);
		$without = array_column(array: (new CitizenManifest())->actions(), column_key: 'id');
		$this->assertNotContains(needle: 'startParkeervergunningBewoners', haystack: $without);
	}//end testTheManifestOffersTheStarts()
}//end class
