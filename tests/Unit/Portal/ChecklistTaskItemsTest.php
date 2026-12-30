<?php

/**
 * Checklist task item tests: the portal asks each template item with its own kind of answer.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Portal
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
 * @spec openspec/changes/inspection-checklists-onto-task/design.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\ChecklistTaskItems;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for {@see ChecklistTaskItems}.
 */
#[CoversClass(\OCA\Dossiq\Portal\ChecklistTaskItems::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ChecklistPayloadReader::class)]
class ChecklistTaskItemsTest extends TestCase {

	/**
	 * Each kind of template item becomes the answer the portal draws, and nothing internal leaves.
	 *
	 * @return void
	 */
	public function testEveryItemIsAskedWithItsOwnKindOfAnswer(): void {
		$checklist = (new ChecklistTaskItems())->forTemplate(
			template: [
				'items' => [
					['id' => 'a', 'label' => 'Brandblusser', 'responseType' => 'yes_no_na', 'required' => true, 'photoRequired' => 'if_no', 'weight' => 2],
					['id' => 'b', 'label' => 'Temperatuur', 'responseType' => 'meting', 'helpText' => 'In graden Celsius'],
				],
				'sections' => [
					[
						'items' => [
							['id' => 'c', 'label' => 'Vloer', 'responseType' => 'meerkeuze', 'choices' => ['tegels', 'beton']],
							['id' => 'd', 'label' => '', 'responseType' => 'text'],
							['id' => 'e', 'label' => 'Aantal', 'responseType' => 'getal'],
							['id' => 'f', 'label' => 'Foto', 'responseType' => 'photo'],
						],
					],
				],
			]
		);

		$this->assertSame(
			expected: [
				'field' => 'responses',
				'items' => [
					['itemId' => 'a', 'label' => 'Brandblusser', 'kind' => 'yes_no_na', 'required' => true],
					['itemId' => 'b', 'label' => 'Temperatuur', 'kind' => 'number', 'required' => false, 'helpText' => 'In graden Celsius'],
					['itemId' => 'c', 'label' => 'Vloer', 'kind' => 'choice', 'required' => false, 'choices' => ['tegels', 'beton']],
					['itemId' => 'd', 'label' => 'd', 'kind' => 'text', 'required' => false],
					['itemId' => 'e', 'label' => 'Aantal', 'kind' => 'number', 'required' => false],
					['itemId' => 'f', 'label' => 'Foto', 'kind' => 'text', 'required' => false],
				],
			],
			actual: $checklist
		);
	}//end testEveryItemIsAskedWithItsOwnKindOfAnswer()

	/**
	 * A template without items gives the task no checklist, so the portal keeps the action's own fields.
	 *
	 * @return void
	 */
	public function testATemplateWithoutItemsGivesNoChecklist(): void {
		$this->assertNull(actual: (new ChecklistTaskItems())->forTemplate(template: ['name' => 'Leeg', 'sections' => [['items' => []]]]));
	}//end testATemplateWithoutItemsGivesNoChecklist()
}//end class
