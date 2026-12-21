<?php

/**
 * Dossiq: the mandate questions answered from the local matrix when decidiq is not installed.
 *
 * Decidiq stays optional (Ruben, 10 Dec 2026, same rule as committees on
 * 8 Dec): without it, the mandate questions `DecidiqMandates` and the
 * delegated-authority guard ask are answered from dossiq's own matrix
 * instead of refused. The matrix is read through the same projection the
 * copy to decidiq uses, so the fallback grants exactly what the copy would
 * write: a mandate narrowed by case type or confidentiality grants nothing,
 * and a holder is an account with a role assignment whose window is open.
 *
 * Answers have decidiq's shape (amounts in cents here, the caller's unit).
 * Null means the matrix could not be read; the caller keeps refusing then.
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

/**
 * Answers check, heldBy and holdersOf from the local mandate matrix.
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */
class LocalMandates {

	/**
	 * The delegations read this request, by day.
	 *
	 * @var array<string, array<int, array<string, mixed>>|null>
	 */
	private array $read = [];

	/**
	 * Constructor.
	 *
	 * @param MandateCopyToDecidiq $matrix Reads the local matrix as delegations.
	 */
	public function __construct(
		private readonly MandateCopyToDecidiq $matrix,
	) {
	}//end __construct()

	/**
	 * Whether the account may perform the act for the amount; null when the matrix cannot be read.
	 *
	 * @param string   $actor       The Nextcloud account.
	 * @param string   $act         The act key.
	 * @param int|null $amountCents The amount in euro cents, or null when the act has none.
	 *
	 * @return array{authorised: bool, allocation: string, reason: string}|null
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	public function check(string $actor, string $act, ?int $amountCents=null): ?array {
		$held = $this->delegationsOf(actor: $actor);
		if ($held === null) {
			return null;
		}

		$overCeiling = false;
		foreach (array_filter($held, static fn (array $delegation): bool => in_array($act, (array)($delegation['acts'] ?? []), true)) as $delegation) {
			if ($this->covers(delegation: $delegation, amountCents: $amountCents) === true) {
				return ['authorised' => true, 'allocation' => (string)($delegation['migratedFromObject'] ?? ''), 'reason' => ''];
			}

			$overCeiling = true;
		}

		return ['authorised' => false, 'allocation' => '', 'reason' => self::refusalReason(overCeiling: $overCeiling)];
	}//end check()

	/**
	 * Why no mandate authorises the act: one covered it but not the amount, or none covered it.
	 *
	 * @param bool $overCeiling Whether a mandate for the act was over its ceiling.
	 *
	 * @return string
	 */
	private static function refusalReason(bool $overCeiling): string {
		if ($overCeiling === true) {
			return 'over-ceiling';
		}

		return 'no-allocation';
	}//end refusalReason()

	/**
	 * The authorities an account holds today, ceilings in cents; null when the matrix cannot be read.
	 *
	 * @param string $actor The Nextcloud account.
	 *
	 * @return array<int, array<string, mixed>>|null Each: allocation, acts, ceilingCents, validTo, delegateGroup.
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	public function heldBy(string $actor): ?array {
		$held = $this->delegationsOf(actor: $actor);
		if ($held === null) {
			return null;
		}

		return array_map(fn (array $delegation): array => $this->heldEntry(delegation: $delegation), $held);
	}//end heldBy()

	/**
	 * One held mandate, in the shape decidiq answers it.
	 *
	 * @param array<string, mixed> $delegation The local delegation.
	 *
	 * @return array{allocation: string, acts: array<int, mixed>, ceilingCents: mixed, validTo: mixed, delegateGroup: null}
	 */
	private function heldEntry(array $delegation): array {
		return [
			'allocation'    => (string)($delegation['migratedFromObject'] ?? ''),
			'acts'          => array_values((array)($delegation['acts'] ?? [])),
			'ceilingCents'  => $this->ceilingCents(delegation: $delegation),
			'validTo'       => ($delegation['validTo'] ?? null),
			'delegateGroup' => null,
		];
	}//end heldEntry()

	/**
	 * The accounts that may perform the act for the amount; null when the matrix cannot be read.
	 *
	 * The local matrix names accounts through role assignments, never groups.
	 *
	 * @param string   $act         The act key.
	 * @param int|null $amountCents The amount in euro cents, or null when the act has none.
	 *
	 * @return array{users: array<int, string>, groups: array<int, string>}|null
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	public function holdersOf(string $act, ?int $amountCents=null): ?array {
		$all = $this->current();
		if ($all === null) {
			return null;
		}

		$users = [];
		foreach ($all as $delegation) {
			if (in_array($act, (array)($delegation['acts'] ?? []), true) === true
				&& $this->covers(delegation: $delegation, amountCents: $amountCents) === true
			) {
				$users[] = (string)($delegation['delegateUser'] ?? '');
			}
		}

		return ['users' => array_values(array_unique(array_filter($users))), 'groups' => []];
	}//end holdersOf()

	/**
	 * The account's delegations in force today, or null when the matrix cannot be read.
	 *
	 * @param string $actor The account.
	 *
	 * @return array<int, array<string, mixed>>|null
	 */
	private function delegationsOf(string $actor): ?array {
		$all = $this->current();
		if ($all === null) {
			return null;
		}

		$actor = trim($actor);
		if ($actor === '') {
			return [];
		}

		return array_values(
			array_filter($all, static fn (array $delegation): bool => (string)($delegation['delegateUser'] ?? '') === $actor)
		);
	}//end delegationsOf()

	/**
	 * Every delegation in force today (started, not ended), or null when the matrix cannot be read.
	 *
	 * @return array<int, array<string, mixed>>|null
	 */
	private function current(): ?array {
		$today = date('Y-m-d');
		if (array_key_exists($today, $this->read) === false) {
			$this->read[$today] = $this->matrix->localDelegations(today: $today);
		}

		$all = $this->read[$today];
		if ($all === null) {
			return null;
		}

		return self::inForce(delegations: $all, today: $today);
	}//end current()

	/**
	 * The delegations in force today: started, and not yet ended.
	 *
	 * @param array<int, array<string, mixed>> $delegations The local delegations.
	 * @param string                           $today       Today, Y-m-d.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function inForce(array $delegations, string $today): array {
		return array_values(
			array_filter(
				$delegations,
				static fn (array $delegation): bool => (string)($delegation['validFrom'] ?? '') <= $today
					&& (($delegation['validTo'] ?? null) === null || (string)$delegation['validTo'] >= $today)
			)
		);
	}//end inForce()

	/**
	 * Whether the delegation's ceiling covers the amount; no amount or no ceiling always does.
	 *
	 * @param array<string, mixed> $delegation  The delegation.
	 * @param int|null             $amountCents The amount in cents.
	 *
	 * @return bool
	 */
	private function covers(array $delegation, ?int $amountCents): bool {
		$ceiling = $this->ceilingCents(delegation: $delegation);

		return $amountCents === null || $ceiling === null || $amountCents <= $ceiling;
	}//end covers()

	/**
	 * The delegation's ceiling in cents, or null when it has none.
	 *
	 * @param array<string, mixed> $delegation The delegation (ceiling in euro, as decidiq holds it).
	 *
	 * @return int|null
	 */
	private function ceilingCents(array $delegation): ?int {
		$euro = ($delegation['financialCeiling'] ?? null);
		if (is_numeric($euro) === false) {
			return null;
		}

		return (int)round(((float)$euro) * 100.0);
	}//end ceilingCents()
}//end class
