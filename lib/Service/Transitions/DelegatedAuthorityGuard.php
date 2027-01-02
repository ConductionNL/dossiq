<?php

/**
 * Dossiq delegated authority guard.
 *
 * Refuses a transition until the person who acts holds the authority for it,
 * as decidiq's delegatie- en mandaatregister answers. 🔑 decidiq ANSWERS,
 * dossiq ENFORCES: the register, its matrix and its validity rules are
 * decidiq's (refactor capability C17, hydra ADR-118), and this guard only asks
 * one question and turns the answer into a refusal a handler can read.
 *
 * Guard config shape (every key optional except one of `act` / `actField`):
 *   - `act`: the act key, literally (for example a decision type).
 *   - `actField`: the case field, or case-type property, that holds the act key.
 *   - `actorField`: the case field naming who acts; default `signatory`, and the
 *     current user when the case names nobody.
 *   - `amountField`: the case field holding the amount in euro cents (ADR-031).
 *
 * 🔴 EVERY UNCERTAIN ANSWER REFUSES. No decidiq on the instance, a decidiq that
 * throws, an act the case does not name and an amount that is not a number all
 * refuse, each with its own sentence. The lookup is duck-typed through
 * FleetNamespaces so an instance running the app under its old id is still asked.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Transitions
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
 * @spec openspec/changes/archive/2026-11-25-delegated-authority-guard/specs/status-transition-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Transitions;

use OCA\Dossiq\Service\Mandate\LocalMandates;
use OCA\Dossiq\Support\FleetNamespaces;
use Psr\Container\ContainerInterface;
use OCP\IL10N;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Asks decidiq whether the acting person holds the authority for a transition.
 *
 * @spec openspec/changes/archive/2026-11-25-delegated-authority-guard/specs/status-transition-engine/spec.md
 */
class DelegatedAuthorityGuard implements GuardEvaluatorInterface {

	/**
	 * Config defaults merged under every evaluation.
	 *
	 * @var array<string, mixed>
	 */
	private array $defaults = [];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The server container, for the duck-typed decidiq lookup.
	 * @param LoggerInterface    $logger    The logger.
	 * @param IL10N              $l10n      Translates the refusals.
	 * @param LocalMandates|null $local     Answers from the local matrix when decidiq is not installed.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly IL10N $l10n,
		private readonly ?LocalMandates $local=null,
	) {
	}//end __construct()

	/**
	 * A copy of this guard with config defaults, for a legacy guard key whose
	 * stored declarations carry no config.
	 *
	 * @param array<string, mixed> $defaults The defaults.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/archive/2026-11-25-delegated-authority-guard/specs/status-transition-engine/spec.md
	 */
	public function withDefaults(array $defaults): self {
		$copy           = clone $this;
		$copy->defaults = $defaults;

		return $copy;
	}//end withDefaults()

	/**
	 * Evaluate the guard.
	 *
	 * @param array<string, mixed> $guardConfig The guard configuration block.
	 * @param array<string, mixed> $case        The case object.
	 * @param string               $userId      The current user UID.
	 *
	 * @return GuardResult
	 *
	 * @spec openspec/changes/archive/2026-11-25-delegated-authority-guard/specs/status-transition-engine/spec.md
	 */
	#[Override]
	public function evaluate(array $guardConfig, array $case, string $userId): GuardResult {
		$config = ($guardConfig + $this->defaults);

		$act = $this->actOf(config: $config, case: $case);
		if ($act === '') {
			return $this->refuse(reason: 'no-act');
		}

		return $this->askForActor(config: $config, request: ['case' => $case, 'userId' => $userId, 'act' => $act]);
	}//end evaluate()

	/**
	 * Ask the register whether the actor may perform the act, once the amount reads.
	 *
	 * @param array<string, mixed> $config  The guard configuration, with its defaults.
	 * @param array<string, mixed> $request The case, the acting user and the act key.
	 *
	 * @return GuardResult The verdict.
	 */
	private function askForActor(array $config, array $request): GuardResult {
		['case' => $case, 'userId' => $userId, 'act' => $act] = $request;
		$actor = $this->actorOf(config: $config, case: $case);
		if ($actor === '') {
			$actor = $userId;
		}

		$refusal = $this->amountRefusal(config: $config, case: $case);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->ask(actor: $actor, asked: $this->askedOf(config: $config, request: $request));
	}//end askForActor()

	/**
	 * The act and the amount the mandate is asked about, in euros and in cents.
	 *
	 * @param array<string, mixed> $config The guard config.
	 * @param array<string, mixed> $request The case and the act key.
	 *
	 * @return array{act: string, amount: float|null, amountCents: int|null}
	 */
	private function askedOf(array $config, array $request): array {
		['case' => $case, 'act' => $act] = $request;
		$cents = $this->amountCents(config: $config, case: $case);
		$asked = ['act' => $act, 'amount' => $this->amountOf(config: $config, case: $case), 'amountCents' => null];
		if ($cents !== null) {
			$asked['amountCents'] = (int)$cents;
		}

		return $asked;
	}//end askedOf()

	/**
	 * The act to check the mandate for: the configured one, else the one the
	 * case answers under the configured field.
	 *
	 * @param array<string, mixed> $config The guard configuration, defaults applied.
	 * @param array<string, mixed> $case   The case object.
	 *
	 * @return string The act key, or ''.
	 */
	private function actOf(array $config, array $case): string {
		$act = trim((string)($config['act'] ?? ''));
		if ($act === '' && trim((string)($config['actField'] ?? '')) !== '') {
			$act = (string)$this->caseValue(case: $case, field: (string)$config['actField']);
		}

		return $act;
	}//end actOf()

	/**
	 * The acting account the case names under the configured field, the
	 * signatory by default.
	 *
	 * @param array<string, mixed> $config The guard configuration, defaults applied.
	 * @param array<string, mixed> $case   The case object.
	 *
	 * @return string The account, or '' when the case names nobody.
	 */
	private function actorOf(array $config, array $case): string {
		return (string)$this->caseValue(case: $case, field: (string)($config['actorField'] ?? 'signatory'));
	}//end actorOf()

	/**
	 * The amount in cents the case answers under the configured field.
	 *
	 * @param array<string, mixed> $config The guard configuration, defaults applied.
	 * @param array<string, mixed> $case   The case object.
	 *
	 * @return string|null The cents, or null when no field is configured or the case does not answer it.
	 */
	private function amountCents(array $config, array $case): ?string {
		if (trim((string)($config['amountField'] ?? '')) === '') {
			return null;
		}

		return $this->caseValue(case: $case, field: (string)$config['amountField']);
	}//end amountCents()

	/**
	 * The refusal for an amount that is not a number, or null.
	 *
	 * @param array<string, mixed> $config The guard configuration, defaults applied.
	 * @param array<string, mixed> $case   The case object.
	 *
	 * @return GuardResult|null The refusal.
	 */
	private function amountRefusal(array $config, array $case): ?GuardResult {
		$cents = $this->amountCents(config: $config, case: $case);
		if ($cents !== null && is_numeric($cents) === false) {
			return new GuardResult(
				passed: false,
				failureMessage: $this->l10n->t('The amount on the case is not a number, so the mandate cannot be checked.'),
				details: ['authority' => 'amount-unreadable'],
			);
		}

		return null;
	}//end amountRefusal()

	/**
	 * The amount in euro, or null when the case names none.
	 *
	 * @param array<string, mixed> $config The guard configuration, defaults applied.
	 * @param array<string, mixed> $case   The case object.
	 *
	 * @return float|null The amount.
	 */
	private function amountOf(array $config, array $case): ?float {
		$cents = $this->amountCents(config: $config, case: $case);
		if ($cents === null) {
			return null;
		}

		return ((float)$cents / 100.0);
	}//end amountOf()

	/**
	 * Ask decidiq and translate the answer.
	 *
	 * @param string                                 $actor The acting account.
	 * @param array{act: string, amount: float|null, amountCents: int|null} $asked The act key, the amount in euro and in cents.
	 *
	 * @return GuardResult
	 */
	private function ask(string $actor, array $asked): GuardResult {
		['act' => $act, 'amount' => $amount] = $asked;
		$check = $this->decidiqCheck();
		if ($check === null) {
			return $this->askLocal(actor: $actor, asked: $asked);
		}

		try {
			$answer = $check->check(actor: $actor, act: $act, amount: $amount);
		} catch (Throwable $e) {
			return $this->registerFailed(failure: $e, act: $act);
		}

		return $this->verdictOf(answer: $answer, use: ['actor' => $actor, 'act' => $act, 'amountCents' => ($asked['amountCents'] ?? null)]);
	}//end ask()

	/**
	 * Decidiq's delegated-authority check, or null when decidiq is not installed.
	 *
	 * @return mixed
	 */
	private function decidiqCheck(): mixed {
		return FleetNamespaces::getService(
			container: $this->container,
			canonical: 'decidiq',
			relative: 'Service\\DelegatedAuthorityCheck'
		);
	}//end decidiqCheck()

	/**
	 * Ask the local matrix when decidiq is not installed; refuse when it cannot answer either.
	 *
	 * Decidiq stays optional (Ruben, 10 Dec 2026): its absence falls back to
	 * dossiq's own matrix instead of refusing every move.
	 *
	 * @param string                                                         $actor The acting account.
	 * @param array{act: string, amount: float|null, amountCents: int|null} $asked The act key, the amount in euro and in cents.
	 *
	 * @return GuardResult
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	private function askLocal(string $actor, array $asked): GuardResult {
		if ($this->local === null) {
			return $this->registerAbsent();
		}

		$cents  = ($asked['amountCents'] ?? null);
		$answer = $this->local->check(actor: $actor, act: $asked['act'], amountCents: $cents);
		if ($answer === null) {
			return $this->registerAbsent();
		}

		return $this->verdictOf(answer: $answer, use: ['actor' => $actor, 'act' => $asked['act'], 'amountCents' => $cents]);
	}//end askLocal()

	/**
	 * The refusal when decidiq is not installed.
	 *
	 * @return GuardResult The refusal.
	 */
	private function registerAbsent(): GuardResult {
		return new GuardResult(
			passed: false,
			failureMessage: $this->l10n->t('The mandate register (decidiq) is not installed, so the mandate cannot be checked.'),
			details: ['authority' => 'register-absent'],
		);
	}//end registerAbsent()

	/**
	 * Log that decidiq could not be asked, and refuse.
	 *
	 * @param Throwable $failure What asking threw.
	 * @param string    $act     The act key.
	 *
	 * @return GuardResult The refusal.
	 */
	private function registerFailed(Throwable $failure, string $act): GuardResult {
		$this->logger->warning(
			'Dossiq could not ask decidiq for delegated authority: ' . $failure->getMessage(),
			['app' => 'dossiq', 'act' => $act]
		);

		return $this->refuse(reason: 'register-unreadable');
	}//end registerFailed()

	/**
	 * Translate decidiq's answer: only an explicit `authorised: true` passes.
	 *
	 * A confirmed verdict carries the use it confirmed (actor, act, amount in
	 * cents), so the move that commits can record it in decidiq; a guard that
	 * is only evaluated to offer a transition records nothing.
	 *
	 * @param mixed                                                    $answer What decidiq answered.
	 * @param array{actor: string, act: string, amountCents: int|null} $use    The use asked about.
	 *
	 * @return GuardResult The verdict.
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	private function verdictOf(mixed $answer, array $use): GuardResult {
		if (is_array($answer) === true && ($answer['authorised'] ?? false) === true) {
			return new GuardResult(
				passed: true,
				details: ['authority' => 'confirmed', 'allocation' => (string)($answer['allocation'] ?? ''), 'use' => $use],
			);
		}

		$reason = 'register-unreadable';
		if (is_array($answer) === true) {
			$reason = (string)($answer['reason'] ?? 'register-unreadable');
		}

		return $this->refuse(reason: $reason);
	}//end verdictOf()

	/**
	 * A refusal with the sentence for its reason.
	 *
	 * @param string $reason The reason key.
	 *
	 * @return GuardResult
	 */
	private function refuse(string $reason): GuardResult {
		return new GuardResult(
			passed: false,
			failureMessage: $this->sentenceFor(reason: $reason),
			details: ['authority' => $reason],
		);
	}//end refuse()

	/**
	 * The refusal sentence for a decidiq reason key; an unknown key reads as no allocation.
	 *
	 * @param string $reason The reason key.
	 *
	 * @return string
	 */
	private function sentenceFor(string $reason): string {
		return match ($reason) {
			'over-ceiling' => $this->l10n->t('The amount is above the financial ceiling of the signatory\'s mandate.'),
			'register-unreadable' => $this->l10n->t('The mandate register cannot be read right now, so this step cannot be approved.'),
			'no-actor' => $this->l10n->t('No signatory is known.'),
			'no-act' => $this->l10n->t('This step names no act to check the mandate for.'),
			default => $this->l10n->t('The signing official does not hold enough mandate for this decision. Consult the mandate register.'),
		};
	}//end sentenceFor()

	/**
	 * Read a case field, or the case-type property the case answers in `properties[]`.
	 *
	 * @param array<string, mixed> $case  The case.
	 * @param string               $field The field name.
	 *
	 * @return string|null The value, or null when the case does not answer it.
	 */
	private function caseValue(array $case, string $field): ?string {
		$field = trim($field);
		if ($field === '') {
			return null;
		}

		$direct = ($case[$field] ?? null);
		if (is_scalar($direct) === true && trim((string)$direct) !== '') {
			return trim((string)$direct);
		}

		return self::propertyValue(entries: ($case['properties'] ?? null), field: $field);
	}//end caseValue()

	/**
	 * The first non-empty value the case answers for a field in `properties[]`.
	 *
	 * @param mixed  $entries The case's `properties`.
	 * @param string $field   The field name.
	 *
	 * @return string|null The value, or null when none answers it.
	 */
	private static function propertyValue(mixed $entries, string $field): ?string {
		if (is_array($entries) === false) {
			return null;
		}

		foreach ($entries as $entry) {
			$value = self::entryValue(entry: $entry, field: $field);
			if ($value !== '') {
				return $value;
			}
		}

		return null;
	}//end propertyValue()

	/**
	 * One `properties[]` entry's value for a field, or '' when it is another field's.
	 *
	 * @param mixed  $entry The entry.
	 * @param string $field The field name.
	 *
	 * @return string The trimmed value, or ''.
	 */
	private static function entryValue(mixed $entry, string $field): string {
		if (is_array($entry) === false || (string)($entry['name'] ?? '') !== $field) {
			return '';
		}

		return trim((string)($entry['value'] ?? ''));
	}//end entryValue()
}//end class
