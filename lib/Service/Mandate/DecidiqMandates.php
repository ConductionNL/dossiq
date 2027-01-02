<?php

/**
 * Dossiq: the mandate questions asked of decidiq.
 *
 * The delegatie- en mandaatregister in decidiq holds the mandates (decision 182,
 * hydra ADR-118, capability C17); dossiq asks it in-process through the server
 * container, as `Transitions/DelegatedAuthorityGuard` already does for a
 * transition. This adapter asks the same check for other callers, and the
 * other questions: the authorities an account holds, the holders of an act,
 * and the record of a use.
 *
 * Amounts: dossiq stores integer euro cents (ADR-031), decidiq takes euro.
 * The conversion happens here and nowhere else.
 *
 * 🔴 FAIL CLOSED. A decidiq that throws, or an answer that says the register
 * could not be read, comes back as null (or false for a record), never as an
 * empty list a caller could read as "nobody holds anything".
 *
 * Decidiq stays optional (Ruben, 10 Dec 2026): with no decidiq on the
 * instance, check, heldBy and holdersOf are answered by `LocalMandates` from
 * dossiq's own matrix; a matrix that cannot be read is null as before.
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

use OCA\Dossiq\Support\FleetNamespaces;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Asks decidiq who holds which mandate, and records a use.
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */
class DecidiqMandates {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The server container, for the decidiq lookup.
	 * @param LoggerInterface    $logger    Logs a decidiq that could not be asked.
	 * @param LocalMandates|null $local     Answers from the local matrix when decidiq is not installed.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly ?LocalMandates $local=null,
	) {
	}//end __construct()

	/**
	 * Whether the account may perform the act for the amount; null when decidiq cannot answer.
	 *
	 * Only an explicit `authorised: true` from decidiq authorises; any other
	 * answer comes back with `authorised` false and decidiq's reason.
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
		if ($this->local !== null && $this->service(relative: 'Service\\DelegatedAuthorityCheck') === null) {
			return $this->local->check(actor: $actor, act: $act, amountCents: $amountCents);
		}

		$arguments = ['actor' => $actor, 'act' => $act, 'amount' => $this->euro(cents: $amountCents)];
		$answer    = $this->call(relative: 'Service\\DelegatedAuthorityCheck', question: 'check', arguments: $arguments);
		if ($answer === null) {
			return null;
		}

		return $this->verdictOf(answer: $answer);
	}//end check()

	/**
	 * Decidiq's check answer as a verdict: only an explicit `authorised: true`
	 * authorises. Null when decidiq refused because it cannot read its register.
	 *
	 * @param array<string, mixed> $answer Decidiq's answer.
	 *
	 * @return array{authorised: bool, allocation: string, reason: string}|null
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	private function verdictOf(array $answer): ?array {
		$authorised = (($answer['authorised'] ?? false) === true);
		if ($authorised === false && (string)($answer['reason'] ?? '') === 'register-unreadable') {
			return null;
		}

		return ['authorised' => $authorised, 'allocation' => (string)($answer['allocation'] ?? ''), 'reason' => (string)($answer['reason'] ?? '')];
	}//end verdictOf()

	/**
	 * The authorities an account holds now, ceilings in cents; null when decidiq cannot answer.
	 *
	 * @param string $actor The Nextcloud account.
	 *
	 * @return array<int, array<string, mixed>>|null Each: allocation, acts, ceilingCents, validTo, delegateGroup.
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	public function heldBy(string $actor): ?array {
		if ($this->localAnswers() === true) {
			return $this->local->heldBy(actor: $actor);
		}

		$answer = $this->ask(question: 'heldBy', arguments: ['actor' => $actor]);
		if ($answer === null || is_array($answer['authorities'] ?? null) === false) {
			return null;
		}

		$held = [];
		foreach (array_filter($answer['authorities'], 'is_array') as $authority) {
			$held[] = $this->heldRow(authority: $authority);
		}

		return $held;
	}//end heldBy()

	/**
	 * One authority decidiq holds for the actor, in the adapter's shape.
	 *
	 * @param array<string, mixed> $authority The authority as decidiq answers it.
	 *
	 * @return array{allocation: string, acts: array<int, string>, ceilingCents: mixed, validTo: mixed, delegateGroup: mixed}
	 */
	private function heldRow(array $authority): array {
		return [
			'allocation'    => (string)($authority['allocation'] ?? ''),
			'acts'          => array_values(array_filter((array)($authority['acts'] ?? []), 'is_string')),
			'ceilingCents'  => $this->cents(euro: ($authority['financialCeiling'] ?? null)),
			'validTo'       => ($authority['validTo'] ?? null),
			'delegateGroup' => ($authority['delegateGroup'] ?? null),
		];
	}//end heldRow()

	/**
	 * The accounts and groups that may perform the act for the amount; null when decidiq cannot answer.
	 *
	 * @param string   $act         The act key.
	 * @param int|null $amountCents The amount in euro cents, or null when the act has none.
	 *
	 * @return array{users: array<int, string>, groups: array<int, string>}|null
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	public function holdersOf(string $act, ?int $amountCents=null): ?array {
		if ($this->localAnswers() === true) {
			return $this->local->holdersOf(act: $act, amountCents: $amountCents);
		}

		$answer = $this->ask(question: 'holdersOf', arguments: ['act' => $act, 'amount' => $this->euro(cents: $amountCents)]);
		if ($answer === null) {
			return null;
		}

		return [
			'users'  => array_values(array_filter((array)($answer['users'] ?? []), 'is_string')),
			'groups' => array_values(array_filter((array)($answer['groups'] ?? []), 'is_string')),
		];
	}//end holdersOf()

	/**
	 * Record a use of a mandate on a case; true only when decidiq wrote it.
	 *
	 * The register writes a use only when its check authorises the act at that
	 * moment, so a false here is also the answer for an act that was not
	 * authorised.
	 *
	 * @param string   $actor       The account that acted.
	 * @param string   $act         The act key.
	 * @param string   $caseId      The case's id.
	 * @param int|null $amountCents The amount in euro cents, or null.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	public function recordUse(string $actor, string $act, string $caseId, ?int $amountCents=null): bool {
		$log  = $this->service(relative: 'Service\\AuthorityUseLog');
		$use  = $this->authorityUse(use: ['actor' => $actor, 'act' => $act, 'caseId' => $caseId, 'amountCents' => $amountCents]);
		if ($log === null || $use === null) {
			return false;
		}

		try {
			$answer = $log->record($use);
		} catch (Throwable $e) {
			$this->failed(failure: $e, question: 'record');
			return false;
		}

		return is_array($answer) === true && ($answer['recorded'] ?? false) === true;
	}//end recordUse()

	/**
	 * Decidiq's AuthorityUse for this use of a mandate; null when decidiq ships no such class.
	 *
	 * @param array<string, mixed> $use The use: actor, act, caseId and amountCents.
	 *
	 * @return object|null
	 */
	private function authorityUse(array $use): ?object {
		foreach (FleetNamespaces::classCandidates(canonical: 'decidiq', relative: 'Service\\AuthorityUse') as $class) {
			if (class_exists($class) === true) {
				$amount = $this->euro(cents: $use['amountCents']);
				return new $class(actor: $use['actor'], act: $use['act'], subject: $use['caseId'], amount: $amount, subjectApp: 'dossiq');
			}
		}

		return null;
	}//end authorityUse()

	/**
	 * The mandate uses recorded on a case, oldest first; null when decidiq cannot answer.
	 *
	 * @param string $caseId The case's id.
	 *
	 * @return array<int, array<string, mixed>>|null
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	public function usesOf(string $caseId): ?array {
		$log = $this->service(relative: 'Service\\AuthorityUseLog');
		if ($log === null) {
			return null;
		}

		try {
			$rows = $log->usesOf($caseId);
		} catch (Throwable $e) {
			$this->failed(failure: $e, question: 'usesOf');
			return null;
		}

		return self::listOrNull(answer: $rows);
	}//end usesOf()

	/**
	 * Whether the local matrix answers the holder questions: decidiq's AuthorityHolders is not installed.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true LocalMandates $this->local
	 */
	private function localAnswers(): bool {
		return $this->local !== null && $this->service(relative: 'Service\\AuthorityHolders') === null;
	}//end localAnswers()

	/**
	 * Ask decidiq's AuthorityHolders; null when it is absent, throws, or cannot read its register.
	 *
	 * @param string               $question  The method: heldBy or holdersOf.
	 * @param array<string, mixed> $arguments Its named arguments.
	 *
	 * @return array<string, mixed>|null
	 */
	private function ask(string $question, array $arguments): ?array {
		$answer = $this->call(relative: 'Service\\AuthorityHolders', question: $question, arguments: $arguments);
		if (is_array($answer) === false || ($answer['readable'] ?? false) !== true) {
			return null;
		}

		return $answer;
	}//end ask()

	/**
	 * Call a decidiq service; null when it is absent, throws, or answers no array.
	 *
	 * @param string               $relative  The service below decidiq's namespace.
	 * @param string               $question  The method.
	 * @param array<string, mixed> $arguments Its named arguments.
	 *
	 * @return array<string, mixed>|null
	 */
	private function call(string $relative, string $question, array $arguments): ?array {
		$service = $this->service(relative: $relative);
		if ($service === null) {
			return null;
		}

		try {
			$answer = $service->{$question}(...$arguments);
		} catch (Throwable $e) {
			$this->failed(failure: $e, question: $question);
			return null;
		}

		return self::arrayOrNull(answer: $answer);
	}//end call()

	/**
	 * The answer when it is an array, null otherwise.
	 *
	 * @param mixed $answer What decidiq answered.
	 *
	 * @return array<mixed>|null
	 */
	private static function arrayOrNull(mixed $answer): ?array {
		if (is_array($answer) === false) {
			return null;
		}

		return $answer;
	}//end arrayOrNull()

	/**
	 * The answer as a list when it is an array, null otherwise.
	 *
	 * @param mixed $answer What decidiq answered.
	 *
	 * @return array<int, mixed>|null
	 */
	private static function listOrNull(mixed $answer): ?array {
		if (is_array($answer) === false) {
			return null;
		}

		return array_values($answer);
	}//end listOrNull()

	/**
	 * A decidiq service, or null when decidiq is not installed.
	 *
	 * @param string $relative The class below decidiq's namespace.
	 *
	 * @return object|null
	 */
	private function service(string $relative): ?object {
		return FleetNamespaces::getService(container: $this->container, canonical: 'decidiq', relative: $relative);
	}//end service()

	/**
	 * Log that decidiq could not be asked.
	 *
	 * @param Throwable $failure  What asking threw.
	 * @param string    $question The question.
	 *
	 * @return void
	 */
	private function failed(Throwable $failure, string $question): void {
		$this->logger->warning(
			'Dossiq could not ask decidiq\'s mandate register: ' . $failure->getMessage(),
			['app' => 'dossiq', 'question' => $question]
		);
	}//end failed()

	/**
	 * Cents to euro; null stays null.
	 *
	 * @param int|null $cents The amount in cents.
	 *
	 * @return float|null
	 */
	private function euro(?int $cents): ?float {
		if ($cents === null) {
			return null;
		}

		return ((float)$cents / 100.0);
	}//end euro()

	/**
	 * Euro to whole cents; anything not numeric is no ceiling.
	 *
	 * @param mixed $euro The amount in euro.
	 *
	 * @return int|null
	 */
	private function cents(mixed $euro): ?int {
		if (is_numeric($euro) === false) {
			return null;
		}

		return (int)round(((float)$euro) * 100.0);
	}//end cents()
}//end class
