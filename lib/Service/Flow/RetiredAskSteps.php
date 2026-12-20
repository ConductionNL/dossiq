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

use OCA\Dossiq\Flow\OrganisationRoleMembers;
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
	 * @param OrganisationRoleMembers|null           $roles  Tells whether a literal name is a role.
	 */
	public function __construct(
		private readonly IGroupManager $groups,
		private readonly ?OrganisationRoleMembers $roles = null,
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
		self::refuseUnmappable(config: $config);

		$step = array_merge(
			self::titled(config: $config),
			$this->performers(config: $config),
			$this->dueOf(config: $config),
			['outcomeKey' => self::outcomeKeyOf(config: $config), 'failOnWithdraw' => true],
			self::carried(config: $config)
		);

		return ['type' => self::USER_TASK, 'config' => $step];
	}//end userTask()

	/**
	 * Refuse a configuration the user-task step cannot carry faithfully.
	 *
	 * @param array<string, mixed> $config The askPerson configuration.
	 *
	 * @return void
	 *
	 * @throws UnmappableStep When it carries keys the step does not read, or asks nothing.
	 */
	private static function refuseUnmappable(array $config): void {
		$unknown = array_diff(array_keys($config), self::KNOWN, self::FORM_KEYS);
		if ($unknown !== []) {
			throw new UnmappableStep(message: 'it carries keys the user-task step does not read: ' . implode(', ', $unknown));
		}

		if (trim((string)($config['question'] ?? '')) === '') {
			throw new UnmappableStep(message: 'it asks nothing (no question)');
		}
	}//end refuseUnmappable()

	/**
	 * The step's title, the question, and its description, the details when there are any.
	 *
	 * @param array<string, mixed> $config The askPerson configuration.
	 *
	 * @return array<string, string>
	 */
	private static function titled(array $config): array {
		$step    = ['title' => trim((string)($config['question'] ?? ''))];
		$details = trim((string)($config['details'] ?? ''));
		if ($details !== '') {
			$step['description'] = $details;
		}

		return $step;
	}//end titled()

	/**
	 * The step's due moment, when the configuration gives one.
	 *
	 * @param array<string, mixed> $config The askPerson configuration.
	 *
	 * @return array<string, string>
	 */
	private function dueOf(array $config): array {
		$due = $this->dueAt(value: ($config['dueInDays'] ?? null));
		if ($due === null) {
			return [];
		}

		return ['dueAt' => $due];
	}//end dueOf()

	/**
	 * The key the answer is signalled under: the configured signal key, or `answer`.
	 *
	 * @param array<string, mixed> $config The askPerson configuration.
	 *
	 * @return string
	 */
	private static function outcomeKeyOf(array $config): string {
		$signalKey = trim((string)($config['signalKey'] ?? ''));
		if ($signalKey === '') {
			return 'answer';
		}

		return $signalKey;
	}//end outcomeKeyOf()

	/**
	 * The heartbeat and form keys the configuration sets, carried as they are.
	 *
	 * @param array<string, mixed> $config The askPerson configuration.
	 *
	 * @return array<string, mixed>
	 */
	private static function carried(array $config): array {
		$order = array_flip(array_merge(['heartbeatMinutes'], self::FORM_KEYS));

		// In the order of the keys, not of the configuration.
		return array_intersect_key(array_replace($order, $config), $config, $order);
	}//end carried()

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
			return ['type' => OrganisationRoleMembers::PRINCIPAL_TYPE, 'id' => $name];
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
