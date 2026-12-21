<?php

/**
 * Dossiq Out of Office Filter
 *
 * An afwezigheidsbericht is the one auto-reply that often forgets to say it is
 * one, because a person wrote the text. So this filter reads the headers the
 * out-of-office responders do set, and the subject as a last resort, in both
 * languages the app ships.
 *
 * It is deliberately the filter AFTER the general auto-reply one: a message
 * that already declared itself automatic should be recorded under that name,
 * because a handler reading the log wants the strongest evidence named, not the
 * most specific guess.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Email\Filters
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
 * @spec openspec/specs/inbound-mail-filters/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Email\Filters;

use OCA\Dossiq\Service\Email\InboundMessage;
use Override;

/**
 * Refuses an out-of-office answer.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 */
class OutOfOfficeFilter implements InboundMailFilter {

	/**
	 * The name the intake log records.
	 */
	public const NAME = 'out-of-office';

	/**
	 * Subject openings an out-of-office responder writes.
	 *
	 * Matched at the START of the subject only. A bezwaar whose text mentions
	 * an afwezigheidsbericht is still a bezwaar, and a substring match
	 * anywhere in the line would have refused it.
	 *
	 * @var string[]
	 */
	private const SUBJECT_OPENINGS = [
		'out of office',
		'out-of-office',
		'automatic reply',
		'automatische beantwoording',
		'automatisch antwoord',
		'afwezigheidsbericht',
		'afwezig:',
		'niet aanwezig:',
	];

	/**
	 * The name the intake log records.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	#[Override]
	public function name(): string {
		return self::NAME;
	}//end name()

	/**
	 * Where this filter sits in the declared order.
	 *
	 * @return integer The order.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	#[Override]
	public function order(): int {
		return 40;
	}//end order()

	/**
	 * Whether this is somebody's absence notice.
	 *
	 * @param InboundMessage $message The message.
	 *
	 * @return FilterVerdict Reject when it is, pass otherwise.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	#[Override]
	public function decide(InboundMessage $message): FilterVerdict {
		if ($message->hasHeader(name: 'x-ms-exchange-inbox-rules-loop') === true) {
			return new FilterVerdict(
				outcome: FilterOutcome::REJECT,
				filterName: self::NAME,
				reason: 'The message carries the Exchange out-of-office loop header.'
			);
		}

		$subject = strtolower(trim($message->subject));
		$subject = preg_replace('/^((re|fw|fwd|aw|antw)\s*:\s*)+/i', '', $subject);
		if (is_string($subject) === false) {
			return new FilterVerdict(outcome: FilterOutcome::PASS, filterName: self::NAME);
		}

		return $this->subjectVerdict(subject: $subject);
	}//end decide()

	/**
	 * Reject a subject that opens like an absence notice, pass any other.
	 *
	 * @param string $subject The lower-cased subject without reply or forward prefixes.
	 *
	 * @return FilterVerdict The verdict.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function subjectVerdict(string $subject): FilterVerdict {
		foreach (self::SUBJECT_OPENINGS as $opening) {
			if (str_starts_with($subject, $opening) === true) {
				return new FilterVerdict(
					outcome: FilterOutcome::REJECT,
					filterName: self::NAME,
					reason: 'The subject opens with "' . $opening . '", which is an absence notice.'
				);
			}
		}

		return new FilterVerdict(outcome: FilterOutcome::PASS, filterName: self::NAME);
	}//end subjectVerdict()
}//end class
