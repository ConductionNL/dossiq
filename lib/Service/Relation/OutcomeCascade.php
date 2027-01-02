<?php

/**
 * Dossiq outcome cascade.
 *
 * Runs a named cascade from app config `link_cascades` on one target object.
 * A cascade is what an outcome on a linked case does to what it points at: an
 * objection freezes the calculation it contests and puts its payments on hold,
 * an appeal that is upheld reopens the case it came from. The steps are
 * configuration; this class only knows three kinds of step:
 *
 *  - `set`: write fields on the target;
 *  - `setDependents`: write fields on every object that references the target
 *    through a named field;
 *  - `transition`: run a named transition on the target's case, or on the case
 *    of an object the target references (`via` + `viaSchema`).
 *
 * A value is a literal, or `{"input": "<name>"}` taken from the caller. Every
 * input a cascade names is checked before the first write, so a missing input
 * refuses the cascade instead of leaving it half done.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Relation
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
 * @spec openspec/changes/archive/2026-11-30-linked-case-with-a-role/specs/linked-case-with-a-role/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Relation;

use InvalidArgumentException;
use OCA\Dossiq\Kernel\Contracts\OutcomeCascadeInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Transitions\GuardedMove;
use OCA\Dossiq\Service\Transitions\StatusMoveRequest;
use OCA\Dossiq\Service\Support\ReadsLooseValues;
use OCA\Dossiq\Service\Support\RequiresObjectService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use RuntimeException;
use Override;

/**
 * Runs a configured cascade on a target object.
 *
 * @spec openspec/changes/archive/2026-11-30-linked-case-with-a-role/specs/linked-case-with-a-role/spec.md#requirement-an-outcome-cascade-runs-its-configured-steps-req-lcr-5
 */
class OutcomeCascade implements OutcomeCascadeInterface {

	use SearchesObjects;
	use RequiresObjectService {
		requireObjectService as private objectService;
	}
	use ReadsLooseValues {
		looseText as private text;
	}

	/**
	 * The app config key that holds the cascades.
	 *
	 * @var string
	 */
	public const CASCADES_KEY = 'link_cascades';

	/**
	 * Constructor.
	 *
	 * @param SettingsService         $settingsService Register, schema keys, cascades and the object service.
	 * @param GuardedMove $transitions     Runs a transition on a case.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly GuardedMove $transitions,
	) {
	}//end __construct()

	/**
	 * The case a cascade's target belongs to, for the caller's access check.
	 *
	 * @param string $name     The cascade.
	 * @param string $targetId The target uuid.
	 *
	 * @return string The case uuid, or '' when the target names none.
	 *
	 * @throws InvalidArgumentException When the cascade is unknown or the target is not found.
	 * @throws RuntimeException When the register cannot be reached.
	 *
	 * @spec openspec/changes/archive/2026-11-30-linked-case-with-a-role/specs/linked-case-with-a-role/spec.md#requirement-an-outcome-cascade-runs-its-configured-steps-req-lcr-5
	 */
	#[Override]
	public function caseOf(string $name, string $targetId): string {
		$cascade = $this->cascade(name: $name);
		$target  = $this->target(cascade: $cascade, targetId: $targetId);

		return $this->text(value: ($target[($cascade['caseField'] ?? 'case')] ?? ''));
	}//end caseOf()

	/**
	 * Run a cascade on a target.
	 *
	 * @param string               $name     The cascade.
	 * @param string               $targetId The target uuid.
	 * @param array<string, mixed> $inputs   Values the cascade's steps ask for by name.
	 *
	 * @return array<string, mixed> The target as it stands after the cascade.
	 *
	 * @throws InvalidArgumentException When the cascade is unknown, malformed, or an input is missing.
	 * @throws RuntimeException When the register cannot be reached or a step fails.
	 *
	 * @spec openspec/changes/archive/2026-11-30-linked-case-with-a-role/specs/linked-case-with-a-role/spec.md#requirement-an-outcome-cascade-runs-its-configured-steps-req-lcr-5
	 */
	#[Override]
	public function run(string $name, string $targetId, array $inputs = []): array {
		$cascade = $this->cascade(name: $name);
		$steps   = ($cascade['steps'] ?? []);
		if (is_array($steps) === false || $steps === []) {
			throw new InvalidArgumentException("Cascade '$name' has no steps.");
		}

		$this->guardInputs(name: $name, guarded: ['steps' => $steps, 'inputs' => $inputs]);

		return $this->ranOn(cascade: $cascade, run: ['targetId' => $targetId, 'steps' => $steps, 'inputs' => $inputs]);
	}//end run()

	/**
	 * Run every step of the cascade on its target, and answer the target as the steps left it.
	 *
	 * @param array<string, mixed>                                                              $cascade The cascade.
	 * @param array{targetId: string, steps: array<int, mixed>, inputs: array<string, mixed>}   $run     The target, the cascade's steps
	 *                                                                                                 and the caller's inputs.
	 *
	 * @return array<string, mixed> The target.
	 */
	private function ranOn(array $cascade, array $run): array {
		$cascadeRun = $this->startRun(cascade: $cascade, targetId: $run['targetId']);
		$cascadeRun->inputs = $run['inputs'];
		foreach ($run['steps'] as $step) {
			$this->runStep(run: $cascadeRun, step: $step);
		}

		return $cascadeRun->target;
	}//end ranOn()

	/**
	 * A run of a cascade on its target, read as it stands now.
	 *
	 * @param array<string, mixed> $cascade  The cascade.
	 * @param string               $targetId The target uuid.
	 *
	 * @return CascadeRun The run, without inputs yet.
	 *
	 * @throws InvalidArgumentException When the target is not found.
	 */
	private function startRun(array $cascade, string $targetId): CascadeRun {
		$run = new CascadeRun();
		$run->cascade = $cascade;
		$run->targetId = $targetId;
		$run->target = $this->target(cascade: $cascade, targetId: $targetId);

		return $run;
	}//end startRun()

	/**
	 * Run one step, leaving the target on the run as it stands after it.
	 *
	 * @param CascadeRun $run  The cascade run.
	 * @param mixed      $step The step.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the step is of no known kind.
	 */
	private function runStep(CascadeRun $run, mixed $step): void {
		$kind = $this->stepKind(step: $step);
		if ($kind === 'set') {
			$this->writeTarget(run: $run, set: $step['set']);
			return;
		}

		if ($kind === 'setDependents') {
			$this->setDependents(run: $run, spec: $step['setDependents']);
			return;
		}

		$this->transition(run: $run, step: $step);
	}//end runStep()

	/**
	 * Which kind of step this is: set, setDependents or transition.
	 *
	 * @param mixed $step The step.
	 *
	 * @return string The kind.
	 *
	 * @throws InvalidArgumentException When the step is of no known kind.
	 */
	private function stepKind(mixed $step): string {
		if (is_array($step) === false) {
			throw $this->unknownStep();
		}

		if (is_array($step['set'] ?? null) === true) {
			return 'set';
		}

		if (is_array($step['setDependents'] ?? null) === true) {
			return 'setDependents';
		}

		if (is_string($step['transition'] ?? null) === true) {
			return 'transition';
		}

		throw $this->unknownStep();
	}//end stepKind()

	/**
	 * The refusal for a step of no known kind.
	 *
	 * @return InvalidArgumentException The refusal.
	 */
	private function unknownStep(): InvalidArgumentException {
		return new InvalidArgumentException('A cascade step must be set, setDependents or transition.');
	}//end unknownStep()

	/**
	 * Write a set step's values on the target, keeping the target as read when nothing came back.
	 *
	 * @param CascadeRun           $run The cascade run.
	 * @param array<string, mixed> $set The values to write.
	 *
	 * @return void
	 */
	private function writeTarget(CascadeRun $run, array $set): void {
		$run->target = ($this->write(
			schemaKey: (string)$run->cascade['target'],
			written: [
				'id' => $run->targetId,
				'changes' => $this->values(values: $set, inputs: $run->inputs),
			]
		) ?? $run->target);
	}//end writeTarget()

	/**
	 * Write fields on every object that references the target through a field.
	 *
	 * @param CascadeRun           $run  The cascade run.
	 * @param array<string, mixed> $spec `schema`, `field` and `values`.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the step is missing its schema, field or values.
	 */
	private function setDependents(CascadeRun $run, array $spec): void {
		$schemaKey = $this->text(value: ($spec['schema'] ?? ''));
		$field     = $this->text(value: ($spec['field'] ?? ''));
		if ($schemaKey === '' || $field === '' || is_array($spec['values'] ?? null) === false) {
			throw new InvalidArgumentException('A setDependents step needs schema, field and values.');
		}

		$changes = $this->values(values: $spec['values'], inputs: $run->inputs);
		foreach ($this->dependentIds(run: $run, where: ['schema' => $schemaKey, 'field' => $field]) as $id) {
			$this->write(schemaKey: $schemaKey, written: ['id' => $id, 'changes' => $changes]);
		}
	}//end setDependents()

	/**
	 * The ids of the objects whose field references the target of the run.
	 *
	 * @param CascadeRun            $run        The cascade run.
	 * @param array<string, string> $where      The `schema` of the dependents and the `field` that references the target.
	 *
	 * @return array<int, string> The non-empty ids.
	 */
	private function dependentIds(CascadeRun $run, array $where): array {
		$dependents = $this->searchObjectsAsArrays(
			objectService: $this->objectService(),
			register: $this->settingsService->getConfigValue(key: 'register'),
			schema: $this->schema(key: $where['schema']),
			filters: [$where['field'] => $run->targetId]
		);
		$ids = array_map(
			fn(array $dependent): string => $this->text(value: ($dependent['@self']['id'] ?? ($dependent['id'] ?? ''))),
			$dependents
		);

		return array_values(array_filter($ids, static fn(string $id): bool => $id !== ''));
	}//end dependentIds()

	/**
	 * Run a named transition on the case of the target, or of an object it references.
	 *
	 * @param CascadeRun           $run  The cascade run; its target uuid goes in the comment.
	 * @param array<string, mixed> $step The step: `transition`, optional `via` and `viaSchema`.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When no case can be found to run it on.
	 */
	private function transition(CascadeRun $run, array $step): void {
		$caseField = (string)($run->cascade['caseField'] ?? 'case');
		$holder    = $run->target;
		$via       = $this->text(value: ($step['via'] ?? ''));
		if ($via !== '') {
			$holder = $this->findObjectAsArray(
				objectService: $this->objectService(),
				register: $this->settingsService->getConfigValue(key: 'register'),
				schema: $this->schema(key: $this->text(value: ($step['viaSchema'] ?? ''))),
				id: $this->text(value: ($run->target[$via] ?? ''))
			) ?? [];
		}

		$caseId = $this->text(value: ($holder[$caseField] ?? ''));
		if ($caseId === '') {
			throw new RuntimeException("Cascade transition '{$step['transition']}' found no case to run on.");
		}

		$this->transitions->execute(
			caseId: $caseId,
			request: new StatusMoveRequest(target: $step['transition'], comment: 'Cascade from '.$run->targetId),
		);
	}//end transition()

	/**
	 * Refuse before writing when the steps ask for an input the caller did not give.
	 *
	 * @param string                                                        $name    The cascade, for the message.
	 * @param array{steps: array<int, mixed>, inputs: array<string, mixed>} $guarded `steps` the steps; `inputs` the caller's values.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When an input is missing or not a scalar.
	 */
	private function guardInputs(string $name, array $guarded): void {
		[$steps, $inputs] = [$guarded['steps'], $guarded['inputs']];
		foreach (array_unique(self::askedInputs(steps: $steps)) as $input) {
			if (array_key_exists($input, $inputs) === false || is_scalar($inputs[$input]) === false) {
				throw new InvalidArgumentException("Cascade '$name' needs the input '$input'.");
			}
		}
	}//end guardInputs()

	/**
	 * Every input the steps ask for, by `{"input": name}`, possibly repeated.
	 *
	 * @param array<int, mixed> $steps The steps.
	 *
	 * @return array<int, string> The input names.
	 */
	private static function askedInputs(array $steps): array {
		$asked = [];
		array_walk_recursive(
			$steps,
			static function (mixed $value, int|string $key) use (&$asked): void {
				if ($key === 'input' && is_string($value) === true) {
					$asked[] = $value;
				}
			}
		);

		return $asked;
	}//end askedInputs()

	/**
	 * Resolve `{"input": name}` values against the caller's inputs.
	 *
	 * @param array<string, mixed> $values The configured values.
	 * @param array<string, mixed> $inputs The caller's values.
	 *
	 * @return array<string, mixed> The values to write.
	 */
	private function values(array $values, array $inputs): array {
		$resolved = [];
		foreach ($values as $field => $value) {
			if (is_array($value) === true && is_string($value['input'] ?? null) === true) {
				$value = $inputs[$value['input']];
			}

			$resolved[$field] = $value;
		}

		return $resolved;
	}//end values()

	/**
	 * One cascade from app config.
	 *
	 * @param string $name The cascade.
	 *
	 * @return array<string, mixed> The cascade.
	 *
	 * @throws InvalidArgumentException When it is not configured or names no target schema.
	 */
	private function cascade(string $name): array {
		$all = json_decode($this->settingsService->getConfigValue(key: self::CASCADES_KEY), true);
		if (is_array($all) === false || is_array($all[$name] ?? null) === false) {
			throw new InvalidArgumentException("No cascade '$name' is configured.");
		}

		if ($this->text(value: ($all[$name]['target'] ?? '')) === '') {
			throw new InvalidArgumentException("Cascade '$name' names no target schema.");
		}

		return $all[$name];
	}//end cascade()

	/**
	 * The target of a cascade.
	 *
	 * @param array<string, mixed> $cascade  The cascade.
	 * @param string               $targetId The target uuid.
	 *
	 * @return array<string, mixed> The target.
	 *
	 * @throws InvalidArgumentException When it is not found.
	 */
	private function target(array $cascade, string $targetId): array {
		$target = $this->findObjectAsArray(
			objectService: $this->objectService(),
			register: $this->settingsService->getConfigValue(key: 'register'),
			schema: $this->schema(key: (string)$cascade['target']),
			id: $targetId
		);
		if ($target === null) {
			throw new InvalidArgumentException('The cascade target was not found.');
		}

		return $target;
	}//end target()

	/**
	 * Write fields onto one object.
	 *
	 * @param string                                           $schemaKey Config key of its schema.
	 * @param array{id: string, changes: array<string, mixed>} $written   `id` its uuid; `changes` the fields.
	 *
	 * @return array<string, mixed>|null The object after the write.
	 */
	private function write(string $schemaKey, array $written): ?array {
		[$id, $changes] = [$written['id'], $written['changes']];
		return $this->patchObjectAsArray(
			objectService: $this->objectService(),
			register: $this->settingsService->getConfigValue(key: 'register'),
			schema: $this->schema(key: $schemaKey),
			id: $id,
			changes: $changes
		);
	}//end write()

	/**
	 * The schema behind a config key, or a refusal naming the key.
	 *
	 * @param string $key The config key.
	 *
	 * @return string The schema id or slug.
	 *
	 * @throws RuntimeException When the key is not configured.
	 */
	private function schema(string $key): string {
		$schema = '';
		if ($key !== '') {
			$schema = $this->settingsService->getConfigValue(key: $key);
		}

		if ($schema === '') {
			throw new RuntimeException("The schema '$key' is not configured.");
		}

		return $schema;
	}//end schema()
}//end class
