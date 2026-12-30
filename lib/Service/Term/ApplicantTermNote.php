<?php

/**
 * Dossiq applicant term note.
 *
 * What the applicant is told about the term of their case, as two case
 * fields the portal reads: `termNote`, one sentence, and
 * `legalDecisionDate`, the day the decision is due. Works for any case
 * type. It computes no date: the deadline is the term engine's, the pause is
 * the open request for completion the case already carries
 * (`waitingOnApplicant`), and the extension is the lifecycle journal's
 * last `extend` entry with the case type's own extension period.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Term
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-applicant-reads-the-decision-date-and-the-state-of-the-term-req-wds-002
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Term;

use DateInterval;
use OCA\Dossiq\Kernel\Contracts\ApplicantTermNoteInterface;
use OCA\Dossiq\Service\Support\ReadableDay;
use Throwable;
use Override;

/**
 * The sentence and the date an applicant reads about the term of a case.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-applicant-reads-the-decision-date-and-the-state-of-the-term-req-wds-002
 */
class ApplicantTermNote implements ApplicantTermNoteInterface {

	/**
	 * The case field that holds the sentence.
	 *
	 * @var string
	 */
	public const NOTE_FIELD = 'termNote';

	/**
	 * The case field that holds the day the decision is due.
	 *
	 * @var string
	 */
	public const DATE_FIELD = 'legalDecisionDate';

	/**
	 * The longest sentence the case schema keeps.
	 *
	 * @var int
	 */
	public const MAX_LENGTH = 200;

	/**
	 * The words of the sentences, per language the applicant may read.
	 *
	 * Dutch is the case's own `termNote`; the others travel beside it in the
	 * case's `portalTranslations`, so a portal read in English says the same
	 * thing in English. A reason the handler typed stays in the words it was
	 * typed in.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private const WORDS = [
		'nl' => [
			'still'        => 'De termijn staat stil. Hij loopt weer zodra wij uw antwoord hebben.',
			'stillSince'   => 'De termijn staat stil sinds %s. Hij loopt weer zodra wij uw antwoord hebben.',
			'extended'     => 'Wij hebben de termijn verlengd.',
			'extendedBy'   => 'Wij hebben de termijn met %s verlengd.',
			'reason'       => ' De reden: %s',
			'numbers'      => [
				1 => 'een', 2 => 'twee', 3 => 'drie', 4 => 'vier', 5 => 'vijf', 6 => 'zes',
				7 => 'zeven', 8 => 'acht', 9 => 'negen', 10 => 'tien', 11 => 'elf', 12 => 'twaalf',
			],
			'units'        => ['y' => ['jaar', 'jaar'], 'm' => ['maand', 'maanden'], 'd' => ['dag', 'dagen'], 'w' => ['week', 'weken']],
			'months'       => ReadableDay::MONTHS_NL,
		],
		'en' => [
			'still'        => 'The term is on hold. It runs again once we have your answer.',
			'stillSince'   => 'The term is on hold since %s. It runs again once we have your answer.',
			'extended'     => 'We extended the term.',
			'extendedBy'   => 'We extended the term by %s.',
			'reason'       => ' The reason: %s',
			'numbers'      => [
				1 => 'one', 2 => 'two', 3 => 'three', 4 => 'four', 5 => 'five', 6 => 'six',
				7 => 'seven', 8 => 'eight', 9 => 'nine', 10 => 'ten', 11 => 'eleven', 12 => 'twelve',
			],
			'units'        => ['y' => ['year', 'years'], 'm' => ['month', 'months'], 'd' => ['day', 'days'], 'w' => ['week', 'weeks']],
			'months'       => [
				'January', 'February', 'March', 'April', 'May', 'June',
				'July', 'August', 'September', 'October', 'November', 'December',
			],
		],
	];

	/**
	 * The languages besides Dutch the note is also written in.
	 *
	 * @var array<int, string>
	 */
	public const OTHER_LANGUAGES = ['en'];

	/**
	 * The two fields for a case as it is about to be saved.
	 *
	 * While a request for completion is open the term stands still: the
	 * sentence says since when, and no date is given, because none is known
	 * until the term runs again. After an extension the sentence carries the
	 * period and the reason. Otherwise the sentence is empty.
	 *
	 * @param array<string, mixed>     $case            The case being saved.
	 * @param string                   $deadline        The case deadline of this save, as the term engine keeps it.
	 * @param callable(string): string $extensionPeriod Answers the ISO 8601 extension period of a case type id.
	 *
	 * @return array{termNote: string, legalDecisionDate: string|null} The two fields.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-applicant-reads-the-decision-date-and-the-state-of-the-term-req-wds-002
	 */
	#[Override]
	public function fieldsFor(array $case, string $deadline, callable $extensionPeriod): array {
		$date = substr(trim($deadline), 0, 10);
		if ($date === '') {
			$date = null;
		}

		if (($case['waitingOnApplicant'] ?? false) === true) {
			$date = null;
		}

		return [
			self::NOTE_FIELD => $this->noteIn(case: $case, extensionPeriod: $extensionPeriod, language: 'nl'),
			self::DATE_FIELD => $date,
		];
	}//end fieldsFor()

	/**
	 * The sentence about the term in one language: why it stands still, or
	 * that it was extended, or '' when there is nothing to say.
	 *
	 * @param array<string, mixed>     $case            The case being saved.
	 * @param callable(string): string $extensionPeriod Answers the ISO 8601 extension period of a case type id.
	 * @param string                   $language        `nl` or one of {@see self::OTHER_LANGUAGES}; anything else reads Dutch.
	 *
	 * @return string The sentence, or ''.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-applicant-reads-the-decision-date-and-the-state-of-the-term-req-wds-002
	 */
	#[Override]
	public function noteIn(array $case, callable $extensionPeriod, string $language): string {
		$words = (self::WORDS[$language] ?? self::WORDS['nl']);
		if (($case['waitingOnApplicant'] ?? false) === true) {
			return $this->standingStill(since: (string)($case['waitingOnApplicantSince'] ?? ''), words: $words);
		}

		$reason = $this->extensionReason(case: $case);
		if ($reason === null) {
			return '';
		}

		$period = $this->periodInWords(period: (string)$extensionPeriod((string)($case['caseType'] ?? '')), words: $words);

		return $this->extended(period: $period, reason: $reason, words: $words);
	}//end noteIn()

	/**
	 * The sentence while the term stands still.
	 *
	 * @param string               $since When the open request was sent.
	 * @param array<string, mixed> $words The words of the language.
	 *
	 * @return string The sentence.
	 */
	private function standingStill(string $since, array $words): string {
		$day = $this->dayInWords(moment: $since, months: $words['months']);
		if ($day === '') {
			return $words['still'];
		}

		return sprintf($words['stillSince'], $day);
	}//end standingStill()

	/**
	 * The sentence after an extension, cut to what the schema keeps.
	 *
	 * @param string               $period The period in words, empty when the case type states none readable.
	 * @param string               $reason The reason the handler gave.
	 * @param array<string, mixed> $words  The words of the language.
	 *
	 * @return string The sentence.
	 */
	private function extended(string $period, string $reason, array $words): string {
		$sentence = $words['extended'];
		if ($period !== '') {
			$sentence = sprintf($words['extendedBy'], $period);
		}

		if ($reason !== '') {
			$sentence .= sprintf($words['reason'], $reason);
		}

		if (mb_strlen($sentence) > self::MAX_LENGTH) {
			$sentence = rtrim(mb_substr($sentence, 0, (self::MAX_LENGTH - 1))) . '…';
		}

		return $sentence;
	}//end extended()

	/**
	 * The reason of the last extension, or null when the term was never extended.
	 *
	 * Read off the lifecycle journal the case carries (`activity`), where the
	 * extend act writes it in the same save as the count.
	 *
	 * @param array<string, mixed> $case The case being saved.
	 *
	 * @return string|null The reason, possibly empty, or null without an extension.
	 */
	private function extensionReason(array $case): ?string {
		if ((int)($case['extensionCount'] ?? 0) < 1) {
			return null;
		}

		return self::lastExtendReason(journal: self::journalOf(case: $case));
	}//end extensionReason()

	/**
	 * The case's lifecycle journal, decoded when stored as JSON.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return mixed The journal; anything but an array means none.
	 */
	private static function journalOf(array $case): mixed {
		$journal = ($case['activity'] ?? '');
		if (is_array($journal) === false) {
			return json_decode((string)$journal, true);
		}

		return $journal;
	}//end journalOf()

	/**
	 * The reason of the newest extend entry in a journal, or '' without one.
	 *
	 * @param mixed $journal The journal.
	 *
	 * @return string
	 */
	private static function lastExtendReason(mixed $journal): string {
		if (is_array($journal) === false) {
			return '';
		}

		foreach (array_reverse($journal) as $entry) {
			if (is_array($entry) === true && (string)($entry['type'] ?? '') === 'extend') {
				return trim((string)($entry['reason'] ?? ''));
			}
		}

		return '';
	}//end lastExtendReason()

	/**
	 * A moment as a day in words, "6 oktober 2026" or "6 October 2026", or the empty string.
	 *
	 * Dutch month names, because the applicant reads Dutch and a server's
	 * locale is not the applicant's.
	 *
	 * @param string             $moment An ISO 8601 date or date-time.
	 * @param array<int, string> $months The month names of the language.
	 *
	 * @return string The day in words.
	 */
	private function dayInWords(string $moment, array $months = ReadableDay::MONTHS_NL): string {
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', trim($moment), $parts) !== 1) {
			return '';
		}

		$month = ($months[((int)$parts[2] - 1)] ?? '');
		if ($month === '' || (int)$parts[3] < 1 || (int)$parts[3] > 31) {
			return '';
		}

		return (int)$parts[3] . ' ' . $month . ' ' . $parts[1];
	}//end dayInWords()

	/**
	 * An ISO 8601 period in words: "twee weken", "een maand", "10 dagen" (or "two weeks").
	 *
	 * Whole weeks read as weeks, because that is how a term is told. A
	 * period that mixes units, or cannot be read, answers the empty string
	 * and the sentence then names no period.
	 *
	 * @param string               $period The case type's extension period, for example `P14D`.
	 * @param array<string, mixed> $words  The words of the language.
	 *
	 * @return string The period in words, or the empty string.
	 */
	private function periodInWords(string $period, array $words): string {
		try {
			$single = self::singleUnit(interval: new DateInterval(trim($period)));
		} catch (Throwable) {
			return '';
		}

		if ($single === null) {
			return '';
		}

		[$unit, $count] = $single;
		// Index 0 is the singular, 1 the plural.
		$name = $words['units'][$unit][(int)($count !== 1)];

		return ($words['numbers'][$count] ?? (string)$count) . ' ' . $name;
	}//end periodInWords()

	/**
	 * The one unit and count an ISO period stands for, whole weeks as `w`.
	 *
	 * @param DateInterval $interval The period, for example `P14D`.
	 *
	 * @return array{0: string, 1: int}|null The unit (`y`, `m`, `w` or `d`) and count; null when the period is not a single unit.
	 */
	private static function singleUnit(DateInterval $interval): ?array {
		$parts = array_filter(['y' => $interval->y, 'm' => $interval->m, 'd' => $interval->d]);
		if (count($parts) !== 1 || ($interval->h + $interval->i + $interval->s) !== 0) {
			return null;
		}

		return self::inWeeks(unit: (string)array_key_first($parts), count: (int)reset($parts));
	}//end singleUnit()

	/**
	 * Whole weeks count as weeks: 14 days is 2 `w`.
	 *
	 * @param string $unit  The unit, `y`, `m` or `d`.
	 * @param int    $count The count.
	 *
	 * @return array{0: string, 1: int} The unit and count.
	 */
	private static function inWeeks(string $unit, int $count): array {
		if ($unit === 'd' && ($count % 7) === 0) {
			return ['w', intdiv($count, 7)];
		}

		return [$unit, $count];
	}//end inWeeks()
}//end class
