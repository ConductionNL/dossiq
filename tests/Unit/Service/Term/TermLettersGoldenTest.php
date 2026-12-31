<?php

/**
 * Dossiq TermLetters golden test.
 *
 * Every term letter in every language it is written in, rendered into one
 * fixture. The wording moves from PHP into notice templates
 * (one-term-capability D5); this record is what the move must reproduce byte
 * for byte. Set GOLDEN_RECORD=1 to rewrite the fixture.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Term
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use OCA\Dossiq\Service\Term\TermLetters;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The eight term letters, in Dutch and in English, with and without their optional context.
 *
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Service\Term\TermLetters::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermLetter::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LetterDays::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReadableDay::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\NoticeTemplates::class)]
final class TermLettersGoldenTest extends TestCase {
	private const GOLDEN = __DIR__ . '/../../../fixtures/golden/term-letters.json';

	/**
	 * The letter types TermLetters writes.
	 *
	 * @var array<int, string>
	 */
	private const TYPES = [
		'ontvangstbevestiging',
		'extension',
		'ingebrekestelling-receipt',
		'hersteltermijn-request',
		'hersteltermijn-reminder',
		'doorzending',
		'niet-ontvankelijk',
		'dwangsom-payment',
	];

	/**
	 * Every type, language and context variant renders exactly as recorded.
	 *
	 * @return void
	 */
	public function testEveryLetterMatchesTheGoldenRecord(): void {
		$letters = new TermLetters();
		$rendered = [];
		foreach (self::TYPES as $type) {
			foreach (['nl', 'en'] as $locale) {
				foreach (self::variants() as $variant => $context) {
					$rendered[$type . '|' . $locale . '|' . $variant] = $letters->render(
						type: $type,
						instance: ['case' => 'case-uuid-1', 'endDateCurrent' => '2027-04-27'],
						context: (['locale' => $locale] + $context)
					);
				}
			}
		}

		$json = json_encode(value: $rendered, flags: (JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "\n";
		if (getenv('GOLDEN_RECORD') === '1') {
			// A recording run writes the file, then compares against what it wrote.
			file_put_contents(self::GOLDEN, $json);
		}

		self::assertFileExists(self::GOLDEN);
		self::assertSame((string)file_get_contents(self::GOLDEN), $json);
	}//end testEveryLetterMatchesTheGoldenRecord()

	/**
	 * The context variants: none, every optional value, and the branches a value switches.
	 *
	 * @return array<string, array<string, mixed>> The contexts, by name.
	 */
	private static function variants(): array {
		$full = [
			'case' => '2027-0042',
			'endDate' => '2027-04-27',
			'subject' => 'een dakkapel aan de Lindelaan 4',
			'contact' => 'het team Vergunningen, 14 0123',
			'graceEnd' => '2027-05-11',
			'bedragCents' => 142500,
			'betalingsreferentie' => 'DW-2027-0042',
			'newEinddatum' => '2027-06-08',
			'reason' => 'Er is advies nodig van de welstandscommissie.',
			'items' => ['Een bouwtekening', 'Een foto van de gevel'],
			'pauseDeadline' => '2027-03-30',
			'chaseText' => 'Wij missen nog de bouwtekening.',
			'destination' => 'de provincie Utrecht',
			'receivedAt' => '2027-03-02T18:30:00+01:00',
			'termStartsAt' => '2027-03-03',
			'receivedOutsideWorkingHours' => true,
		];

		return [
			'minimal' => [],
			'full' => $full,
			'withheld' => (['contentWithheld' => true] + $full),
			'withinHours' => (['receivedOutsideWorkingHours' => false] + $full),
			'noReason' => (['reason' => '', 'chaseText' => '', 'items' => []] + $full),
		];
	}//end variants()
}//end class
