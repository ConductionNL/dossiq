<?php

/**
 * A case type's always-available acts, read from its declaration.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseType
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/process-step-configuration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseType;

use OCA\Dossiq\Service\CaseType\AlwaysAvailableActDeclaration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Each case was recorded on the static reader this class replaced.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseType\AlwaysAvailableActDeclaration::class)]
#[UsesClass(\OCA\Dossiq\Service\Workflow\WorkflowJsonProperty::class)]
class AlwaysAvailableActDeclarationTest extends TestCase {

	/**
	 * Declarations and the acts read from them.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<int, array<string, string>>}>
	 */
	public static function declarations(): array {
		$act = static fn (string $id, string $label, string $description = '', string $effect = '', string $role = '', string $action = ''): array => [
			'id' => $id,
			'label' => $label,
			'description' => $description,
			'effect' => $effect,
			'requiredRole' => $role,
			'action' => $action,
		];

		return [
			'absent' => [['id' => 'ct'], []],
			'not a list' => [['alwaysAvailableActs' => 42], []],
			'a JSON string' => [['alwaysAvailableActs' => '[{"id":" withdraw ","label":" Intrekken "}]'], [$act('withdraw', 'Intrekken')]],
			'broken JSON' => [['alwaysAvailableActs' => '{not json'], []],
			'a JSON scalar' => [['alwaysAvailableActs' => '"x"'], []],
			'entries without an id are dropped, the rest trimmed' => [
				['alwaysAvailableActs' => [
					'   ',
					7,
					['label' => 'no id'],
					['id' => '   '],
					['id' => 'suspend'],
					['id' => ' ask ', 'label' => ' Vraag ', 'description' => ' d ', 'effect' => ' pause ', 'requiredRole' => ' Jurist '],
				]],
				[$act('suspend', 'suspend'), $act('ask', 'Vraag', 'd', 'pause', 'Jurist')],
			],
			'a bare string is a declared action key' => [
				['alwaysAvailableActs' => [' hold ']],
				[$act('hold', 'hold', action: 'hold')],
			],
			'an entry naming an action keeps its own label and id' => [
				['alwaysAvailableActs' => [
					['action' => ' record-incompleteness ', 'label' => 'Onvolledig melden'],
					['id' => 'pauze', 'action' => 'hold', 'requiredRole' => 'Jurist'],
				]],
				[
					$act('record-incompleteness', 'Onvolledig melden', action: 'record-incompleteness'),
					$act('pauze', 'pauze', role: 'Jurist', action: 'hold'),
				],
			],
		];
	}//end declarations()

	/**
	 * The acts a declaration yields.
	 *
	 * @param array<string, mixed>              $caseType The case type.
	 * @param array<int, array<string, string>> $expected The acts.
	 *
	 * @return void
	 */
	#[DataProvider('declarations')]
	public function testReadsTheDeclaredActs(array $caseType, array $expected): void {
		$this->assertSame(expected: $expected, actual: (new AlwaysAvailableActDeclaration())->actsOn(caseType: $caseType));
	}//end testReadsTheDeclaredActs()
}//end class
