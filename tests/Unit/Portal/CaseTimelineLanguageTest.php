<?php

/**
 * PortalContributionProvider::caseTimeline(): an entry written with its
 * message in other languages reads in the language of the contribution call.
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
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\PortalContributionProvider;
use OCA\Dossiq\Service\Timeline\CaseTimeline;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The case timeline in the portal's language.
 *
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-case-timeline-reads-in-the-portals-language
 */
#[CoversClass(\OCA\Dossiq\Portal\PortalContributionProvider::class)]
#[CoversClass(\OCA\Dossiq\Portal\OverviewWords::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalPages::class)]
class CaseTimelineLanguageTest extends TestCase {
	/**
	 * Two public entries: one written in Dutch with an English message, one in Dutch only.
	 *
	 * @return array<int, array<string, mixed>> The entries as the reader answers them.
	 */
	private function entries(): array {
		return [
			[
				'id'      => 'e1',
				'kind'    => 'toewijzing',
				'message' => 'Zaak toegewezen aan Femke de Wit, Team Woo.',
				'fields'  => [
					'portalTranslations' => ['en' => ['message' => 'Case assigned to Femke de Wit, Team Woo.']],
					'act'                => 'picked-up',
				],
			],
			['id' => 'e2', 'kind' => 'document', 'message' => '14 documenten gevonden.', 'fields' => ['count' => 14]],
		];
	}//end entries()

	/**
	 * A provider whose call is in the given language.
	 *
	 * @param string|null $language The language code, null for a provider without translations.
	 *
	 * @return PortalContributionProvider The provider.
	 */
	private function provider(?string $language): PortalContributionProvider {
		$reader = $this->createMock(originalClassName: CaseTimeline::class);
		$reader->method('publicEntries')->willReturn($this->entries());
		if ($language === null) {
			return new PortalContributionProvider(timeline: $reader);
		}

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('getLanguageCode')->willReturn($language);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);
		$factory = $this->createMock(originalClassName: IFactory::class);
		$factory->method('get')->willReturn($l10n);

		return new PortalContributionProvider(timeline: $reader, l10n: $factory);
	}//end provider()

	/**
	 * In English the translated entry reads its English message; the other
	 * stays as written, and no entry hands the translations map to the portal.
	 *
	 * @return void
	 */
	public function testAnEnglishCallReadsTheEnglishMessage(): void {
		$timeline = $this->provider(language: 'en')->caseTimeline(caseId: 'case-1');

		$this->assertSame(
			expected: ['Case assigned to Femke de Wit, Team Woo.', '14 documenten gevonden.'],
			actual: array_column(array: $timeline, column_key: 'message')
		);
		$this->assertSame(expected: ['act' => 'picked-up'], actual: $timeline[0]['fields']);
		$this->assertSame(expected: ['count' => 14], actual: $timeline[1]['fields']);
	}//end testAnEnglishCallReadsTheEnglishMessage()

	/**
	 * A regional code (`en_GB`) finds the message of its language.
	 *
	 * @return void
	 */
	public function testARegionalCodeFindsItsLanguage(): void {
		$timeline = $this->provider(language: 'en_GB')->caseTimeline(caseId: 'case-1');

		$this->assertSame(expected: 'Case assigned to Femke de Wit, Team Woo.', actual: $timeline[0]['message']);
	}//end testARegionalCodeFindsItsLanguage()

	/**
	 * In Dutch, and without translations, the message is the one written.
	 *
	 * @return void
	 */
	public function testADutchCallOrNoTranslationsKeepTheWrittenMessage(): void {
		foreach (['nl', null] as $language) {
			$timeline = $this->provider(language: $language)->caseTimeline(caseId: 'case-1');

			$this->assertSame(
			expected: ['Zaak toegewezen aan Femke de Wit, Team Woo.', '14 documenten gevonden.'],
			actual: array_column(array: $timeline, column_key: 'message')
		);
			$this->assertArrayNotHasKey(key: 'portalTranslations', array: $timeline[0]['fields']);
		}
	}//end testADutchCallOrNoTranslationsKeepTheWrittenMessage()
}//end class
