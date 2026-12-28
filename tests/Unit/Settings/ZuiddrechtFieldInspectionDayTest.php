<?php

/**
 * Example data for DqInspection: Pieter's day in the field. Today's
 * inspections name their checklist, and his Brandveiligheid run on the
 * Kerkplein case is under way with the first seven of 24 questions
 * answered, so the Checklist frame opens at "Vraag 7 van 24".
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Pieter's inspections of today and the checklist he is working through.
 */
class ZuiddrechtFieldInspectionDayTest extends TestCase {

	private const TEMPLATE_KEY = 'inspectie-checklist-brandveiligheid';

	private const RUN_KEY = 'inspectie-brandveiligheid-pieter';

	/**
	 * The set's objects by key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function objects(): array {
		$set = json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/example-sets/zuiddrecht.json'), true);

		return array_column($set['objects'], null, 'key');
	}//end objects()

	/**
	 * The item ids of a template's sections, in order.
	 *
	 * @param array<int, array<string, mixed>> $sections The sections.
	 *
	 * @return list<string>
	 */
	private function itemIds(array $sections): array {
		$ids = [];
		foreach ($sections as $section) {
			foreach ($section['items'] as $item) {
				$ids[] = (string)$item['id'];
			}
		}

		return $ids;
	}//end itemIds()

	/**
	 * A Brandveiligheid checklist of 24 questions, version 3, with the two the board draws.
	 *
	 * @return void
	 */
	public function testTheFireSafetyChecklistHas24Questions(): void {
		$template = $this->objects()[self::TEMPLATE_KEY];
		$this->assertSame(expected: 'inspectionChecklistTemplate', actual: $template['schema']);
		$this->assertSame(expected: 'Brandveiligheid', actual: $template['data']['name']);
		$this->assertSame(expected: 3, actual: $template['data']['version']);

		$items = array_merge(...array_column($template['data']['sections'], 'items'));
		$this->assertCount(expectedCount: 24, haystack: $items);
		$this->assertCount(expectedCount: 24, haystack: array_unique($this->itemIds(sections: $template['data']['sections'])));
		$this->assertSame(expected: 'Zijn de vluchtwegen vrij?', actual: $items[6]['label']);
		$this->assertSame(expected: 'Werken de noodverlichting en de bordjes?', actual: $items[7]['label']);
	}//end testTheFireSafetyChecklistHas24Questions()

	/**
	 * Pieter's half-answered run is held by his device (design D3), so the set seeds no run for it: neither
	 * a retiring run row nor a task, while the checklist it would run stays seeded.
	 *
	 * @return void
	 */
	public function testPietersHalfAnsweredRunIsNotSeeded(): void {
		$objects = $this->objects();

		$this->assertArrayNotHasKey(key: self::RUN_KEY, array: $objects);
		$this->assertArrayHasKey(key: self::TEMPLATE_KEY, array: $objects);
		$this->assertNotContains(needle: 'inspectionChecklistRun', haystack: array_column($objects, 'schema'));
	}//end testPietersHalfAnsweredRunIsNotSeeded()

	/**
	 * Today's inspections name the checklist they run.
	 *
	 * @return void
	 */
	public function testTodaysInspectionsNameTheirChecklist(): void {
		$objects = $this->objects();
		$this->assertSame(expected: '{{lookup:template}}', actual: $objects['inspectie-vandaag-molenweg']['data']['checklistTemplateRef']);
		$lookup = $objects['inspectie-vandaag-molenweg']['lookups']['template'];
		$this->assertSame(expected: 'bouwtoezicht-fase-3-oplevering', actual: $lookup['where']['seedKey']);
		$kerkplein = $objects['inspectie-vandaag-kerkplein']['data'];
		$this->assertSame(expected: '{{object:'.self::TEMPLATE_KEY.'.id}}', actual: $kerkplein['checklistTemplateRef']);
		$this->assertSame(expected: 'in_progress', actual: $kerkplein['status']);
	}//end testTodaysInspectionsNameTheirChecklist()

	/**
	 * Today's inspections carry the location the day list names them by.
	 *
	 * @return void
	 */
	public function testTodaysInspectionsNameTheirLocation(): void {
		$set  = json_decode(json: (string)file_get_contents(filename: __DIR__.'/../../../lib/Settings/example-sets/zuiddrecht.json'), associative: true);
		$rows = array_filter(array: $set['objects'], callback: static fn (array $o): bool => $o['schema'] === 'fieldInspection');
		$locations = array_column(array: array_column(array: $rows, column_key: 'data'), column_key: 'location');
		$this->assertSame(expected: ['Molenweg 4', 'Kerkplein 7', 'Dorpsstraat 39', 'Havenstraat, speeltuin'], actual: $locations);
	}//end testTodaysInspectionsNameTheirLocation()
}//end class
