<?php

/**
 * Dossiq: records each mandate use a committed move made, in decidiq.
 *
 * The delegated-authority guard asks decidiq whether the actor may perform
 * the act; a guard is also evaluated only to offer a transition, so asking is
 * not using. A use exists once the move commits: then each guard that
 * confirmed an authority hands its use (actor, act, amount) to decidiq's
 * append-only use log, which writes it only when its own check still
 * authorises the act at that moment (decidiq REQ-DMR-013).
 *
 * A use decidiq does not record never undoes the move: the move was judged
 * by the guard, and the miss is logged at info naming the act.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Mandate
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
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Mandate;

use Psr\Log\LoggerInterface;

/**
 * Hands the confirmed mandate uses of a committed move to decidiq.
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */
class MandateUseRecorder {

	/**
	 * Constructor.
	 *
	 * @param DecidiqMandates $mandates Records a use in decidiq.
	 * @param LoggerInterface $logger   Notes a use decidiq did not record.
	 */
	public function __construct(
		private readonly DecidiqMandates $mandates,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record the uses the move's guards confirmed; answers how many decidiq wrote.
	 *
	 * @param string                           $caseId          The case that moved.
	 * @param array<int, array<string, mixed>> $evaluatedGuards The guard snapshots the move was judged on.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	public function recordConfirmed(string $caseId, array $evaluatedGuards): int {
		$recorded = 0;
		foreach ($evaluatedGuards as $snapshot) {
			$use = $this->confirmedUse(snapshot: $snapshot);
			if ($use === null) {
				continue;
			}

			if ($this->mandates->recordUse(actor: $use['actor'], act: $use['act'], caseId: $caseId, amountCents: $use['amountCents']) === true) {
				$recorded++;
				continue;
			}

			$this->logger->info('Dossiq: decidiq did not record a mandate use', ['app' => 'dossiq', 'caseId' => $caseId, 'act' => $use['act']]);
		}

		return $recorded;
	}//end recordConfirmed()

	/**
	 * The use a passed, confirmed guard carries, or null.
	 *
	 * @param mixed $snapshot One guard snapshot.
	 *
	 * @return array{actor: string, act: string, amountCents: int|null}|null
	 */
	private function confirmedUse(mixed $snapshot): ?array {
		if (is_array($snapshot) === false || ($snapshot['passed'] ?? false) !== true) {
			return null;
		}

		$details = (array)($snapshot['details'] ?? []);
		$use     = (array)($details['use'] ?? []);
		$actor   = trim((string)($use['actor'] ?? ''));
		$act     = trim((string)($use['act'] ?? ''));
		if (($details['authority'] ?? '') !== 'confirmed' || $actor === '' || $act === '') {
			return null;
		}

		return ['actor' => $actor, 'act' => $act, 'amountCents' => self::centsOf(use: $use)];
	}//end confirmedUse()

	/**
	 * The amount of a use in cents, when the guard read one.
	 *
	 * @param array<mixed> $use The use the guard confirmed.
	 *
	 * @return int|null
	 */
	private static function centsOf(array $use): ?int {
		$cents = ($use['amountCents'] ?? null);
		if (is_int($cents) === false) {
			return null;
		}

		return $cents;
	}//end centsOf()
}//end class
