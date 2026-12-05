<?php

/**
 * Dossiq TermNotExceededGuard
 *
 * A lifecycle guard that refuses a transition once the case's term of one
 * kind has run out and no extension moved it on. It is generic: which
 * transition it guards is configuration, named in a schema's
 * `x-openregister-lifecycle.transitions[*].requires`.
 *
 * OpenRegister's `requires` is one guard tag without arguments, so the kind
 * travels in the tag: `dossiq.termNotExceeded` guards the statutory term,
 * `dossiq.termNotExceeded.<kind>` any other kind ({@see LifecycleRegistrar}).
 *
 * @category Lifecycle
 * @package  OCA\Dossiq\Lifecycle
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
 * @spec openspec/changes/one-term-capability/specs/termijn-binding/spec.md#requirement-a-transition-can-refuse-once-a-term-ran-out-req-term-one-03
 */

declare(strict_types=1);

namespace OCA\Dossiq\Lifecycle;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\TermServiceInterface;
use OCA\Dossiq\Service\TermKind;
use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardInterface;
use OCP\IL10N;
use Override;

/**
 * Allows a transition while the case's term of one kind has not run out.
 *
 * @spec openspec/changes/one-term-capability/specs/termijn-binding/spec.md#requirement-a-transition-can-refuse-once-a-term-ran-out-req-term-one-03
 */
class TermNotExceededGuard implements LifecycleGuardInterface {
	/**
	 * The guard tag for the statutory term; `<TAG>.<kind>` for another kind.
	 */
	public const TAG = 'dossiq.termNotExceeded';

	/**
	 * Statuses of a term whose end date still counts.
	 *
	 * @var array<int, string>
	 */
	private const COUNTING = ['lopend', 'verlengd'];

	/**
	 * Constructor.
	 *
	 * @param TermServiceInterface $terms The case's term instances.
	 * @param IL10N                $l10n  Translates the refusal.
	 * @param string               $kind  Which term kind this guard reads.
	 */
	public function __construct(
		private readonly TermServiceInterface $terms,
		private readonly IL10N $l10n,
		private readonly string $kind = TermKind::STATUTORY,
	) {
	}//end __construct()

	/**
	 * Authorise (or deny) the transition.
	 *
	 * @param array<string, mixed> $object The object at its current state: a case, or a record whose `case` names one.
	 * @param string               $action The transition being applied.
	 * @param string               $userId The uid of the caller.
	 *
	 * @return GuardResult Deny when a term of this kind ran out and was not extended; allow otherwise.
	 *
	 * @spec openspec/changes/one-term-capability/specs/termijn-binding/spec.md#requirement-a-transition-can-refuse-once-a-term-ran-out-req-term-one-03
	 */
	#[Override]
	public function check(array $object, string $action, string $userId): GuardResult {
		$verdict = new GuardVerdict();
		$caseId = $this->caseOf(object: $object);
		if ($caseId === '') {
			// Nothing to read a term from: nothing to enforce.
			return $verdict->allow();
		}

		foreach ($this->terms->instancesForCase(caseId: $caseId) as $instance) {
			if ((new TermKind())->ofInstance($instance) === $this->kind && $this->ranOut(instance: $instance) === true) {
				return $verdict->deny(
					$this->l10n->t('The term of this case has run out. Record an extension or a suspension before you go on.')
				);
			}
		}

		return $verdict->allow();
	}//end check()

	/**
	 * The case the object belongs to: its `case` reference, else the object itself.
	 *
	 * @param array<string, mixed> $object The object.
	 *
	 * @return string The case id, or ''.
	 */
	private function caseOf(array $object): string {
		$case = ($object['case'] ?? null);
		if (is_array($case) === true) {
			$case = ($case['id'] ?? ($case['uuid'] ?? ''));
		}

		if (is_string($case) === true && trim($case) !== '') {
			return trim($case);
		}

		$self = ($object['id'] ?? ($object['uuid'] ?? ''));
		if (is_string($self) === true) {
			return trim($self);
		}

		return '';
	}//end caseOf()

	/**
	 * Whether a term ran out: breached, or still counting with its end before today.
	 *
	 * A term the engine has not marked yet (its timer fires the day after the
	 * last day) still runs out on its date. An extension recorded after the
	 * breach moves the end date and the status back to counting, so it allows.
	 * A date that does not parse blocks nothing.
	 *
	 * @param array<string, mixed> $instance A deadlineInstance row.
	 *
	 * @return bool True when the term ran out.
	 */
	private function ranOut(array $instance): bool {
		$status = trim((string)($instance['status'] ?? ''));
		if ($status === 'exceeded') {
			return true;
		}

		$end = trim((string)($instance['endDateCurrent'] ?? ($instance['endDateCalculated'] ?? '')));
		if (in_array($status, self::COUNTING, true) === false || $end === '') {
			return false;
		}

		try {
			return (new DateTimeImmutable($end))->setTime(0, 0) < $this->today();
		} catch (\Exception) {
			return false;
		}
	}//end ranOut()

	/**
	 * Today at 00:00, so a transition on the last day itself is still allowed. Overridable in tests.
	 *
	 * @return DateTimeImmutable Today.
	 */
	protected function today(): DateTimeImmutable {
		return new DateTimeImmutable('today');
	}//end today()
}//end class
