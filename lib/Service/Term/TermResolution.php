<?php

/**
 * Which term a case actually gets, and why.
 *
 * Every term dossiq knew was one number on one case type. A gemeenschappelijke
 * regeling runs one case type for five municipalities that agreed different
 * service norms, so either the norms were wrong or the case type was
 * duplicated five times and drifted. The same shape appears inside one
 * organisation the moment a service is offered at two levels, and again once
 * priority is derived and an urgent case ought to promise less time.
 *
 * So a case type may carry several definitions, and this class picks between
 * them in ONE declared order: the organisation, then the service, then the
 * priority, then the case type's own term. Any order works as long as it is
 * one order everybody can read; leaving it implicit is how two municipalities
 * end up with the same configuration and different dates.
 *
 * 🔴 THE RESOLUTION IS RECORDED, NOT RE-DERIVED. A term somebody disputes has
 * to be explainable a year later, and the configuration will have changed by
 * then. `snapshotOf()` copies what the decision was made from at the moment it
 * was made, so the explanation does not depend on the configuration as it
 * stands now.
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
 * @spec openspec/specs/termijnbewaking-schemas/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Term;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\TermResolutionInterface;
use OCA\Dossiq\Service\TermDeclarationReader;
use OCA\Dossiq\Service\TermService;
use OCA\Dossiq\Service\TermKind;

/**
 * Resolves a term definition for a case, and says which rule produced it.
 *
 * @spec openspec/specs/termijnbewaking-schemas/spec.md#requirement-a-term-resolves-from-the-organisation-the-service-and-the-priority-req-tcf-02
 */
class TermResolution implements TermResolutionInterface {
	/**
	 * The order, most specific first. It is a constant rather than a setting
	 * because the point of the change is that there is ONE order and everybody
	 * can read it.
	 *
	 * @var array<int, string>
	 */
	public const ORDER = ['organisation', 'service', 'priority'];

	/**
	 * What a resolution answers when nothing more specific was declared.
	 */
	public const FALLBACK = 'caseType';

	/**
	 * What a resolution answers when the case type picked a second definition.
	 */
	public const PICKED = 'caseTypePick';

	/**
	 * What a resolution answers when a definition's case condition chose it.
	 */
	public const CONDITION = 'caseCondition';

	/**
	 * Constructor.
	 *
	 * @param TermService             $terms        The store of term definitions.
	 * @param TermDeclarationReader|null $declarations Reads the second statutory term a case type picks.
	 * @param CaseTypeResolverInterface|null $types Walks a derived case type up to the parent whose term it keeps.
	 */
	public function __construct(
		private readonly TermService $terms,
		private readonly ?TermDeclarationReader $declarations = null,
		private readonly ?CaseTypeResolverInterface $types = null,
	) {
	}//end __construct()

	/**
	 * The definition a case gets, with the rule that produced it.
	 *
	 * @param string               $caseType The zaaktype slug.
	 * @param array<string, mixed> $context  The case's organisation, service and priority.
	 * @param string               $kind     Which clock is being resolved.
	 *
	 * @return array{definition: array<string, mixed>, resolvedFrom: string, snapshot: array<string, mixed>}|null
	 *         The resolution, or null when the case type declares no term at all.
	 *
	 * The case type's own term is the definition it names in
	 * `statutoryTermDefinition` (context `termDefinition`, or read off the case
	 * type named by `caseTypeId`), else its general definition.
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md#requirement-a-term-resolves-from-the-organisation-the-service-and-the-priority-req-tcf-02
	 * @spec openspec/specs/complaint-management/spec.md#requirement-a-case-type-can-pick-a-second-statutory-term-req-cmp-ct-03
	 */
	public function resolve(string $caseType, array $context, string $kind = TermKind::STATUTORY): ?array {
		$candidates = $this->ofKind(rows: $this->terms->definitionsFor(caseType: $caseType), kind: $kind);
		if ($candidates === []) {
			$candidates = $this->inherited(caseTypeId: trim((string)($context['caseTypeId'] ?? '')), kind: $kind);
		}

		// A definition whose case condition does not hold is no candidate at
		// all; one whose condition holds is tried before the rest (D1).
		$candidates = self::conditionHolds(candidates: $candidates, context: $context);
		if ($candidates === []) {
			return null;
		}

		$conditioned = array_values(array_filter($candidates, static fn (array $row): bool => self::conditionOf(definition: $row) !== []));
		if ($conditioned !== []) {
			$chosen = self::choose(candidates: $conditioned, context: $context, pick: $this->pickOf(context: $context));
			if ($chosen !== null) {
				if ($chosen['resolvedFrom'] === self::FALLBACK) {
					$chosen['resolvedFrom'] = self::CONDITION;
				}

				return $this->answer(chosen: $chosen, ask: new TermAsk(caseType: $caseType, context: $context));
			}
		}

		// The case type's own term is the fallback: the one declaration that
		// names no organisation, service or priority. A definition that names
		// one and did not match is NOT a fallback, because falling back to
		// somebody else's agreed norm is worse than having none.
		$chosen = self::choose(candidates: $candidates, context: $context, pick: $this->pickOf(context: $context));
		if ($chosen === null) {
			return null;
		}

		return $this->answer(chosen: $chosen, ask: new TermAsk(caseType: $caseType, context: $context));
	}//end resolve()

	/**
	 * The definition chosen from a set of candidates: by scope, by the case type's pick, else the general one.
	 *
	 * @param array<int, array<string, mixed>> $candidates The definitions of the wanted kind.
	 * @param array<string, mixed>             $context    The case's own values.
	 * @param string                           $pick       The definition id the case type picks, or ''.
	 *
	 * @return array{definition: array<string, mixed>, resolvedFrom: string}|null The choice and its rule.
	 */
	private static function choose(array $candidates, array $context, string $pick): ?array {
		return (self::byScope(candidates: $candidates, context: $context)
			?? self::picked(candidates: $candidates, id: $pick)
			?? self::general(candidates: $candidates));
	}//end choose()

	/**
	 * The candidates whose case condition holds for this case; a candidate without one always does.
	 *
	 * The case's values are read from `case` in the context, else from the context itself.
	 * Equality on named fields only: anything richer belongs in a calculation the case carries.
	 *
	 * @param array<int, array<string, mixed>> $candidates The definitions of the wanted kind.
	 * @param array<string, mixed>             $context    The case's own values.
	 *
	 * @return array<int, array<string, mixed>> The candidates that remain.
	 *
	 * @spec openspec/changes/one-term-capability/specs/termijn-binding/spec.md#requirement-every-clock-on-a-case-is-a-term-instance-req-term-one-01
	 */
	private static function conditionHolds(array $candidates, array $context): array {
		$values = (is_array($context['case'] ?? null) === true) ? $context['case'] : $context;
		$kept = [];
		foreach ($candidates as $candidate) {
			$holds = true;
			foreach (self::conditionOf(definition: $candidate) as $field => $wanted) {
				$actual = ($values[$field] ?? null);
				if (is_scalar($actual) === false || trim((string)$actual) !== $wanted) {
					$holds = false;
					break;
				}
			}

			if ($holds === true) {
				$kept[] = $candidate;
			}
		}

		return $kept;
	}//end conditionHolds()

	/**
	 * A definition's case condition: case property to the value it must equal, trimmed, empty keys dropped.
	 *
	 * @param array<string, mixed> $definition A term definition.
	 *
	 * @return array<string, string> The condition, or [] when the definition declares none.
	 */
	private static function conditionOf(array $definition): array {
		$declared = ($definition['whenCase'] ?? null);
		if (is_array($declared) === false) {
			return [];
		}

		$condition = [];
		foreach ($declared as $field => $value) {
			if (is_string($field) === true && trim($field) !== '' && is_scalar($value) === true) {
				$condition[trim($field)] = trim((string)$value);
			}
		}

		return $condition;
	}//end conditionOf()

	/**
	 * The service norm a case gets, resolved by the same order as its term.
	 *
	 * A case type with no statutory term (a melding, a demo type) still has a
	 * clock the team works to. It is bound beside the statutory term, never as
	 * it, which is why it is asked for by its own kind.
	 *
	 * @param string               $caseType The zaaktype slug.
	 * @param array<string, mixed> $context  The case's organisation, service and priority.
	 *
	 * @return array<string, mixed>|null The `planned` definition, or null when none resolves.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function plannedDefinitionFor(string $caseType, array $context): ?array {
		$resolved = $this->resolve(caseType: $caseType, context: $context, kind: TermKind::PLANNED);

		return ($resolved['definition'] ?? null);
	}//end plannedDefinitionFor()

	/**
	 * The term definitions of the nearest ancestor that declares any, for a case type that declares none.
	 *
	 * A derived case type keeps its parent's term (`parentCaseType`); its definitions bind by the
	 * parent's slug, so the child's own slug finds nothing.
	 *
	 * @param string $caseTypeId The case type UUID, or ''.
	 * @param string $kind       The term kind.
	 *
	 * @return array<int, array<string, mixed>> The ancestor's definitions of that kind, or [].
	 *
	 * @spec openspec/specs/woo-request-intake/spec.md#requirement-armed-means-a-term-runs-counted-from-when-the-requester-sent-it-req-wto-002
	 */
	private function inherited(string $caseTypeId, string $kind): array {
		if ($caseTypeId === '' || $this->types === null) {
			return [];
		}

		$ancestors = array_slice($this->types->chainFor(caseTypeId: $caseTypeId), 1);
		foreach ($ancestors as $ancestor) {
			$slug = trim((string)($ancestor['identifier'] ?? ($ancestor['slug'] ?? '')));
			if ($slug === '') {
				continue;
			}

			$candidates = $this->ofKind(rows: $this->terms->definitionsFor(caseType: $slug), kind: $kind);
			if ($candidates !== []) {
				return $candidates;
			}
		}

		return [];
	}//end inherited()

	/**
	 * The definitions of one kind. An absent kind reads as statutory, because
	 * every definition written before the kinds existed sets that clock.
	 *
	 * @param array<int, array<string, mixed>> $rows The candidates.
	 * @param string                           $kind The kind wanted.
	 *
	 * @return array<int, array<string, mixed>> The candidates of that kind.
	 */
	private function ofKind(array $rows, string $kind): array {
		$matching = [];
		foreach ($rows as $row) {
			$declared = trim((string)($row['kind'] ?? ''));
			if ($declared === '') {
				$declared = TermKind::STATUTORY;
			}

			if ($declared === $kind) {
				$matching[] = $row;
			}
		}

		return $matching;
	}//end ofKind()

	/**
	 * The first candidate naming the case's organisation, else its service, else its priority.
	 *
	 * @param array<int, array<string, mixed>> $candidates The definitions of the wanted kind.
	 * @param array<string, mixed>             $context    The case's own values.
	 *
	 * @return array{definition: array<string, mixed>, resolvedFrom: string}|null The match and its rule.
	 */
	private static function byScope(array $candidates, array $context): ?array {
		foreach (self::scopeOf(values: $context) as $field => $wanted) {
			foreach ($candidates as $candidate) {
				if (trim((string)($candidate[$field] ?? '')) === $wanted) {
					return ['definition' => $candidate, 'resolvedFrom' => $field];
				}
			}
		}

		return null;
	}//end byScope()

	/**
	 * The id of the second term the case type picks: `termDefinition` in the
	 * context, else read off the case type named by `caseTypeId`.
	 *
	 * A case type that cannot be read picks nothing: the case still gets its
	 * general term, as it did before a case type could pick one, rather than
	 * no term at all.
	 *
	 * @param array<string, mixed> $context The case's values.
	 *
	 * @return string The definition id, or ''.
	 *
	 * @spec openspec/specs/complaint-management/spec.md#requirement-a-case-type-can-pick-a-second-statutory-term-req-cmp-ct-03
	 */
	private function pickOf(array $context): string {
		$named = trim((string)($context['termDefinition'] ?? ''));
		$caseTypeId = trim((string)($context['caseTypeId'] ?? ''));
		if ($named !== '' || $caseTypeId === '' || $this->declarations === null) {
			return $named;
		}

		try {
			return $this->declarations->forCaseType(caseTypeId: $caseTypeId)['statutoryTermDefinition'];
		} catch (\Throwable) {
			return '';
		}
	}//end pickOf()

	/**
	 * The candidate the case type picked by id.
	 *
	 * @param array<int, array<string, mixed>> $candidates The definitions of the wanted kind.
	 * @param string                           $id         The id the case type names; empty for none.
	 *
	 * @return array{definition: array<string, mixed>, resolvedFrom: string}|null The pick and its rule.
	 *
	 * @spec openspec/specs/complaint-management/spec.md#requirement-a-case-type-can-pick-a-second-statutory-term-req-cmp-ct-03
	 */
	private static function picked(array $candidates, string $id): ?array {
		if ($id === '') {
			return null;
		}

		foreach ($candidates as $candidate) {
			if ((string)($candidate['id'] ?? '') === $id) {
				return ['definition' => $candidate, 'resolvedFrom' => self::PICKED];
			}
		}

		return null;
	}//end picked()

	/**
	 * The case type's own definition, naming no narrower scope.
	 * A definition only a case type's pick applies is never its default.
	 *
	 * @param array<int, array<string, mixed>> $candidates The definitions of the wanted kind.
	 *
	 * @return array{definition: array<string, mixed>, resolvedFrom: string}|null The fallback and its rule.
	 */
	private static function general(array $candidates): ?array {
		foreach ($candidates as $candidate) {
			if (($candidate['pickedByCaseType'] ?? false) !== true && self::scopeOf(values: $candidate) === []) {
				return ['definition' => $candidate, 'resolvedFrom' => self::FALLBACK];
			}
		}

		return null;
	}//end general()

	/**
	 * The organisation, service and priority a set of values names, in that order, trimmed.
	 *
	 * @param array<string, mixed> $values A case's values or a definition.
	 *
	 * @return array<string, string> The non-empty ones, by field.
	 */
	private static function scopeOf(array $values): array {
		$scope = [];
		foreach (self::ORDER as $field) {
			$value = trim((string)($values[$field] ?? ''));
			if ($value !== '') {
				$scope[$field] = $value;
			}
		}

		return $scope;
	}//end scopeOf()

	/**
	 * One resolution, with the snapshot that explains it later.
	 *
	 * @param array{definition: array<string, mixed>, resolvedFrom: string} $chosen The definition and the rule that chose it.
	 * @param TermAsk                                                         $ask    The zaaktype and the case's own values.
	 *
	 * @return array{definition: array<string, mixed>, resolvedFrom: string, snapshot: array<string, mixed>}
	 */
	private function answer(array $chosen, TermAsk $ask): array {
		$snapshot = [
			'caseType' => $ask->caseType,
			'organisation' => trim((string)($ask->context['organisation'] ?? '')),
			'service' => trim((string)($ask->context['service'] ?? '')),
			'priority' => trim((string)($ask->context['priority'] ?? '')),
			'durationDays' => (int)($chosen['definition']['standardDurationDays'] ?? 0),
			'deadlineDefinition' => (string)($chosen['definition']['id'] ?? ''),
		];
		$condition = self::conditionOf(definition: $chosen['definition']);
		if ($condition !== []) {
			// The condition that chose the definition, so the term card can name it.
			$snapshot['whenCase'] = $condition;
		}

		$snapshot['resolvedAt'] = (new DateTimeImmutable())->format('Y-m-d\\TH:i:sP');

		return [
			'definition' => $chosen['definition'],
			'resolvedFrom' => $chosen['resolvedFrom'],
			'snapshot' => $snapshot,
		];
	}//end answer()
}//end class
