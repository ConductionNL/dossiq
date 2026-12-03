<?php

/**
 * The reader's language for a translatable value, without loading the app's catalogue.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Support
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
 * @spec openspec/changes/reader-language-without-catalogue/specs/zaaktype-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Service\Support\LanguageMapText;
use OCA\Dossiq\Service\Support\TranslatedText;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;

/**
 * Tests for where TranslatedText reads the reader's language.
 */
final class TranslatedTextReaderLanguageTest extends TestCase {

	/**
	 * With a language factory, the map is read in the language it names and the
	 * translator (whose language code loads the whole catalogue) is not asked.
	 *
	 * @return void
	 */
	public function testTheLanguageFactoryNamesTheLanguageAndTheTranslatorIsNotAsked(): void {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->expects($this->never())->method('getLanguageCode');
		$languages = $this->createMock(originalClassName: IFactory::class);
		$languages->expects($this->once())->method('findLanguage')->with('dossiq')->willReturn('en');

		$text = new TranslatedText(l10n: $l10n, map: new LanguageMapText(), languages: $languages);

		self::assertSame(expected: 'Felling permit', actual: $text->forReader(value: ['nl' => 'Kapvergunning', 'en' => 'Felling permit']));
	}//end testTheLanguageFactoryNamesTheLanguageAndTheTranslatorIsNotAsked()

	/**
	 * Without a factory the translator still names the language, and without
	 * either the map reads Dutch first.
	 *
	 * @return void
	 */
	public function testWithoutAFactoryTheTranslatorOrDutchDecides(): void {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('getLanguageCode')->willReturn('en');

		$english = new TranslatedText(l10n: $l10n);
		self::assertSame(expected: 'Felling permit', actual: $english->forReader(value: ['nl' => 'Kapvergunning', 'en' => 'Felling permit']));
		self::assertSame(expected: 'Kapvergunning', actual: (new TranslatedText())->forReader(value: ['en' => 'Felling permit', 'nl' => 'Kapvergunning']));
	}//end testWithoutAFactoryTheTranslatorOrDutchDecides()
}//end class
