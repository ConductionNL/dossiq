<?php

/**
 * Dossiq KCC Routing Engine
 *
 * Evaluates KCC routing rules against a contact moment to determine the
 * destination domain/team, and ranks candidate agents by workload, skill
 * match and contact continuity. The matching and ranking logic is pure and
 * deterministic so it can be exercised by unit tests without OpenRegister.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Kcc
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
 * @spec openspec/changes/archive/2026-06-13-kcc-klantcontact-integratie/tasks.md#TASK-KCC-03
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Kcc;

use DateTimeImmutable;

/**
 * Deterministic routing-rule evaluation and agent ranking for the KCC.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-06-13-kcc-klantcontact-integratie/tasks.md#TASK-KCC-03
 */
class RoutingEngine {
	/**
	 * Evaluate routing rules against a contact moment.
	 *
	 * Rules are evaluated in ascending priority order; the FIRST enabled rule
	 * whose conditions all match wins. Returns the matched rule plus the
	 * resolved domain/team, or null when nothing matches.
	 *
	 * DEPRECATED (kcc-routing-onto-or-decision-tables): runtime routing goes
	 * through {@see RoutingTableEvaluator}, which compiles these rules onto
	 * OpenRegister's shared decision-table evaluator. This method stays ONLY
	 * as the parity oracle — KccRoutingParityTest drives both paths over one
	 * fixture matrix — until the staged retirement in that change's tasks.
	 * Do not add new callers. Agent ranking below is NOT deprecated.
	 *
	 * @param array<int, array<string, mixed>> $rules Routing rules.
	 * @param array<string, mixed> $contactMoment The contact moment.
	 * @param \DateTimeImmutable|null $now Reference time (for time-of-day rules).
	 *
	 * @return array<string, mixed>|null The routing result, or null when unmatched.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-klantcontact-integratie/tasks.md#TASK-KCC-03
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function evaluate(array $rules, array $contactMoment, ?\DateTimeImmutable $now = null): ?array {
		$now = ($now ?? new DateTimeImmutable());

		return $this->firstMatch(
			enabled: (new RoutingRuleOrder())->enabledByPriority(rules: $rules),
			moment: ['contactMoment' => $contactMoment, 'now' => $now]
		);
	}//end evaluate()

	/**
	 * The routing result of the first rule that matches the contact moment.
	 *
	 * @param array<int, array<string, mixed>>                                       $enabled The enabled rules, by priority.
	 * @param array{contactMoment: array<string, mixed>, now: \DateTimeImmutable} $moment  The contact moment and the reference time.
	 *
	 * @return array<string, mixed>|null The routing result, or null when unmatched.
	 */
	private function firstMatch(array $enabled, array $moment): ?array {
		foreach ($enabled as $rule) {
			if ($this->ruleMatches(rule: $rule, contactMoment: $moment['contactMoment'], now: $moment['now']) === true) {
				return [
					'rule' => ($rule['name'] ?? ''),
					'assignedDomain' => ($rule['assignedDomain'] ?? ''),
					'assignedTeam' => ($rule['assignedTeam'] ?? ''),
					'escalationTeam' => ($rule['escalationTeam'] ?? ''),
				];
			}
		}

		return null;
	}//end firstMatch()

	/**
	 * Determine whether every condition of a rule matches the contact moment.
	 *
	 * @param array<string, mixed> $rule The routing rule.
	 * @param array<string, mixed> $contactMoment The contact moment.
	 * @param \DateTimeImmutable $now Reference time.
	 *
	 * @return bool True when all conditions match.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-klantcontact-integratie/tasks.md#TASK-KCC-03
	 */
	public function ruleMatches(array $rule, array $contactMoment, \DateTimeImmutable $now): bool {
		$conditions = ($rule['matchConditions'] ?? []);
		if (is_array($conditions) === false || $conditions === []) {
			return false;
		}

		$haystack = strtolower(
			trim(
				((string)($contactMoment['subject'] ?? '')) . ' ' . ((string)($contactMoment['summary'] ?? ''))
			)
		);

		return $this->allConditionsMatch(
			conditions: $conditions,
			probe: ['contactMoment' => $contactMoment, 'haystack' => $haystack, 'now' => $now]
		);
	}//end ruleMatches()

	/**
	 * Whether every condition is a condition and matches.
	 *
	 * @param array<mixed>                                                                         $conditions The rule's conditions.
	 * @param array{contactMoment: array<string, mixed>, haystack: string, now: \DateTimeImmutable} $probe      The contact moment,
	 *                                                                                                          its lower-cased subject + summary
	 *                                                                                                          and the reference time.
	 *
	 * @return bool True when all conditions match.
	 */
	private function allConditionsMatch(array $conditions, array $probe): bool {
		foreach ($conditions as $condition) {
			if (is_array($condition) === false) {
				return false;
			}

			if ($this->conditionMatches(condition: $condition, probe: $probe) === false) {
				return false;
			}
		}

		return true;
	}//end allConditionsMatch()

	/**
	 * Evaluate a single routing condition.
	 *
	 * @param array<string, mixed>                                                                 $condition The condition.
	 * @param array{contactMoment: array<string, mixed>, haystack: string, now: \DateTimeImmutable} $probe     The contact moment,
	 *                                                                                                        its lower-cased subject + summary
	 *                                                                                                        and the reference time.
	 *
	 * @return bool True when the condition matches.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function conditionMatches(array $condition, array $probe): bool {
		$contactMoment = $probe['contactMoment'];
		$haystack = $probe['haystack'];
		$now = $probe['now'];
		$type = (string)($condition['type'] ?? '');
		$value = (string)($condition['value'] ?? '');

		switch ($type) {
			case 'keyword':
				return (str_contains($haystack, strtolower($value)) === true);
			case 'regex':
				// Anchor-free, case-insensitive match. Delimiters are added
				// here so rule authors never inject raw delimiters.
				$pattern = '/' . str_replace('/', '\/', $value) . '/i';
				return (preg_match($pattern, $haystack) === 1);
			case 'channel':
				return (((string)($contactMoment['channel'] ?? '')) === $value);
			case 'customer_type':
				return ((new RoutingRuleOrder())->customerType(contactMoment: $contactMoment) === $value);
			case 'time_of_day':
				return $this->timeOfDayMatches(value: $value, now: $now);
			case 'day_of_week':
				return (strtolower($now->format('l')) === strtolower($value));
			default:
				return false;
		}//end switch
	}//end conditionMatches()

	/**
	 * Evaluate a time-of-day condition such as "after_17:00" or "before_09:00".
	 *
	 * @param string $value The condition value.
	 * @param \DateTimeImmutable $now Reference time.
	 *
	 * @return bool True when the time-of-day window matches.
	 */
	private function timeOfDayMatches(string $value, \DateTimeImmutable $now): bool {
		if (preg_match('/^(after|before)_(\d{1,2}):(\d{2})$/', $value, $matches) !== 1) {
			return false;
		}

		$boundary = ((int)$matches[2] * 60) + (int)$matches[3];
		$current = ((int)$now->format('G') * 60) + (int)$now->format('i');

		if ($matches[1] === 'after') {
			return ($current >= $boundary);
		}

		return ($current < $boundary);
	}//end timeOfDayMatches()

	/**
	 * Rank candidate agents for an assigned team.
	 *
	 * Agents are scored on availability (must be available), workload
	 * (lower is better), skill match against the routing domain/tags, and
	 * recent-contact continuity with the same customer. Returns at most
	 * $limit candidates, each annotated with a human-readable motivation.
	 *
	 * @param array<int, array<string, mixed>> $agents Candidate agents.
	 * @param string $team The assigned team.
	 * @param array<string, mixed> $contactMoment The contact moment.
	 * @param int $limit Maximum results.
	 *
	 * @return array<int, array<string, mixed>> Ranked agents with motivation.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-klantcontact-integratie/tasks.md#TASK-KCC-03
	 */
	public function rankAgents(array $agents, string $team, array $contactMoment, int $limit = 3): array {
		$scored = $this->scoredAgents(available: $this->availableIn(agents: $agents, team: $team), contactMoment: $contactMoment);

		$result = [];
		foreach (array_slice($scored, 0, max(0, $limit)) as $entry) {
			$result[] = $this->rankedAgent(entry: $entry);
		}

		return $result;
	}//end rankAgents()

	/**
	 * Score the available agents for the contact moment, lowest score first.
	 *
	 * @param array<int, array<string, mixed>> $available     The available agents.
	 * @param array<string, mixed>             $contactMoment The contact moment.
	 *
	 * @return array<int, array<string, mixed>> The scored entries, sorted.
	 */
	private function scoredAgents(array $available, array $contactMoment): array {
		$wanted = [
			'domain' => strtolower((string)($contactMoment['assignedDomain'] ?? '')),
			'tags' => array_map('strtolower', (array)($contactMoment['tags'] ?? [])),
			'customerRef' => (string)($contactMoment['customerRef'] ?? ''),
		];

		$scored = [];
		foreach ($available as $agent) {
			$scored[] = $this->scoreAgent(agent: $agent, wanted: $wanted);
		}

		usort(
			$scored,
			static function (array $first, array $second): int {
				return ($first['score'] <=> $second['score']);
			}
		);

		return $scored;
	}//end scoredAgents()

	/**
	 * The available agents, of the team when one is named.
	 *
	 * @param array<int, array<string, mixed>> $agents The agents.
	 * @param string                           $team   The team, or '' for any.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function availableIn(array $agents, string $team): array {
		return array_values(
			array_filter(
				$agents,
				static function (array $agent) use ($team): bool {
					return (($agent['currentStatus'] ?? 'offline') === 'available'
						&& ($team === '' || ((string)($agent['team'] ?? '')) === $team));
				}
			)
		);
	}//end availableIn()

	/**
	 * One ranked agent as the suggestion list shows it.
	 *
	 * @param array<string, mixed> $entry The scored agent.
	 *
	 * @return array<string, mixed>
	 */
	private function rankedAgent(array $entry): array {
		$agent = $entry['agent'];

		return [
			'userRef' => (string)($agent['userRef'] ?? ''),
			'workload' => $entry['workload'],
			'skills' => (array)($agent['skills'] ?? []),
			'skillMatch' => $entry['skillMatch'],
			'continuity' => $entry['continuity'],
			'motivation' => $this->motivation(agent: $agent, entry: $entry),
		];
	}//end rankedAgent()

	/**
	 * Score a single candidate agent for ranking.
	 *
	 * Lower score sorts first: workload dominates, a skill match and recent
	 * contact continuity each reduce the effective score.
	 *
	 * @param array<string, mixed>                                              $agent  The candidate agent.
	 * @param array{domain: string, tags: array<int, string>, customerRef: string} $wanted Lower-cased routing domain and contact tags,
	 *                                                                                     and the contact's customer reference.
	 *
	 * @return array<string, mixed> The scored entry.
	 */
	private function scoreAgent(array $agent, array $wanted): array {
		$domain = $wanted['domain'];
		$tags = $wanted['tags'];
		$customerRef = $wanted['customerRef'];
		$skills = array_map('strtolower', (array)($agent['skills'] ?? []));
		$skillMatch = (in_array($domain, $skills, true) === true);
		if ($skillMatch === false) {
			$skillMatch = (array_intersect($tags, $skills) !== []);
		}

		$continuity = ($customerRef !== ''
			&& ((string)($agent['lastContactCustomerRef'] ?? '')) === $customerRef);

		$workload = (int)($agent['currentWorkload'] ?? 0);

		$score = $workload;
		if ($skillMatch === true) {
			$score -= 100;
		}

		if ($continuity === true) {
			$score -= 50;
		}

		return [
			'agent' => $agent,
			'score' => $score,
			'skillMatch' => $skillMatch,
			'continuity' => $continuity,
			'workload' => $workload,
		];
	}//end scoreAgent()

	/**
	 * Build a human-readable motivation string for an agent suggestion.
	 *
	 * @param array<string, mixed> $agent The agent.
	 * @param array<string, mixed> $entry The scored entry.
	 *
	 * @return string The motivation.
	 */
	private function motivation(array $agent, array $entry): string {
		$parts = [];
		$parts[] = $entry['workload'] . ' open zaken';

		$skills = (array)($agent['skills'] ?? []);
		if ($skills !== []) {
			$parts[] = implode(', ', $skills);
		}

		if ($entry['continuity'] === true) {
			$parts[] = 'eerder contact gehad';
		}

		return ((string)($agent['userRef'] ?? '')) . ': ' . implode(' - ', $parts);
	}//end motivation()
}//end class
