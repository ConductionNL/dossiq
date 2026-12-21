<?php

/**
 * Dossiq term letters.
 *
 * The eight messages a term notification can be: the acknowledgement, the
 * extension, the ingebrekestelling receipt, the dwangsom payment, the request
 * for missing information and its reminder, the doorzending and the
 * niet-ontvankelijk. Each is rendered into a subject and a body over the term
 * instance and whatever context the caller resolved.
 *
 * 🔴 NOT RUN THROUGH `IL10N`. `IL10N` serves the interface language of the
 * signed-in reader, and the reader here is a citizen with no Nextcloud
 * session. The declared language on the context is the one that decides.
 *
 * THE WORDING IS NOT HERE. It lives in `noticeTemplate` rows
 * ({@see NoticeTemplates}, shipped in register.d/67-term-notices.json) so an
 * administrator changes a sentence without a deploy. This class decides which
 * rows a letter is made of and computes the values (dates, the amount, the
 * list of items); a row in the declared language wins, else the Dutch one.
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
 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-08-burger-notifications/tasks.md
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/tasks.md#5-term-notices-as-templates-d5
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Term;

use OCA\Dossiq\Service\Support\LetterDays;
use OCA\Dossiq\Service\Term\NoticeTemplates;
use OCA\Dossiq\Service\Term\TermLetter;

/**
 * Writes every term notification from its notice templates.
 *
 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-08-burger-notifications/tasks.md
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/tasks.md#5-term-notices-as-templates-d5
 */
class TermLetters {

	/**
	 * The notice templates, by key and language.
	 *
	 * @var NoticeTemplates
	 */
	private readonly NoticeTemplates $templates;

	/**
	 * Constructor.
	 *
	 * @param NoticeTemplates|null $templates The wording; null reads the shipped rows only.
	 */
	public function __construct(?NoticeTemplates $templates = null) {
		$this->templates = ($templates ?? new NoticeTemplates());
	}//end __construct()

	/**
	 * Render a letter type into a payload with subject + body.
	 *
	 * @param string $type Template type.
	 * @param array<string, mixed> $instance TermijnInstance (may be empty).
	 * @param array<string, mixed> $context Extra context.
	 *
	 * @return array{subject:string, body:string, locale:string}
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-08-burger-notifications/tasks.md
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-requester-letter-names-the-case-by-its-number
	 */
	public function render(string $type, array $instance, array $context): array {
		$locale = (string)($context['locale'] ?? 'nl');
		// 🔴 THE TERM'S CASE LINK IS A UUID, NOT A KENMERK. A term instance points
		// at its case by id, so reading it first put "Ontvangstbevestiging zaak
		// cecc92cc-..." in a resident's inbox while the case carried 2026-0117.
		// The caller's `case` is the number read from the case itself; the term's
		// link is the fallback for a caller that knows nothing else.
		$case = self::referenceOf(instance: $instance, context: $context);
		$days = new LetterDays(language: $locale);
		$end = $days->shown(value: (string)($instance['endDateCurrent'] ?? ($context['endDate'] ?? '–')));

		$letter = new TermLetter(reference: $case, end: $end, locale: $locale, context: $context);
		$writers = $this->letterWriters();
		$rendered = ['subject' => '', 'body' => ''];
		if (isset($writers[$type]) === true) {
			$rendered = $writers[$type]($letter);
		}

		return ['subject' => $rendered['subject'], 'body' => $rendered['body'], 'locale' => $locale];
	}//end render()

	/**
	 * The case reference a letter names: the caller's number, else the term's link, else a dash.
	 *
	 * @param array<string, mixed> $instance TermijnInstance (may be empty).
	 * @param array<string, mixed> $context  Extra context.
	 *
	 * @return string The reference.
	 */
	private static function referenceOf(array $instance, array $context): string {
		$named = array_values(
			array_filter(
				[trim((string)($context['case'] ?? '')), trim((string)($instance['case'] ?? ''))],
				static fn (string $value): bool => ($value !== '')
			)
		);

		return ($named[0] ?? '–');
	}//end referenceOf()

	/**
	 * What writes each letter type; a type not listed renders empty.
	 *
	 * @return array<string, callable(TermLetter): array{subject: string, body: string}> The writers, by type.
	 */
	private function letterWriters(): array {
		return [
			'ontvangstbevestiging' => fn (TermLetter $letter): array => $this->acknowledgement(letter: $letter),
			'extension' => fn (TermLetter $letter): array => $this->extension(letter: $letter),
			'ingebrekestelling-receipt' => fn (TermLetter $letter): array => $this->noticeOfDefaultReceipt(letter: $letter),
			'hersteltermijn-request' => fn (TermLetter $letter): array => $this->informationRequest(letter: $letter),
			'hersteltermijn-reminder' => fn (TermLetter $letter): array => $this->informationReminder(letter: $letter),
			'doorzending' => fn (TermLetter $letter): array => $this->doorzending(letter: $letter),
			'niet-ontvankelijk' => fn (TermLetter $letter): array => $this->inadmissible(letter: $letter),
			'dwangsom-payment' => fn (TermLetter $letter): array => $this->penaltyPayment(letter: $letter),
			'status-changed' => fn (TermLetter $letter): array => $this->statusChanged(letter: $letter),
			'decision-made' => fn (TermLetter $letter): array => $this->decisionMade(letter: $letter),
		];
	}//end letterWriters()

	/**
	 * A whole letter: its row's subject and body with the values filled in.
	 *
	 * Filled in one pass, so a value that itself contains `{reference}` (a
	 * resident's own words in a reason) is never filled a second time.
	 *
	 * @param string                $key    The letter's key.
	 * @param string                $locale The declared language.
	 * @param array<string, string> $values The placeholder values, by name.
	 *
	 * @return array{subject: string, body: string} The letter; empty when no row exists.
	 */
	private function letter(string $key, string $locale, array $values): array {
		$row = ($this->templates->find(key: $key, language: $locale) ?? ['subject' => '', 'body' => '']);
		$fill = [];
		foreach ($values as $name => $value) {
			$fill['{' . $name . '}'] = $value;
		}

		return ['subject' => strtr($row['subject'], $fill), 'body' => strtr($row['body'], $fill)];
	}//end letter()

	/**
	 * A part of a letter with its values filled in, or '' when it does not apply.
	 *
	 * @param bool                  $applies Whether the letter includes this part.
	 * @param string                $key     The part's key.
	 * @param string                $locale  The declared language.
	 * @param array<string, string> $values  The placeholder values, by name.
	 *
	 * @return string The part.
	 */
	private function part(bool $applies, string $key, string $locale, array $values=[]): string {
		if ($applies === false) {
			return '';
		}

		return $this->letter(key: $key, locale: $locale, values: $values)['body'];
	}//end part()

	/**
	 * The receipt of a notice of default, Awb 4:17.
	 *
	 * This letter's wording exists in Dutch only, so its date is Dutch
	 * whatever the case type declared: an English date in a Dutch body
	 * reads as a mistake, not as a courtesy.
	 *
	 * @param TermLetter $letter The case and the render context: `graceEnd`.
	 *
	 * @return array{subject: string, body: string}
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-08-burger-notifications/tasks.md
	 */
	private function noticeOfDefaultReceipt(TermLetter $letter): array {
		$graceEnd = (new LetterDays(language: 'nl'))->shown(value: (string)($letter->context['graceEnd'] ?? '–'));

		return $this->letter(
			key: 'ingebrekestelling-receipt',
			locale: $letter->locale,
			values: ['reference' => $letter->reference, 'graceEnd' => $graceEnd]
		);
	}//end noticeOfDefaultReceipt()

	/**
	 * The payment of a penalty for a late decision.
	 *
	 * @param TermLetter $letter The case and the render context: `bedragCents`, `betalingsreferentie`.
	 *
	 * @return array{subject: string, body: string}
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-08-burger-notifications/tasks.md
	 */
	private function penaltyPayment(TermLetter $letter): array {
		$amountCents = (int)($letter->context['bedragCents'] ?? 0);

		return $this->letter(
			key: 'dwangsom-payment',
			locale: $letter->locale,
			values: [
				'reference' => $letter->reference,
				'amount' => number_format($amountCents / 100, 2, ',', '.'),
				'paymentReference' => (string)($letter->context['betalingsreferentie'] ?? '–'),
			]
		);
	}//end penaltyPayment()

	/**
	 * The extension of the term, Woo art. 4.4 lid 2.
	 *
	 * It names the new end date and the reason, because the law asks that the
	 * requester is told why, not only that the term moved (REQ-WRN-005).
	 *
	 * @param TermLetter $letter The case, the end date, the language and the render context.
	 *
	 * @return array{subject: string, body: string}
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-an-extension-reaches-the-requester-with-its-reason-req-wrn-005
	 */
	private function extension(TermLetter $letter): array {
		// Dutch wording only, so a Dutch date, as in the ingebrekestelling receipt.
		$newEnd = (new LetterDays(language: 'nl'))->shown(value: (string)($letter->context['newEinddatum'] ?? $letter->end));
		$reason = rtrim(trim((string)($letter->context['reason'] ?? '')), '.');

		return $this->letter(
			key: 'extension',
			locale: $letter->locale,
			values: [
				'reference' => $letter->reference,
				'newEnd' => $newEnd,
				'reasonLine' => $this->part(applies: $reason !== '', key: 'extension.reason', locale: $letter->locale, values: ['reason' => $reason]),
			]
		);
	}//end extension()

	/**
	 * The request for missing information, Awb 4:5.
	 *
	 * It names what is missing and the date by which it has to arrive, because
	 * a request that says only "your application is incomplete" makes the
	 * applicant guess, and a guess is a second incomplete application.
	 *
	 * @param TermLetter $letter The case, the end date, the language and the render context.
	 *
	 * @return array{subject:string, body:string} The rendered message.
	 *
	 * @spec openspec/specs/termijn-pause-extension/spec.md
	 */
	private function informationRequest(TermLetter $letter): array {
		$items = array_values(array_filter(array_map('strval', (array)($letter->context['items'] ?? []))));
		$list = '';
		foreach ($items as $item) {
			$list .= '- ' . $item . "\n";
		}//end foreach

		return $this->letter(
			key: 'hersteltermijn-request',
			locale: $letter->locale,
			values: ['reference' => $letter->reference, 'itemList' => $list, 'due' => self::pauseDue(letter: $letter)]
		);
	}//end informationRequest()

	/**
	 * The reminder that the request is still open, Awb 4:5.
	 *
	 * IT IS A REMINDER, NOT A SECOND REQUEST. The applicant already got the
	 * list and the date; repeating the whole letter reads as a new demand and
	 * makes people send everything twice. So it names the case, the day, and
	 * the words the case type declared for this reason, and nothing else.
	 *
	 * @param TermLetter $letter The case, the end date, the language and the render context.
	 *
	 * @return array{subject:string, body:string} The rendered message.
	 *
	 * @spec openspec/specs/termijn-pause-extension/spec.md
	 */
	private function informationReminder(TermLetter $letter): array {
		$declared = trim((string)($letter->context['chaseText'] ?? ''));
		$chaseLine = '';
		if ($declared !== '') {
			$chaseLine = $declared . "\n";
		}

		return $this->letter(
			key: 'hersteltermijn-reminder',
			locale: $letter->locale,
			values: ['reference' => $letter->reference, 'chaseLine' => $chaseLine, 'due' => self::pauseDue(letter: $letter)]
		);
	}//end informationReminder()

	/**
	 * The date the asked-for information is needed by, in the letter's language.
	 *
	 * @param TermLetter $letter The letter, for `pauseDeadline` and its language.
	 *
	 * @return string The date as shown.
	 */
	private static function pauseDue(TermLetter $letter): string {
		return (new LetterDays(language: $letter->locale))->shown(value: (string)($letter->context['pauseDeadline'] ?? '-'));
	}//end pauseDue()

	/**
	 * The acknowledgement of receipt, Awb 4:3a.
	 *
	 * It names the kenmerk, what was received, the statutory term and the date
	 * it ends, how to follow the case and who to contact. A case type with no
	 * beslistermijn still confirms receipt and says that no statutory term
	 * applies, because "we have it" is the duty and the deadline is not.
	 *
	 * A case type that withholds content gets the Berichtenbox pattern: a
	 * message is waiting, the content stays in the portal.
	 *
	 * @param TermLetter $letter The case, the end date, the language and the render context.
	 *
	 * @return array{subject:string, body:string} The rendered message.
	 *
	 * @spec openspec/specs/burger-notifications/spec.md
	 */
	private function acknowledgement(TermLetter $letter): array {
		if (($letter->context['contentWithheld'] ?? false) === true) {
			return $this->letter(key: 'ontvangstbevestiging.withheld', locale: $letter->locale, values: []);
		}

		return $this->letter(key: 'ontvangstbevestiging', locale: $letter->locale, values: $this->acknowledgementValues(letter: $letter));
	}//end acknowledgement()

	/**
	 * The values the acknowledgement fills in: the reference, the subject, the term and the contact lines.
	 *
	 * @param TermLetter $letter The case, the end date, the language and the render context.
	 *
	 * @return array<string, string>
	 */
	private function acknowledgementValues(TermLetter $letter): array {
		$locale = $letter->locale;
		$subject = $letter->text(key: 'subject');
		$contact = $letter->text(key: 'contact');
		return [
			'reference' => $letter->reference,
			'subjectPhrase' => $this->part(applies: $subject !== '', key: 'ontvangstbevestiging.subject', locale: $locale, values: ['subject' => $subject]),
			'termStartLines' => $this->termStartLines(context: $letter->context, locale: $locale),
			'termLine' => $this->termLine(letter: $letter),
			'contactLine' => $this->part(applies: $contact !== '', key: 'ontvangstbevestiging.contact', locale: $locale, values: ['contact' => $contact]),
		];
	}//end acknowledgementValues()

	/**
	 * The acknowledgement's line on the statutory term: its end date, or that none applies.
	 *
	 * @param TermLetter $letter The letter being written.
	 *
	 * @return string The line.
	 *
	 * @spec openspec/specs/burger-notifications/spec.md
	 */
	private function termLine(TermLetter $letter): string {
		// The end date IS the test for a statutory term: a separate flag could
		// say "no statutory period applies" beside the date itself.
		$hasTerm = ($letter->end !== '' && $letter->end !== '–');

		return $this->part(applies: $hasTerm, key: 'ontvangstbevestiging.term', locale: $letter->locale, values: ['end' => $letter->end])
			. $this->part(applies: $hasTerm === false, key: 'ontvangstbevestiging.no-term', locale: $letter->locale);
	}//end termLine()

	/**
	 * When the request arrived, and when its clock started.
	 *
	 * 🔴 THE EXPLANATION APPEARS ONLY WHEN IT IS NEEDED (D-4). A request filed
	 * on a Tuesday morning gets three dates and no sentence, because there is
	 * nothing to explain: the clock started when they pressed send. A request
	 * filed on a Sunday gets the same three plus one sentence. An explanation
	 * on every confirmation teaches people to stop reading them, and then the
	 * one that mattered goes unread too.
	 *
	 * 🔴 AN UNSTAMPED CASE GETS NO LINES AT ALL, rather than a line saying the
	 * term starts today. The stamp is absent exactly when the working calendar
	 * could not be reached, and inventing a start there would put a date in
	 * front of a citizen that the term does not count from.
	 *
	 * The dates are written in the letter's language; a language without its
	 * own acknowledgement row reads Dutch sentences with Dutch dates.
	 *
	 * @param array<string, mixed> $context The render context.
	 * @param string               $locale  The declared language.
	 *
	 * @return string The lines, ending in a newline, or an empty string.
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-the-intake-confirmation-says-when-the-clock-starts-req-term-041
	 */
	private function termStartLines(array $context, string $locale): string {
		$dateLanguage = 'nl';
		if ($locale === 'en') {
			$dateLanguage = 'en';
		}

		$days = new LetterDays(language: $dateLanguage);
		$received = $days->day(value: (string)($context['receivedAt'] ?? ''));
		$starts = $days->day(value: (string)($context['termStartsAt'] ?? ''));
		if ($received === '' || $starts === '') {
			return '';
		}

		$outside = (($context['receivedOutsideWorkingHours'] ?? false) === true);

		return $this->part(applies: true, key: 'ontvangstbevestiging.term-start', locale: $locale, values: ['received' => $received, 'starts' => $starts])
			. $this->part(applies: $outside, key: 'ontvangstbevestiging.term-start-closed', locale: $locale);
	}//end termStartLines()

	/**
	 * The doorzending, Awb 2:3.
	 *
	 * The applicant is told two things and no more: their case moved, and who
	 * has it now. What they must NOT be told is that they have to do anything,
	 * because under Awb 2:3 they do not: sending it on is our duty, not theirs.
	 * A message that reads like a rejection sends people to the counter with a
	 * complaint about a case that is being handled.
	 *
	 * It carries no deadline. The receiving party owns the term from here, and
	 * quoting the term we were counting would be a promise made on somebody
	 * else's behalf.
	 *
	 * @param TermLetter $letter The case, the end date, the language and the render context.
	 *
	 * @return array{subject:string, body:string} The rendered message.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-doorzending-tells-the-applicant-where-the-case-went-req-hand-03
	 */
	private function doorzending(TermLetter $letter): array {
		$destination = trim((string)($letter->context['destination'] ?? ''));
		if ($destination === '') {
			$destination = $this->part(applies: true, key: 'doorzending.default-destination', locale: $letter->locale);
		}

		return $this->letter(
			key: 'doorzending',
			locale: $letter->locale,
			values: ['reference' => $letter->reference, 'destination' => $destination]
		);
	}//end doorzending()

	/**
	 * The letter saying the aanvraag was not taken into consideration.
	 *
	 * 🔴 IT SAYS WHY AND IT SAYS WHAT NOW. A niet-ontvankelijkverklaring is a
	 * besluit, so the applicant may object to it. A letter that only announces
	 * the verdict leaves them with no idea that they can, which is how a
	 * bezwaartermijn runs out on somebody who would have used it.
	 *
	 * @param TermLetter $letter The case, the end date, the language and the render context.
	 *
	 * @return array{subject:string, body:string} The rendered message.
	 *
	 * @spec openspec/specs/besluitvorming-leaf/spec.md
	 */
	private function inadmissible(TermLetter $letter): array {
		$reason = rtrim(trim((string)($letter->context['reason'] ?? '')), '.');
		if ($reason === '') {
			$reason = $this->part(applies: true, key: 'niet-ontvankelijk.default-reason', locale: $letter->locale);
		}

		return $this->letter(
			key: 'niet-ontvankelijk',
			locale: $letter->locale,
			values: ['reference' => $letter->reference, 'reason' => $reason]
		);
	}//end inadmissible()

	/**
	 * The instance text for a status change, sent when the case type declares
	 * the moment and has no template of its own on it.
	 *
	 * @param TermLetter $letter The case, the language and the render context: `subject`, `status`.
	 *
	 * @return array{subject:string, body:string} The rendered message.
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-declared-moment-without-a-case-type-template-gets-the-instance-text-req-ntx-002
	 */
	private function statusChanged(TermLetter $letter): array {
		$status = $letter->text(key: 'status');
		if ($status === '') {
			$status = '–';
		}

		return $this->letter(
			key: 'status-changed',
			locale: $letter->locale,
			values: [
				'reference' => $letter->reference,
				'subjectPhrase' => $this->subjectPhrase(letter: $letter),
				'status' => $status,
			]
		);
	}//end statusChanged()

	/**
	 * The instance text for a decision, sent when the case type declares
	 * case-decided and has no template of its own on decision-made.
	 *
	 * @param TermLetter $letter The case, the language and the render context: `subject`.
	 *
	 * @return array{subject:string, body:string} The rendered message.
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-declared-moment-without-a-case-type-template-gets-the-instance-text-req-ntx-002
	 */
	private function decisionMade(TermLetter $letter): array {
		return $this->letter(
			key: 'decision-made',
			locale: $letter->locale,
			values: ['reference' => $letter->reference, 'subjectPhrase' => $this->subjectPhrase(letter: $letter)]
		);
	}//end decisionMade()

	/**
	 * ' over <subject>' when the context names the case's subject, else ''.
	 *
	 * @param TermLetter $letter The letter.
	 *
	 * @return string The phrase.
	 */
	private function subjectPhrase(TermLetter $letter): string {
		$subject = $letter->text(key: 'subject');

		return $this->part(applies: $subject !== '', key: 'ontvangstbevestiging.subject', locale: $letter->locale, values: ['subject' => $subject]);
	}//end subjectPhrase()
}//end class
