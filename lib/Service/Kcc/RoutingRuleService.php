<?php

/**
 * Dossiq KCC Routing Rule Service
 *
 * Loads and persists KCC routing rules and KCC agents from OpenRegister, and
 * produces a routing decision plus ranked agent suggestions for a contact
 * moment. Rule evaluation goes through {@see RoutingTableEvaluator} — the
 * rules compiled onto OpenRegister's shared decision-table evaluator
 * (openregister#3329) — while agent ranking stays on the pure
 * {@see RoutingEngine}, which is KCC domain logic, not a rule engine.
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
 * @spec openspec/changes/archive/2026-06-13-kcc-klantcontact-integratie/tasks.md#TASK-KCC-17
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Kcc;

use OCA\Dossiq\Kernel\Contracts\RoutingRuleServiceInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Support\SerialisedResult;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use Override;

/**
 * Persists routing rules / agents and drives the routing engine.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-06-13-kcc-klantcontact-integratie/tasks.md#TASK-KCC-17
 */
class RoutingRuleService implements RoutingRuleServiceInterface {

	use SearchesObjects;

	use ResolvesKccStore;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService The settings service.
	 * @param RoutingEngine $routingEngine The pure agent-ranking engine (and the
	 *                                     parity oracle for rule evaluation
	 *                                     during its staged retirement).
	 * @param RoutingTableEvaluator $tableRouting Rule evaluation on the shared
	 *                                            decision-table engine.
	 */
	public function __construct(
		private SettingsService $settingsService,
		private RoutingEngine $routingEngine,
		private RoutingTableEvaluator $tableRouting,
	) {
	}//end __construct()

	/**
	 * List all routing rules.
	 *
	 * @return array<int, array<string, mixed>> The routing rules.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-klantcontact-integratie/tasks.md#TASK-KCC-17
	 */
	#[Override]
	public function listRules(): array {
		[$objectService, $register, $schema] = $this->resolve(schemaKey: 'routing_rule_schema');
		$results = $objectService->findAll(['filters' => ['register' => (int)$register, 'schema' => (int)$schema]]);
		return array_map([$this, 'toArray'], $results);
	}//end listRules()

	/**
	 * Create a routing rule.
	 *
	 * @param array<string, mixed> $data The rule data.
	 *
	 * @return array<string, mixed> The saved rule.
	 *
	 * @throws OCSBadRequestException When validation fails.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-klantcontact-integratie/tasks.md#TASK-KCC-17
	 */
	#[Override]
	public function createRule(array $data): array {
		$payload = $this->validateRule(data: $data);
		[$objectService, $register, $schema] = $this->resolve(schemaKey: 'routing_rule_schema');
		return $this->toArray(
			value: $objectService->saveObject(
				object: $payload,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
			)
		);
	}//end createRule()

	/**
	 * Update a routing rule.
	 *
	 * @param string $id The rule id.
	 * @param array<string, mixed> $data The rule data.
	 *
	 * @return array<string, mixed> The saved rule.
	 *
	 * @throws OCSBadRequestException When validation fails.
	 * @throws OCSNotFoundException   When no rule has this id.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-klantcontact-integratie/tasks.md#TASK-KCC-17
	 */
	#[Override]
	public function updateRule(string $id, array $data): array {
		$payload = $this->validateRule(data: $data);
		[$objectService, $register, $schema] = $this->resolve(schemaKey: 'routing_rule_schema');
		// An update names a rule that exists; saving under an unknown id would create one.
		if ($this->findObjectAsArray(objectService: $objectService, register: $register, schema: $schema, id: $id) === null) {
			throw new OCSNotFoundException('Routing rule not found');
		}

		return $this->toArray(
			value: $objectService->saveObject(
				object: $payload,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: (string)$id)
			)
		);
	}//end updateRule()

	/**
	 * Delete a routing rule.
	 *
	 * @param string $id The rule id.
	 *
	 * @return void
	 *
	 * @throws OCSNotFoundException When no rule has this id.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-klantcontact-integratie/tasks.md#TASK-KCC-17
	 */
	#[Override]
	public function deleteRule(string $id): void {
		[$objectService, $register, $schema] = $this->resolve(schemaKey: 'routing_rule_schema');
		if ($this->findObjectAsArray(objectService: $objectService, register: $register, schema: $schema, id: $id) === null) {
			throw new OCSNotFoundException('Routing rule not found');
		}

		$objectService->deleteObject(new ObjectDeletion(uuid: $id, target: new ObjectFindTarget(register: $register, schema: $schema)));
	}//end deleteRule()

	/**
	 * Evaluate routing for a contact moment and rank candidate agents.
	 *
	 * @param array<string, mixed> $contactMoment The contact moment.
	 * @param \DateTimeImmutable|null $now Reference time.
	 *
	 * @return array<string, mixed> The routing decision plus agent suggestions.
	 *
	 * @spec openspec/specs/kcc-routing/spec.md#requirement-routing-rules-evaluate-through-the-shared-decision-table-engine
	 */
	#[Override]
	public function route(array $contactMoment, ?\DateTimeImmutable $now = null): array {
		$rules = $this->rulesForRouting();
		$routing = $this->tableRouting->route(rules: $rules, contactMoment: $contactMoment, now: $now);

		if ($routing === null) {
			return ['matched' => false, 'suggestedAgents' => []];
		}

		$call = ['agents' => $this->listAgents(), 'contactMoment' => $contactMoment, 'routing' => $routing];
		$ranked = $this->rankPrimaryTeam(call: $call);

		[$ranked, $escalated] = $this->withEscalation(ranked: $ranked, call: $call);

		return $this->routingDecision(routing: $routing, ranking: ['escalated' => $escalated, 'ranked' => $ranked]);
	}//end route()

	/**
	 * Every routing rule, read past the caller's RBAC, for evaluation only.
	 *
	 * Rules are configuration, not personal data, and an agent who routes a
	 * contact holds no read grant on them, so a scoped read left every
	 * non-admin unrouted. The read stays within the caller's organisation and
	 * serves route() only; listRules() keeps the caller's RBAC.
	 *
	 * @return array<int, array<string, mixed>> The routing rules.
	 *
	 * @spec openspec/specs/kcc-routing/spec.md#requirement-routing-rules-evaluate-through-the-shared-decision-table-engine
	 */
	private function rulesForRouting(): array {
		[$objectService, $register, $schema] = $this->resolve(schemaKey: 'routing_rule_schema');
		return $this->searchObjectsAsArraysPastReadRules(
			objectService: $objectService,
			register: $register,
			schema: $schema,
			filters: ['_limit' => 1000]
		);
	}//end rulesForRouting()

	/**
	 * Rank the agents of the routed team for the contact moment.
	 *
	 * @param array<string, mixed> $call The agents, the contact moment and the routing decision, naming the team.
	 *
	 * @return array<int, array<string, mixed>> The ranked agents.
	 *
	 * @spec openspec/specs/kcc-routing/spec.md#requirement-routing-rules-evaluate-through-the-shared-decision-table-engine
	 */
	private function rankPrimaryTeam(array $call): array {
		['agents' => $agents, 'contactMoment' => $contactMoment, 'routing' => $routing] = $call;
		return $this->routingEngine->rankAgents(
			agents: $agents,
			team: (string)($routing['assignedTeam'] ?? ''),
			contactMoment: array_merge($contactMoment, ['assignedDomain' => ($routing['assignedDomain'] ?? '')]),
		);
	}//end rankPrimaryTeam()

	/**
	 * Fall back to the escalation team when nobody in the primary team is available.
	 *
	 * @param array<int, array<string, mixed>> $ranked The primary team's ranking.
	 * @param array<string, mixed> $call The agents, the contact moment and the routing decision.
	 *
	 * @return array{0: array<int, array<string, mixed>>, 1: bool} The ranking, and whether it escalated.
	 *
	 * @spec openspec/specs/kcc-routing/spec.md#requirement-routing-rules-evaluate-through-the-shared-decision-table-engine
	 */
	private function withEscalation(array $ranked, array $call): array {
		['agents' => $agents, 'contactMoment' => $contactMoment, 'routing' => $routing] = $call;
		// Escalation: if no agent is available in the primary team, fall back
		// to the configured escalation team.
		$escalated = false;
		if ($ranked === [] && ((string)($routing['escalationTeam'] ?? '')) !== '') {
			$ranked = $this->routingEngine->rankAgents(
				agents: $agents,
				team: (string)$routing['escalationTeam'],
				contactMoment: $contactMoment,
			);
			$escalated = true;
		}

		return [$ranked, $escalated];
	}//end withEscalation()

	/**
	 * The routing decision with its agent suggestions.
	 *
	 * @param array<string, mixed> $routing The routing decision.
	 * @param array{escalated: bool, ranked: array<int, array<string, mixed>>} $ranking Whether the escalation team was
	 *                                                                                 used, and the ranked agents.
	 *
	 * @return array<string, mixed> The routing decision plus agent suggestions.
	 *
	 * @spec openspec/specs/kcc-routing/spec.md#requirement-routing-rules-evaluate-through-the-shared-decision-table-engine
	 */
	private function routingDecision(array $routing, array $ranking): array {
		return [
			'matched' => true,
			'assignedDomain' => ($routing['assignedDomain'] ?? ''),
			'assignedTeam' => (string)($routing['assignedTeam'] ?? ''),
			'rule' => ($routing['rule'] ?? ''),
			'escalated' => $ranking['escalated'],
			'suggestedAgents' => $ranking['ranked'],
		];
	}//end routingDecision()

	/**
	 * List all KCC agents.
	 *
	 * @return array<int, array<string, mixed>> The agents.
	 *
	 * @spec openspec/specs/kcc-routing/spec.md#requirement-routing-rules-evaluate-through-the-shared-decision-table-engine
	 */
	public function listAgents(): array {
		[$objectService, $register, $schema] = $this->resolve(schemaKey: 'kcc_agent_schema');
		$results = $objectService->findAll(['filters' => ['register' => (int)$register, 'schema' => (int)$schema]]);
		return array_map([$this, 'toArray'], $results);
	}//end listAgents()

	/**
	 * Validate and normalise a routing rule payload.
	 *
	 * @param array<string, mixed> $data The rule data.
	 *
	 * @return array<string, mixed> The validated payload.
	 *
	 * @throws OCSBadRequestException When validation fails.
	 */
	private function validateRule(array $data): array {
		$name = $this->requiredRuleName(data: $data);

		$valid = $this->validConditions(data: $data);

		return [
			'name' => $name,
			'priority' => (int)($data['priority'] ?? 0),
			'matchConditions' => $valid,
			'assignedDomain' => trim((string)($data['assignedDomain'] ?? '')),
			'assignedTeam' => trim((string)($data['assignedTeam'] ?? '')),
			'escalationTeam' => trim((string)($data['escalationTeam'] ?? '')),
			'enabled' => (bool)($data['enabled'] ?? true),
		];
	}//end validateRule()

	/**
	 * The rule's name, refusing an empty one.
	 *
	 * @param array<string, mixed> $data The rule data.
	 *
	 * @return string The trimmed name.
	 *
	 * @throws OCSBadRequestException When the name is empty.
	 */
	private function requiredRuleName(array $data): string {
		$name = trim((string)($data['name'] ?? ''));
		if ($name === '') {
			throw new OCSBadRequestException('Rule name is required');
		}

		return $name;
	}//end requiredRuleName()

	/**
	 * The rule's match conditions, validated.
	 *
	 * @param array<string, mixed> $data The rule data.
	 *
	 * @return array<int, array{type: string, value: string}> The conditions.
	 *
	 * @throws OCSBadRequestException When the conditions are no array or a type is unknown.
	 */
	private function validConditions(array $data): array {
		$conditions = ($data['matchConditions'] ?? []);
		if (is_array($conditions) === false) {
			throw new OCSBadRequestException('matchConditions must be an array');
		}

		$valid = [];
		foreach ($conditions as $condition) {
			if (is_array($condition) === false) {
				continue;
			}

			$valid[] = $this->validCondition(condition: $condition);
		}

		return $valid;
	}//end validConditions()

	/**
	 * One match condition, validated.
	 *
	 * @param array<string, mixed> $condition The condition.
	 *
	 * @return array{type: string, value: string} The condition.
	 *
	 * @throws OCSBadRequestException When the type is unknown.
	 */
	private function validCondition(array $condition): array {
		$type = (string)($condition['type'] ?? '');
		if (in_array($type, ['keyword', 'regex', 'channel', 'customer_type', 'time_of_day', 'day_of_week'], true) === false) {
			throw new OCSBadRequestException('Invalid condition type: ' . $type);
		}

		return ['type' => $type, 'value' => (string)($condition['value'] ?? '')];
	}//end validCondition()

	/**
	 * Resolve the ObjectService and register/schema identifiers.
	 *
	 * @param string $schemaKey The app-config key holding the schema id.
	 *
	 * @return array{0: object, 1: string, 2: string} ObjectService, register, schema.
	 *
	 * @throws OCSBadRequestException When OpenRegister is unavailable or unconfigured.
	 */
	private function resolve(string $schemaKey): array {
		return $this->kccStore(schemaKey: $schemaKey, unconfigured: 'KCC schema is not configured');
	}//end resolve()

	/**
	 * Normalise an ObjectService result to a plain array.
	 *
	 * @param mixed $value The value to normalise.
	 *
	 * @return array<string, mixed> The normalised array.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function toArray(mixed $value): array {
		return (new SerialisedResult())->arrayOf(value: $value);
	}//end toArray()
}//end class
