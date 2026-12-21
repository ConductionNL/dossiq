<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Dossiq\Service\Workflow
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Workflow;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\WorkflowTemplateFlowMigratorInterface;
use OCA\Dossiq\Service\Flow\FlowMigrationSummary;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\LanguageMapText;
use OCA\Dossiq\Service\Support\ProjectsOntoFlows;
use OCA\Dossiq\Service\Support\ResolvesSchemaStore;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\IUser;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use OCA\Dossiq\Service\Transitions\TransitionLabel;
use Override;

/**
 * Project each `workflowTemplate` onto an OpenRegister flow.
 *
 * ADR-065: OpenRegister is the only home for a flow engine, and a leaf app that
 * keeps its own is an ADR-022 violation. dossiq's `workflowTemplate` is a state
 * machine — statuses joined by guarded transitions — which is one of the two
 * shapes that ADR names, and the one `symfony/workflow`'s StateMachine models
 * with `case.status` as the marking.
 *
 * WHY THIS IS NOT A REPAIR STEP, same as its sibling
 * {@see \OCA\Dossiq\Service\Actions\AutomaticActionFlowMigrator}: FlowService
 * refuses to create a flow without a signed-in owner, and a repair step running
 * under `occ upgrade` has none. It is an occ command a person runs.
 *
 * 🔴 THE FLOW ARRIVES DISABLED. A workflowTemplate that is live today drives
 * cases through `GuardedMove`; the projected flow is a second thing
 * that could drive them too. Creating it enabled would mean every status change
 * fires twice from the moment the migration runs. Adopting the flow stays a
 * deliberate act, which is also how the shipped `x-openregister-flows` arrive.
 *
 * @spec openspec/specs/workflow-definitions-to-flow/spec.md
 */
class WorkflowTemplateFlowMigrator implements WorkflowTemplateFlowMigratorInterface {

	use SearchesObjects;
	use ProjectsOntoFlows;
	use ResolvesSchemaStore;

	/**
	 * Provenance marker prefix written into the flow's notes.
	 *
	 * The migration resolves an existing flow by this marker rather than by
	 * name: a name is editable in the flow editor, and a re-run that matched on
	 * one would mint a second flow the moment somebody renamed the first.
	 *
	 * @var string
	 */
	private const MARKER_PREFIX = 'dossiq:workflowTemplate:';

	/**
	 * Templates read per pass.
	 *
	 * @var integer
	 */
	private const BATCH_LIMIT = 200;

	/**
	 * Constructor.
	 *
	 * @param SettingsService    $settingsService Bridge to OpenRegister.
	 * @param ContainerInterface $container       Service container, for by-name resolution.
	 * @param LoggerInterface    $logger          Logger.
	 * @param LanguageMapText $text A translatable title or name as one string.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly LanguageMapText $text = new LanguageMapText(),
	) {
	}//end __construct()

	/**
	 * Project every workflowTemplate onto a flow, acting as the given user.
	 *
	 * @param IUser   $user   The user the created flows belong to.
	 * @param boolean $dryRun Report what would happen without writing.
	 *
	 * @return array<string, mixed> The summary.
	 *
	 * @spec openspec/specs/workflow-definitions-to-flow/spec.md
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[Override]
	public function migrate(IUser $user, bool $dryRun): array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return (new FlowMigrationSummary())->empty(note: 'OpenRegister is not available.');
		}

		$flowService = $this->flowService();
		if ($flowService === null) {
			return (new FlowMigrationSummary())->empty(note: 'OpenRegister exposes no FlowService on this instance.');
		}

		if (method_exists($objectService, 'runAs') === false) {
			return (new FlowMigrationSummary())->empty(note: 'OpenRegister exposes no runAs(); the migration needs an owner for the flows it creates.');
		}

		return $objectService->runAs(
			$user,
			fn (): array => $this->migrateAll(flowService: $flowService, dryRun: $dryRun)
		);

	}//end migrate()

	/**
	 * Walk every template and project it, inside the acting user's context.
	 *
	 * @param object  $flowService OpenRegister's FlowService.
	 * @param boolean $dryRun      Report only.
	 *
	 * @return array<string, mixed> The summary.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function migrateAll(object $flowService, bool $dryRun): array {
		$templates = $this->fetchTemplates();
		$existing = $this->existingByMarker(flowService: $flowService);
		// Read the statusType names ONCE for the whole pass rather than per
		// template: every template in a pass resolves against the same index.
		$statusNames = $this->statusNames();

		$summary = (new FlowMigrationSummary())->empty(note: '');
		$summary['total'] = count($templates);
		unset($summary['note']);

		$pass = new FlowMigrationPass(flowService: $flowService, existing: $existing, statusNames: $statusNames, dryRun: $dryRun);
		foreach ($templates as $template) {
			$row = $this->migrateOne(template: $template, pass: $pass);
			$summary[$row['outcome']] = ($summary[$row['outcome']] + 1);
			$summary['rows'][] = $row;
		}

		return $summary;

	}//end migrateAll()

	/**
	 * Project one template, returning the row that describes what happened.
	 *
	 * @param array<string, mixed> $template The stored workflowTemplate.
	 * @param FlowMigrationPass    $pass     The flow service, existing flows, status names and dry-run flag.
	 *
	 * @return array{outcome: string, marker: string, detail: string} The outcome row.
	 */
	private function migrateOne(array $template, FlowMigrationPass $pass): array {
		$id = (string)($template['id'] ?? ($template['@self']['id'] ?? ''));
		$marker = (self::MARKER_PREFIX . $id);

		if ($id === '') {
			return ['outcome' => 'failed', 'marker' => $marker, 'detail' => 'the template has no id'];
		}

		$graph = $this->graphOf(template: $template, statusNames: $pass->statusNames);
		if ($graph === null) {
			// A template with no transitions is not a state machine; projecting
			// it would produce a flow with nodes and no way between them, which
			// looks like a migration that worked.
			return ['outcome' => 'skipped', 'marker' => $marker, 'detail' => 'no usable transitions'];
		}

		return $this->projectGraph(projection: ['template' => $template, 'graph' => $graph, 'marker' => $marker], pass: $pass);
	}//end migrateOne()

	/**
	 * Write the projected flow, or report what a dry run would have done.
	 *
	 * @param array{template: array<string, mixed>, graph: array<string, mixed>, marker: string} $projection The template, its graph and its provenance marker.
	 * @param FlowMigrationPass $pass The flow service, existing flows and dry-run flag.
	 *
	 * @return array{outcome: string, marker: string, detail: string} The outcome row.
	 */
	private function projectGraph(array $projection, FlowMigrationPass $pass): array {
		$marker = $projection['marker'];
		$uuid = ($pass->existing[$marker] ?? null);
		if ($pass->dryRun === true) {
			return $this->dryRunRow(projection: $projection, uuid: $uuid);
		}

		return $this->writeFlow(
			flowService: $pass->flowService,
			write: ['document' => $this->flowDocument(template: $projection['template'], graph: $projection['graph'], marker: $marker), 'marker' => $marker, 'uuid' => $uuid]
		);
	}//end projectGraph()

	/**
	 * The row a dry run reports for a template it would have written.
	 *
	 * @param array{template: array<string, mixed>, graph: array<string, mixed>, marker: string} $projection The template, its graph and its provenance marker.
	 * @param string|null $uuid The existing flow uuid, or null when it would be created.
	 *
	 * @return array{outcome: string, marker: string, detail: string} The outcome row.
	 */
	private function dryRunRow(array $projection, ?string $uuid): array {
		$graph = $projection['graph'];

		return [
			'outcome' => $this->outcomeFor(uuid: $uuid),
			'marker' => $projection['marker'],
			'detail' => sprintf('%d node(s), %d edge(s)', count($graph['nodes']), count($graph['edges'])),
		];
	}//end dryRunRow()

	/**
	 * Build the flow's nodes and edges from the template's state machine.
	 *
	 * Each STATUS becomes a `dossiq.setStatus` node and each TRANSITION becomes
	 * an edge between two of them. That is the honest projection: the template's
	 * statuses are what a case moves between, and its transitions are the moves.
	 *
	 * Statuses are carried by NAME, never by id. A statusType uuid is minted per
	 * installation, so a flow naming one is portable nowhere — which is exactly
	 * why `dossiq.setStatus` takes a name and resolves it inside the case's own
	 * case type.
	 *
	 * @param array<string, mixed> $template The stored template.
	 * @param array<string, string> $statusNames statusType uuid => name, for the projection.
	 *
	 * @return array{nodes: array<int, array<string, mixed>>, edges: array<int, array<string, mixed>>}|null
	 *         The graph, or null when the template has no usable transitions.
	 */
	private function graphOf(array $template, array $statusNames = []): ?array {
		$transitions = $this->decodeList(value: ($template['transitions'] ?? null));
		$moves       = $this->movesOf(transitions: $transitions, statusNames: $statusNames);
		if ($moves['edges'] === []) {
			return null;
		}

		return ['nodes' => $this->statusNodes(statuses: array_keys($moves['statuses'])), 'edges' => $moves['edges']];
	}//end graphOf()

	/**
	 * The edges the usable transitions become, and every status they touch, in first-seen order.
	 *
	 * @param array<int, array<string, mixed>> $transitions The stored transitions.
	 * @param array<string, string>            $statusNames statusType uuid => name.
	 *
	 * @return array{statuses: array<string, true>, edges: array<int, array<string, mixed>>} The projection.
	 */
	private function movesOf(array $transitions, array $statusNames): array {
		$moves = ['statuses' => [], 'edges' => []];
		foreach ($transitions as $index => $transition) {
			$move = $this->moveOf(transition: $transition, statusNames: $statusNames);
			if ($move === null) {
				continue;
			}

			$moves['statuses'][$move['from']] = true;
			$moves['statuses'][$move['to']]   = true;
			$moves['edges'][] = $this->edgeOf(index: $index, move: $move);
		}

		return $moves;
	}//end movesOf()

	/**
	 * One transition's source and target status names and its label, or null when it has no edge.
	 *
	 * @param array<string, mixed>  $transition  The stored transition.
	 * @param array<string, string> $statusNames statusType uuid => name.
	 *
	 * @return array{from: string, to: string, label: string}|null The move.
	 */
	private function moveOf(array $transition, array $statusNames): ?array {
		// RESOLVE TO THE NAME. A stored transition carries a statusType
		// UUID; `dossiq.setStatus` resolves a NAME. An unresolvable value
		// is passed through unchanged, which keeps a seed-shaped template
		// (whose endpoints already ARE names) projecting exactly as before.
		$from = $this->statusName(value: ($transition['fromStatus'] ?? ''), names: $statusNames);
		$to   = $this->statusName(value: ($transition['toStatus'] ?? ''), names: $statusNames);

		// A wildcard source has no node to leave from. The seeder accepts
		// `fromStatus: '*'` and no shipped template uses it, so it is
		// skipped rather than guessed at — a drawn edge with no source is
		// worse than an absent one.
		if ($to === '' || $from === '' || $from === '*') {
			return null;
		}

		$label = (new TransitionLabel())->source(transition: $transition);
		if ($label === '') {
			$label = (string)($transition['slug'] ?? '');
		}

		return ['from' => $from, 'to' => $to, 'label' => $label];
	}//end moveOf()

	/**
	 * The flow edge of one move, numbered by the transition's place in the list.
	 *
	 * @param int                                         $index The transition's index.
	 * @param array{from: string, to: string, label: string} $move  The move.
	 *
	 * @return array<string, mixed> The edge.
	 */
	private function edgeOf(int $index, array $move): array {
		return [
			'id' => ('t-' . ($index + 1)),
			'from' => [$this->nodeId(status: $move['from'])],
			'to' => [$this->nodeId(status: $move['to'])],
			'label' => $move['label'],
		];
	}//end edgeOf()

	/**
	 * One `dossiq.setStatus` node per status.
	 *
	 * @param array<int, int|string> $statuses The status names, in first-seen order.
	 *
	 * @return array<int, array<string, mixed>> The nodes.
	 */
	private function statusNodes(array $statuses): array {
		$nodes = [];
		foreach ($statuses as $status) {
			$nodes[] = [
				'id' => $this->nodeId(status: (string)$status),
				'type' => 'dossiq.setStatus',
				'config' => ['status' => (string)$status],
			];
		}

		return $nodes;
	}//end statusNodes()

	/**
	 * A stable node id for a status name.
	 *
	 * @param string $status The status name.
	 *
	 * @return string The node id.
	 */
	private function nodeId(string $status): string {
		$slug = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $status) ?? '');

		return ('status-' . trim($slug, '-'));

	}//end nodeId()

	/**
	 * The flow document to store.
	 *
	 * @param array<string, mixed> $template The stored template.
	 * @param array{nodes: array, edges: array} $graph The projected graph.
	 * @param string $marker The provenance marker.
	 *
	 * @return array<string, mixed> The document.
	 */
	private function flowDocument(array $template, array $graph, string $marker): array {
		return [
			'name' => (string)($template['title'] ?? 'Workflow'),
			'description' => $this->description(template: $template),
			'app' => AppIdentity::APP_ID,
			// DISABLED. The template still drives cases through
			// `GuardedMove`; an enabled projection would move the
			// same case a second time on every status change.
			'enabled' => false,
			'trigger' => 'manual',
			'notes' => $marker,
			'nodes' => $graph['nodes'],
			'edges' => $graph['edges'],
		];

	}//end flowDocument()

	/**
	 * The flow's description, carrying the provenance a reader needs.
	 *
	 * @param array<string, mixed> $template The stored template.
	 *
	 * @return string The description.
	 */
	private function description(array $template): string {
		$own = trim((string)($template['description'] ?? ''));
		$provenance = sprintf(
			'Projected from the Dossiq workflow definition "%s" (version %s). '
			. 'It arrives DISABLED: the definition still drives cases, and enabling '
			. 'this without retiring it would move every case twice.',
			(string)($template['title'] ?? ''),
			(string)($template['version'] ?? '1')
		);

		if ($own === '') {
			return $provenance;
		}

		return ($own . ' — ' . $provenance);

	}//end description()

	/**
	 * Resolve one status reference to the name the flow node needs.
	 *
	 * Passes an unresolvable value through unchanged: a template stored in the
	 * SEED shape already carries names, and rewriting those would break the
	 * very case this resolution exists to preserve.
	 *
	 * @param mixed $value The stored status reference.
	 * @param array<string, string> $names uuid => name.
	 *
	 * @return string The status name.
	 *
	 * @spec openspec/specs/workflow-definitions-to-flow/spec.md
	 */
	private function statusName(mixed $value, array $names): string {
		$raw = trim((string)$value);

		return ($names[$raw] ?? $raw);
	}//end statusName()

	/**
	 * Map every statusType uuid to its NAME.
	 *
	 * 🔴 THE PROJECTION MUST EMIT NAMES, AND IT WAS EMITTING UUIDS.
	 *
	 * `DossiqTxSetStatusNode` says so in its own description: it moves a case to
	 * a status of its case type "named rather than referenced by id", because a
	 * statusType uuid is minted per installation and a flow carrying one is
	 * portable nowhere.
	 *
	 * The SEED files store step/transition statuses as names, which is what this
	 * migrator was written against. The STORED objects do not: the seeder
	 * resolves those names to statusType uuids on import, so on any live
	 * instance `fromStatus`, `toStatus` and `step.status` are all uuids.
	 * Measured on a running instance: 9 of 9 step statuses and every transition
	 * endpoint were uuids.
	 *
	 * So the projection was feeding uuids into a node that resolves names. The
	 * flows it produced could not have moved a case. Nothing caught it because
	 * they arrive DISABLED — a disabled flow never runs, and the e2e asserts
	 * only that they exist and are switched off.
	 *
	 * @return array<string, string> uuid => name, empty when unavailable.
	 *
	 * @spec openspec/specs/workflow-definitions-to-flow/spec.md
	 */
	private function statusNames(): array {
		$store = $this->schemaStore(schemaKey: 'status_type_schema');
		if ($store === null) {
			return [];
		}

		try {
			$rows = $this->batchOf(store: $store);
		} catch (Throwable $e) {
			$context = ['app' => AppIdentity::APP_ID, 'exception' => $e->getMessage()];
			$this->logger->warning('Dossiq: could not list status types for the flow projection', $context);

			return [];
		}

		return $this->namesByUuid(rows: $rows);
	}//end statusNames()

	/**
	 * Each status type's name by its uuid, leaving out one without either.
	 *
	 * @param array<int, array<string, mixed>> $rows The status types.
	 *
	 * @return array<string, string> uuid => name.
	 */
	private function namesByUuid(array $rows): array {
		$names = [];
		foreach ($rows as $row) {
			$uuid = trim((string)($row['id'] ?? ''));
			$name = $this->text->textOf(value: ($row['name'] ?? null));
			if ($uuid !== '' && $name !== '') {
				$names[$uuid] = $name;
			}
		}

		return $names;
	}//end namesByUuid()

	/**
	 * Read the stored templates.
	 *
	 * @return array<int, array<string, mixed>> The templates.
	 */
	private function fetchTemplates(): array {
		$store = $this->schemaStore(schemaKey: 'workflow_template_schema');
		if ($store === null) {
			return [];
		}

		try {
			return $this->batchOf(store: $store);
		} catch (Throwable $e) {
			$context = ['app' => AppIdentity::APP_ID, 'exception' => $e->getMessage()];
			$this->logger->warning('Dossiq: could not list workflow templates', $context);

			return [];
		}
	}//end fetchTemplates()

	/**
	 * One batch of the objects of a store.
	 *
	 * @param array{objectService: object, register: string, schema: string} $store The store.
	 *
	 * @return array<int, array<string, mixed>> Up to BATCH_LIMIT objects.
	 */
	private function batchOf(array $store): array {
		return $this->searchObjectsAsArrays(
			objectService: $store['objectService'],
			register: $store['register'],
			schema: $store['schema'],
			filters: ['_limit' => self::BATCH_LIMIT],
		);
	}//end batchOf()

}//end class
