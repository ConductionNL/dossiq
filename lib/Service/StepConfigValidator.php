<?php

/**
 * Dossiq Step Config Validator
 *
 * Pure-function validator for the additive `config` sub-object on every
 * embedded WorkflowStep inside a workflowTemplate. Runs at publish time
 * inside WorkflowDefinitionService::publish() (when wired) and rejects
 * malformed SLA, unknown action keys, dangling field references, and
 * escalation rules without an accompanying SLA.
 *
 * The escalationRule half of the contract (rules 5, 6 and 7) lives in
 * {@see \OCA\Dossiq\Service\StepConfig\EscalationRuleValidator}; this class
 * owns the shape-level rules and composes that validator's errors into the
 * single flat list the caller receives.
 *
 * No DI, no I/O, no Nextcloud APIs. Returns a list of structured
 * validation errors with keys {path, code, message}. Never returns raw
 * exception messages — callers log the structured errors via the host
 * logger and surface a static generic error string to the UI.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * @spec openspec/specs/process-step-configuration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Service\StepConfig\EscalationRuleValidator;

/**
 * Pure-function validator for WorkflowStep.config.
 *
 * Implements the seven validation rules from
 * openspec/changes/archive/2026-05-11-process-step-configuration/design.md.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/process-step-configuration/spec.md
 */
final class StepConfigValidator {
	/**
	 * Allowed enum values for the `sla.unit` property.
	 *
	 * @var array<int, string>
	 */
	public const SLA_UNITS = ['hours', 'businessDays', 'calendarDays'];

	/**
	 * The message of each refusal code whose sentence is fixed.
	 *
	 * @var array<string, string>
	 */
	private const MESSAGES = [
		'malformed_config' => 'config must be an object',
		'malformed_sla' => 'sla must be an object',
		'malformed_required_fields' => 'requiredFields must be an array',
		'malformed_auto_actions' => 'autoActions must be an array',
		'malformed_required_field' => 'requiredFields entries must be non-empty strings',
		'unknown_field_reference' => 'requiredFields entry does not resolve to a caseType property',
		'malformed_action_ref' => 'autoActions entries must be objects with `key` and `parameters`',
		'malformed_action_key' => 'autoActions[i].key must be a non-empty string',
		'unknown_action_key' => 'autoActions[i].key is not registered in the action catalog',
	];

	/**
	 * Allowed enum values for the `escalationRule.offsetUnit` property.
	 *
	 * Re-exported from EscalationRuleValidator, which owns the escalation
	 * rules, so existing `StepConfigValidator::OFFSET_UNITS` callers keep
	 * reading the single source of truth.
	 *
	 * @var array<int, string>
	 */
	public const OFFSET_UNITS = EscalationRuleValidator::OFFSET_UNITS;

	/**
	 * Allowed enum values for the `escalationRule.trigger` property.
	 *
	 * Re-exported from EscalationRuleValidator — see OFFSET_UNITS.
	 *
	 * @var array<int, string>
	 */
	public const TRIGGERS = EscalationRuleValidator::TRIGGERS;

	/**
	 * Upper bound on `sla.value` (inclusive).
	 *
	 * @var int
	 */
	public const SLA_VALUE_MAX = 10000;

	/**
	 * Maximum recognised auto-action keys.
	 *
	 * Mirrors the action catalog defined by the `automatic-actions` spec.
	 * Kept in sync with that spec by hand for V1; a future change may
	 * inject the catalog via the constructor when the catalog service
	 * exists.
	 *
	 * @var array<int, string>
	 */
	public const DEFAULT_ACTION_CATALOG = [
		'sendEmail',
		'createTask',
		'createSubCase',
		'webhook',
		'setField',
		'notify',
		'notifySteller',
		'logToAuditTrail',
	];

	/**
	 * Validate a single step's config block.
	 *
	 * The caller is expected to invoke this once per step entry in the
	 * `steps[]` array of a workflowTemplate during publish. The provided
	 * caseType schema is consulted to verify field/role references; pass
	 * an empty array to skip those checks (useful in unit tests).
	 *
	 * Returns the empty array on success. Each returned error has the
	 * keys `path`, `code`, and `message`. The `message` is an internal
	 * description — callers MUST NOT include it in user-facing responses.
	 *
	 * @param array<string, mixed> $step The step (with optional `config`).
	 * @param array<string, mixed> $caseTypeSchema The linked caseType — properties +
	 *                                             roleTypes.
	 * @param array<int, string> $actionCatalog Optional override of recognised action keys.
	 * @param int $stepIndex The step's index in `steps[]` for path prefix.
	 *
	 * @return array<int, array{path: string, code: string, message: string}>
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public static function validate(
		array $step,
		array $caseTypeSchema = [],
		array $actionCatalog = self::DEFAULT_ACTION_CATALOG,
		int $stepIndex = 0,
	): array {
		$config = ($step['config'] ?? null);
		if ($config === null) {
			return [];
		}

		if (is_array($config) === false) {
			return [self::entryError(path: "steps[$stepIndex].config", code: 'malformed_config')];
		}

		return self::configErrors(
			config: $config,
			against: ['caseTypeSchema' => $caseTypeSchema, 'actionCatalog' => $actionCatalog, 'base' => "steps[$stepIndex].config"]
		);
	}//end validate()

	/**
	 * Every error a step's config carries: its sla, required fields, auto actions and escalation rules.
	 *
	 * @param array<string, mixed> $config  The step's config.
	 * @param array<string, mixed> $against The linked caseType, the recognised action keys and the path prefix.
	 *
	 * @return array<int, array{path: string, code: string, message: string}>
	 */
	private static function configErrors(array $config, array $against): array {
		$scope = new StepConfigScope();
		$scope->config = $config;
		$scope->caseTypeSchema = $against['caseTypeSchema'];
		$scope->actionCatalog = $against['actionCatalog'];
		$scope->base = $against['base'];

		return array_merge(
			self::validateSla(sla: ($config['sla'] ?? null), path: $scope->base . '.sla'),
			self::validateRequiredFields(scope: $scope),
			self::validateAutoActions(scope: $scope),
			self::escalationErrors(scope: $scope)
		);
	}//end configErrors()

	/**
	 * The escalation rule's errors, read against the step's SLA and the case type's roles.
	 *
	 * @param StepConfigScope $scope The config being validated.
	 *
	 * @return list<array{path: string, code: string, message: string}>
	 */
	private static function escalationErrors(StepConfigScope $scope): array {
		return (new EscalationRuleValidator())->validate(
			rule: ($scope->config['escalationRule'] ?? null),
			sla: ($scope->config['sla'] ?? null),
			roleTypes: ($scope->caseTypeSchema['roleTypes'] ?? []),
			path: $scope->base . '.escalationRule'
		);
	}//end escalationErrors()

	/**
	 * One error whose sentence is fixed by its code.
	 *
	 * @param string $path Dotted path to the offending field.
	 * @param string $code Stable machine-readable code.
	 *
	 * @return array{path: string, code: string, message: string}
	 */
	private static function entryError(string $path, string $code): array {
		return ['path' => $path, 'code' => $code, 'message' => self::MESSAGES[$code]];
	}//end entryError()

	/**
	 * Validate `config.sla`.
	 *
	 * Rules 1 + 2 from design.md.
	 *
	 * @param mixed $sla The raw sla value (object or null).
	 * @param string $path The path prefix for any error.
	 *
	 * @return array<int, array{path: string, code: string, message: string}>
	 */
	private static function validateSla(mixed $sla, string $path): array {
		if ($sla === null) {
			return [];
		}

		if (is_array($sla) === false) {
			return [self::entryError(path: $path, code: 'malformed_sla')];
		}

		return array_merge(
			self::slaValueErrors(sla: $sla, path: $path),
			self::slaUnitErrors(sla: $sla, path: $path)
		);
	}//end validateSla()

	/**
	 * Validate `config.sla.value`.
	 *
	 * @param array<string, mixed> $sla The sla object.
	 * @param string $path The path prefix for any error.
	 *
	 * @return array<int, array{path: string, code: string, message: string}>
	 */
	private static function slaValueErrors(array $sla, string $path): array {
		$errors = [];

		$value = ($sla['value'] ?? null);
		if (is_int($value) === false || $value < 1 || $value > self::SLA_VALUE_MAX) {
			$errors[] = [
				'path' => $path . '.value',
				'code' => 'out_of_range',
				'message' => 'sla.value must be a positive integer not greater than '
				. self::SLA_VALUE_MAX,
			];
		}

		return $errors;
	}//end slaValueErrors()

	/**
	 * Validate `config.sla.unit`.
	 *
	 * @param array<string, mixed> $sla The sla object.
	 * @param string $path The path prefix for any error.
	 *
	 * @return array<int, array{path: string, code: string, message: string}>
	 */
	private static function slaUnitErrors(array $sla, string $path): array {
		$errors = [];

		$unit = ($sla['unit'] ?? null);
		if (is_string($unit) === false || in_array($unit, self::SLA_UNITS, true) === false) {
			$errors[] = [
				'path' => $path . '.unit',
				'code' => 'unknown_sla_unit',
				'message' => 'sla.unit must be one of: ' . implode(', ', self::SLA_UNITS),
			];
		}

		return $errors;
	}//end slaUnitErrors()

	/**
	 * Validate `config.requiredFields`.
	 *
	 * Rule 3 from design.md.
	 *
	 * @param StepConfigScope $scope The config being validated: its requiredFields, the case type properties and the path.
	 *
	 * @return array<int, array{path: string, code: string, message: string}>
	 */
	private static function validateRequiredFields(StepConfigScope $scope): array {
		$fields = ($scope->config['requiredFields'] ?? null);
		if ($fields === null) {
			return [];
		}

		if (is_array($fields) === false) {
			return [self::entryError(path: $scope->base . '.requiredFields', code: 'malformed_required_fields')];
		}

		return self::requiredFieldErrors(fields: $fields, scope: $scope);
	}//end validateRequiredFields()

	/**
	 * One error per required field that is malformed or names no case type property.
	 *
	 * @param array<int|string, mixed> $fields The `requiredFields` list.
	 * @param StepConfigScope          $scope  The config being validated.
	 *
	 * @return array<int, array{path: string, code: string, message: string}>
	 */
	private static function requiredFieldErrors(array $fields, StepConfigScope $scope): array {
		$properties = ($scope->caseTypeSchema['properties'] ?? []);
		$errors     = [];
		foreach ($fields as $index => $field) {
			$code = self::requiredFieldErrorCode(field: $field, properties: $properties);
			if ($code !== null) {
				$errors[] = self::entryError(path: $scope->base . ".requiredFields[$index]", code: $code);
			}
		}

		return $errors;
	}//end requiredFieldErrors()

	/**
	 * Why one required field is refused, or null when it is fine.
	 *
	 * The dangling-reference check is skipped when the caller supplied no schema.
	 *
	 * @param mixed                $field      The entry.
	 * @param array<string, mixed> $properties The case type's properties, or [].
	 *
	 * @return string|null `malformed_required_field`, `unknown_field_reference` or null.
	 */
	private static function requiredFieldErrorCode(mixed $field, array $properties): ?string {
		if (is_string($field) === false || $field === '') {
			return 'malformed_required_field';
		}

		return self::danglingReferenceCode(field: $field, properties: $properties);
	}//end requiredFieldErrorCode()

	/**
	 * `unknown_field_reference` when the schema is known and does not have the field, otherwise null.
	 *
	 * @param string               $field      The required field.
	 * @param array<string, mixed> $properties The case type's properties, or [] to skip the check.
	 *
	 * @return string|null The error code, or null.
	 */
	private static function danglingReferenceCode(string $field, array $properties): ?string {
		if ($properties !== [] && array_key_exists($field, $properties) === false) {
			return 'unknown_field_reference';
		}

		return null;
	}//end danglingReferenceCode()

	/**
	 * Validate `config.autoActions`.
	 *
	 * Rule 4 from design.md.
	 *
	 * @param StepConfigScope $scope The config being validated: its autoActions, the action catalog and the path.
	 *
	 * @return array<int, array{path: string, code: string, message: string}>
	 */
	private static function validateAutoActions(StepConfigScope $scope): array {
		$actions = ($scope->config['autoActions'] ?? null);
		$actionCatalog = $scope->actionCatalog;
		$path = $scope->base . '.autoActions';
		if ($actions === null) {
			return [];
		}

		if (is_array($actions) === false) {
			return [self::entryError(path: $path, code: 'malformed_auto_actions')];
		}

		return self::actionErrors(actions: $actions, where: ['path' => $path, 'actionCatalog' => $actionCatalog]);
	}//end validateAutoActions()

	/**
	 * Validate each entry of `config.autoActions`.
	 *
	 * @param array<mixed> $actions The autoActions list.
	 * @param array{path: string, actionCatalog: array<int, string>} $where The path prefix for any error and the
	 *                                                                      known action keys.
	 *
	 * @return array<int, array{path: string, code: string, message: string}>
	 */
	private static function actionErrors(array $actions, array $where): array {
		$errors = [];
		foreach ($actions as $index => $action) {
			$error = self::actionRefError(action: $action, where: ['path' => $where['path'] . "[$index]"] + $where);
			if ($error !== null) {
				$errors[] = $error;
			}
		}

		return $errors;
	}//end actionErrors()

	/**
	 * Validate one entry of `config.autoActions`.
	 *
	 * @param mixed $action The action reference.
	 * @param array{path: string, actionCatalog: array<int, string>} $where The entry's path and the known action keys.
	 *
	 * @return array{path: string, code: string, message: string}|null The error, or null.
	 */
	private static function actionRefError(mixed $action, array $where): ?array {
		if (is_array($action) === false) {
			return self::entryError(path: $where['path'], code: 'malformed_action_ref');
		}

		return self::actionKeyError(key: ($action['key'] ?? null), where: ['path' => $where['path'] . '.key'] + $where);
	}//end actionRefError()

	/**
	 * Validate the key of one `config.autoActions` entry.
	 *
	 * @param mixed $key The action key.
	 * @param array{path: string, actionCatalog: array<int, string>} $where The key's path and the known action keys.
	 *
	 * @return array{path: string, code: string, message: string}|null The error, or null.
	 */
	private static function actionKeyError(mixed $key, array $where): ?array {
		if (is_string($key) === false || $key === '') {
			return self::entryError(path: $where['path'], code: 'malformed_action_key');
		}

		if (in_array($key, $where['actionCatalog'], true) === false) {
			return self::entryError(path: $where['path'], code: 'unknown_action_key');
		}

		return null;
	}//end actionKeyError()
}//end class
