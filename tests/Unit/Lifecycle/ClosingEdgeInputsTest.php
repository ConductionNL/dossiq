<?php

/**
 * ClosingEdgeInputs Unit Tests
 *
 * What a status change asks of the user: nothing unless it closes the case,
 * and then a required result, offered as a list when the case type declares
 * its result types.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Lifecycle;

use OCA\Dossiq\Lifecycle\ClosingEdgeInputs;
use OCA\Dossiq\Service\Transitions\TransitionDeclarations;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ClosingEdgeInputs.
 */
#[CoversClass(\OCA\Dossiq\Lifecycle\ClosingEdgeInputs::class)]
final class ClosingEdgeInputsTest extends TestCase {

	/**
	 * The declarations that say whether a transition closes the case.
	 *
	 * @var TransitionDeclarations&MockObject
	 */
	private $moves;

	/**
	 * Build the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->moves = $this->createMock(originalClassName: TransitionDeclarations::class);
	}//end setUp()

	/**
	 * A transition that does not close the case asks nothing.
	 *
	 * @return void
	 */
	public function testAnEdgeThatDoesNotCloseAsksNothing(): void {
		$this->moves->method('closingChoice')->willReturn(['closesCase' => false, 'resultTypes' => []]);

		$this->assertSame(
			expected: [],
			actual: (new ClosingEdgeInputs(moves: $this->moves))->asked(transition: ['to' => 'open'], case: [])
		);
	}//end testAnEdgeThatDoesNotCloseAsksNothing()

	/**
	 * A closing transition asks for a required result, offering the declared result types.
	 *
	 * @return void
	 */
	public function testAClosingEdgeAsksForARequiredResultFromTheDeclaredTypes(): void {
		$transition = ['to' => 'closed'];
		$case = ['id' => 'c1'];

		$this->moves->expects($this->once())
			->method('closingChoice')
			->with($transition, $case)
			->willReturn(
				[
					'closesCase' => true,
					'resultTypes' => [
						['id' => 'granted', 'name' => 'Granted'],
						['id' => 'refused', 'name' => 'Refused'],
					],
				]
			);

		$this->assertSame(
			expected: [
				[
					'field' => 'resultType',
					'required' => true,
					'label' => 'Result',
					'options' => [
						['value' => 'granted', 'label' => 'Granted'],
						['value' => 'refused', 'label' => 'Refused'],
					],
				],
			],
			actual: (new ClosingEdgeInputs(moves: $this->moves))->asked(transition: $transition, case: $case)
		);
	}//end testAClosingEdgeAsksForARequiredResultFromTheDeclaredTypes()

	/**
	 * Without declared result types the result is asked as a free input, with no options key.
	 *
	 * @return void
	 */
	public function testWithoutDeclaredTypesTheResultHasNoOptions(): void {
		$this->moves->method('closingChoice')->willReturn(['closesCase' => true, 'resultTypes' => []]);

		$this->assertSame(
			expected: [['field' => 'resultType', 'required' => true, 'label' => 'Result']],
			actual: (new ClosingEdgeInputs(moves: $this->moves))->asked(transition: ['to' => 'closed'], case: [])
		);
	}//end testWithoutDeclaredTypesTheResultHasNoOptions()

	/**
	 * The label is translated when a translator is given.
	 *
	 * @return void
	 */
	public function testTheLabelIsTranslatedWhenATranslatorIsGiven(): void {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->expects($this->once())->method('t')->with('Result')->willReturn('Resultaat');
		$this->moves->method('closingChoice')->willReturn(['closesCase' => true, 'resultTypes' => []]);

		$asked = (new ClosingEdgeInputs(moves: $this->moves, l10n: $l10n))->asked(transition: [], case: []);

		$this->assertSame(expected: 'Resultaat', actual: $asked[0]['label']);
	}//end testTheLabelIsTranslatedWhenATranslatorIsGiven()
}//end class
