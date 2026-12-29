<?php

/**
 * Withholding beats refusing.
 *
 * A transition that is offered and then refused teaches the handler that the
 * list is unreliable. A transition that is not offered, with the reason
 * readable in its place, teaches them what to do next. The information is the
 * same; only one of the two is usable.
 *
 * So a transition declares what must be settled before it is available, and
 * this class answers two questions about that declaration: is this transition
 * available, and if not, what is in the way. The engine drops the unavailable
 * ones from the list it offers and publishes the reasons beside it.
 *
 * 🔑 EVERY CLOSING STATUS, NOT THE ONE THE CASE TYPE CALLS CLOSED. A case type
 * with Afgehandeld, Ingetrokken and Niet ontvankelijk has three ways out, and a
 * declaration that named one left two doors open. The dependency declares that
 * it blocks `closing`, and the engine resolves that against `statusType.isFinal`
 * at the moment it asks, so a fourth closing status added next year is covered
 * the day it is added.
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
 * @spec openspec/specs/status-transition-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Transitions;

use OCA\Dossiq\Service\Obligations\ObligationDeclaration;
use OCA\Dossiq\Service\Obligations\ObligationService;
use OCA\Dossiq\Service\Status\DerivedStatusEvaluator;
use OCA\Dossiq\Service\Support\TranslatedText;

/**
 * Decides whether a transition is available, and says what is in the way.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class TransitionPreconditions {

	/**
	 * The dependency kinds a transition may declare.
	 *
	 * The first three are the vocabulary `statusType.derivedWhen` already uses,
	 * deliberately: a case type author who has written one has written the
	 * other. `obligationOpen` is the generalisation of the advice request, and
	 * it is the reason this class exists rather than a second consultation
	 * service.
	 *
	 * @var array<int, string>
	 */
	public const DEPENDENCY_KINDS = [
		'obligationOpen',
		'fieldPresent',
		'fieldEquals',
		'documentPresent',
		'erasureComplete',
	];

	/**
	 * The case field OpenRegister's erasure run report is written to.
	 *
	 * @var string
	 */
	public const ERASURE_OUTCOME_FIELD = 'erasureOutcome';

	/**
	 * How many withheld records the reason names before it counts the rest.
	 *
	 * @var int
	 */
	private const NAMED_LIMIT = 3;

	/**
	 * Constructor.
	 *
	 * @param ObligationService      $obligations The obligations a case is waiting on.
	 * @param ObligationDeclaration  $declaration What an obligation is.
	 * @param DerivedStatusEvaluator $evaluator   The field and document conditions.
	 * @param TranslatedText         $text        Reads a translatable obligation title as text, in the reader's language.
	 */
	public function __construct(
		private readonly ObligationService $obligations,
		private readonly ObligationDeclaration $declaration,
		private readonly DerivedStatusEvaluator $evaluator,
		private readonly TranslatedText $text = new TranslatedText(),
	) {
	}//end __construct()

	/**
	 * The dependencies a transition declares, normalised.
	 *
	 * An unknown kind is DROPPED rather than treated as unsettled. A
	 * declaration written for a later version of the vocabulary would otherwise
	 * withhold the transition for ever with a reason nobody can act on, which
	 * is the worst of both: the move is gone and the sentence is useless.
	 *
	 * @param array<string, mixed> $transition The transition definition.
	 *
	 * @return array<int, array<string, mixed>> The dependencies worth evaluating.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function declaredFor(array $transition): array {
		$declared = ($transition['requiresSettled'] ?? null);
		if (is_array($declared) === false) {
			return [];
		}

		$dependencies = [];
		foreach ($declared as $dependency) {
			$normalised = self::normalisedDependency(dependency: $dependency);
			if ($normalised !== null) {
				$dependencies[] = $normalised;
			}
		}

		return $dependencies;
	}//end declaredFor()

	/**
	 * One declared dependency, normalised; null when it is no array or of an unknown kind.
	 *
	 * @param mixed $dependency One entry of requiresSettled[].
	 *
	 * @return array<string, string>|null
	 */
	private static function normalisedDependency(mixed $dependency): ?array {
		if (is_array($dependency) === false) {
			return null;
		}

		$kind = trim((string)($dependency['kind'] ?? ''));
		if (in_array($kind, self::DEPENDENCY_KINDS, true) === false) {
			return null;
		}

		$normalised = ['kind' => $kind];
		foreach (['obligationKind', 'field', 'value', 'documentType', 'label'] as $key) {
			$normalised[$key] = (string)($dependency[$key] ?? '');
		}

		return $normalised;
	}//end normalisedDependency()

	/**
	 * Why this transition is withheld, or an empty list when it is available.
	 *
	 * Reasons are sentences about the thing that is open, in the author's own
	 * words where they wrote any, because "the advice request is still open" is
	 * actionable and "requiresSettled failed" is not.
	 *
	 * @param array<string, mixed> $transition  The transition definition.
	 * @param array<string, mixed> $case        The case.
	 * @param bool                 $toIsClosing Whether the destination closes the case.
	 *
	 * @return array<int, string> The reasons, in declaration order.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function withheldReasons(array $transition, array $case, bool $toIsClosing): array {
		$dependencies = $this->declaredFor(transition: $transition);
		if ($dependencies === []) {
			return [];
		}

		$destination = new TransitionDestination(
			case: $case,
			caseId: (string)($case['id'] ?? ($case['@self']['id'] ?? '')),
			toStatus: (string)($transition['toStatus'] ?? ''),
			toIsClosing: $toIsClosing,
		);

		return $this->reasonsAt(dependencies: $dependencies, destination: $destination);
	}//end withheldReasons()

	/**
	 * The reason each unmet dependency withholds the move, in declaration order.
	 *
	 * @param array<int, array<string, mixed>> $dependencies The dependencies the transition declares.
	 * @param TransitionDestination            $destination  The case and where the move goes.
	 *
	 * @return array<int, string> The reasons; none when every dependency is met.
	 */
	private function reasonsAt(array $dependencies, TransitionDestination $destination): array {
		$reasons = [];
		foreach ($dependencies as $dependency) {
			$reason = $this->reasonFor(dependency: $dependency, destination: $destination);
			if ($reason !== '') {
				$reasons[] = $reason;
			}
		}

		return $reasons;
	}//end reasonsAt()

	/**
	 * Why one dependency is in the way, or the empty string when it is settled.
	 *
	 * @param array<string, mixed>  $dependency  The normalised dependency.
	 * @param TransitionDestination $destination The case, its id and the destination status.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function reasonFor(array $dependency, TransitionDestination $destination): string {
		$case = $destination->case;
		if ((string)($dependency['kind'] ?? '') === 'erasureComplete') {
			return $this->erasureReason(dependency: $dependency, case: $case);
		}

		if ((string)($dependency['kind'] ?? '') === 'obligationOpen') {
			return $this->obligationReason(dependency: $dependency, destination: $destination);
		}

		// The field and document kinds are the SAME evaluation a derived status
		// runs, asked of one condition instead of a list. One evaluator rather
		// than two is what stops "the file is complete" meaning two things on
		// the same case.
		return $this->unmetReason(dependency: $dependency, case: $case);
	}//end reasonFor()

	/**
	 * The first unmet condition of a field or document dependency, as the derived-status evaluator words it; '' when it is met.
	 *
	 * @param array<string, mixed> $dependency The declared dependency.
	 * @param array<string, mixed> $case       The case.
	 *
	 * @return string
	 */
	private function unmetReason(array $dependency, array $case): string {
		$verdict = $this->evaluator->evaluate(
			statusType: ['derivedWhen' => [$dependency]],
			case: $case,
		);
		if ($verdict['satisfied'] === true) {
			return '';
		}

		return (string)($verdict['unmet'][0] ?? '');
	}//end unmetReason()

	/**
	 * Why an open obligation is in the way.
	 *
	 * @param array<string, mixed>  $dependency  The normalised dependency.
	 * @param TransitionDestination $destination The case id, the destination status and whether it closes the case.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function obligationReason(array $dependency, TransitionDestination $destination): string {
		if ($destination->caseId === '') {
			return '';
		}

		$wanted = trim((string)($dependency['obligationKind'] ?? ''));
		$blocking = $this->obligations->blocking(caseId: $destination->caseId, statusId: $destination->toStatus, isClosing: $destination->toIsClosing);
		foreach ($blocking as $obligation) {
			if ($this->isOtherKind(obligation: $obligation, wanted: $wanted) === true) {
				continue;
			}

			return $this->obligationLabel(dependency: $dependency, obligation: $obligation);
		}

		return '';
	}//end obligationReason()

	/**
	 * Whether the dependency asks for one obligation kind and this obligation is another.
	 *
	 * @param array<string, mixed> $obligation The blocking obligation.
	 * @param string               $wanted     The kind the dependency names, or ''.
	 *
	 * @return bool True when the obligation is not the one the dependency means.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function isOtherKind(array $obligation, string $wanted): bool {
		return $wanted !== '' && trim((string)($obligation['kind'] ?? '')) !== $wanted;
	}//end isOtherKind()

	/**
	 * The reason an obligation gives: the dependency's label, else the obligation's title, else its kind.
	 *
	 * @param array<string, mixed> $dependency The normalised dependency.
	 * @param array<string, mixed> $obligation The blocking obligation.
	 *
	 * @return string The reason.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function obligationLabel(array $dependency, array $obligation): string {
		$label = trim((string)($dependency['label'] ?? ''));
		if ($label !== '') {
			return $label;
		}

		$title = $this->text->forReader(value: ($obligation['title'] ?? ''));
		if ($title !== '') {
			return $title;
		}

		return trim((string)($obligation['kind'] ?? ''));
	}//end obligationLabel()

	/**
	 * Why an unfinished erasure is in the way, naming what is left.
	 *
	 * 🔑 THE REASON NAMES THE WITHHELD ITEMS, NOT THE CONDITION. "erasure is
	 * incomplete" tells a handler that a box is unticked and nothing about
	 * what to do; "the erasure did not reach: the 2019 subsidy file, the
	 * hearing recording" tells them which two records to go and look at, and
	 * those two are exactly what the data subject is owed an answer about.
	 * Every other kind in this class already reads that way, and this one
	 * would have been the exception.
	 *
	 * A case that has no run at all is UNSETTLED rather than settled. The
	 * alternative fails open: a verwijdering nobody ever ran would close
	 * clean, reporting that the person's data was erased when not one object
	 * had been touched.
	 *
	 * @param array<string, mixed> $dependency The normalised dependency.
	 * @param array<string, mixed> $case       The case.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/avg-processing-surface/spec.md
	 */
	private function erasureReason(array $dependency, array $case): string {
		$label = trim((string)($dependency['label'] ?? ''));
		$outcome = ($case[self::ERASURE_OUTCOME_FIELD] ?? null);
		if (is_array($outcome) === false || $outcome === []) {
			return $this->labelOr(label: $label, fallback: 'the erasure, which has not run yet');
		}

		if (($outcome['complete'] ?? false) === true) {
			return '';
		}

		$named = $this->withheldNames(outcome: $outcome);
		if ($named === '') {
			return $this->labelOr(label: $label, fallback: 'the erasure, which did not finish');
		}

		return 'the erasure, which did not reach ' . $named;
	}//end erasureReason()

	/**
	 * The dependency's own label when its author wrote one, else the fallback.
	 *
	 * @param string $label    The trimmed label, possibly empty.
	 * @param string $fallback The wording to use without one.
	 *
	 * @return string The reason.
	 */
	private function labelOr(string $label, string $fallback): string {
		if ($label !== '') {
			return $label;
		}

		return $fallback;
	}//end labelOr()

	/**
	 * What the run left behind, as a sentence fragment a handler can act on.
	 *
	 * The withheld, the refused and the failed are three different reasons and
	 * one question: which records still hold this person. They are read
	 * together for that reason, and the list is capped because a reason nobody
	 * finishes reading is a reason nobody reads.
	 *
	 * @param array<string, mixed> $outcome The platform's run report.
	 *
	 * @return string The names, comma separated, or the empty string.
	 *
	 * @spec openspec/specs/avg-processing-surface/spec.md
	 */
	private function withheldNames(array $outcome): string {
		return $this->cappedList(names: $this->distinctEntryNames(outcome: $outcome));
	}//end withheldNames()

	/**
	 * The names in the withheld, refused and failed buckets, in that order, each once.
	 *
	 * @param array<string, mixed> $outcome The platform's run report.
	 *
	 * @return array<int, string> The names.
	 */
	private function distinctEntryNames(array $outcome): array {
		$names = [];
		foreach (['withheld', 'refused', 'failed'] as $bucket) {
			foreach ((array)($outcome[$bucket] ?? []) as $entry) {
				$name = $this->nameOf(entry: $entry);
				if ($name !== '' && in_array($name, $names, true) === false) {
					$names[] = $name;
				}
			}
		}

		return $names;
	}//end distinctEntryNames()

	/**
	 * The names comma separated, the ones past the cap counted rather than listed.
	 *
	 * @param array<int, string> $names The names.
	 *
	 * @return string The fragment, or the empty string for no names.
	 */
	private function cappedList(array $names): string {
		if ($names === []) {
			return '';
		}

		if (count($names) > self::NAMED_LIMIT) {
			$shown = array_slice($names, 0, self::NAMED_LIMIT);
			$rest = (count($names) - self::NAMED_LIMIT);

			return implode(', ', $shown) . ' and ' . $rest . ' more';
		}

		return implode(', ', $names);
	}//end cappedList()

	/**
	 * What one entry in a run report bucket is called.
	 *
	 * @param mixed $entry The entry, a string or a record naming itself.
	 *
	 * @return string The name, or the empty string.
	 *
	 * @spec openspec/specs/avg-processing-surface/spec.md
	 */
	private function nameOf(mixed $entry): string {
		if (is_string($entry) === true) {
			return trim($entry);
		}

		if (is_array($entry) === false) {
			return '';
		}

		foreach (['name', 'title', 'reason', 'uuid', 'id'] as $key) {
			$value = trim((string)($entry[$key] ?? ''));
			if ($value !== '') {
				return $value;
			}
		}

		return '';
	}//end nameOf()

	/**
	 * The obligation states this class treats as still blocking.
	 *
	 * Exposed so a caller reporting on a case reads the same answer the engine
	 * withholds on, rather than a second reading of the same rows.
	 *
	 * @param array<string, mixed> $obligation The obligation row.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/consultation-management/spec.md
	 */
	public function isBlocking(array $obligation): bool {
		return $this->declaration->isBlocking(obligation: $obligation);
	}//end isBlocking()
}//end class
