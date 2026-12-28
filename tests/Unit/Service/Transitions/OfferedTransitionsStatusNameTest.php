<?php

/**
 * An offered move names the status it leads to.
 *
 * The lifecycle menu labels a move by where it goes ("Naar Besluit", board
 * DqNextStep). The move's own label is what an administrator wrote, and on
 * every shipped template it IS the status name, so the menu cannot tell the
 * two apart without the name beside it.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Transitions
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Transitions;

use OCA\Dossiq\Service\Status\StatusDeclarations;
use OCA\Dossiq\Service\Support\TranslatedText;
use OCA\Dossiq\Service\Transitions\GuardRegistry;
use OCA\Dossiq\Service\Transitions\OfferedTransitions;
use OCA\Dossiq\Service\Transitions\TransitionDeclarations;
use OCA\Dossiq\Service\Transitions\TransitionLabel;
use OCA\Dossiq\Service\Transitions\TransitionSpecReader;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\TranslatedText::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\TransitionLabel::class)]
#[CoversClass(\OCA\Dossiq\Service\Transitions\OfferedTransitions::class)]
class OfferedTransitionsStatusNameTest extends TestCase {

	/**
	 * The offered move carries the destination status's name.
	 *
	 * @return void
	 */
	public function testAnOfferedMoveNamesTheStatusItLeadsTo(): void {
		$guards = $this->createMock(originalClassName: GuardRegistry::class);
		$guards->method('evaluateAll')->willReturn([]);
		$spec = $this->createMock(originalClassName: TransitionSpecReader::class);
		$spec->method('guardsWithImplicit')->willReturn([]);
		$spec->method('isRoleHidden')->willReturn(false);
		$statuses = $this->createMock(originalClassName: StatusDeclarations::class);
		$statuses->method('isDerivedStatus')->willReturn(false);
		$statuses->method('nameOf')->willReturnMap([['st-3', 'Besluit']]);
		$moves = $this->createMock(originalClassName: TransitionDeclarations::class);
		$moves->method('withheldReasons')->willReturn([]);
		$moves->method('explanationOf')->willReturn('');
		$moves->method('closingChoice')->willReturn([]);

		$offer = new OfferedTransitions(guardRegistry: $guards, specReader: $spec, statuses: $statuses, moves: $moves);
		$result = $offer->from(
			transitions: [['id' => 't-1', 'label' => 'Besluit', 'fromStatus' => 'st-2', 'toStatus' => 'st-3']],
			case: ['caseType' => 'ct-1'],
			currentId: 'st-2',
			userId: 'pieter',
		);

		$this->assertSame(expected: 'Besluit', actual: $result['transitions'][0]['toStatusName']);
	}//end testAnOfferedMoveNamesTheStatusItLeadsTo()

	/**
	 * A move labelled only with its destination's name reads that name in the reader's
	 * language; a label of its own stays.
	 *
	 * @return void
	 */
	public function testALabelThatIsOnlyTheDestinationReadsInTheReadersLanguage(): void {
		$guards = $this->createMock(originalClassName: GuardRegistry::class);
		$guards->method('evaluateAll')->willReturn([]);
		$spec = $this->createMock(originalClassName: TransitionSpecReader::class);
		$spec->method('guardsWithImplicit')->willReturn([]);
		$spec->method('isRoleHidden')->willReturn(false);
		$statuses = $this->createMock(originalClassName: StatusDeclarations::class);
		$statuses->method('isDerivedStatus')->willReturn(false);
		$statuses->method('nameOf')->willReturnMap([['st-3', 'Hearing']]);
		$statuses->method('isNameOf')->willReturnMap([['st-3', 'Hoorgesprek', true], ['st-3', 'Plan the hearing', false]]);
		$moves = $this->createMock(originalClassName: TransitionDeclarations::class);
		$moves->method('withheldReasons')->willReturn([]);
		$moves->method('explanationOf')->willReturn('');
		$moves->method('closingChoice')->willReturn([]);

		$offer = new OfferedTransitions(guardRegistry: $guards, specReader: $spec, statuses: $statuses, moves: $moves);
		$result = $offer->from(
			transitions: [
				['id' => 't-1', 'label' => 'Hoorgesprek', 'fromStatus' => 'st-2', 'toStatus' => 'st-3'],
				['id' => 't-2', 'label' => 'Plan the hearing', 'fromStatus' => 'st-2', 'toStatus' => 'st-3'],
			],
			case: ['caseType' => 'ct-1'],
			currentId: 'st-2',
			userId: 'pieter',
		);

		$this->assertSame(expected: 'Hearing', actual: $result['transitions'][0]['label']);
		$this->assertSame(expected: 'Plan the hearing', actual: $result['transitions'][1]['label']);
	}//end testALabelThatIsOnlyTheDestinationReadsInTheReadersLanguage()

	/**
	 * A translatable label of its own reads in the reader's language; one whose
	 * every text is the destination's name reads as that name.
	 *
	 * @return void
	 */
	public function testATranslatableLabelReadsInTheReadersLanguage(): void {
		$guards = $this->createMock(originalClassName: GuardRegistry::class);
		$guards->method('evaluateAll')->willReturn([]);
		$spec = $this->createMock(originalClassName: TransitionSpecReader::class);
		$spec->method('guardsWithImplicit')->willReturn([]);
		$spec->method('isRoleHidden')->willReturn(false);
		$statuses = $this->createMock(originalClassName: StatusDeclarations::class);
		$statuses->method('isDerivedStatus')->willReturn(false);
		$statuses->method('nameOf')->willReturnMap([['st-3', 'In progress']]);
		$statuses->method('isNameOf')->willReturnMap(
			[
				['st-3', 'In behandeling', true],
				['st-3', 'In progress', true],
				['st-3', 'In behandeling nemen', false],
				['st-3', 'Take on', false],
			]
		);
		$moves = $this->createMock(originalClassName: TransitionDeclarations::class);
		$moves->method('withheldReasons')->willReturn([]);
		$moves->method('explanationOf')->willReturn('');
		$moves->method('closingChoice')->willReturn([]);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('getLanguageCode')->willReturn('en');

		$offer = new OfferedTransitions(
			guardRegistry: $guards,
			specReader: $spec,
			statuses: $statuses,
			moves: $moves,
			labels: new TransitionLabel(reader: new TranslatedText(l10n: $l10n)),
		);
		$result = $offer->from(
			transitions: [
				['id' => 't-1', 'label' => ['nl' => 'In behandeling nemen', 'en' => 'Take on'], 'fromStatus' => 'st-2', 'toStatus' => 'st-3'],
				['id' => 't-2', 'label' => ['nl' => 'In behandeling', 'en' => 'In progress'], 'fromStatus' => 'st-2', 'toStatus' => 'st-3'],
			],
			case: ['caseType' => 'ct-1'],
			currentId: 'st-2',
			userId: 'pieter',
		);

		$this->assertSame(expected: 'Take on', actual: $result['transitions'][0]['label']);
		$this->assertSame(expected: 'In progress', actual: $result['transitions'][1]['label']);
	}//end testATranslatableLabelReadsInTheReadersLanguage()

	/**
	 * A move without a label of its own is not "only the destination's name".
	 *
	 * Every text of an empty label trivially matches; the move keeps its own
	 * (empty) label and the menu names the destination through toStatusName.
	 *
	 * @return void
	 */
	public function testAnUnlabelledMoveKeepsItsOwnLabel(): void {
		$guards = $this->createMock(originalClassName: GuardRegistry::class);
		$guards->method('evaluateAll')->willReturn([]);
		$spec = $this->createMock(originalClassName: TransitionSpecReader::class);
		$spec->method('guardsWithImplicit')->willReturn([]);
		$spec->method('isRoleHidden')->willReturn(false);
		$statuses = $this->createMock(originalClassName: StatusDeclarations::class);
		$statuses->method('isDerivedStatus')->willReturn(false);
		$statuses->method('nameOf')->willReturnMap([['st-3', 'Besluit']]);
		$statuses->method('isNameOf')->willReturn(true);
		$moves = $this->createMock(originalClassName: TransitionDeclarations::class);
		$moves->method('withheldReasons')->willReturn([]);
		$moves->method('explanationOf')->willReturn('');
		$moves->method('closingChoice')->willReturn([]);

		$offer = new OfferedTransitions(guardRegistry: $guards, specReader: $spec, statuses: $statuses, moves: $moves);
		$result = $offer->from(
			transitions: [
				['id' => 't-1', 'fromStatus' => 'st-2', 'toStatus' => 'st-3'],
				['id' => 't-2', 'label' => '  ', 'fromStatus' => 'st-2', 'toStatus' => 'st-3'],
			],
			case: ['caseType' => 'ct-1'],
			currentId: 'st-2',
			userId: 'pieter',
		);

		$this->assertNotSame(expected: 'Besluit', actual: $result['transitions'][0]['label']);
		$this->assertNotSame(expected: 'Besluit', actual: $result['transitions'][1]['label']);
		$this->assertSame(expected: 'Besluit', actual: $result['transitions'][0]['toStatusName']);
	}//end testAnUnlabelledMoveKeepsItsOwnLabel()
}//end class
