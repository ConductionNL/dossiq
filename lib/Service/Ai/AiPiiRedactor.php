<?php

/**
 * Dossiq AI PII redactor.
 *
 * The single definition of what counts as deterministically-detectable PII in
 * free text (BSN, IBAN, Dutch phone number, postcode) and the two things
 * dossiq does with it: scrub it out of a prompt before the prompt leaves the
 * app, and report its exact character spans so a human can review them.
 *
 * Split out of {@see \OCA\Dossiq\Service\AiService} so the pattern set and both
 * of its consumers sit in one small class — the two can never drift apart on
 * WHICH patterns count as PII.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Ai
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-07-16-woo-llm-anonymisation/tasks.md#task-1-1
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Ai;

use RuntimeException;

/**
 * Detects and scrubs deterministically-detectable PII.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-07-16-woo-llm-anonymisation/tasks.md#task-1-1
 */
class AiPiiRedactor {
	/**
	 * Regex patterns for PII detection and stripping.
	 *
	 * @var array<string, string>
	 */
	private const PII_PATTERNS = [
		'bsn' => '/\b\d{9}\b/',
		'iban' => '/\b[A-Z]{2}\d{2}[A-Z0-9]{4}\d{7}([A-Z0-9]?){0,16}\b/',
		'phone' => '/\b(0\d{9}|\+31\d{9})\b/',
		'postcode' => '/\b\d{4}\s?[A-Z]{2}\b/',
	];

	/**
	 * Deterministically detect PII spans in free text.
	 *
	 * Returns character (not byte) offsets rather than scrubbing, the same
	 * convention hermiq's detect-pii uses, so callers (e.g.
	 * `DisclosureAnonymisationAssistService`) can present the exact matched ranges for
	 * human review and treat them as an immutable "rules floor" that an
	 * LLM-assisted proposal is layered on top of, never allowed to remove
	 * (woo-llm-anonymisation design.md).
	 *
	 * Pure — no I/O, no config lookups.
	 *
	 * @param string $text The text to scan.
	 *
	 * @return array<int, array{start: int, end: int, category: string, text: string}>
	 *                                                                                 Spans sorted by `start`, ascending.
	 *
	 * @spec openspec/changes/archive/2026-07-16-woo-llm-anonymisation/tasks.md#task-1-1
	 * @spec openspec/changes/archive/2026-07-16-woo-llm-anonymisation/design.md
	 */
	public function detectSpans(string $text): array {
		$spans = [];

		foreach (self::PII_PATTERNS as $category => $pattern) {
			$matches = [];
			if (preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE) === false) {
				continue;
			}

			foreach ($matches[0] as $match) {
				[$matchedText, $byteOffset] = $match;
				// PCRE reports byte offsets; hermiq's detect-pii and the review UI
				// count characters, so convert here (dossiq#1295).
				$start   = mb_strlen(substr($text, 0, $byteOffset), 'UTF-8');
				$spans[] = [
					'start' => $start,
					'end' => ($start + mb_strlen($matchedText, 'UTF-8')),
					'category' => $category,
					'text' => $matchedText,
				];
			}
		}

		usort($spans, static fn (array $a, array $b): int => ($a['start'] <=> $b['start']));

		return $spans;
	}//end detectSpans()

	/**
	 * Replace every PII occurrence in a prompt with a category placeholder.
	 *
	 * Reads the SAME pattern set {@see self::detectSpans()} reports on, so a
	 * span that is reported for review is also a span that gets scrubbed.
	 *
	 * @param string $prompt The prompt text.
	 *
	 * @return string The prompt with PII replaced.
	 *
	 * @spec openspec/changes/archive/2026-07-16-woo-llm-anonymisation/tasks.md#task-1-1
	 */
	public function strip(string $prompt): string {
		foreach (self::PII_PATTERNS as $type => $pattern) {
			$stripped = preg_replace($pattern, '[' . strtoupper($type) . '_REMOVED]', $prompt);
			// A pattern that fails must not hand on the unredacted prompt.
			if ($stripped === null) {
				throw new RuntimeException('The prompt could not be redacted.');
			}

			$prompt = $stripped;
		}

		return $prompt;
	}//end strip()
}//end class
