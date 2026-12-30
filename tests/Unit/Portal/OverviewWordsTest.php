<?php

/**
 * The resident overview speaks the language of the portal call.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-overview-reads-in-the-portals-language
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Kernel\Contracts\CaseTimelineInterface;
use OCA\Dossiq\Kernel\Contracts\TimelineKindsInterface;
use OCA\Dossiq\Portal\OverviewWords;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-overview-reads-in-the-portals-language
 */
#[CoversClass(OverviewWords::class)]
class OverviewWordsTest extends TestCase {

	/**
	 * Words backed by a translator that prefixes every word with "EN:" and reports a language.
	 *
	 * @param string $language The language code the translator reports.
	 *
	 * @return OverviewWords
	 */
	private function spoken(string $language): OverviewWords {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'EN:'.$text);
		$l10n->method('getLanguageCode')->willReturn($language);
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->with('dossiq')->willReturn($l10n);
		return new OverviewWords($factory);
	}//end spoken()

	/**
	 * Without translations a word reads in Dutch.
	 *
	 * @return void
	 */
	public function testWordReadsDutchWithoutTranslations(): void {
		$this->assertSame('Overzicht', (new OverviewWords())->say('overview'));
	}//end testWordReadsDutchWithoutTranslations()

	/**
	 * With translations a word goes through the translator by its English key.
	 *
	 * @return void
	 */
	public function testWordGoesThroughTheTranslator(): void {
		$this->assertSame('EN:Overview', $this->spoken('en')->say('overview'));
	}//end testWordGoesThroughTheTranslator()

	/**
	 * A written Dutch word is found by value; an unknown text stays as written.
	 *
	 * @return void
	 */
	public function testWrittenWordIsFoundByItsDutchValue(): void {
		$words = new OverviewWords();
		$this->assertSame('Lopende zaken', $words->sayWritten('Lopende zaken'));
		$this->assertSame('Free text', $words->sayWritten('Free text'));
		$this->assertSame('EN:Open cases', $this->spoken('en')->sayWritten('Lopende zaken'));
		$this->assertSame('Free text', $this->spoken('en')->sayWritten('Free text'));
	}//end testWrittenWordIsFoundByItsDutchValue()

	/**
	 * Labels, columns, field configs and value labels of a collection are spoken; other keys stay.
	 *
	 * @return void
	 */
	public function testCollectionLabelsColumnsAndValueLabelsAreSpoken(): void {
		$collections = [
			'cases' => [
				'label'       => 'Mijn zaken',
				'columns'     => [
					['label' => 'Zaaknummer', 'valueLabels' => ['open' => 'Wacht op u']],
					'not-an-array',
					['key' => 'x'],
				],
				'fieldConfigs' => [['label' => 'Onderwerp']],
				'valueLabels'  => ['turn' => ['a' => 'In behandeling', 'b' => 7], 'bad' => 'skip'],
				'route'        => '/cases',
			],
			'plain' => 'unchanged',
		];

		$result = $this->spoken('en')->collectionsSpoken($collections);

		$this->assertSame('EN:My cases', $result['cases']['label']);
		$this->assertSame('EN:Case number', $result['cases']['columns'][0]['label']);
		$this->assertSame('EN:Waiting for you', $result['cases']['columns'][0]['valueLabels']['open']);
		$this->assertSame('not-an-array', $result['cases']['columns'][1]);
		$this->assertSame(['key' => 'x'], $result['cases']['columns'][2]);
		$this->assertSame('EN:Subject', $result['cases']['fieldConfigs'][0]['label']);
		$this->assertSame('EN:In progress', $result['cases']['valueLabels']['turn']['a']);
		$this->assertSame(7, $result['cases']['valueLabels']['turn']['b']);
		$this->assertSame('skip', $result['cases']['valueLabels']['bad']);
		$this->assertSame('/cases', $result['cases']['route']);
		$this->assertSame('unchanged', $result['plain']);
	}//end testCollectionLabelsColumnsAndValueLabelsAreSpoken()

	/**
	 * Actions are spoken like collections.
	 *
	 * @return void
	 */
	public function testActionsAreSpokenLikeCollections(): void {
		$result = (new OverviewWords())->actionsSpoken(['go' => ['label' => 'Mijn zaken']]);
		$this->assertSame('Mijn zaken', $result['go']['label']);

		$result = $this->spoken('en')->actionsSpoken(['go' => ['label' => 'Mijn zaken']]);
		$this->assertSame('EN:My cases', $result['go']['label']);
	}//end testActionsAreSpokenLikeCollections()

	/**
	 * A timeline entry takes the message of the portal's language, then of its primary language.
	 *
	 * @return void
	 */
	public function testEntryTakesTheMessageOfThePortalLanguage(): void {
		$field   = TimelineKindsInterface::TRANSLATIONS_FIELD;
		$entries = [
			[
				'message' => 'Dutch',
				'fields'  => [$field => ['de' => ['message' => 'Deutsch'], 'en' => ['message' => 'English']], 'keep' => 1],
			],
			'skip',
			['message' => 'Plain', 'fields' => ['keep' => 2]],
		];

		$exact = $this->spoken('de_DE')->entriesSpoken($entries);
		$this->assertSame('Deutsch', $exact[0]['message']);
		$this->assertArrayNotHasKey($field, $exact[0]['fields']);
		$this->assertSame(1, $exact[0]['fields']['keep']);
		$this->assertSame('skip', $exact[1]);
		$this->assertSame('Plain', $exact[2]['message']);

		$dashed = $this->spoken('en-GB')->entriesSpoken($entries);
		$this->assertSame('English', $dashed[0]['message']);
	}//end testEntryTakesTheMessageOfThePortalLanguage()

	/**
	 * Without a matching or non-blank translation the entry keeps its own message, minus the field.
	 *
	 * @return void
	 */
	public function testEntryKeepsItsMessageWithoutAMatchingTranslation(): void {
		$field   = TimelineKindsInterface::TRANSLATIONS_FIELD;
		$entries = [['message' => 'Dutch', 'fields' => [$field => ['en' => ['message' => '  ']]]]];

		$blank = $this->spoken('en')->entriesSpoken($entries);
		$this->assertSame('Dutch', $blank[0]['message']);
		$this->assertArrayNotHasKey($field, $blank[0]['fields']);

		$nolanguage = (new OverviewWords())->entriesSpoken($entries);
		$this->assertSame('Dutch', $nolanguage[0]['message']);
		$this->assertArrayNotHasKey($field, $nolanguage[0]['fields']);
	}//end testEntryKeepsItsMessageWithoutAMatchingTranslation()

	/**
	 * Public entries come from the timeline, and a failing timeline gives an empty list.
	 *
	 * @return void
	 */
	public function testPublicEntriesAreReadFromTheTimelineAndFailureGivesNone(): void {
		$timeline = $this->createMock(CaseTimelineInterface::class);
		$timeline->method('publicEntries')->with(caseId: 'c1')->willReturn([['message' => 'Hello']]);
		$this->assertSame([['message' => 'Hello']], (new OverviewWords())->publicEntriesSpoken($timeline, 'c1'));

		$broken = $this->createMock(CaseTimelineInterface::class);
		$broken->method('publicEntries')->willThrowException(new RuntimeException('down'));
		$this->assertSame([], (new OverviewWords())->publicEntriesSpoken($broken, 'c1'));
	}//end testPublicEntriesAreReadFromTheTimelineAndFailureGivesNone()
}//end class
