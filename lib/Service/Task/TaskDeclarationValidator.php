<?php

/**
 * A task declaration is refused at publish, where a person can still fix it.
 *
 * Publishing is the last moment somebody is present. After it, an effect
 * naming a handler nobody registered is a task that cannot be completed, and a
 * candidate group nobody has is a task that reaches no team, both discovered
 * by the handler who needed the work to move rather than by the administrator
 * who wrote it.
 *
 * 🔴 EVERY REFUSAL NAMES WHAT WAS MISSING AND WHICH TASK IT WAS ON. "The
 * workflow could not be published" is the message this app already gives, and
 * it is the reason an administrator opens a ticket instead of fixing a typo.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Task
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Task;

use OCA\Dossiq\Service\Flow\RetiredActionRunner;
use OCA\Dossiq\Service\Transitions\ActionHandlerRegistry;
use OCA\Dossiq\Service\Workflow\WorkflowJsonProperty;
use OCP\IGroupManager;

/**
 * Refuses a workflow whose task declarations name something that is not there.
 *
 * @spec openspec/specs/process-step-configuration/spec.md
 */
class TaskDeclarationValidator {

	/**
	 * The keys that belong INSIDE the block and are meaningless beside it.
	 *
	 * A `leadTimeDays` written next to `task` rather than in it is not read,
	 * and an unread declaration is the silent failure this whole change is
	 * about. So it is refused by name rather than ignored.
	 *
	 * @var array<int, string>
	 */
	private const MISPLACED = ['leadTimeDays', 'candidateGroups', 'candidateUsers', 'effects'];

	/**
	 * The two form kinds OpenRegister's task form resolver knows.
	 *
	 * @var array<int, string>
	 */
	private const FORM_KINDS = ['fields', 'external'];

	/**
	 * Constructor.
	 *
	 * @param ActionHandlerRegistry $handlers    The registry an effect names a handler from.
	 * @param IGroupManager         $groups      Resolves a candidate group.
	 * @param TaskDeclaration       $declaration Normalises one step's block.
	 * @param WorkflowJsonProperty  $steps       Decodes a definition's steps.
	 * @param RetiredActionRunner|null $retired  Knows the retired effect types that still run
	 *                                           as their replacement node.
	 */
	public function __construct(
		private readonly ActionHandlerRegistry $handlers,
		private readonly IGroupManager $groups,
		private readonly TaskDeclaration $declaration,
		private readonly WorkflowJsonProperty $steps,
		private readonly ?RetiredActionRunner $retired = null,
	) {
	}//end __construct()

	/**
	 * Every refusal one whole workflow definition carries.
	 *
	 * The definition is handed in raw and the steps are decoded HERE, so the
	 * caller publishing it needs to know neither that `steps` is a
	 * JSON-encoded string nor how a block is shaped.
	 *
	 * @param array<string, mixed> $definition The workflow definition row.
	 *
	 * @return array<int, array{path: string, code: string, message: string}> The refusals; empty when it may be published.
	 *
	 * @spec openspec/specs/process-step-configuration/spec.md
	 */
	public function refusalsFor(array $definition): array {
		return $this->refusals(steps: $this->steps->stepsOf(definition: $definition));
	}//end refusalsFor()

	/**
	 * Every refusal the steps of one workflow carry, in reading order.
	 *
	 * @param array<int, array<string, mixed>> $steps The workflow's steps.
	 *
	 * @return array<int, array{path: string, code: string, message: string}> The refusals; empty when it may be published.
	 *
	 * @spec openspec/specs/process-step-configuration/spec.md
	 */
	public function refusals(array $steps): array {
		$refusals = [];
		foreach ($steps as $index => $step) {
			if (is_array($step) === false) {
				continue;
			}

			$refusals = array_merge($refusals, $this->refusalsForStep(step: $step, index: (int)$index));
		}

		return $refusals;
	}//end refusals()

	/**
	 * The refusals of one step.
	 *
	 * @param array<string, mixed> $step  The step.
	 * @param integer              $index Its position, for the path.
	 *
	 * @return array<int, array{path: string, code: string, message: string}> The refusals.
	 */
	private function refusalsForStep(array $step, int $index): array {
		$task = $this->declaration->titleOf(step: $step);
		if ($task === '') {
			$task = 'step ' . $index;
		}

		$path = sprintf('steps[%d].%s', $index, TaskDeclaration::BLOCK);
		$refusals = $this->misplaced(step: $step, where: new TaskKeyAt(task: $task, path: sprintf('steps[%d]', $index)));

		if (is_array(($step[TaskDeclaration::BLOCK] ?? null)) === false) {
			return $refusals;
		}

		$declaration = $this->declaration->forStep(step: $step);

		return array_merge(
			$refusals,
			$this->formRefusals(form: $declaration['form'], where: new TaskFormAt(task: $task, path: $path . '.form')),
			$this->groupRefusals(groups: $declaration['candidateGroups'], where: new TaskKeyAt(task: $task, path: $path . '.candidateGroups')),
			$this->effectRefusals(effects: $declaration['effects'], where: new TaskKeyAt(task: $task, path: $path . '.effects')),
		);
	}//end refusalsForStep()

	/**
	 * A declaration key written beside the block instead of inside it.
	 *
	 * @param array<string, mixed> $step  The step.
	 * @param TaskKeyAt            $where The task's name and the step's path.
	 *
	 * @return array<int, array{path: string, code: string, message: string}> The refusals.
	 */
	private function misplaced(array $step, TaskKeyAt $where): array {
		$refusals = [];
		foreach (self::MISPLACED as $key) {
			if (array_key_exists($key, $step) === false) {
				continue;
			}

			$refusals[] = self::refusal(
				path: $where->path . '.' . $key,
				code: 'misplaced_task_key',
				message: sprintf(
					'Task "%s" sets "%s" outside its task block. Nothing reads it there.',
					$where->task,
					$key
				)
			);
		}

		return $refusals;
	}//end misplaced()

	/**
	 * Refuse a form that cannot be resolved, naming the form and the task.
	 *
	 * @param array<string, mixed>|null $form The declared form.
	 * @param TaskFormAt                $where The task and the form's path.
	 *
	 * @return array<int, array{path: string, code: string, message: string}> The refusals.
	 */
	private function formRefusals(?array $form, TaskFormAt $where): array {
		if ($form === null) {
			return [];
		}

		$kind = trim((string)($form['kind'] ?? ''));
		if (in_array($kind, self::FORM_KINDS, true) === false) {
			return [$this->unknownKindRefusal(kind: $kind, where: $where)];
		}

		if ($kind === 'external') {
			return $this->externalFormRefusals(form: $form, where: $where);
		}

		return $this->fieldFormRefusals(form: $form, where: $where);
	}//end formRefusals()

	/**
	 * The refusal for a form of a kind that does not exist.
	 *
	 * @param string     $kind  The declared kind.
	 * @param TaskFormAt $where The task and the form's path.
	 *
	 * @return array{path: string, code: string, message: string} The refusal.
	 */
	private function unknownKindRefusal(string $kind, TaskFormAt $where): array {
		return self::refusal(
			path: $where->path . '.kind',
			code: 'unresolvable_form',
			message: sprintf(
				'Task "%s" names a form of kind "%s", which does not exist. Use one of: %s.',
				$where->task,
				$kind,
				implode(', ', self::FORM_KINDS)
			)
		);
	}//end unknownKindRefusal()

	/**
	 * A bound Forms form needs an id to be bound to.
	 *
	 * @param array<string, mixed> $form The declared form.
	 * @param TaskFormAt           $where The task and the form's path.
	 *
	 * @return array<int, array{path: string, code: string, message: string}> The refusals.
	 */
	private function externalFormRefusals(array $form, TaskFormAt $where): array {
		if ((int)($form['formId'] ?? 0) > 0) {
			return [];
		}

		return [
			self::refusal(
				path: $where->path . '.formId',
				code: 'unresolvable_form',
				message: sprintf('Task "%s" names an external form without a form id. Nobody can open it.', $where->task)
			),
		];
	}//end externalFormRefusals()

	/**
	 * A field form names a schema and at least one field of it.
	 *
	 * Whether each field EXISTS is the engine's question, asked on every read
	 * against the live schema, and answered there with the field's own reason.
	 * Repeating it here would be the second authority that eventually refuses
	 * a form the engine renders.
	 *
	 * @param array<string, mixed> $form The declared form.
	 * @param TaskFormAt           $where The task and the form's path.
	 *
	 * @return array<int, array{path: string, code: string, message: string}> The refusals.
	 */
	private function fieldFormRefusals(array $form, TaskFormAt $where): array {
		$refusals = self::schemaRefusals(form: $form, at: $where);
		$fields   = ($form['fields'] ?? []);
		if (is_array($fields) === false || $fields === []) {
			$refusals[] = self::refusal(
				path: $where->path . '.fields',
				code: 'unresolvable_form',
				message: sprintf('Task "%s" declares a form with no fields, which asks the handler for nothing.', $where->task)
			);

			return $refusals;
		}

		return array_merge($refusals, self::unnamedFieldRefusals(fields: $fields, at: $where));
	}//end fieldFormRefusals()

	/**
	 * A field form must name the schema its fields belong to.
	 *
	 * @param array<string, mixed> $form The declared form.
	 * @param TaskFormAt           $at   The task and the form's path.
	 *
	 * @return array<int, array{path: string, code: string, message: string}> The refusal, or none.
	 */
	private static function schemaRefusals(array $form, TaskFormAt $at): array {
		if (trim((string)($form['schema'] ?? '')) !== '') {
			return [];
		}

		return [
			self::refusal(
				path: $at->path . '.schema',
				code: 'unresolvable_form',
				message: sprintf('Task "%s" declares a form of fields without naming the schema they belong to.', $at->task)
			),
		];
	}//end schemaRefusals()

	/**
	 * One refusal per declared field without a name.
	 *
	 * @param array<int|string, mixed> $fields The declared fields.
	 * @param TaskFormAt               $at     The task and the form's path.
	 *
	 * @return array<int, array{path: string, code: string, message: string}> The refusals.
	 */
	private static function unnamedFieldRefusals(array $fields, TaskFormAt $at): array {
		$refusals = [];
		foreach ($fields as $position => $field) {
			if (self::fieldName(field: $field) === '') {
				$refusals[] = self::refusal(
					path: sprintf('%s.fields[%d].field', $at->path, (int)$position),
					code: 'unresolvable_form',
					message: sprintf('Task "%s" declares a form field with no name.', $at->task)
				);
			}
		}

		return $refusals;
	}//end unnamedFieldRefusals()

	/**
	 * The name a declared field gives, '' when it gives none.
	 *
	 * @param mixed $field The declared field.
	 *
	 * @return string The trimmed name.
	 */
	private static function fieldName(mixed $field): string {
		if (is_array($field) === false) {
			return '';
		}

		return trim((string)($field['field'] ?? ''));
	}//end fieldName()

	/**
	 * Refuse a candidate group nobody has.
	 *
	 * @param array<int, string> $groups The declared groups.
	 * @param TaskKeyAt          $where  The task and the groups' path.
	 *
	 * @return array<int, array{path: string, code: string, message: string}> The refusals.
	 */
	private function groupRefusals(array $groups, TaskKeyAt $where): array {
		$refusals = [];
		foreach ($groups as $position => $group) {
			if ($this->groups->groupExists($group) === true) {
				continue;
			}

			$refusals[] = self::refusal(
				path: sprintf('%s[%d]', $where->path, (int)$position),
				code: 'unresolvable_group',
				message: sprintf('Task "%s" names the candidate group "%s", which does not exist.', $where->task, $group)
			);
		}

		return $refusals;
	}//end groupRefusals()

	/**
	 * Refuse an effect naming a handler the registry does not have.
	 *
	 * @param array<int, array<string, mixed>> $effects The declared effects.
	 * @param TaskKeyAt                        $where   The task and the effects' path.
	 *
	 * @return array<int, array{path: string, code: string, message: string}> The refusals.
	 */
	private function effectRefusals(array $effects, TaskKeyAt $where): array {
		$known = $this->knownEffects();
		$refusals = [];
		foreach ($effects as $position => $effect) {
			$type = (string)$effect['type'];
			if (in_array($type, $known, true) === true) {
				continue;
			}

			$refusals[] = self::refusal(
				path: sprintf('%s[%d].type', $where->path, (int)$position),
				code: 'unresolvable_effect',
				message: sprintf(
					'Task "%s" declares the effect "%s", which no handler answers to. Known effects: %s.',
					$where->task,
					$type,
					implode(', ', $known)
				)
			);
		}

		return $refusals;
	}//end effectRefusals()

	/**
	 * The effect types a handler answers to, the retired runnable ones included.
	 *
	 * @return array<int, string> The types.
	 */
	private function knownEffects(): array {
		$known = $this->handlers->getRegisteredTypes();
		if ($this->retired !== null) {
			$known = array_merge($known, $this->retired->runnableTypes());
		}

		return $known;
	}//end knownEffects()

	/**
	 * Build one refusal record, in the shape the step config validator uses.
	 *
	 * @param string $path    The path to the bad value.
	 * @param string $code    The stable code.
	 * @param string $message What is missing, and on which task.
	 *
	 * @return array{path: string, code: string, message: string} The refusal.
	 */
	private static function refusal(string $path, string $code, string $message): array {
		return ['path' => $path, 'code' => $code, 'message' => $message];
	}//end refusal()
}//end class
