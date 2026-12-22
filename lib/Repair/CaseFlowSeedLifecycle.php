<?php
/**
 * Dossiq case-flow seed: the lifecycle a seeded case type declares.
 *
 * The shipped `Case behandeling` flow moves a case by the ROLE each status
 * plays, and every move it makes runs on an edge of the case's own template
 * (StatusEdgeMover: no edge, no move). The seed's case type therefore has to
 * carry two things a bare list of statuses does not give it: the status a new
 * case opens in (`initialStatus`), and the edges the flow walks. Without the
 * first a case opens with no status, so the flow's first move has no edge to
 * leave from; without the second the template is the linear backfill, which
 * lacks the flow's branches (a complete case goes straight from intake to
 * handling, an unanswered supplement ends stranded).
 *
 * Both are declared in the seed file by role, because statusType uuids are
 * minted per installation:
 *
 *     "lifecycle": {
 *       "initial": "intake",
 *       "edges": [{"from": "intake", "to": "in-progress"}, ...]
 *     }
 *
 * It also gives statuses an earlier run stored without a phase the seed's
 * phase (`backfillPhases`).
 *
 * Idempotent: an `initialStatus` already set is left alone, and an edge is
 * added to a template only when no edge between the same two statuses exists.
 * Edges are only added, never removed, so a template an administrator edited
 * keeps everything it has.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 *
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

use OCA\Dossiq\Kernel\Contracts\StatusTypeLookupInterface;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Workflow\BackfilledTemplateShape;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Gives a seeded case type its opening status and the edges its flow walks.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
final class CaseFlowSeedLifecycle {
	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param StatusTypeLookupInterface $statuses      The statuses of a case type, with their roles
	 * @param BackfilledTemplateShape   $shape         The steps of a template built from statuses
	 * @param CaseFlowSeedPhaseBackfill $phaseBackfill Which stored statuses still lack the seed's phase
	 */
	public function __construct(
		private readonly StatusTypeLookupInterface $statuses,
		private readonly BackfilledTemplateShape $shape = new BackfilledTemplateShape(),
		private readonly CaseFlowSeedPhaseBackfill $phaseBackfill = new CaseFlowSeedPhaseBackfill(),
	) {
	}//end __construct()

	/**
	 * Apply the declared lifecycle to the case type the run just seeded.
	 *
	 * @param CaseFlowSeedRun      $run       The seed run (object service, schemas, output)
	 * @param array<string, mixed> $caseType  The case type as the seed file declares it
	 * @param string               $templates The workflowTemplate schema, '' when not configured
	 *
	 * @return void
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function apply(CaseFlowSeedRun $run, array $caseType, string $templates): void {
		$lifecycle = ($caseType['lifecycle'] ?? null);
		if (is_array($lifecycle) === false || $run->caseTypeId === '') {
			return;
		}

		$this->statuses->forget();
		$byRole = $this->statusIdsByRole(caseTypeId: $run->caseTypeId);

		$this->setInitialStatus(run: $run, statusId: ($byRole[(string)($lifecycle['initial'] ?? '')] ?? ''));

		if ($templates === '') {
			return;
		}

		$edges = $this->resolvedEdges(declared: (array)($lifecycle['edges'] ?? []), byRole: $byRole);
		if ($edges !== []) {
			$this->addEdges(run: $run, target: ['templates' => $templates, 'edges' => $edges]);
		}
	}//end apply()

	/**
	 * Give the statuses an earlier run stored without a phase the seed's phase.
	 *
	 * A status is only created once, so one seeded before statuses carried a
	 * phase kept none, and the process analysis drew it as a column of its own.
	 * A phase an administrator set is left alone: only an empty one is filled.
	 *
	 * @param CaseFlowSeedRun  $run         The run, with the owning case type as its `caseTypeId`.
	 * @param array<int,mixed> $statusTypes The statuses declared in the seed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/seed-status-phases-backfill/spec.md#requirement-a-seeded-status-without-a-phase-gets-the-seeds-phase
	 */
	public function backfillPhases(CaseFlowSeedRun $run, array $statusTypes): void {
		$caseTypeId = $run->caseTypeId;
		$pending = $this->phaseBackfill->pending(
			statusTypes: $statusTypes,
			rows: $this->statuses->rowsOf(caseTypeId: $caseTypeId),
			caseTypeId: $caseTypeId
		);
		foreach ($pending as $id => $phase) {
			$this->patchObjectAsArray(
				objectService: $run->objectService,
				register: $run->schemas['register'],
				schema: $run->schemas['statusType'],
				id: (string)$id,
				changes: ['phase' => $phase]
			);
		}
	}//end backfillPhases()

	/**
	 * The case type's status ids, keyed by the role each plays.
	 *
	 * @param string $caseTypeId The case type
	 *
	 * @return array<string, string>
	 */
	private function statusIdsByRole(string $caseTypeId): array {
		$byRole = [];
		foreach ($this->statuses->rowsOf(caseTypeId: $caseTypeId) as $row) {
			$role = trim((string)($row['role'] ?? ''));
			$id = (string)($row['id'] ?? '');
			if ($role !== '' && $id !== '' && isset($byRole[$role]) === false) {
				$byRole[$role] = $id;
			}
		}

		return $byRole;
	}//end statusIdsByRole()

	/**
	 * Set the case type's opening status when it has none.
	 *
	 * @param CaseFlowSeedRun $run      The seed run
	 * @param string          $statusId The status a new case opens in
	 *
	 * @return void
	 */
	private function setInitialStatus(CaseFlowSeedRun $run, string $statusId): void {
		if ($statusId === '') {
			return;
		}

		$stored = $this->findObjectAsArray(
			objectService: $run->objectService,
			register: $run->schemas['register'],
			schema: $run->schemas['caseType'],
			id: $run->caseTypeId
		);
		if ($stored === null || trim((string)($stored['initialStatus'] ?? '')) !== '') {
			return;
		}

		$this->patchObjectAsArray(
			objectService: $run->objectService,
			register: $run->schemas['register'],
			schema: $run->schemas['caseType'],
			id: $run->caseTypeId,
			changes: ['initialStatus' => $statusId]
		);
	}//end setInitialStatus()

	/**
	 * The declared edges as status-id pairs; an edge naming an unknown role is dropped.
	 *
	 * @param array<int, mixed>     $declared The seed's edges, by role
	 * @param array<string, string> $byRole   Status ids by role
	 *
	 * @return array<int, array{from: string, to: string}>
	 */
	private function resolvedEdges(array $declared, array $byRole): array {
		$edges = [];
		foreach ($declared as $edge) {
			if (is_array($edge) === false) {
				continue;
			}

			$from = ($byRole[(string)($edge['from'] ?? '')] ?? '');
			$to = ($byRole[(string)($edge['to'] ?? '')] ?? '');
			if ($from !== '' && $to !== '' && $from !== $to) {
				$edges[] = ['from' => $from, 'to' => $to];
			}
		}

		return $edges;
	}//end resolvedEdges()

	/**
	 * Add the missing edges to every template of the case type, or create one when it has none.
	 *
	 * @param CaseFlowSeedRun $run The seed run
	 * @param array{templates: string, edges: array<int, array{from: string, to: string}>} $target The templates schema and the edges
	 *
	 * @return void
	 */
	private function addEdges(CaseFlowSeedRun $run, array $target): void {
		$rows = $this->templateRows(run: $run, templates: $target['templates']);
		if ($rows === []) {
			$this->createTemplate(run: $run, target: $target);
			return;
		}

		foreach ($rows as $row) {
			$this->addEdgesTo(run: $run, target: ($target + ['template' => $row]));
		}
	}//end addEdges()

	/**
	 * The case type's stored workflow templates.
	 *
	 * @param CaseFlowSeedRun $run       The seed run
	 * @param string          $templates The workflowTemplate schema
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function templateRows(CaseFlowSeedRun $run, string $templates): array {
		return $this->searchObjectsAsArrays(
			objectService: $run->objectService,
			register: $run->schemas['register'],
			schema: $templates,
			filters: ['caseType' => $run->caseTypeId, '_limit' => 100]
		);
	}//end templateRows()

	/**
	 * Add the edges a template lacks.
	 *
	 * @param CaseFlowSeedRun      $run    The seed run
	 * @param array<string, mixed> $target The workflowTemplate schema (`templates`), the stored `template` and the `edges` the flow walks
	 *
	 * @return void
	 */
	private function addEdgesTo(CaseFlowSeedRun $run, array $target): void {
		$template = $target['template'];
		$transitions = $this->decoded(value: ($template['transitions'] ?? []));
		[$merged, $added] = $this->withMissingEdges(
			existing: $transitions,
			wanted: $this->transitionsFor(run: $run, edges: $target['edges'])
		);

		$id = (string)($template['id'] ?? '');
		if ($added === 0 || $id === '') {
			return;
		}

		$this->writeTransitions(run: $run, write: ['schema' => $target['templates'], 'id' => $id, 'transitions' => $merged]);
	}//end addEdgesTo()

	/**
	 * The stored transitions plus every wanted one whose from/to pair is not there yet.
	 *
	 * @param array<int, array<string, mixed>> $existing The stored transitions
	 * @param array<int, array<string, mixed>> $wanted   The transitions the flow walks
	 *
	 * @return array{0: array<int, array<string, mixed>>, 1: int} The merged transitions and how many were added
	 */
	private function withMissingEdges(array $existing, array $wanted): array {
		$present = $this->presentPairs(transitions: $existing);
		$added = 0;
		foreach ($wanted as $transition) {
			$key = $this->pairKey(from: $transition['fromStatus'], to: $transition['toStatus']);
			if (isset($present[$key]) === false) {
				$existing[] = $transition;
				$present[$key] = true;
				$added++;
			}
		}

		return [$existing, $added];
	}//end withMissingEdges()

	/**
	 * The from/to pairs the transitions already walk, as a set of keys.
	 *
	 * @param array<int, array<string, mixed>> $transitions The stored transitions
	 *
	 * @return array<string, bool>
	 */
	private function presentPairs(array $transitions): array {
		$present = [];
		foreach ($transitions as $transition) {
			$present[$this->pairKey(from: ($transition['fromStatus'] ?? ''), to: ($transition['toStatus'] ?? ''))] = true;
		}

		return $present;
	}//end presentPairs()

	/**
	 * Write a template's transitions back; the schema stores them as JSON text.
	 *
	 * @param CaseFlowSeedRun $run The seed run
	 * @param array{schema: string, id: string, transitions: array<int, array<string, mixed>>} $write The template schema, id and merged transitions
	 *
	 * @return void
	 */
	private function writeTransitions(CaseFlowSeedRun $run, array $write): void {
		$this->patchObjectAsArray(
			objectService: $run->objectService,
			register: $run->schemas['register'],
			schema: $write['schema'],
			id: $write['id'],
			// The schema stores transitions as JSON text; a read hands them back decoded.
			changes: ['transitions' => json_encode($write['transitions'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]
		);
	}//end writeTransitions()

	/**
	 * Create the case type's template with its statuses as steps and the declared edges.
	 *
	 * Written the way the workflow backfill writes one (published, active,
	 * version 1, pinned on the case type), so the backfill finds a flow and
	 * leaves the case type alone.
	 *
	 * @param CaseFlowSeedRun $run The seed run
	 * @param array{templates: string, edges: array<int, array{from: string, to: string}>} $target The templates schema and the edges
	 *
	 * @return void
	 */
	private function createTemplate(CaseFlowSeedRun $run, array $target): void {
		$created = $run->objectService->saveObject(
			object: $this->templateDocument(run: $run, edges: $target['edges']),
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $run->schemas['register'], schema: $target['templates']))
		);

		$templateId = $this->idOf(value: $created);
		if ($templateId === '') {
			return;
		}

		$this->pinTemplate(run: $run, templateId: $templateId);
	}//end createTemplate()

	/**
	 * The new template: published, active, version 1, its statuses as steps and the declared edges.
	 *
	 * @param CaseFlowSeedRun                             $run   The seed run
	 * @param array<int, array{from: string, to: string}> $edges The edges the flow walks
	 *
	 * @return array<string, mixed>
	 */
	private function templateDocument(CaseFlowSeedRun $run, array $edges): array {
		$statuses = $this->shape->ordered(statuses: $this->statuses->rowsOf(caseTypeId: $run->caseTypeId));

		return [
			'title' => $this->caseTypeTitle(run: $run),
			'caseType' => $run->caseTypeId,
			'version' => 1,
			'isActive' => true,
			'isDraft' => false,
			'lifecycleStatus' => 'published',
			'steps' => json_encode($this->shape->steps(statuses: $statuses), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
			'transitions' => json_encode($this->transitionsFor(run: $run, edges: $edges), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
			'nodePositions' => '',
		];
	}//end templateDocument()

	/**
	 * Pin the created template on the case type, so the backfill finds a flow.
	 *
	 * @param CaseFlowSeedRun $run        The seed run
	 * @param string          $templateId The created template
	 *
	 * @return void
	 */
	private function pinTemplate(CaseFlowSeedRun $run, string $templateId): void {
		$this->patchObjectAsArray(
			objectService: $run->objectService,
			register: $run->schemas['register'],
			schema: $run->schemas['caseType'],
			id: $run->caseTypeId,
			changes: ['workflowDefinition' => $templateId]
		);
	}//end pinTemplate()

	/**
	 * The edges as template transitions, labelled with the target status's name.
	 *
	 * @param CaseFlowSeedRun                             $run   The seed run
	 * @param array<int, array{from: string, to: string}> $edges The edges
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function transitionsFor(CaseFlowSeedRun $run, array $edges): array {
		$names = $this->statuses->statusesOf(caseTypeId: $run->caseTypeId);
		$transitions = [];
		foreach ($edges as $edge) {
			$transitions[] = [
				'id' => $this->uuid(),
				'fromStatus' => $edge['from'],
				'toStatus' => $edge['to'],
				'label' => (string)($names[$edge['to']] ?? 'Door'),
				'guards' => [],
				'automaticActions' => [],
				'allowedRoles' => [],
			];
		}

		return $transitions;
	}//end transitionsFor()

	/**
	 * The seeded case type's title, for its template.
	 *
	 * @param CaseFlowSeedRun $run The seed run
	 *
	 * @return string
	 */
	private function caseTypeTitle(CaseFlowSeedRun $run): string {
		$stored = $this->findObjectAsArray(
			objectService: $run->objectService,
			register: $run->schemas['register'],
			schema: $run->schemas['caseType'],
			id: $run->caseTypeId
		);
		$title = ($stored['title'] ?? '');
		if (is_string($title) === false || $title === '') {
			return 'Workflow';
		}

		return $title;
	}//end caseTypeTitle()

	/**
	 * Transitions as a list, whether stored as JSON text or as an array.
	 *
	 * @param mixed $value The stored transitions
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function decoded(mixed $value): array {
		if (is_string($value) === true) {
			$value = json_decode($value, true);
		}

		if (is_array($value) === false) {
			return [];
		}

		return array_values(array_filter($value, 'is_array'));
	}//end decoded()

	/**
	 * A from/to pair as one key; a reference may be an id or an object carrying one.
	 *
	 * @param mixed $from The edge's source status
	 * @param mixed $to   The edge's target status
	 *
	 * @return string
	 */
	private function pairKey(mixed $from, mixed $to): string {
		return $this->idOf(value: $from) . '>' . $this->idOf(value: $to);
	}//end pairKey()

	/**
	 * A random (version 4) uuid for a new edge.
	 *
	 * @return string
	 */
	private function uuid(): string {
		$hex = bin2hex(random_bytes(16));
		$hex[12] = '4';
		$hex[16] = dechex((hexdec($hex[16]) & 0x3) | 0x8);

		return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-'
			. substr($hex, 16, 4) . '-' . substr($hex, 20, 12);
	}//end uuid()

	/**
	 * A reference or a saved object as its id.
	 *
	 * @param mixed $value The reference
	 *
	 * @return string
	 */
	private function idOf(mixed $value): string {
		if (is_object($value) === true && method_exists($value, 'jsonSerialize') === true) {
			$value = $value->jsonSerialize();
		}

		if (is_array($value) === true) {
			$value = ($value['id'] ?? ($value['uuid'] ?? ''));
		}

		if (is_scalar($value) === false) {
			return '';
		}

		return (string)$value;
	}//end idOf()
}//end class
