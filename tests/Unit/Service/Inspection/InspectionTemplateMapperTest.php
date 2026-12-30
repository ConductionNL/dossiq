<?php

/**
 * Mapper tests: every older checklist shape onto the one template, and back.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Inspection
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
 * @spec openspec/changes/inspection-checklists-onto-task/specs/inspection-checklists/spec.md#requirement-inspection-checklist-schema
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Inspection;

use OCA\Dossiq\Service\Inspection\InspectionTemplateMapper;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Tests for {@see InspectionTemplateMapper}.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Inspection\InspectionTemplateMapper::class)]
#[UsesClass(\OCA\Dossiq\Service\Inspection\TemplateIdentity::class)]
final class InspectionTemplateMapperTest extends TestCase {

	/**
	 * The mapper under test.
	 *
	 * @var InspectionTemplateMapper
	 */
	private InspectionTemplateMapper $mapper;

	/**
	 * Build the mapper.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->mapper = new InspectionTemplateMapper();
	}//end setUp()

	/**
	 * Stack A: one section, items keyed by label, archived becomes retired.
	 *
	 * @return void
	 */
	public function testStackAFoldsIntoOneSectionKeyedByLabel(): void {
		$template = $this->mapper->fromStackA(
			checklist: [
				'@self' => ['id' => 'a-1'],
				'name' => 'Fundering',
				'caseType' => 'ct-1',
				'version' => 3,
				'status' => 'archived',
				'items' => [
					['label' => 'Wapening conform', 'type' => 'yes_no_na', 'required' => true, 'photoRequired' => true],
					['label' => 'Opmerking', 'type' => 'meerkeuze', 'options' => ['x', 'y']],
				],
			]
		);

		$this->assertSame('inspectieChecklist/a-1', $template['legacyRef']);
		$this->assertSame('retired', $template['status']);
		$this->assertFalse($template['active']);
		$this->assertSame(3, $template['version']);
		$this->assertSame('ct-1', $template['caseType']);
		$items = $template['sections'][0]['items'];
		$this->assertSame('Wapening conform', $items[0]['id']);
		$this->assertSame('if_no', $items[0]['photoRequired']);
		$this->assertTrue($items[0]['required']);
		$this->assertSame(['x', 'y'], $items[1]['choices']);
		$this->assertSame('nooit', $items[1]['photoRequired']);
	}//end testStackAFoldsIntoOneSectionKeyedByLabel()

	/**
	 * Stack C: item rows resolved by uuid, types mapped, weight and parent kept.
	 *
	 * @return void
	 */
	public function testStackCResolvesItemRowsAndKeepsWeightAndParent(): void {
		$converted = $this->mapper->fromStackC(
			checklist: ['id' => 'c-1', 'name' => 'Brandveiligheid', 'caseTypeRef' => 'ct-2', 'active' => true, 'items' => ['i-1', 'i-2']],
			rows: [
				'i-1' => ['question' => 'Nooduitgang vrij?', 'type' => 'boolean', 'required' => true, 'weight' => 2],
				'i-2' => ['question' => 'Soort blusser', 'type' => 'enum', 'parent' => 'i-1'],
			]
		);

		$template = $converted['template'];
		$this->assertSame([], $converted['unresolved']);
		$this->assertSame('inspectionChecklist/c-1', $template['legacyRef']);
		$this->assertSame('active', $template['status']);
		$this->assertSame('ct-2', $template['caseType']);
		$items = $template['sections'][0]['items'];
		$this->assertSame(['i-1', 'yes_no_na', 2.0], [$items[0]['id'], $items[0]['responseType'], $items[0]['weight']]);
		$this->assertSame(['i-2', 'meerkeuze', 'i-1'], [$items[1]['id'], $items[1]['responseType'], $items[1]['parent']]);
	}//end testStackCResolvesItemRowsAndKeepsWeightAndParent()

	/**
	 * An item row that cannot be read is named, not folded.
	 *
	 * @return void
	 */
	public function testAnUnreadableItemRowIsNamed(): void {
		$converted = $this->mapper->fromStackC(checklist: ['id' => 'c-1', 'items' => ['i-1', 'gone']], rows: ['i-1' => ['question' => 'Q']]);

		$this->assertSame(['gone'], $converted['unresolved']);
		$this->assertCount(1, $converted['template']['sections'][0]['items']);
	}//end testAnUnreadableItemRowIsNamed()

	/**
	 * The editor's flat view round-trips through a template.
	 *
	 * @return void
	 */
	public function testTheEditorsFlatViewRoundTrips(): void {
		$template = $this->mapper->fromFlat(
			flat: ['name' => 'Oplevering', 'caseTypeRef' => 'ct-3', 'items' => [['question' => 'Afwerking ok?', 'type' => 'boolean', 'required' => true, 'photoRequired' => true]]]
		);
		$this->assertArrayNotHasKey('legacyRef', $template);
		$this->assertSame('active', $template['status']);

		$template['@self'] = ['id' => 't-1'];
		$flat = $this->mapper->toFlat(template: $template);

		$this->assertSame('t-1', $flat['id']);
		$this->assertSame('ct-3', $flat['caseTypeRef']);
		$this->assertTrue($flat['active']);
		$this->assertSame('Afwerking ok?', $flat['items'][0]['question']);
		$this->assertSame('yes_no_na', $flat['items'][0]['type']);
		$this->assertSame(expected: 'if_no', actual: $flat['items'][0]['photoRequired']);
		$this->assertSame('item-1', $flat['items'][0]['id']);
	}//end testTheEditorsFlatViewRoundTrips()

	/**
	 * A seeded item saved through the editor without changes keeps its type,
	 * choices, help text, photo gate, range and follow-up (dossiq#6024).
	 *
	 * @return void
	 */
	public function testASeededItemSurvivesTheEditorUnchanged(): void {
		$items = [
			[
				'id' => 'maat',
				'order' => 1,
				'label' => 'Maatvoering gecontroleerd',
				'responseType' => 'getal',
				'required' => true,
				'photoRequired' => 'altijd',
				'helpText' => 'In mm',
				'numericRange' => ['min' => 0.0, 'max' => 50.0],
				'failureAction' => ['type' => 'herinspectie'],
			],
			['id' => 'soort', 'label' => 'Soort fundering', 'responseType' => 'meerkeuze', 'photoRequired' => 'nooit', 'choices' => ['Staal', 'Beton']],
			['id' => 'drukte', 'label' => 'Wapening', 'responseType' => 'meting', 'photoRequired' => 'if_no', 'numericRange' => ['max' => 12.5]],
		];
		$template = [
			'name' => 'Fundering',
			'version' => 1,
			'status' => 'active',
			'sections' => [['name' => 'Fundering', 'items' => $items]],
			'@self' => ['id' => 't-9'],
		];

		$flat = $this->mapper->toFlat(template: $template);
		$this->assertSame(expected: 'altijd', actual: $flat['items'][0]['photoRequired']);
		$this->assertSame(expected: 0.0, actual: $flat['items'][0]['numericMin']);
		$this->assertSame(expected: 50.0, actual: $flat['items'][0]['numericMax']);
		$this->assertSame(expected: 'meerkeuze', actual: $flat['items'][1]['type']);
		$this->assertArrayNotHasKey(key: 'numericMin', array: $flat['items'][2]);
		$this->assertSame(expected: 12.5, actual: $flat['items'][2]['numericMax']);

		$saved = $this->mapper->fromFlat(flat: $flat)['sections'][0]['items'];

		$this->assertSame(expected: ['getal', 'meerkeuze', 'meting'], actual: array_column(array: $saved, column_key: 'responseType'));
		$this->assertSame(expected: ['altijd', 'nooit', 'if_no'], actual: array_column(array: $saved, column_key: 'photoRequired'));
		$this->assertSame(expected: ['maat', 'soort', 'drukte'], actual: array_column(array: $saved, column_key: 'id'));
		$this->assertSame(expected: 'In mm', actual: $saved[0]['helpText']);
		$this->assertSame(expected: ['min' => 0.0, 'max' => 50.0], actual: $saved[0]['numericRange']);
		$this->assertSame(expected: ['type' => 'herinspectie'], actual: $saved[0]['failureAction']);
		$this->assertSame(expected: ['Staal', 'Beton'], actual: $saved[1]['choices']);
		$this->assertArrayNotHasKey(key: 'numericRange', array: $saved[1]);
		$this->assertSame(expected: ['max' => 12.5], actual: $saved[2]['numericRange']);
	}//end testASeededItemSurvivesTheEditorUnchanged()

	/**
	 * The editor's range fields become the template's range; a bound that is not a number is left out.
	 *
	 * @return void
	 */
	public function testTheEditorsRangeFieldsBecomeTheRange(): void {
		$flat = ['name' => 'Meting', 'items' => [['question' => 'Hoogte', 'type' => 'meting', 'numericMin' => '1.5', 'numericMax' => '']]];
		$saved = $this->mapper->fromFlat(flat: $flat)['sections'][0]['items'][0];

		$this->assertSame(expected: 'meting', actual: $saved['responseType']);
		$this->assertSame(expected: ['min' => 1.5], actual: $saved['numericRange']);
	}//end testTheEditorsRangeFieldsBecomeTheRange()

	/**
	 * An unknown older type becomes text rather than a value the schema refuses.
	 *
	 * @return void
	 */
	public function testAnUnknownTypeBecomesText(): void {
		$this->assertSame('text', $this->mapper->responseType(type: 'signature'));
		$this->assertSame('photo', $this->mapper->responseType(type: 'foto'));
	}//end testAnUnknownTypeBecomesText()
}//end class
