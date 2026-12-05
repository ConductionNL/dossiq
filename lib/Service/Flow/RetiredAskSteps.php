<?php

/**
 * Turns a stored `dossiq.askPerson` step into OpenRegister's user-task step.
 *
 * The keys map one to one (question to title, details to description,
 * dueInDays to a relative dueAt, signalKey to outcomeKey). The assignee is the
 * part that needs judgement, because askPerson read a free-text name and the
 * user-task node reads a typed reference:
 *
 * - `{{ case.assignee }}` (or `{{ assignee }}`) is the case's own handler, a
 *   user. It needs a literal fallback, or a case without a handler would get
 *   a task nobody is assigned to, which is open to anyone.
 * - A literal name is a group when a group of that id exists, else a role
 *   when a role of that name resolves to somebody.
 * - Anything else (another template, a name that is neither) is refused with
 *   the reason, and the caller leaves the step in place and reports it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ask-person-onto-the-user-task-node/specs/case-flow-human-steps/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Flow;

use OCA\Dossiq\Flow\OrganisationRolePrincipalResolver;
use OCP\IGroupManager;

/**
 * The askPerson translation.
 *
 * @spec openspec/changes/ask-person-onto-the-user-task-node/specs/case-flow-human-steps/spec.md
 */
class RetiredAskSteps {

	/**
	 * OpenRegister's user-task step.
	 *
	 * @var string
	 */
	public const USER_TASK = 'openregister.user-task';

	/**
	 * The keys askPerson read, other than the form keys, which carry over as they are.
	 *
	 * @var array<int, string>
	 */
	private const KNOWN = ['question', 'details', 'assignee', 'assigneeFallback', 'dueInDays', 'signalKey', 'heartbeatMinutes'];

	/**
	 * The form keys both nodes read through OpenRegister's TaskFormReader.
	 *
	 * @var array<int, string>
	 */
	private const FORM_KEYS = ['formKind', 'formSchema', 'formAction', 'formFields', 'formId', 'formRequireChecklist'];

	/**
	 * The case-handler templates askPerson understood.
	 *
	 * @var array<int, string>
	 */
	private const CASE_HANDLER = ['{{ case.assignee }}', '{{case.assignee}}', '{{ assignee }}', '{{assignee}}'];

	/**
	 * Constructor.
	 *
	 * @param IGroupManager                         $groups Tells whether a literal name is a group.
	 * @param OrganisationRolePrincipalResolver|null $roles  Tells whether a literal name is a role.
	 */
	public function __construct(
		private readonly IGroupManager $groups,
		private readonly ?OrganisationRolePrincipalResolver $roles = null,
	) {
	}//end __construct()

	/**
	 * The user-task step for one askPerson configuration.
	 *
	 * @param array<string, mixed> $config The askPerson configuration.
	 *
	 * @return array{type: string, config: array<string, mixed>} The user-task step.
	 *
	 * @throws UnmappableStep When the configuration has no faithful equivalent.
	 *
	 * @spec openspec/changes/ask-person-onto-the-user-task-node/specs/case-flow-human-steps/spec.md
	 */
	public function userTask(array $config): array {
		$unknown = array_diff(array_keys($config), self::KNOWN, self::FORM_KEYS);
		if ($unknown !== []) {
			throw new UnmappableStep(message: 'it carries keys the user-task step does not read: ' . implode(', ', $unknown));
		}

		$title = trim((string)($config['question'] ?? ''));
		if ($title === '') {
			throw new UnmappableStep(message: 'it asks nothing (no question)');
		}

		$step = ['title' => $title];
		$details = trim((string)($config['details'] ?? ''));
		if ($details !== '') {
			$step['description'] = $details;
		}

		$step = array_merge($step, $this->performers(config: $config));

		$due = $this->dueAt(value: ($config['dueInDays'] ?? null));
		if ($due !== null) {
			$step['dueAt'] = $due;
		}

		$signalKey = trim((string)($config['signalKey'] ?? ''));
		$step['outcomeKey'] = 'answer';
		if ($signalKey !== '') {
			$step['outcomeKey'] = $signalKey;
		}

		$step['failOnWithdraw'] = true;

		foreach (array_merge(['heartbeatMinutes'], self::FORM_KEYS) as $key) {
			if (array_key_exists($key, $config) === true) {
				$step[$key] = $config[$key];
			}
		}

		return ['type' => self::USER_TASK, 'config' => $step];
	}//end userTask()

	/**
	 * The assignee and the routing fallback, as typed references.
	 *
	 * @param array<string, mixed> $config The askPerson configuration.
	 *
	 * @return array<string, array{type: string, id: string}> `assignee`, and `routingFallback` when declared.
	 *
	 * @throws UnmappableStep When either cannot be mapped, or the handler has no fallback.
	 */
	private function performers(array $config): array {
		$assignee = trim((string)($config['assignee'] ?? ''));
		$fallback = trim((string)($config['assigneeFallback'] ?? ''));

		if (in_array($assignee, self::CASE_HANDLER, true) === true) {
			if ($fallback === '') {
				throw new UnmappableStep(
					message: 'it asks the case handler with no assigneeFallback, so a case without a handler would get a task open to anyone'
				);
			}

			return [
				'assignee' => ['type' => 'user', 'id' => '{{ assignee }}'],
				'routingFallback' => $this->literal(name: $fallback, what: 'assigneeFallback'),
			];
		}

		$performers = ['assignee' => $this->literal(name: $assignee, what: 'assignee')];
		if ($fallback !== '') {
			$performers['routingFallback'] = $this->literal(name: $fallback, what: 'assigneeFallback');
		}

		return $performers;
	}//end performers()

	/**
	 * A literal name as a group or a role reference.
	 *
	 * @param string $name The name.
	 * @param string $what The key it came from, for the refusal.
	 *
	 * @return array{type: string, id: string} The reference.
	 *
	 * @throws UnmappableStep When the name is empty, a template, or neither a group nor a role.
	 */
	private function literal(string $name, string $what): array {
		if ($name === '') {
			throw new UnmappableStep(message: 'it names no ' . $what);
		}

		if (str_contains($name, '{{') === true) {
			throw new UnmappableStep(message: 'its ' . $what . ' "' . $name . '" is a template the migration does not know');
		}

		if ($this->groups->groupExists($name) === true) {
			return ['type' => 'group', 'id' => $name];
		}

		if ($this->roles !== null && $this->roles->resolve(id: $name) !== []) {
			return ['type' => OrganisationRolePrincipalResolver::TYPE, 'id' => $name];
		}

		throw new UnmappableStep(message: 'its ' . $what . ' "' . $name . '" is neither a group nor a role with members');
	}//end literal()

	/**
	 * `dueInDays` as a relative `dueAt`.
	 *
	 * @param mixed $value The configured days.
	 *
	 * @return string|null `+N days`, or null when none was configured.
	 *
	 * @throws UnmappableStep When the value is not a whole number of days.
	 */
	private function dueAt(mixed $value): ?string {
		if ($value === null || $value === '') {
			return null;
		}

		$days = trim((string)$value);
		if (ctype_digit($days) === false) {
			throw new UnmappableStep(message: 'its dueInDays "' . $days . '" is not a whole number of days');
		}

		return '+' . (int)$days . ' days';
	}//end dueAt()
}//end class
