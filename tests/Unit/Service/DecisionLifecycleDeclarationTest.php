<?php

/**
 * The beschikking schema declares on the register the edges of REQ-BES-005
 * and of the decision-document lifecycle, the frozen content fields per state,
 * their refusal text and the write-once successor pointer. The edges are read
 * from nowhere else (DecisionMoves asks OpenRegister); the freeze is
 * still guarded in PHP too until decision-lifecycle-on-the-register phase 3,
 * and this test keeps the two copies of it identical meanwhile.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Kernel\Contracts\DecisionMovesInterface;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentLifecycle;
use OCA\Dossiq\Service\DecisionMoves;
use PHPUnit\Framework\TestCase;

class DecisionLifecycleDeclarationTest extends TestCase {

	/**
	 * REQ-BES-005: five forward edges and the one back edge (approved-mandate -> draft).
	 *
	 * The register is the only copy the app reads; this pin is what a change
	 * to it has to argue with.
	 *
	 * @var array<string, array<int, string>>
	 */
	private const BESCHIKKING_EDGES = [
		'draft' => ['approved-mandate'],
		'approved-mandate' => ['signed', 'draft'],
		'signed' => ['sent'],
		'sent' => ['received-confirmation', 'archived'],
		'received-confirmation' => ['archived'],
	];

	/**
	 * The beschikking schema as the fragment ships it.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(): array {
		$fragment = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/30-beschikking.json'), true);
		return $fragment['components']['schemas']['beschikking'];
	}//end schema()

	/**
	 * Edges as sorted "from>to" strings.
	 *
	 * @param array<string, array<int, string>> $table From-state to its permitted targets.
	 *
	 * @return array<int, string>
	 */
	private static function edgesOf(array $table): array {
		$edges = [];
		foreach ($table as $from => $targets) {
			foreach ($targets as $to) {
				$edges[] = $from . '>' . $to;
			}
		}

		sort($edges);
		return array_values(array_unique($edges));
	}//end edgesOf()

	public function testTheDeclaredEdgesAreExactlyTheBeschikkingAndDecisionDocumentGraphs(): void {
		$expected = self::edgesOf(array_merge_recursive(self::BESCHIKKING_EDGES, DecisionDocumentLifecycle::TRANSITIONS));

		$declared = [];
		foreach ($this->schema()['x-openregister-lifecycle']['transitions'] as $transition) {
			foreach ($transition['from'] as $from) {
				$declared[$from][] = $transition['to'];
			}
		}

		$this->assertSame($expected, self::edgesOf($declared));
	}//end testTheDeclaredEdgesAreExactlyTheBeschikkingAndDecisionDocumentGraphs()

	public function testEveryStateIsInTheEnumAndTheLifecycleStartsInDraft(): void {
		$schema = $this->schema();
		$lifecycle = $schema['x-openregister-lifecycle'];
		$this->assertSame('currentStatus', $lifecycle['field']);
		$this->assertSame('draft', $lifecycle['initial']);

		$enum = $schema['properties']['currentStatus']['enum'];
		foreach ($lifecycle['transitions'] as $name => $transition) {
			$this->assertContains($transition['to'], $enum, $name);
			foreach ($transition['from'] as $from) {
				$this->assertContains($from, $enum, $name);
			}
		}
	}//end testEveryStateIsInTheEnumAndTheLifecycleStartsInDraft()

	public function testTheFrozenStatesFreezeExactlyTheContentFieldsForEveryone(): void {
		$states = $this->schema()['x-openregister-lifecycle']['states'];
		$this->assertEqualsCanonicalizing(expected: DecisionMoves::IMMUTABLE_STATUSES, actual: array_keys($states));

		foreach ($states as $state => $block) {
			$rules = $block['fields']['readOnly'];
			$this->assertCount(1, $rules, $state);
			$this->assertSame(expected: DecisionMovesInterface::CONTENT_FIELDS, actual: $rules[0]['fields'], message: $state);
			$this->assertSame(expected: DecisionMovesInterface::IMMUTABLE_MESSAGE, actual: $rules[0]['message'], message: $state);
			// No groups: the freeze binds administrators too, as the PHP guard does.
			$this->assertArrayNotHasKey('groups', $rules[0], $state);
		}
	}//end testTheFrozenStatesFreezeExactlyTheContentFieldsForEveryone()

	/**
	 * Every frozen state refuses delete for everyone and names the successor decision as the way out.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 *
	 * @return void
	 */
	public function testEveryFrozenStateRefusesDeleteForEveryoneWithTheSuccessorAsTheWayOut(): void {
		$states = $this->schema()['x-openregister-lifecycle']['states'];
		foreach (DecisionMoves::IMMUTABLE_STATUSES as $state) {
			$this->assertTrue(condition: $states[$state]['refusesDelete'] ?? false, message: $state);
			$this->assertStringContainsString(
				needle: 'wijzigingsbeschikking',
				haystack: (string) ($states[$state]['refusesDeleteMessage'] ?? ''),
				message: $state
			);
		}
	}//end testEveryFrozenStateRefusesDeleteForEveryoneWithTheSuccessorAsTheWayOut()

	public function testEveryFrozenFieldIsAPropertyOfTheSchema(): void {
		$properties = $this->schema()['properties'];
		foreach (DecisionMovesInterface::CONTENT_FIELDS as $field) {
			$this->assertArrayHasKey($field, $properties, $field);
		}
	}//end testEveryFrozenFieldIsAPropertyOfTheSchema()

	/**
	 * The freeze is a per-state guard, never a readOnly property flag: a flag
	 * would freeze the content from creation and make a draft unwritable.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 *
	 * @return void
	 */
	public function testNoContentFieldCarriesAReadOnlyFlag(): void {
		$properties = $this->schema()['properties'];
		$states = $this->schema()['x-openregister-lifecycle']['states'];
		$this->assertArrayNotHasKey('draft', $states, 'a draft is not frozen');
		foreach (DecisionMovesInterface::CONTENT_FIELDS as $field) {
			$this->assertNotTrue($properties[$field]['readOnly'] ?? false, $field);
		}
	}//end testNoContentFieldCarriesAReadOnlyFlag()

	/**
	 * A draft and an approved beschikking freeze nothing, so `rationale` can still be written in either.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md#a-draft-is-still-editable
	 *
	 * @return void
	 */
	public function testADraftAndAnApprovedBeschikkingFreezeNothing(): void {
		$states = $this->schema()['x-openregister-lifecycle']['states'];
		foreach (['draft', 'approved-mandate'] as $state) {
			$this->assertArrayNotHasKey($state, $states, $state . ' must not be frozen');
		}

		$this->assertContains('rationale', DecisionMovesInterface::CONTENT_FIELDS);
		$this->assertNotTrue($this->schema()['properties']['rationale']['readOnly'] ?? false);
		$this->assertNotTrue($this->schema()['properties']['rationale']['immutable'] ?? false);
	}//end testADraftAndAnApprovedBeschikkingFreezeNothing()

	/**
	 * The dispatch record is a process event: no frozen state refuses it and no property flag freezes it.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md#a-process-event-is-still-written
	 *
	 * @return void
	 */
	public function testTheDispatchRecordIsWritableInEveryFrozenState(): void {
		$schema = $this->schema();
		$this->assertArrayHasKey('dispatch', $schema['properties']);
		$this->assertNotTrue($schema['properties']['dispatch']['readOnly'] ?? false);
		$this->assertNotTrue($schema['properties']['dispatch']['immutable'] ?? false);
		$this->assertNotContains('dispatch', DecisionMovesInterface::WRITE_ONCE_FIELDS);

		foreach ($schema['x-openregister-lifecycle']['states'] as $state => $block) {
			foreach ($block['fields']['readOnly'] as $rule) {
				$this->assertNotContains('dispatch', $rule['fields'], $state);
			}
		}
	}//end testTheDispatchRecordIsWritableInEveryFrozenState()

	/**
	 * After signing the process records stay writable and only the decision content is frozen.
	 *
	 * The dispatch record, the archive record, the signing request and the status (which carries
	 * the receipt confirmation, sent to received-confirmation) sit outside every freeze rule, and
	 * the one move that records a receipt is a declared edge.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md#a-process-event-is-still-written
	 *
	 * @return void
	 */
	public function testProcessRecordsStayWritableAfterSigningWhileContentIsFrozen(): void {
		$schema = $this->schema();
		$processFields = ['dispatch', 'archive', 'signing', 'currentStatus'];

		foreach ($schema['x-openregister-lifecycle']['states'] as $state => $block) {
			foreach ($block['fields']['readOnly'] as $rule) {
				$this->assertSame(expected: DecisionMovesInterface::CONTENT_FIELDS, actual: $rule['fields'], message: $state);
				foreach ($processFields as $field) {
					$this->assertNotContains($field, $rule['fields'], $state . ' freezes ' . $field);
				}
			}
		}

		foreach ($processFields as $field) {
			$this->assertArrayHasKey($field, $schema['properties']);
			$this->assertNotTrue($schema['properties'][$field]['readOnly'] ?? false, $field);
		}

		$this->assertContains('sent>received-confirmation', self::edgesOf(self::BESCHIKKING_EDGES));
	}//end testProcessRecordsStayWritableAfterSigningWhileContentIsFrozen()

	public function testTheWriteOnceFieldsAreImmutable(): void {
		$properties = $this->schema()['properties'];
		foreach (DecisionMovesInterface::WRITE_ONCE_FIELDS as $field) {
			$this->assertTrue($properties[$field]['immutable'] ?? false, $field);
		}
	}//end testTheWriteOnceFieldsAreImmutable()
}//end class
