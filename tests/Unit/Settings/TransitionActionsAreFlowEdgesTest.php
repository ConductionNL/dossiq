<?php

/**
 * A case type's transition buttons are edges of the flow its cases move on.
 *
 * A transition header action shows only while OpenRegister's
 * `/available-actions` offers its move, and since the edges lifecycle the
 * moves are the edges of the one active workflow definition the case
 * schema's `edges` block selects. An action whose target no such edge
 * reaches is never offered, so its button silently never appears. These
 * tests hold the shipped packages to that, reading the selection rule from
 * the case schema itself.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/transition-actions-are-flow-edges/specs/case-type-header-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Shipped transition actions against the edges of their flows.
 */
class TransitionActionsAreFlowEdgesTest extends TestCase {

	/**
	 * The registration case type of a sole proprietorship.
	 */
	private const REGISTRATION_CASE_TYPE = 'e024955d-0123-58f9-a34b-c5cfca7bf2fe';

	/**
	 * Its status Beoordeling.
	 */
	private const BEOORDELING = 'cf759407-4805-540b-8e2d-87fe0ea832e7';

	/**
	 * The settings directory.
	 *
	 * @return string The path.
	 */
	private function settings(): string {
		return dirname(__DIR__, 3) . '/lib/Settings';
	}//end settings()

	/**
	 * A JSON file, decoded.
	 *
	 * @param string $path The file.
	 *
	 * @return array<string, mixed> The data.
	 */
	private function json(string $path): array {
		$data = json_decode((string)file_get_contents($path), true);
		$this->assertIsArray($data, $path . ' is not a JSON object');

		return $data;
	}//end json()

	/**
	 * The schemas of the register.
	 *
	 * @return array<string, array<string, mixed>> The schemas by key.
	 */
	private function schemas(): array {
		$schemas = ($this->json(path: $this->settings() . '/dossiq_register.json')['components']['schemas'] ?? []);
		$this->assertIsArray($schemas);

		return $schemas;
	}//end schemas()

	/**
	 * The case schema's `edges` block.
	 *
	 * @return array<string, mixed> The block.
	 */
	private function edges(): array {
		$edges = ($this->schemas()['case']['configuration']['x-openregister-lifecycle']['edges'] ?? null);
		$this->assertIsArray($edges, 'the case schema declares no edges lifecycle');

		return $edges;
	}//end edges()

	/**
	 * The value a definition holds for a property, its schema default when absent or empty.
	 *
	 * @param array<string, mixed> $definition The definition row.
	 * @param string               $property   The property.
	 *
	 * @return mixed The value.
	 */
	private function definitionValue(array $definition, string $property): mixed {
		$value = ($definition[$property] ?? null);
		if ($value === null || $value === '') {
			$schema = (string)($this->edges()['schema'] ?? '');
			$value = ($this->schemas()[$schema]['properties'][$property]['default'] ?? '');
		}

		return $value;
	}//end definitionValue()

	/**
	 * Every shipped case type with transition actions, with the flows of its package.
	 *
	 * @return array<string, array{caseType: array<string, mixed>, flows: list<array<string, mixed>>}> By package and case type.
	 */
	private function caseTypesWithActions(): array {
		$found = [];
		foreach (glob($this->settings() . '/packages/*/case-type.json') as $file) {
			$package = basename(dirname($file));
			$listed = ($this->json(path: $file)['caseType'] ?? []);
			if (array_is_list($listed) === false) {
				$listed = [$listed];
			}

			$flows = array_map(
				fn (string $flow): array => $this->json(path: $flow),
				glob(dirname($file) . '/flows/*.json')
			);
			foreach ($listed as $caseType) {
				if (empty($caseType['transitionActions']) === false) {
					$found[$package . ' ' . (string)($caseType['identifier'] ?? $caseType['id'])] = ['caseType' => $caseType, 'flows' => $flows];
				}
			}
		}

		return $found;
	}//end caseTypesWithActions()

	/**
	 * The definitions the edges block selects for a case of this type that names no route.
	 *
	 * @param array<string, mixed>       $caseType The case type.
	 * @param list<array<string, mixed>> $flows    The candidate definitions.
	 *
	 * @return list<array<string, mixed>> The selected definitions.
	 */
	private function selected(array $caseType, array $flows): array {
		$edges = $this->edges();
		$case = ['caseType' => (string)$caseType['id']];
		$wanted = [];
		foreach ((array)($edges['match'] ?? []) as $definitionProperty => $caseProperty) {
			$value = ($case[(string)$caseProperty] ?? '');
			if ($value === '') {
				$value = ($edges['matchIfEmpty'][$definitionProperty] ?? '');
			}

			$wanted[(string)$definitionProperty] = $value;
		}

		foreach ((array)($edges['where'] ?? []) as $definitionProperty => $constant) {
			$wanted[(string)$definitionProperty] = $constant;
		}

		return array_values(
			array_filter(
				$flows,
				function (array $flow) use ($wanted): bool {
					foreach ($wanted as $property => $value) {
						if ($this->definitionValue(definition: $flow, property: $property) !== $value) {
							return false;
						}
					}

					return true;
				}
			)
		);
	}//end selected()

	/**
	 * A definition's edges as from/to pairs, read the way the edges block names them.
	 *
	 * @param array<string, mixed> $definition The definition.
	 *
	 * @return list<array{from: string, to: string}> The edges.
	 */
	private function edgesOf(array $definition): array {
		$edges = $this->edges();
		$list = ($definition[(string)$edges['list']] ?? []);
		if (is_string($list) === true) {
			$list = json_decode($list, true);
		}

		$this->assertIsArray($list);
		$from = (string)($edges['keys']['from'] ?? 'from');
		$to = (string)($edges['keys']['to'] ?? 'to');

		return array_map(
			static fn (array $edge): array => ['from' => (string)($edge[$from] ?? ''), 'to' => (string)($edge[$to] ?? '')],
			array_values($list)
		);
	}//end edgesOf()

	/**
	 * Every shipped transition action moves along an edge of its case type's one active flow.
	 *
	 * @return void
	 */
	public function testEveryTransitionActionIsAnEdgeOfItsFlow(): void {
		$checked = $this->caseTypesWithActions();
		$this->assertNotEmpty($checked, 'no shipped case type declares transition actions');

		foreach ($checked as $name => ['caseType' => $caseType, 'flows' => $flows]) {
			$selected = $this->selected(caseType: $caseType, flows: $flows);
			$this->assertCount(1, $selected, $name . ': the edges block must select exactly one active flow on the default route');

			$targets = array_column($this->edgesOf(definition: $selected[0]), 'to');
			foreach ($caseType['transitionActions'] as $action) {
				if (isset($action['to']) === false) {
					continue;
				}

				$this->assertContains(
					$action['to'],
					$targets,
					$name . ': transition action ' . (string)($action['id'] ?? '?') . ' moves to a status no edge of its flow reaches'
				);
			}
		}
	}//end testEveryTransitionActionIsAnEdgeOfItsFlow()

	/**
	 * A registration case in Beoordeling is offered exactly its three header actions.
	 *
	 * @return void
	 */
	public function testARegistrationInBeoordelingOffersItsThreeActions(): void {
		$checked = $this->caseTypesWithActions();
		$this->assertArrayHasKey('handelsregister-inschrijving kvk-inschrijving-eenmanszaak', $checked);
		['caseType' => $caseType, 'flows' => $flows] = $checked['handelsregister-inschrijving kvk-inschrijving-eenmanszaak'];
		$this->assertSame(self::REGISTRATION_CASE_TYPE, $caseType['id']);

		$selected = $this->selected(caseType: $caseType, flows: $flows);
		$this->assertCount(1, $selected);

		$outgoing = array_values(
			array_filter(
				$this->edgesOf(definition: $selected[0]),
				static fn (array $edge): bool => $edge['from'] === self::BEOORDELING
			)
		);
		$this->assertCount(3, $outgoing);

		$offered = array_column($outgoing, 'to');
		$actions = array_column($caseType['transitionActions'], 'to', 'id');
		sort($offered);
		$wanted = array_values($actions);
		sort($wanted);
		$this->assertSame($wanted, $offered);
		$this->assertSame(['ask-supplement', 'refuse', 'confirm-registration'], array_keys($actions));
		$this->assertSame(['ask-supplement', 'refuse'], $caseType['headerActions']);
		$this->assertSame('confirm-registration', $caseType['primaryAction']);
	}//end testARegistrationInBeoordelingOffersItsThreeActions()
}//end class
