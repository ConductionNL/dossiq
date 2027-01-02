<?php

/**
 * Projects a case type's rules onto the engines that own their actions.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseType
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
 * @spec openspec/specs/case-types/spec.md#requirement-rules-are-evaluated-by-the-engines-that-own-the-actions
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseType;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\LanguageMapText;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Run at publish, next to the status field rule projection.
 *
 * Dossiq evaluates no rule. An action no engine performs on its own (add a
 * task) becomes a guarded flow in OpenRegister's flow engine, one per action,
 * owned by the publisher and published at once. The flows of a case type are
 * replaced on every publish: the ones a rule no longer declares are deleted,
 * so a rule switched off or removed stops acting.
 *
 * An action this projection does not carry yet is named in the warnings
 * publication returns, so a rule that would do nothing never reads as active.
 *
 * @spec openspec/specs/case-types/spec.md#requirement-rules-are-evaluated-by-the-engines-that-own-the-actions
 */
class CaseTypeRuleProjector {

	/**
	 * Flows read per page when looking for a case type's rule flows.
	 *
	 * @var integer
	 */
	private const FLOW_PAGE = 100;

	/**
	 * Constructor.
	 *
	 * @param CaseTypeStore $store Reads the case type.
	 * @param SettingsService $settings The register and case schema.
	 * @param CaseTypeRuleSources $sources The rule flow document, the case type resolver and the condition logic.
	 * @param ContainerInterface $container OpenRegister's flow services.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CaseTypeStore $store,
		private readonly SettingsService $settings,
		private readonly CaseTypeRuleSources $sources,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The flow documents a case type's enabled rules project to, and the actions left over.
	 *
	 * Pure apart from reading the case type and the settings.
	 *
	 * @param string $caseTypeId The case type uuid.
	 *
	 * @return array{flows: array<int, array<string, mixed>>, unprojected: array<int, string>} The plan.
	 *
	 * @spec openspec/specs/case-types/spec.md#requirement-rules-are-evaluated-by-the-engines-that-own-the-actions
	 */
	public function plan(string $caseTypeId): array {
		$caseType = $this->store->readCaseType(caseTypeId: $caseTypeId);
		$scope = $this->scopeOf(caseTypeId: $caseTypeId, caseType: $caseType);
		$flows = [];
		$unprojected = [];
		foreach ((array)($caseType['rules'] ?? []) as $rule) {
			if (is_array($rule) === false || ($rule['enabled'] ?? true) === false) {
				continue;
			}

			$projected = $this->projectRule(rule: $rule, scope: $scope);
			array_push($flows, ...$projected['flows']);
			array_push($unprojected, ...$projected['unprojected']);
		}

		return ['flows' => $flows, 'unprojected' => $unprojected];
	}//end plan()

	/**
	 * Project the actions of one enabled rule into flow documents.
	 *
	 * @param array<string, mixed> $rule  The rule.
	 * @param RuleFlowScope        $scope The scope the flows run in.
	 *
	 * @return array{flows: array<int, array<string, mixed>>, unprojected: array<int, string>} The documents built, and the actions that could not be.
	 */
	private function projectRule(array $rule, RuleFlowScope $scope): array {
		$flows = [];
		$unprojected = [];
		foreach ($this->flowActions(rule: $rule, caseTypeId: $scope->caseTypeId) as $action) {
			$document = $this->sources->documents->build(rule: $rule, action: $action, scope: $scope);
			if ($document === null) {
				$unprojected[] = (string)($rule['id'] ?? '?') . ': ' . (string)($action['action'] ?? '?');
				continue;
			}

			$flows[] = $document;
		}

		return ['flows' => $flows, 'unprojected' => $unprojected];
	}//end projectRule()

	/**
	 * The actions of a rule that project to a flow: every action but an entry requirement.
	 *
	 * @param array<string, mixed> $rule       The rule.
	 * @param string               $caseTypeId The case type id.
	 *
	 * @return array<int|string, array<mixed>> The actions, each as an array.
	 */
	private function flowActions(array $rule, string $caseTypeId): array {
		return array_filter(
			array_map(static fn (mixed $action): array => (array)$action, (array)($rule['actions'] ?? [])),
			fn (array $action): bool => $this->entryRequirementOf(rule: $rule, scoped: ['action' => $action, 'caseTypeId' => $caseTypeId]) === null
		);
	}//end flowActions()

	/**
	 * The case type every flow of this plan belongs to.
	 *
	 * @param string               $caseTypeId The case type uuid.
	 * @param array<string, mixed> $caseType   The case type.
	 *
	 * @return RuleFlowScope The scope.
	 */
	private function scopeOf(string $caseTypeId, array $caseType): RuleFlowScope {
		$title = (new LanguageMapText())->textOr(value: ($caseType['title'] ?? null), fallback: $caseTypeId);
		$register = $this->settings->getConfigValue(key: 'register');
		$schema = $this->settings->getConfigValue(key: 'case_schema');

		return new RuleFlowScope(
			caseTypeId: $caseTypeId,
			caseTypeTitle: $title,
			cases: ['register' => $register, 'schema' => $schema],
			definitionNames: $this->definitionNames(caseTypeId: $caseTypeId)
		);
	}//end scopeOf()

	/**
	 * What each status requires before a case enters it, from the case type's rules.
	 *
	 * Written onto the case type at publish as `entryRequirements`, keyed by
	 * statusType uuid, and read by dossiq's StatusEntryRequirementsGuard. A rule
	 * on entering a status becomes a requirement; its other conditions travel
	 * with it as JSONLogic, so it applies only while they hold.
	 *
	 * @param array<string, mixed> $caseType The case type, with its rules.
	 *
	 * @return array<string, array<int, array<string, mixed>>> The requirements.
	 *
	 * @spec openspec/specs/case-types/spec.md#requirement-rules-are-evaluated-by-the-engines-that-own-the-actions
	 */
	public function entryRequirements(array $caseType): array {
		$requirements = [];
		foreach ((array)($caseType['rules'] ?? []) as $rule) {
			if (is_array($rule) === false || ($rule['enabled'] ?? true) === false) {
				continue;
			}

			foreach ((array)($rule['actions'] ?? []) as $action) {
				$requirement = $this->entryRequirementOf(
					rule: $rule,
					scoped: ['action' => (array)$action, 'caseTypeId' => (string)($caseType['id'] ?? '')]
				);
				if ($requirement !== null) {
					$requirements[(string)$rule['when']['status']][] = $requirement;
				}
			}
		}

		return $requirements;
	}//end entryRequirements()

	/**
	 * The entry requirement one action is, or null when it is not one.
	 *
	 * @param array<string, mixed>                                     $rule   The rule.
	 * @param array{action: array<string, mixed>, caseTypeId: string} $scoped The action, and the case type uuid.
	 *
	 * @return array{documentType: string, rule: string, condition?: array<string, mixed>}|null The requirement.
	 */
	private function entryRequirementOf(array $rule, array $scoped): ?array {
		$action = $scoped['action'];
		$documentType = trim((string)($action['documentType'] ?? ''));
		$status = trim((string)($rule['when']['status'] ?? ''));
		if (($action['action'] ?? null) !== 'requireDocument' || $documentType === '' || $status === ''
			|| ($rule['when']['event'] ?? null) !== 'statusEntered'
		) {
			return null;
		}

		$requirement = ['documentType' => $documentType, 'rule' => (string)($rule['id'] ?? '')];
		$conditions = (array)($rule['conditions'] ?? []);
		if ($conditions !== []) {
			$requirement['condition'] = $this->sources->logic->forRule(caseTypeId: $scoped['caseTypeId'], conditions: $conditions);
		}

		return $requirement;
	}//end entryRequirementOf()

	/**
	 * The names of the case type's property definitions, inherited ones included.
	 *
	 * @param string $caseTypeId The case type uuid.
	 *
	 * @return array<int, string> The names.
	 */
	private function definitionNames(string $caseTypeId): array {
		$rows = (array)($this->sources->resolver?->blueprintFor(caseTypeId: $caseTypeId)['propertyDefinitions'] ?? []);

		return array_values(array_filter(array_map(static fn ($row): string => (string)(((array)$row)['name'] ?? ''), $rows)));
	}//end definitionNames()

	/**
	 * Replace the case type's rule flows with the ones its rules declare now.
	 *
	 * Never raises: a case type publishes even when the flow engine cannot
	 * take the flows. What did not land is returned as warnings.
	 *
	 * @param string $caseTypeId The case type uuid.
	 *
	 * @return array<int, string> Warnings for publication, empty when every rule landed.
	 *
	 * @spec openspec/specs/case-types/spec.md#requirement-rules-are-evaluated-by-the-engines-that-own-the-actions
	 */
	public function publish(string $caseTypeId): array {
		$plan = $this->plan(caseTypeId: $caseTypeId);
		$warnings = $this->unprojectedWarnings(unprojected: $plan['unprojected']);

		$flowService = $this->service(name: 'OCA\OpenRegister\Service\Flow\FlowService');
		if ($flowService === null) {
			if ($plan['flows'] !== []) {
				$warnings[] = 'The rules were not published: this instance has no OpenRegister flow engine.';
			}

			return $warnings;
		}

		$warnings = array_merge($warnings, $this->removeExisting(flowService: $flowService, caseTypeId: $caseTypeId));
		$warnings = array_merge($warnings, $this->createFlows(flowService: $flowService, flows: $plan['flows']));

		return $warnings;
	}//end publish()

	/**
	 * One warning per rule action the plan could not carry out.
	 *
	 * @param array<int, string> $unprojected The rule actions left out of the plan.
	 *
	 * @return array<int, string> The warnings.
	 */
	private function unprojectedWarnings(array $unprojected): array {
		$warnings = [];
		foreach ($unprojected as $action) {
			$warnings[] = 'Rule action ' . $action . ' is not carried out: it names no target, or a required document '
				. 'names no status to enter.';
		}

		return $warnings;
	}//end unprojectedWarnings()

	/**
	 * Delete the rule flows published earlier for the case type.
	 *
	 * @param object $flowService OpenRegister's FlowService.
	 * @param string $caseTypeId  The case type uuid.
	 *
	 * @return array<int, string> A warning per flow that could not be removed.
	 */
	private function removeExisting(object $flowService, string $caseTypeId): array {
		$warnings = [];
		foreach ($this->existing(flowService: $flowService, caseTypeId: $caseTypeId) as $uuid) {
			try {
				$flowService->delete($uuid);
			} catch (Throwable $e) {
				$warnings[] = 'An earlier rule flow could not be removed: ' . $e->getMessage();
			}
		}

		return $warnings;
	}//end removeExisting()

	/**
	 * Create the planned rule flows.
	 *
	 * @param object                           $flowService OpenRegister's FlowService.
	 * @param array<int, array<string, mixed>> $flows       The flow documents.
	 *
	 * @return array<int, string> A warning per flow that could not be created.
	 */
	private function createFlows(object $flowService, array $flows): array {
		$warnings = [];
		foreach ($flows as $document) {
			$warning = $this->create(flowService: $flowService, document: $document);
			if ($warning !== null) {
				$warnings[] = $warning;
			}
		}

		return $warnings;
	}//end createFlows()

	/**
	 * Store and publish one rule flow.
	 *
	 * @param object $flowService OpenRegister's FlowService.
	 * @param array<string, mixed> $document The flow document.
	 *
	 * @return string|null A warning, or null when the flow is live.
	 */
	private function create(object $flowService, array $document): ?string {
		try {
			$flow = $flowService->save($document, null);
			$this->service(name: 'OCA\OpenRegister\Service\Flow\FlowVersionService')?->publish($flow);
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq: a case type rule flow could not be published',
				['app' => AppIdentity::APP_ID, 'flow' => $document['notes'] ?? '', 'exception' => $e->getMessage()]
			);
			return 'Rule ' . (string)($document['name'] ?? '') . ' was not published: ' . $e->getMessage();
		}

		return null;
	}//end create()

	/**
	 * The uuids of the flows this case type's rules wrote before.
	 *
	 * @param object $flowService OpenRegister's FlowService.
	 * @param string $caseTypeId The case type uuid.
	 *
	 * @return array<int, string> The flow uuids.
	 */
	private function existing(object $flowService, string $caseTypeId): array {
		$prefix = $this->sources->documents->marker(caseTypeId: $caseTypeId);
		$uuids = [];
		$offset = 0;
		$more = true;

		while ($more === true) {
			$page = $flowService->findAll(AppIdentity::APP_ID, null, null, self::FLOW_PAGE, $offset);
			if (is_array($page) === false) {
				break;
			}

			foreach ($page as $flow) {
				if (str_starts_with((string)($flow->getNotes() ?? ''), $prefix) === true) {
					$uuids[] = (string)$flow->getUuid();
				}
			}

			$more = (count($page) === self::FLOW_PAGE);
			$offset += self::FLOW_PAGE;
		}

		return $uuids;
	}//end existing()

	/**
	 * One of OpenRegister's services, or null when this instance has none.
	 *
	 * @param string $name The class name.
	 *
	 * @return object|null The service.
	 */
	private function service(string $name): ?object {
		if ($this->container->has($name) === false) {
			return null;
		}

		$service = $this->container->get($name);

		if (is_object($service) === false) {
			return null;
		}

		return $service;
	}//end service()
}//end class
