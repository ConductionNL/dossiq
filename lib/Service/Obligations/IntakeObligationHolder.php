<?php

/**
 * Who may answer an obligation placed at intake.
 *
 * An entry is bound to the pseudonymous portal subject of its holder, or,
 * when the form named that person by e-mail, carries the digest of the
 * one-time code the portal mailed them. The first subject that answers with
 * the matching code becomes the holder (cosign-waits-on-the-case, Ruben
 * 3 Dec 2026 option a). The applicant never answers for themselves.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Obligations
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
 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-the-holder-settles-an-intake-obligation-from-the-portal
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Obligations;

/**
 * Decides whether a portal subject, with an optional code, is an entry's holder.
 *
 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-the-holder-settles-an-intake-obligation-from-the-portal
 */
class IntakeObligationHolder {

	/**
	 * The claim digest of a one-time code: the lower-case hex sha256 of the code
	 * upper-cased with everything but A-Z and 0-9 removed; '' for an empty code.
	 *
	 * @param string $code The code as typed or mailed, such as `7rq-k2m`.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-the-holder-settles-an-intake-obligation-from-the-portal
	 */
	public static function claimDigest(string $code): string {
		$bare = (string)preg_replace('/[^A-Z0-9]/', '', strtoupper($code));
		if ($bare === '') {
			return '';
		}

		return hash('sha256', $bare);
	}//end claimDigest()

	/**
	 * Why this subject may not answer this entry, or null when they may.
	 *
	 * Fail closed: the applicant (403 same_subject); an entry bound to another
	 * subject, code or not; an unbound entry without a digest, or with a code
	 * that does not match it (403 not_holder).
	 *
	 * @param array<string, mixed> $case       The case.
	 * @param array<string, mixed> $entry      The entry for the kind.
	 * @param string               $subjectRef The asserted portal subject, trimmed.
	 * @param string               $code       The code the subject brings, or ''.
	 *
	 * @return array{status: int, body: array<string, mixed>}|null
	 *
	 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-the-holder-settles-an-intake-obligation-from-the-portal
	 */
	public function refusal(array $case, array $entry, string $subjectRef, string $code): ?array {
		if (trim((string)($case['portalSubject'] ?? '')) === $subjectRef) {
			return ['status' => 403, 'body' => ['error' => 'same_subject']];
		}

		$holder = self::text(value: ($entry['holderSubject'] ?? ''));
		if ($holder !== '') {
			return $this->unless(allowed: hash_equals($holder, $subjectRef));
		}

		return $this->unless(allowed: $this->codeMatches(entry: $entry, code: $code));
	}//end refusal()

	/**
	 * Whether the code brought matches the digest an unbound entry carries.
	 *
	 * An entry without a digest, or an empty code, never matches.
	 *
	 * @param array<string, mixed> $entry The entry for the kind.
	 * @param string               $code  The code the subject brings, or ''.
	 *
	 * @return bool True when the code hashes to the entry's digest.
	 *
	 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-the-holder-settles-an-intake-obligation-from-the-portal
	 */
	private function codeMatches(array $entry, string $code): bool {
		$digest  = strtolower(self::text(value: ($entry['claimDigest'] ?? '')));
		$brought = self::claimDigest(code: $code);
		return $digest !== '' && $brought !== '' && hash_equals($digest, $brought) === true;
	}//end codeMatches()

	/**
	 * The entry fields an answer writes for its holder: an unbound entry is
	 * bound to the subject and its digest is spent; a bound one keeps its own.
	 *
	 * @param array<string, mixed> $entry      The entry for the kind.
	 * @param string               $subjectRef The asserted portal subject.
	 *
	 * @return array<string, string|null> A null value removes the field.
	 *
	 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-the-holder-settles-an-intake-obligation-from-the-portal
	 */
	public function bound(array $entry, string $subjectRef): array {
		if (self::text(value: ($entry['holderSubject'] ?? '')) !== '') {
			return [];
		}

		return ['holderSubject' => $subjectRef, 'claimDigest' => null];
	}//end bound()

	/**
	 * What the portal shows the holder before they answer.
	 *
	 * @param array<string, mixed> $case  The case.
	 * @param array<string, mixed> $entry The entry for the kind.
	 * @param string               $title What is awaited, when the entry names nothing itself.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-the-holder-settles-an-intake-obligation-from-the-portal
	 */
	public function view(array $case, array $entry, string $title): array {
		$own = self::text(value: ($entry['title'] ?? ''));
		if ($own !== '') {
			$title = $own;
		}

		return [
			'title' => $title,
			'holderName' => self::text(value: ($entry['holderName'] ?? '')),
			'dueAt' => self::text(value: ($entry['dueAt'] ?? '')),
			'request' => [
				'reference' => self::text(value: ($case['identifier'] ?? '')),
				'title' => self::text(value: ($case['title'] ?? '')),
				'description' => self::text(value: ($case['description'] ?? '')),
				'receivedAt' => self::text(value: ($case['startDate'] ?? '')),
			],
		];
	}//end view()

	/**
	 * The not-holder refusal unless the subject is allowed.
	 *
	 * @param bool $allowed Whether the subject may answer.
	 *
	 * @return array{status: int, body: array<string, mixed>}|null
	 */
	private function unless(bool $allowed): ?array {
		if ($allowed === true) {
			return null;
		}

		return ['status' => 403, 'body' => ['error' => 'not_holder']];
	}//end unless()

	/**
	 * A string field, trimmed; '' for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function text(mixed $value): string {
		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end text()
}//end class
