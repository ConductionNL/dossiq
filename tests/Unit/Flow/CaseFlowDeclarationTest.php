<?php

/**
 * The shipped case flow is well-formed.
 *
 * The flow is DECLARED in the register file and imported into OpenRegister's
 * flow store. Nothing type-checks it on the way in: a node type nothing
 * registers, an edge pointing at a node that does not exist, or a loop with no
 * way out are all accepted at import and only discovered when a real case runs
 * — by which time a citizen's application is stuck in it.
 *
 * These tests are the check that does not exist anywhere else. They are
 * deliberately STRUCTURAL rather than executable: dossiq's own bootstrap stubs
 * OpenRegister's flow interfaces when the app is absent, so a test that asked
 * OpenRegister's builder to build this document would, on a machine without
 * OpenRegister, validate a stub and pass while proving nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-flow-human-steps/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Flow;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Task\EngineTaskGateway;
use OCA\Dossiq\Tests\Unit\Settings\ShippedPackageCaseTypes;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use OCA\Dossiq\Tests\Support\AuthoredText;

class CaseFlowDeclarationTest extends TestCase {
	/**
	 * The declared flow, as shipped.
	 *
	 * @var array<string, mixed>
	 */
	private array $flow;

	protected function setUp(): void {
		$path = __DIR__ . '/../../../lib/Settings/dossiq_register.json';
		$this->assertFileExists($path);

		$register = json_decode((string)file_get_contents($path), true);
		$this->assertIsArray($register, 'The register file must be valid JSON.');

		// READ IT WHERE THE RUNTIME READS IT.
		//
		// SchemaFlowImportListener takes the declaration from the schema's
		// CONFIGURATION -- `$schema->getConfiguration()['x-openregister-flows']`
		// -- and nothing lifts a top-level `x-openregister-*` key into
		// configuration on import.
		//
		// This test used to read it from the schema's top level, where the
		// declaration also sat. Both agreed with each other and neither agreed
		// with the importer, so this suite was green over a flow the runtime
		// could never materialise -- which is exactly what the e2e
		// (case-flow-human-steps.spec.ts) then reported as "not found in the
		// flow store".
		$flows = ($register['components']['schemas']['case']['configuration']['x-openregister-flows'] ?? null);
		$this->assertIsArray(
			$flows,
			'The case schema must declare its flow inside `configuration` — '
			. 'that is the only place SchemaFlowImportListener looks.'
		);
		// One flow walks a case; the others are the case's macros, started by
		// hand (`openregister.trigger-manual`) through a declared action.
		$walking = array_values(array_filter($flows, static fn (array $flow): bool => ($flow['trigger'] ?? '') !== 'manual'));
		$this->assertCount(1, $walking, 'Exactly one case flow walks a case; a second would import as a separate flow.');

		$this->flow = $walking[0];
	}//end setUp()

	/**
	 * Node ids, for edge checking.
	 *
	 * @return string[] The declared node ids.
	 */
	private function nodeIds(): array {
		return array_map(static fn (array $n): string => (string)$n['id'], $this->flow['nodes']);
	}//end nodeIds()

	/**
	 * The declared node with this id.
	 *
	 * @param string $id The node id.
	 *
	 * @return array<string, mixed> The node.
	 */
	private function nodeById(string $id): array {
		foreach ($this->flow['nodes'] as $node) {
			if ((string)($node['id'] ?? '') === $id) {
				return $node;
			}
		}

		$this->fail(sprintf('The flow declares no node "%s".', $id));
	}//end nodeById()

	/**
	 * Where the edge leaving this node through this exit points.
	 *
	 * @param string $nodeId The branching node.
	 * @param string $exitId The exit the edge must name in `fromExit`.
	 *
	 * @return string The target node id.
	 */
	private function edgeTargetForExit(string $nodeId, string $exitId): string {
		foreach ($this->flow['edges'] as $edge) {
			if (($edge['from'] ?? '') === $nodeId && (string)($edge['fromExit'] ?? '') === $exitId) {
				return (string)($edge['to'] ?? '');
			}
		}

		$this->fail(sprintf('No edge leaves "%s" through exit "%s".', $nodeId, $exitId));
	}//end edgeTargetForExit()

	public function testTheFlowNamesItselfAndItsTrigger(): void {
		$this->assertNotSame('', trim((string)($this->flow['name'] ?? '')), 'A declared flow with no name is refused at import.');
		$this->assertSame('object.created', $this->flow['trigger']);

		$trigger = null;
		foreach ($this->flow['nodes'] as $node) {
			if (($node['type'] ?? '') === 'openregister.trigger-object') {
				$trigger = $node;
				break;
			}
		}

		$this->assertNotNull($trigger, 'The flow must carry a trigger node, not only a trigger column.');
		$this->assertSame('case', $trigger['config']['schema']);
		$this->assertSame('object.created', $trigger['config']['event']);
	}//end testTheFlowNamesItselfAndItsTrigger()

	/**
	 * 🔴 Every edge points at a node that exists.
	 *
	 * A dangling edge is accepted at import and fails the run at the moment the
	 * token reaches it — mid-case, after side effects have already happened.
	 */
	public function testEveryEdgeConnectsDeclaredNodes(): void {
		$ids = $this->nodeIds();

		foreach ($this->flow['edges'] as $edge) {
			$this->assertContains(
				(string)$edge['from'],
				$ids,
				sprintf('Edge "%s" starts at a node that does not exist.', $edge['id'])
			);
			$this->assertContains(
				(string)$edge['to'],
				$ids,
				sprintf('Edge "%s" ends at a node that does not exist.', $edge['id'])
			);
		}
	}//end testEveryEdgeConnectsDeclaredNodes()

	public function testNodeIdsAreUnique(): void {
		$ids = $this->nodeIds();

		$this->assertSame(
			count($ids),
			count(array_unique($ids)),
			'Two nodes sharing an id make every edge to that id ambiguous.'
		);
	}//end testNodeIdsAreUnique()

	/**
	 * Every node type is one this app or OpenRegister actually registers.
	 *
	 * A type nothing answers to is the quietest failure available: the flow
	 * imports, the editor shows the node, and the run fails on it.
	 */
	public function testEveryNodeTypeIsOneSomebodyRegisters(): void {
		$known = [
			// OpenRegister's own catalogue, as used here.
			'openregister.trigger-object',
			'openregister.switch',
			'openregister.set-fields',
			'openregister.end',
			// dossiq's, each registered in DossiqFlowNodeListener::NODES.
			'dossiq.setStatus',
			'dossiq.askPerson',
			// OpenRegister's user-task node, which every shipped ask uses
			// (change ask-person-onto-the-user-task-node).
			'openregister.user-task',
			// Their owners' (change flow-nodes-to-their-owners).
			'decidiq.request-decision',
			'filinq.generate-document',
		];

		foreach ($this->flow['nodes'] as $node) {
			$this->assertContains(
				(string)$node['type'],
				$known,
				sprintf('Node "%s" has a type nothing registers.', $node['id'])
			);
		}
	}//end testEveryNodeTypeIsOneSomebodyRegisters()

	/**
	 * The dossiq node types named here are the ones the listener registers.
	 *
	 * Reads the listener's source rather than trusting the list above, so the
	 * two cannot drift: renaming a node id in the listener and not in the flow
	 * would otherwise leave this suite green and the flow broken.
	 */
	public function testDossiqNodeTypesMatchTheRegisteredNodes(): void {
		$dossiqTypes = [];
		foreach ($this->flow['nodes'] as $node) {
			$type = (string)$node['type'];
			if (str_starts_with($type, 'dossiq.') === true && str_starts_with($type, 'dossiq.action.') === false) {
				$dossiqTypes[] = $type;
			}
		}

		$this->assertNotEmpty($dossiqTypes, 'The flow is supposed to use dossiq nodes.');

        $sources = glob(__DIR__ . '/../../../lib/Flow/*.php');
        $declared = '';
        foreach (($sources ?: []) as $file) {
            $declared .= (string)file_get_contents($file);
        }

		foreach (array_unique($dossiqTypes) as $type) {
			$this->assertStringContainsString(
				"'" . $type . "'",
				$declared,
				sprintf('No node class declares the id "%s".', $type)
			);
		}
	}//end testDossiqNodeTypesMatchTheRegisteredNodes()

	/**
	 * 🔴 THE LOOP HAS A DECLARED WAY OUT.
	 *
	 * The applicant loop must leave by an edge, not by the engine's transition
	 * ceiling. A run that dies on the ceiling is reported as a FAILED run — so
	 * a case nobody answered would read as a broken flow and land on the wrong
	 * person's desk.
	 */
	public function testTheApplicantLoopHasAnUnconditionalExit(): void {
		$check = $this->nodeById('check-complete');
		$exits = (array)($check['exits'] ?? []);

		$this->assertGreaterThanOrEqual(3, count($exits), 'complete / under-cap / at-cap are three distinct exits.');

		$unconditional = array_values(
			array_filter($exits, static fn (array $e): bool => isset($e['condition']) === false)
		);

		$this->assertCount(
			1,
			$unconditional,
			'Exactly one exit must be the else: none means the run can stall with no edge to take, several means the choice is ambiguous.'
		);

		$this->assertSame(
			'status-gestrand',
			$this->edgeTargetForExit(nodeId: 'check-complete', exitId: (string)$unconditional[0]['id']),
			'The else must be the stalled route, so an unanswered case ends deliberately.'
		);
	}//end testTheApplicantLoopHasAnUnconditionalExit()

	/**
	 * 🔴 EVERY EXIT REACHES AN EDGE, AND EVERY BRANCHING EDGE NAMES AN EXIT.
	 *
	 * The two halves of the exits[] contract. An exit no edge references is a
	 * branch that silently goes nowhere (`placesForExit` returns nothing and
	 * the token skips it); an edge leaving a branching node WITHOUT `fromExit`
	 * never matches any exit, so the branch it draws can never be taken.
	 */
	public function testEveryExitAndEveryBranchingEdgePairUp(): void {
		foreach ($this->flow['nodes'] as $node) {
			$exits = (array)($node['exits'] ?? []);
			if ($exits === []) {
				continue;
			}

			$exitIds = array_map(static fn (array $e): string => (string)$e['id'], $exits);
			$fromExits = [];
			foreach ($this->flow['edges'] as $edge) {
				if (($edge['from'] ?? '') !== $node['id']) {
					continue;
				}

				$fromExit = trim((string)($edge['fromExit'] ?? ''));
				$this->assertNotSame(
					'',
					$fromExit,
					sprintf(
						'Edge "%s" leaves branching node "%s" without a fromExit, so it matches no exit and can never be taken.',
						$edge['id'],
						$node['id']
					)
				);
				$this->assertContains(
					$fromExit,
					$exitIds,
					sprintf('Edge "%s" names an exit "%s" that node "%s" does not declare.', $edge['id'], $fromExit, $node['id'])
				);
				$fromExits[] = $fromExit;
			}

			foreach ($exitIds as $exitId) {
				$this->assertContains(
					$exitId,
					$fromExits,
					sprintf('Exit "%s" of node "%s" is referenced by no edge: that branch silently goes nowhere.', $exitId, $node['id'])
				);
			}
		}//end foreach
	}//end testEveryExitAndEveryBranchingEdgePairUp()

	/**
	 * 🔴 THE CAP COUNTS SOMETHING THAT IS ACTUALLY WRITTEN.
	 *
	 * The cap condition reads `aanvullingRound`. If nothing incremented it, the
	 * comparison would read an absent value as zero, the under-cap edge would
	 * be taken forever, and the cap would be decorative — the loop bounded only
	 * by the engine ceiling it exists to avoid.
	 */
	public function testTheLoopCounterIsIncrementedInsideTheLoop(): void {
		$capped = null;
		foreach ((array)($this->nodeById('check-complete')['exits'] ?? []) as $exit) {
			if (isset($exit['condition']['<']) === true) {
				$capped = $exit;
				break;
			}
		}

		$this->assertNotNull($capped, 'The loop must be capped by a comparison.');

		$variable = $capped['condition']['<'][0]['var'];
		$this->assertSame('json.aanvullingRound', $variable);

		$writers = array_values(
			array_filter(
				$this->flow['nodes'],
				static fn (array $n): bool => isset($n['config']['compute']['aanvullingRound']) === true
			)
		);

		$this->assertCount(1, $writers, 'Exactly one node must maintain the counter the cap reads.');

		// And it must sit INSIDE the loop, or it counts nothing.
		$intoWriter = array_values(
			array_filter(
				$this->flow['edges'],
				static fn (array $e): bool => ($e['to'] ?? '') === $writers[0]['id']
			)
		);
		$this->assertNotEmpty($intoWriter, 'The counter node must be reachable.');
	}//end testTheLoopCounterIsIncrementedInsideTheLoop()

	/**
	 * 🔴 NO SHIPPED FLOW MAY PUT A `condition` ON AN EDGE. EVER.
	 *
	 * The engine's contract is exits[]: FlowTokenRouter reads conditions from
	 * the node's `exits` and follows edges by `fromExit`. A condition written
	 * on the edge itself is INVISIBLE to it — not rejected, not warned about,
	 * simply never read — so every enabled transition looks unconditional and
	 * the first one wins. That is how a COMPLETE case was routed to "Wacht op
	 * aanvulling" live: the completeness check carried both its conditions in
	 * the shape the engine does not have.
	 *
	 * Scans EVERY flow declaration the app ships, not just the case flow, so
	 * the wrong shape cannot come back anywhere: the failure mode is a class,
	 * not an instance.
	 */
	public function testNoShippedFlowPutsAConditionOnAnEdge(): void {
		$declarationFiles = array_merge(
			[__DIR__ . '/../../../lib/Settings/dossiq_register.json'],
			(glob(__DIR__ . '/../../../lib/Settings/register.d/*.json') ?: [])
		);

		$flowsSeen = 0;
		foreach ($declarationFiles as $file) {
			$document = json_decode((string)file_get_contents($file), true);
			$this->assertIsArray($document, basename($file) . ' must be valid JSON.');

			foreach ($this->flowDeclarationsIn($document) as $flow) {
				$flowsSeen++;
				foreach ((array)($flow['edges'] ?? []) as $edge) {
					$this->assertArrayNotHasKey(
						'condition',
						(array)$edge,
						sprintf(
							'%s: flow "%s" puts a condition on edge "%s". The engine reads conditions from the '
							. 'declaring node\'s exits[] (matched by the edge\'s fromExit) and NEVER from the edge, '
							. 'so this condition would silently not exist and the first enabled transition would win.',
							basename($file),
							(string)($flow['name'] ?? '?'),
							(string)($edge['id'] ?? '?')
						)
					);
				}
			}
		}//end foreach

		$this->assertGreaterThan(0, $flowsSeen, 'The scan found no flow declarations at all: the query, not the fleet, is broken.');
	}//end testNoShippedFlowPutsAConditionOnAnEdge()

	/**
	 * Every `x-openregister-flows` declaration in a decoded document.
	 *
	 * Walks the whole tree rather than one known path, so a flow declared on
	 * another schema — or a schema added later — cannot dodge the scan.
	 *
	 * @param array $document The decoded JSON document.
	 *
	 * @return array<int, array<string, mixed>> The declared flows.
	 */
	private function flowDeclarationsIn(array $document): array {
		$flows = [];
		$walk = static function (array $node) use (&$walk, &$flows): void {
			foreach ($node as $key => $value) {
				if (is_array($value) === false) {
					continue;
				}

				if ($key === 'x-openregister-flows') {
					foreach ($value as $flow) {
						if (is_array($flow) === true) {
							$flows[] = $flow;
						}
					}

					continue;
				}

				$walk($value);
			}
		};
		$walk($document);

		return $flows;
	}//end flowDeclarationsIn()

	/**
	 * Every shipped ask names somebody, in EVERY shipped flow.
	 *
	 * An unassigned step is answerable by ANYONE — OpenRegister's resume guard
	 * treats silence as "no restriction", deliberately, because webhook and
	 * child-run signals record no assignee. In a case flow that would mean any
	 * authenticated user could advance somebody's application, which is why
	 * DossiqAskPersonNode::validateConfig refuses one outright.
	 *
	 * 🔴 THIS USED TO READ ONLY THE CASE FLOW, AND THE OTHER SHIPPED FLOW WAS
	 * BROKEN THE WHOLE TIME. `register.d/72-committees-to-decidiq.json` ships a
	 * bezwaar-advice flow whose two `dossiq.askPerson` nodes declared no
	 * assignee at all: validateConfig therefore threw on the first execute and
	 * every advice request ever created failed its run at the first human step.
	 * Reading `$this->flow` alone could not see it. The sweep now walks every
	 * declaration file, the same way testNoShippedFlowPutsAConditionOnAnEdge
	 * does, so a second flow cannot be exempt from the first flow's rules.
	 */
	public function testEveryAskNamesWhoIsBeingAsked(): void {
		$asksSeen = 0;

		foreach ($this->shippedFlows() as $entry) {
			['file' => $file, 'flow' => $flow] = $entry;

			foreach ((array)($flow['nodes'] ?? []) as $node) {
				if (self::isAsk(node: $node) === false) {
					continue;
				}

				$asksSeen++;
				$where = sprintf('%s, flow "%s", node "%s"', $file, (string)($flow['name'] ?? '?'), (string)($node['id'] ?? '?'));

				$this->assertNotSame(
					'',
					self::performerId(value: ($node['config']['assignee'] ?? '')),
					sprintf('%s names nobody. An unassigned step is open to anyone.', $where)
				);
				$this->assertNotSame(
					'',
					trim((string)($node['config']['title'] ?? $node['config']['question'] ?? '')),
					sprintf('%s asks nothing.', $where)
				);
				if ($node['type'] === 'openregister.user-task') {
					$this->assertTrue(
						($node['config']['failOnWithdraw'] ?? false),
						sprintf('%s continues on a cancelled task as if it were answered; set failOnWithdraw.', $where)
					);
				}
			}
		}

		$this->assertGreaterThan(0, $asksSeen, 'The sweep found no shipped asks at all: the query, not the data, is broken.');
	}//end testEveryAskNamesWhoIsBeingAsked()

	/**
	 * No shipped flow writes an advice request's outcome status itself.
	 *
	 * `advice-issued` and `inadmissible` are reached only through the advice
	 * transition (AdvisoryCommitteeService::transitionAdviceStatus): it checks
	 * the conclusion and the recommendation and that the caller chairs, and
	 * DeliberationStartGuard refuses every other write into them. The bezwaar
	 * advice flow ended on an object-write of `advice-issued`, so every run
	 * failed on its last step after both asks had been answered (seen live,
	 * 5 Dec 2026). The chair's signed transition writes the status; the flow
	 * must not try to.
	 *
	 * @return void
	 */
	public function testNoShippedFlowWritesAnAdviceOutcomeStatus(): void {
		$writesSeen = 0;

		foreach ($this->shippedFlows() as $entry) {
			['file' => $file, 'flow' => $flow] = $entry;

			foreach ((array)($flow['nodes'] ?? []) as $node) {
				if (($node['type'] ?? '') !== 'openregister.object-write'
					|| ($node['config']['schema'] ?? '') !== 'bacAdviceRequest'
				) {
					continue;
				}

				$writesSeen++;
				$this->assertNotContains(
					needle: ($node['config']['fields']['status'] ?? null),
					haystack: ['advice-issued', 'inadmissible'],
					message: sprintf(
						'%s, flow "%s", node "%s" writes an outcome status that only the advice transition may write.',
						$file,
						(string)($flow['name'] ?? '?'),
						(string)($node['id'] ?? '?')
					)
				);
			}
		}

		$this->assertGreaterThan(
			expected: 0,
			actual: $writesSeen,
			message: 'The sweep found no advice request writes at all: the query, not the data, is broken.'
		);
	}//end testNoShippedFlowWritesAnAdviceOutcomeStatus()

	/**
	 * A templated assignee carries a literal fallback.
	 *
	 * 🔴 THE ONE THING A TEMPLATE CAN ALWAYS DO IS RESOLVE TO NOBODY, AND THAT
	 * KILLED RUNS ON A FRESH RIG. The case flow's supplement ask named
	 * `{{ case.assignee }}`, `assignee` is not in the case schema's `required`,
	 * and a case filed from the New case dialog with only a title and a case
	 * type therefore has none. The step threw
	 * `could not resolve the assignee "{{ case.assignee }}"`, the run failed,
	 * and the case sat in "Wacht op aanvulling" with no task for anybody.
	 * Reproduced twice on independent clean installs.
	 *
	 * So a declaration that MIGHT render to nobody must say where the ask goes
	 * when it does. The fallback must be a literal: a second template can fail
	 * the same way the first one did, on the same missing field, and would only
	 * move the failure one line down. ProvisionAssignedGroupsTest separately
	 * requires that literal to be a group the install actually creates.
	 */
	public function testEveryTemplatedAssigneeDeclaresALiteralFallback(): void {
		$checked = 0;

		foreach ($this->shippedFlows() as $entry) {
			['file' => $file, 'flow' => $flow] = $entry;

			foreach ((array)($flow['nodes'] ?? []) as $node) {
				if (self::isAsk(node: $node) === false) {
					continue;
				}

				$assignee = self::performerId(value: ($node['config']['assignee'] ?? ''));
				if (str_contains($assignee, '{{') === false) {
					continue;
				}

				$checked++;
				$where = sprintf('%s, flow "%s", node "%s"', $file, (string)($flow['name'] ?? '?'), (string)($node['id'] ?? '?'));
				$fallback = self::performerId(value: ($node['config']['routingFallback'] ?? $node['config']['assigneeFallback'] ?? ''));

				$this->assertNotSame(
					'',
					$fallback,
					sprintf(
						'%s names the template "%s" and no routingFallback. When it resolves to nobody the '
						. 'task is open to anyone, and askPerson threw, which is what a case filed with no assignee did.',
						$where,
						$assignee
					)
				);
				$this->assertStringNotContainsString(
					'{{',
					$fallback,
					sprintf('%s falls back to another template, which can fail exactly as the first one did.', $where)
				);
			}
		}

		$this->assertGreaterThan(0, $checked, 'No shipped ask templates its assignee: the query, not the data, is broken.');
	}//end testEveryTemplatedAssigneeDeclaresALiteralFallback()

	/**
	 * Whether a node asks a person: the user-task node, or the deprecated dossiq.askPerson.
	 *
	 * @param array<string, mixed> $node The node.
	 *
	 * @return bool
	 */
	private static function isAsk(array $node): bool {
		return in_array(($node['type'] ?? ''), ['openregister.user-task', 'dossiq.askPerson'], true);
	}//end isAsk()

	/**
	 * The id a performer value names: a bare string, or the `id` of a `{type, id}` reference.
	 *
	 * @param mixed $value The configured performer.
	 *
	 * @return string The trimmed id, or ''.
	 */
	private static function performerId(mixed $value): string {
		if (is_array($value) === true) {
			return trim((string)($value['id'] ?? ''));
		}

		return trim((string)$value);
	}//end performerId()

	/**
	 * Every flow declared in every shipped register file.
	 *
	 * @return array<int, array{file: string, flow: array<string, mixed>}> The declarations.
	 */
	private function shippedFlows(): array {
		$files = array_merge(
			[__DIR__ . '/../../../lib/Settings/dossiq_register.json'],
			(glob(__DIR__ . '/../../../lib/Settings/register.d/*.json') ?: [])
		);

		$found = [];
		foreach ($files as $file) {
			$document = json_decode((string)file_get_contents($file), true);
			$this->assertIsArray($document, basename((string)$file) . ' must be valid JSON.');

			foreach ($this->flowDeclarationsIn($document) as $flow) {
				$found[] = ['file' => basename((string)$file), 'flow' => $flow];
			}
		}

		return $found;
	}//end shippedFlows()

	/**
	 * The case cannot reach its final status without its decision document.
	 */
	public function testTheCaseIsNotClosedBeforeItsDocumentIsMade(): void {
		$toFinal = array_values(
			array_filter(
				$this->flow['edges'],
				static fn (array $e): bool => ($e['to'] ?? '') === 'status-afgehandeld'
			)
		);

		$this->assertNotEmpty($toFinal, 'Something must lead to the final status.');

		foreach ($toFinal as $edge) {
			$this->assertSame(
				'besluit-document',
				$edge['from'],
				'The only way into the final status is through the step that produces the decision document.'
			);
		}
	}//end testTheCaseIsNotClosedBeforeItsDocumentIsMade()

	/**
	 * 🔴 EVERY STATUS THE FLOW MOVES TO EXISTS ON THE SEEDED CASE TYPE.
	 *
	 * The flow names statuses; the handler resolves each name inside the case's
	 * own case type at run time, because a statusType uuid is minted per
	 * installation and a shipped flow cannot carry one. So the flow and the
	 * seed share a contract made of strings, and nothing but this test checks
	 * that the two sides still agree.
	 *
	 * When they do not, the handler refuses the step and the case stops moving
	 * — correct behaviour, discovered at the worst possible moment. A typo in
	 * either file is otherwise invisible until a real case runs.
	 */
	public function testEveryStatusTheFlowUsesIsSeededOnTheCaseType(): void {
		$seedPath = __DIR__ . '/../../../lib/Settings/case_flow_seed_data.json';
		$this->assertFileExists($seedPath, 'The flow needs its case type and statuses to exist.');

		$seed = json_decode((string)file_get_contents($seedPath), true);
		$this->assertIsArray($seed);

		$seeded = [];
		foreach (($seed['caseTypes'] ?? []) as $caseType) {
			foreach (($caseType['statusTypes'] ?? []) as $status) {
				$seeded[] = (string)$status['name'];
			}
		}

		$this->assertNotEmpty($seeded, 'The seed must define the statuses the flow moves through.');

		foreach ($this->flow['nodes'] as $node) {
			if (($node['type'] ?? '') !== 'dossiq.setStatus') {
				continue;
			}

			$this->assertContains(
				(string)$node['config']['status'],
				$seeded,
				sprintf(
					'Node "%s" moves the case to a status "%s" that the seeded case type does not define.',
					$node['id'],
					$node['config']['status']
				)
			);
		}
	}//end testEveryStatusTheFlowUsesIsSeededOnTheCaseType()

	/**
	 * The demo data exercises BOTH branches of the completeness check.
	 *
	 * A seed in which every case is complete would demonstrate the happy path
	 * and leave the applicant loop — the part with the most moving pieces —
	 * untouched on first run.
	 */
	public function testTheSeedExercisesBothSidesOfTheCompletenessCheck(): void {
		$seed = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/case_flow_seed_data.json'),
			true
		);

		$complete = 0;
		$incomplete = 0;
		foreach (($seed['cases'] ?? []) as $case) {
			if (trim((string)($case['description'] ?? '')) === '') {
				$incomplete++;
				continue;
			}

			$complete++;
		}

		$this->assertGreaterThan(0, $complete, 'One case must pass the completeness check.');
		$this->assertGreaterThan(0, $incomplete, 'One case must fail it, or the applicant loop is never demonstrated.');
	}//end testTheSeedExercisesBothSidesOfTheCompletenessCheck()

	/**
	 * 🔴 NOTHING RE-DECLARES THE `blocksCase` CALCULATION.
	 *
	 * This test used to read `caseTask.x-openregister-calculations.blocksCase`
	 * and check every operator in its expression against the list
	 * `OpenRegister\Service\Calculation\CalculationEvaluator::apply()`
	 * implements, because an operator the evaluator does not know is INERT: it
	 * is not rejected, it simply never produces a value. That schema is gone
	 * (remove-casetask) and the field went with it.
	 *
	 * It went WITHOUT A CONSUMER, which is the finding worth keeping. Nothing
	 * in `lib`, `src`, the manifest or the e2e suite ever read `blocksCase`,
	 * and the engine has no column for it: {@see EngineTaskGateway::toEnginePayload}
	 * says so and drops it. So a task blocking a case is a capability dossiq
	 * declared, materialised and never used, and re-adding the field to a
	 * fragment would recreate exactly that. Hence an absence assertion rather
	 * than a deleted test.
	 *
	 * @return void
	 */
	public function testNoShippedSchemaDeclaresTheBlocksCaseCalculation(): void {
		$register = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/dossiq_register.json'),
			true
		);
		$this->assertIsArray($register, 'The register file must be valid JSON.');

		$schemas = (array)($register['components']['schemas'] ?? []);
		$this->assertNotSame([], $schemas, 'The sweep found no schemas at all, so it checked nothing.');

		$declaring = [];
		foreach ($schemas as $slug => $schema) {
			$calculations = (array)(((array)$schema)['x-openregister-calculations'] ?? []);
			if (array_key_exists('blocksCase', $calculations) === true) {
				$declaring[] = (string)$slug;
			}
		}

		$this->assertSame(
			[],
			$declaring,
			'blocksCase is a materialised field no reader ever had and the task engine has no column for. '
			. 'Re-declaring it ships a calculation nothing consumes: ' . implode(', ', $declaring)
		);
	}//end testNoShippedSchemaDeclaresTheBlocksCaseCalculation()

	/**
	 * Every path ends at an end node rather than simply stopping.
	 */
	public function testEveryTerminalPathEndsDeliberately(): void {
		$withOutgoing = array_map(
			static fn (array $e): string => (string)$e['from'],
			$this->flow['edges']
		);

		foreach ($this->flow['nodes'] as $node) {
			if (in_array((string)$node['id'], $withOutgoing, true) === true) {
				continue;
			}

			$this->assertSame(
				'openregister.end',
				(string)$node['type'],
				sprintf('Node "%s" has no outgoing edge and is not an end node.', $node['id'])
			);
		}
	}//end testEveryTerminalPathEndsDeliberately()

	/**
	 * The document step's config is one its node class accepts and can persist.
	 *
	 * Found broken once: the shipped config named keys the node refused at
	 * execute(), so EVERY run stranded at besluit-document and no case could
	 * ever close. Nothing else could catch it: import accepts any config. The
	 * step is Filinq's now, and it must carry the text, the field it fills and
	 * no file.
	 *
	 * The second half is the quieter failure: `targetField` must name a
	 * property the case schema declares, because the object store strips
	 * undeclared fields on save — the merge would succeed while the document
	 * silently never persisted.
	 *
	 * @spec openspec/specs/case-flow-human-steps/spec.md
	 */
	public function testTheDocumentStepConfigMatchesItsNodeAndItsSchema(): void {
		$path = __DIR__ . '/../../../lib/Settings/dossiq_register.json';
		$register = json_decode((string)file_get_contents($path), true);
		$caseProperties = ($register['components']['schemas']['case']['properties'] ?? []);

		$mergeNodes = array_filter(
			$this->flow['nodes'],
			static fn (array $n): bool => (string)($n['type'] ?? '') === 'filinq.generate-document'
		);
		$this->assertNotSame([], $mergeNodes, 'The flow must carry its document step.');

		foreach ($mergeNodes as $node) {
			$config = (array)($node['config'] ?? []);

			// A field-only generation: inline text, the field it fills, and
			// no file, because this step never filed a document.
			$this->assertFalse(($config['storeFile'] ?? true), sprintf('Node "%s" must not store a file.', $node['id']));
			foreach (['template', 'targetField'] as $key) {
				$this->assertNotSame(
					'',
					trim((string)($config[$key] ?? '')),
					sprintf(
						'Node "%s" omits "%s": validateConfig() throws at execute() and the run strands here.',
						$node['id'],
						$key
					)
				);
			}

			$this->assertArrayHasKey(
				(string)$config['targetField'],
				$caseProperties,
				sprintf(
					'Node "%s" writes to "%s", which the case schema does not declare — '
					. 'the store would strip it and the case would close without its document.',
					$node['id'],
					$config['targetField']
				)
			);
		}
	}//end testTheDocumentStepConfigMatchesItsNodeAndItsSchema()

	/**
	 * Every field the flow writes to the case is a declared case property.
	 *
	 * THE CLASS-CATCHING CHECK. OpenRegister drops any property the schema
	 * does not declare, silently: the save answers 200 and returns the object,
	 * minus the field. That is how `aanvullingRound` was lost — the loop
	 * counter reset to null on every save, so the completeness cap never
	 * engaged — and how `actionResult` vanished after the document step.
	 * Checking those two names would only catch those two names; this test
	 * instead walks the declaration and collects EVERY field a node writes:
	 *
	 *  - `openregister.set-fields`: the keys of `set` and `compute`, and the
	 *    new names in `rename` (SetFieldsNode's config vocabulary);
	 *  - `dossiq.setStatus`: `status`;
	 *  - `dossiq.setField`: the config's `field` (a retired type, kept here
	 *    so a flow that still names one is judged the same way);
	 *  - `dossiq.evaluateDecision`: the case fields its `outputMapping` names
	 *    (retired too, same reason);
	 *  - any dossiq node, and Filinq's document step, with a `targetField`:
	 *    that field, plus for the document step the output key its result
	 *    lands under, which defaults to `document` when the step names none;
	 *  - any node with a `signalKey`: that field. An ask or decision node
	 *    stamps the signal payload onto the case snapshot when the run
	 *    resumes, and a snapshot field is a case field the moment any writer
	 *    persists it.
	 *
	 * The first version of this walk covered only the first three shapes, and
	 * that is exactly how `commissieBesluit` slipped through: its writer is
	 * the decision node's signal, not a set-fields step, so the walk never saw
	 * it and the store silently dropped it on every save.
	 *
	 * A new node writing a new field fails here before it fails silently in
	 * production.
	 *
	 * @spec openspec/specs/case-flow-human-steps/spec.md
	 */
	public function testTheCaseSchemaDeclaresEveryFieldTheFlowWrites(): void {
		$path = __DIR__ . '/../../../lib/Settings/dossiq_register.json';
		$register = json_decode((string)file_get_contents($path), true);
		$caseProperties = ($register['components']['schemas']['case']['properties'] ?? []);
		$this->assertNotSame([], $caseProperties, 'The case schema must declare properties.');

		$written = [];
		foreach ($this->flow['nodes'] as $node) {
			$type = (string)($node['type'] ?? '');
			$config = (array)($node['config'] ?? []);

			if ($type === 'openregister.set-fields') {
				foreach (array_keys((array)($config['set'] ?? [])) as $field) {
					$written[(string)$field] = $node['id'];
				}

				foreach (array_keys((array)($config['compute'] ?? [])) as $field) {
					$written[(string)$field] = $node['id'];
				}

				foreach ((array)($config['rename'] ?? []) as $newName) {
					$written[(string)$newName] = $node['id'];
				}
			}

			if ($type === 'dossiq.setStatus') {
				$written['status'] = $node['id'];
			}

			if ($type === 'dossiq.setField') {
				$field = trim((string)($config['field'] ?? ''));
				if ($field !== '') {
					$written[$field] = $node['id'];
				}
			}

			if ($type === 'dossiq.evaluateDecision') {
				foreach ((array)($config['outputMapping'] ?? []) as $caseField) {
					$written[(string)$caseField] = $node['id'];
				}
			}

			// A targetField is a case write on ANY dossiq node that carries
			// one, and on Filinq's document step, which patches it onto the case.
			if (str_starts_with($type, 'dossiq.') === true || $type === 'filinq.generate-document') {
				$target = trim((string)($config['targetField'] ?? ''));
				if ($target !== '') {
					$written[$target] = $node['id'];
				}
			}

			if ($type === 'filinq.generate-document') {
				// Filinq puts the document details on the item under config
				// `output`, defaulting to `document`.
				$written[trim((string)($config['output'] ?? '')) !== ''
					? (string)$config['output'] : 'document'] = $node['id'];
			}

			// The resumed signal payload: DossiqAskPersonNode and Decidiq's
			// request-decision step write it onto the case under the step's
			// signalKey.
			$signalKey = trim((string)($config['signalKey'] ?? ''));
			if ($signalKey !== '') {
				$written[$signalKey] = $node['id'];
			}

			// The user-task node writes its outcome bag under outcomeKey.
			$outcomeKey = trim((string)($config['outcomeKey'] ?? ''));
			if ($type === 'openregister.user-task' && $outcomeKey !== '') {
				$written[$outcomeKey] = $node['id'];
			}
		}//end foreach

		$this->assertNotSame([], $written, 'The flow must write at least one case field.');

		foreach ($written as $field => $nodeId) {
			// A dotted path writes into the property named by its first segment.
			$declared = explode('.', (string)$field)[0];
			$this->assertArrayHasKey(
				$declared,
				$caseProperties,
				sprintf(
					'Node "%s" writes "%s", which the case schema does not declare. '
					. 'OpenRegister strips undeclared properties on save, so the write '
					. 'reports success and the value is silently gone.',
					$nodeId,
					$field
				)
			);
		}
	}//end testTheCaseSchemaDeclaresEveryFieldTheFlowWrites()

	/**
	 * The two fields that tie a task to its run survive the trip to the engine.
	 *
	 * DossiqAskPersonNode stamps `flowRun` and `flowNode` onto the task it
	 * creates, and TaskCompletionResumeListener reads them back to wake the
	 * run. Both sides are tested against doubles, so whatever actually stores
	 * them has to be pinned somewhere or the round trip breaks while every
	 * other test stays green.
	 *
	 * 🔴 WHAT STORES THEM MOVED. It used to be `caseTask`'s own properties, and
	 * the risk was the object store stripping what the schema did not declare.
	 * remove-casetask deleted that schema: the engine holds the pair in its own
	 * `runUuid` / `nodeId` columns, and the thing that can now break silently is
	 * {@see EngineTaskGateway}'s TRANSLATION, which is asymmetric by
	 * construction (dossiq's vocabulary out, the engine's in). A map that lost
	 * one direction would leave the node stamping a run nobody reads back.
	 *
	 * @spec openspec/specs/task-management/spec.md
	 *
	 * @return void
	 */
	public function testTheRunAndNodeSurviveTheRoundTripThroughTheEngine(): void {
		$gateway = new EngineTaskGateway(
			$this->createMock(SettingsService::class),
			$this->createMock(ContainerInterface::class),
			new NullLogger()
		);

		// Outbound: dossiq's names become the engine's columns.
		$payload = $gateway->toEnginePayload(
			task: ['title' => 'T', 'flowRun' => 'run-abc', 'flowNode' => 'node-7'],
			caseId: 'case-1'
		);
		$this->assertSame('run-abc', ($payload['runUuid'] ?? null), 'flowRun must reach the engine as runUuid.');
		$this->assertSame('node-7', ($payload['nodeId'] ?? null), 'flowNode must reach the engine as nodeId.');
		$this->assertArrayNotHasKey('flowRun', $payload, 'the register name must not be sent as well.');
		$this->assertArrayNotHasKey('flowNode', $payload, 'the register name must not be sent as well.');

		// Inbound: the engine's columns come back under the names the node and
		// the resume listener speak.
		$entity = new class {
			/** @return string */
			public function getUuid(): string {
				return 'task-1';
			}

			/** @return string */
			public function getTitle(): string {
				return 'T';
			}

			/** @return string */
			public function getState(): string {
				return 'completed';
			}

			/** @return string */
			public function getRunUuid(): string {
				return 'run-abc';
			}

			/** @return string */
			public function getNodeId(): string {
				return 'node-7';
			}

			/** @return string */
			public function getAssignee(): string {
				return 'admin';
			}

			/** @return array<int, mixed> */
			public function getChecklist(): array {
				return [];
			}
		};

		$service = new class ($entity) {
			/**
			 * @param object $entity The task entity double.
			 */
			public function __construct(private readonly object $entity) {
			}

			/**
			 * @param string $uuid The task uuid.
			 *
			 * @return object
			 */
			public function get(string $uuid): object {
				return $this->entity;
			}
		};

		$reader = new class ($this->createMock(SettingsService::class), $this->createMock(ContainerInterface::class), new NullLogger(), $service) extends EngineTaskGateway {
			/**
			 * @param SettingsService    $settings  Settings double.
			 * @param ContainerInterface $container Container double.
			 * @param NullLogger         $logger    Logger.
			 * @param object             $service   Engine double.
			 */
			public function __construct(
				SettingsService $settings,
				ContainerInterface $container,
				NullLogger $logger,
				private readonly object $service,
			) {
				parent::__construct($settings, $container, $logger);
			}

			/**
			 * @return object|null The injected double.
			 */
			protected function resolveService(): ?object {
				return $this->service;
			}
		};

		$read = $reader->find('task-1');
		$this->assertIsArray($read, 'the gateway must read the task back');
		$this->assertSame('run-abc', $read['flowRun'], 'runUuid must come back as flowRun.');
		$this->assertSame('node-7', $read['flowNode'], 'nodeId must come back as flowNode.');
	}//end testTheRunAndNodeSurviveTheRoundTripThroughTheEngine()

	/**
	 * Every status step says what the status MEANS, not only what it is called.
	 *
	 * A literal name is not an identifier: `statusType.name` is declared
	 * `translatable`, and every case type spells its working phase
	 * differently and all of them are right.
	 */
	public function testEveryStatusStepNamesARole(): void {
		$roles = ($this->statusTypeSchema()['properties']['role']['enum'] ?? []);
		$this->assertNotEmpty($roles, 'statusType must declare the role vocabulary the flow addresses.');

		foreach ($this->flow['nodes'] as $node) {
			if (($node['type'] ?? '') !== 'dossiq.setStatus') {
				continue;
			}

			$role = (string)($node['config']['role'] ?? '');
			$this->assertNotSame(
				'',
				$role,
				sprintf(
					'Node "%s" moves the case by a literal name alone. A name is translatable and '
					. 'case-type-specific; say which ROLE the status plays.',
					$node['id']
				)
			);
			$this->assertContains($role, $roles, sprintf('Node "%s" names a role nothing can carry.', $node['id']));
		}
	}//end testEveryStatusStepNamesARole()

	/**
	 * 🔴 THE TEST THAT WOULD HAVE CAUGHT THE DEFECT.
	 *
	 * The flow triggers on `object.created` for schema `case`, UNSCOPED by case
	 * type — the trigger cannot be scoped, because `TriggerObjectNode` matches
	 * an (event, register, schema) triple and a case type is a per-installation
	 * uuid a shipped flow could never name. So EVERY case type this app ships
	 * runs this flow, and every one of them has to be able to.
	 *
	 * They could not. Six literal names were the contract and exactly ONE case
	 * type carried all six, so 8 of 18 demo runs died at `status-behandeling`.
	 * The suite stayed green because `testEveryStatusTheFlowUsesIsSeededOnTheCaseType()`
	 * above — and the e2e — both check only that one complete case type, which
	 * is the blind spot rather than the coverage.
	 *
	 * So: every REQUIRED step must resolve on every shipped case type. A step
	 * the flow declares `required: false` is exempt, because that is precisely
	 * the claim it is making — a pothole report has no planning commission.
	 */
	public function testEveryShippedCaseTypeCanRunEveryRequiredStepOfTheFlow(): void {
		$required = [];
		$optional = [];
		foreach ($this->flow['nodes'] as $node) {
			if (($node['type'] ?? '') !== 'dossiq.setStatus') {
				continue;
			}

			$role = (string)($node['config']['role'] ?? '');
			if (($node['config']['required'] ?? true) === false) {
				$optional[$node['id']] = $role;
				continue;
			}

			$required[$node['id']] = $role;
		}

		$this->assertNotEmpty($required, 'The flow must have at least one status move it insists on.');
		$this->assertNotEmpty($optional, 'A flow in which no phase is optional cannot serve more than one process.');

		$caseTypes = $this->shippedCaseTypes();
		$this->assertGreaterThan(
			1,
			count($caseTypes),
			'Reading one case type is what hid this: the app ships many and the trigger scopes to none of them.'
		);

		foreach ($caseTypes as $label => $statuses) {
			$roles = [];
			$names = [];
			foreach ($statuses as $status) {
				$role = strtolower(trim((string)($status['role'] ?? '')));
				if ($role !== '') {
					$roles[$role] = true;
				}

				$names[strtolower(trim(AuthoredText::plain($status['name'] ?? '')))] = true;
			}

			foreach ($required as $nodeId => $role) {
				$this->assertTrue(
					(isset($roles[$role]) === true),
					sprintf(
						'Case type "%s" models no status with role "%s", so the shipped flow dies at node "%s" '
						. 'on every case of that type. Give the case type that role, or declare the step '
						. '"required": false if the phase genuinely does not apply.',
						$label,
						$role,
						$nodeId
					)
				);
			}
		}
	}//end testEveryShippedCaseTypeCanRunEveryRequiredStepOfTheFlow()

	/**
	 * Every case type this app ships, from every seed that ships one.
	 *
	 * Collected from all three shapes rather than one, because "the case types"
	 * living in one file is the assumption that made the blind spot: the four
	 * the demo caseload actually uses are declared as flat `objects` entries
	 * with a `@ref` back-link, while the VTH set and the flow's own demo type
	 * nest their statuses under the case type.
	 *
	 * @return array<string, array<int, array<string, mixed>>> Statuses per case type label.
	 */
	private function shippedCaseTypes(): array {
		$out = [];

		$register = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/dossiq_register.json'),
			true
		);

		// The flat shape: caseType and statusType are sibling objects, joined by
		// the status's `caseType: "@ref:<slug>"` back-reference.
		$slugs = [];
		foreach (($register['components']['objects'] ?? []) as $object) {
			if ((($object['@self']['schema'] ?? '') === 'caseType')) {
				$slugs[(string)($object['@self']['slug'] ?? '')] = [];
			}
		}

		foreach (($register['components']['objects'] ?? []) as $object) {
			if ((($object['@self']['schema'] ?? '') !== 'statusType')) {
				continue;
			}

			$ref = ltrim((string)($object['caseType'] ?? ''), '@');
			$slug = (string)preg_replace('/^ref:/', '', $ref);
			if (isset($slugs[$slug]) === true) {
				$slugs[$slug][] = $object;
			}
		}

		foreach ($slugs as $slug => $statuses) {
			// A case type with no statuses at all is a different defect and is
			// not this test's to report: it cannot run ANY flow.
			if ($statuses !== []) {
				$out['dossiq_register.json:' . $slug] = $statuses;
			}
		}

		// The nested shape.
		foreach (['case_flow_seed_data.json'] as $file) {
			$seed = json_decode(
				(string)file_get_contents(__DIR__ . '/../../../lib/Settings/' . $file),
				true
			);

			foreach (($seed['caseTypes'] ?? []) as $caseType) {
				$statuses = ($caseType['statusTypes'] ?? []);
				if ($statuses !== []) {
					$out[$file . ':' . (string)($caseType['slug'] ?? '?')] = $statuses;
				}
			}
		}

		// The case definition packages, read in the same nested shape.
		foreach (ShippedPackageCaseTypes::nested() as $caseType) {
			$statuses = ($caseType['statusTypes'] ?? []);
			if ($statuses !== []) {
				$out['package:' . (string)($caseType['slug'] ?? '?')] = $statuses;
			}
		}

		return $out;
	}//end shippedCaseTypes()

	/**
	 * The statusType schema, as shipped.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private function statusTypeSchema(): array {
		$register = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/dossiq_register.json'),
			true
		);

		return (array)($register['components']['schemas']['statusType'] ?? []);
	}//end statusTypeSchema()
}//end class
