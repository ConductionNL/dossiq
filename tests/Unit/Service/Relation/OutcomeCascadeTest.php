<?php

/**
 * A configured cascade writes the target, its dependents and runs a transition.
 *
 * Neutral fixture: a `charge` with two `instalment` rows referencing it, and a
 * `filing` that references a `charge`. The store is a real in-memory register;
 * the transition engine has its own suite and is asserted by its contract.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Relation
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
 * @spec openspec/changes/archive/2026-11-30-linked-case-with-a-role/specs/linked-case-with-a-role/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Relation;

use InvalidArgumentException;
use RuntimeException;
use OCA\Dossiq\Service\Relation\OutcomeCascade;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Transitions\GuardedMove;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Relation\OutcomeCascade::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class OutcomeCascadeTest extends TestCase {

	/**
	 * The register.
	 *
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $store;

	/**
	 * The transition engine.
	 *
	 * @var GuardedMove&MockObject
	 */
	private GuardedMove $transitions;

	/**
	 * The service under test.
	 *
	 * @var OutcomeCascade
	 */
	private OutcomeCascade $cascade;

	/**
	 * Seed a charge with two instalments and a filing against it, and configure three cascades.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new InMemoryRegister();
		$this->store->seed(schema: 'charge', uuid: 'ch-1', row: ['case' => 'case-1', 'status' => 'open', 'amount' => 500]);
		$this->store->seed(schema: 'instalment', uuid: 'in-1', row: ['charge' => 'ch-1', 'status' => 'due']);
		$this->store->seed(schema: 'instalment', uuid: 'in-2', row: ['charge' => 'ch-1', 'status' => 'due']);
		$this->store->seed(schema: 'instalment', uuid: 'in-x', row: ['charge' => 'ch-other', 'status' => 'due']);
		$this->store->seed(schema: 'filing', uuid: 'fi-1', row: ['case' => 'case-2', 'charge' => 'ch-1']);

		$cascades = (string)json_encode(
			[
				'hold'   => [
					'target' => 'charge_schema',
					'steps'  => [
						['set' => ['status' => 'held']],
						['setDependents' => ['schema' => 'instalment_schema', 'field' => 'charge', 'values' => ['status' => 'paused']]],
					],
				],
				'settle' => [
					'target' => 'charge_schema',
					'steps'  => [
						['set' => ['status' => 'settled', 'amount' => ['input' => 'amount']]],
						['setDependents' => ['schema' => 'instalment_schema', 'field' => 'charge', 'values' => ['amount' => ['input' => 'amount']]]],
					],
				],
				'reopen' => [
					'target' => 'filing_schema',
					'steps'  => [
						['set' => ['cascadeAction' => 'reopen']],
						['transition' => 'reopen', 'via' => 'charge', 'viaSchema' => 'charge_schema'],
					],
				],
				'odd'    => [
					'target' => 'charge_schema',
					'steps'  => [
						['set' => ['status' => 'checked']],
						['frobnicate' => true],
					],
				],
				'nocase' => [
					'target'    => 'charge_schema',
					'caseField' => 'dossier',
					'steps'     => [['transition' => 'reopen']],
				],
				'halfdep' => [
					'target' => 'charge_schema',
					'steps'  => [['setDependents' => ['schema' => 'instalment_schema', 'values' => ['status' => 'x']]]],
				],
			]
		);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register'                   => 'dossiq',
				'charge_schema'              => 'charge',
				'instalment_schema'          => 'instalment',
				'filing_schema'              => 'filing',
				OutcomeCascade::CASCADES_KEY => $cascades,
				default                      => '',
			}
		);

		$this->transitions = $this->createMock(GuardedMove::class);
		$this->cascade     = new OutcomeCascade(settingsService: $settings, transitions: $this->transitions);
	}//end setUp()

	/**
	 * The target and only its own dependents take the new status.
	 *
	 * @return void
	 */
	public function testTheTargetAndItsDependentsAreWritten(): void {
		$after = $this->cascade->run(name: 'hold', targetId: 'ch-1');

		self::assertSame('held', $after['status']);
		self::assertSame('held', $this->store->row(schema: 'charge', uuid: 'ch-1')['status']);
		self::assertSame(500, $this->store->row(schema: 'charge', uuid: 'ch-1')['amount']);
		self::assertSame('paused', $this->store->row(schema: 'instalment', uuid: 'in-1')['status']);
		self::assertSame('paused', $this->store->row(schema: 'instalment', uuid: 'in-2')['status']);
		self::assertSame('due', $this->store->row(schema: 'instalment', uuid: 'in-x')['status']);
	}//end testTheTargetAndItsDependentsAreWritten()

	/**
	 * A value can come from the caller.
	 *
	 * @return void
	 */
	public function testAnInputValueIsWritten(): void {
		$this->cascade->run(name: 'settle', targetId: 'ch-1', inputs: ['amount' => 320]);

		self::assertSame(320, $this->store->row(schema: 'charge', uuid: 'ch-1')['amount']);
		self::assertSame(320, $this->store->row(schema: 'instalment', uuid: 'in-2')['amount']);
	}//end testAnInputValueIsWritten()

	/**
	 * A missing input refuses the cascade before anything is written.
	 *
	 * @return void
	 */
	public function testAMissingInputWritesNothing(): void {
		$before = $this->store->writes;

		try {
			$this->cascade->run(name: 'settle', targetId: 'ch-1');
			self::fail('A cascade without its input ran.');
		} catch (InvalidArgumentException $e) {
			self::assertStringContainsString("'amount'", $e->getMessage());
		}

		self::assertSame($before, $this->store->writes);
	}//end testAMissingInputWritesNothing()

	/**
	 * A transition runs on the case of the object the target references.
	 *
	 * @return void
	 */
	public function testATransitionRunsOnTheReferencedCase(): void {
		$this->transitions->expects($this->once())
			->method('execute')
			->with(caseId: 'case-1', transitionId: 'reopen', comment: 'Cascade from fi-1')
			->willReturn([]);

		$this->cascade->run(name: 'reopen', targetId: 'fi-1');

		self::assertSame('reopen', $this->store->row(schema: 'filing', uuid: 'fi-1')['cascadeAction']);
	}//end testATransitionRunsOnTheReferencedCase()

	/**
	 * The case of a target is answered for the caller's access check.
	 *
	 * @return void
	 */
	public function testTheCaseOfTheTarget(): void {
		self::assertSame('case-2', $this->cascade->caseOf(name: 'reopen', targetId: 'fi-1'));
	}//end testTheCaseOfTheTarget()

	/**
	 * An unknown cascade is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownCascadeIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("No cascade 'release'");
		$this->cascade->run(name: 'release', targetId: 'ch-1');
	}//end testAnUnknownCascadeIsRefused()

	/**
	 * A step of no known kind is refused after the steps before it ran.
	 *
	 * @return void
	 */
	public function testAStepOfNoKnownKindIsRefusedAfterTheStepsBeforeIt(): void {
		try {
			$this->cascade->run(name: 'odd', targetId: 'ch-1');
			self::fail('An unknown step kind must be refused.');
		} catch (InvalidArgumentException $e) {
			self::assertSame('A cascade step must be set, setDependents or transition.', $e->getMessage());
		}

		self::assertSame('checked', $this->store->row(schema: 'charge', uuid: 'ch-1')['status']);
	}//end testAStepOfNoKnownKindIsRefusedAfterTheStepsBeforeIt()

	/**
	 * A transition without a case to run on, and a setDependents without a field, are refused.
	 *
	 * @return void
	 */
	public function testATransitionWithoutACaseAndAHalfDependentStepAreRefused(): void {
		$this->transitions->expects($this->never())->method('execute');

		try {
			$this->cascade->run(name: 'nocase', targetId: 'ch-1');
			self::fail('A transition without a case must be refused.');
		} catch (RuntimeException $e) {
			self::assertSame("Cascade transition 'reopen' found no case to run on.", $e->getMessage());
		}

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A setDependents step needs schema, field and values.');
		$this->cascade->run(name: 'halfdep', targetId: 'ch-1');
	}//end testATransitionWithoutACaseAndAHalfDependentStepAreRefused()
}//end class
