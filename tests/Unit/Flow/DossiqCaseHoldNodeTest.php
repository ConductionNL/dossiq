<?php

/**
 * The case hold node runs CaseHoldActs with the action's inputs, and the
 * case schema declares hold and release-hold on it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Flow;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Flow\DossiqCaseHoldNode;
use OCA\Dossiq\Lifecycle\LifecycleRegistrar;
use OCA\Dossiq\Lifecycle\TermNotExceededGuard;
use OCA\Dossiq\Service\Lifecycle\CaseHoldActs;
use OCA\Dossiq\Tests\Unit\Fixtures\ShippedRegisterSchema;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

class DossiqCaseHoldNodeTest extends TestCase {

	/**
	 * Hold and release.
	 *
	 * @var CaseHoldActs&MockObject
	 */
	private CaseHoldActs&MockObject $holds;

	/**
	 * The node under test.
	 *
	 * @var DossiqCaseHoldNode
	 */
	private DossiqCaseHoldNode $node;

	/**
	 * Set up the node with a mocked CaseHoldActs.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->holds = $this->createMock(originalClassName: CaseHoldActs::class);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$this->node = new DossiqCaseHoldNode(
			holds: $this->holds,
			l10n: $l10n,
			urls: $this->createMock(originalClassName: IURLGenerator::class),
		);
	}//end setUp()

	/**
	 * A hold step holds the item's case with the inputs' reason and date.
	 *
	 * @return void
	 */
	public function testHoldPassesTheInputsReasonAndDate(): void {
		$this->holds->expects($this->once())->method('hold')
			->with('case-1', 'Wacht op advies', '2027-01-15')
			->willReturn(['held' => true]);

		$out = $this->node->execute(
			call: new FlowNodeCall(
				items: [['json' => ['id' => 'case-1']]],
				config: ['act' => 'hold'],
				context: ['inputs' => ['reason' => 'Wacht op advies', 'until' => '2027-01-15']],
			)
		);

		$this->assertSame(expected: ['held' => true], actual: $out[0]['json']['hold']);
	}//end testHoldPassesTheInputsReasonAndDate()

	/**
	 * A refused release fails the step with the refusal's sentence.
	 *
	 * @return void
	 */
	public function testARefusedReleaseFailsTheStep(): void {
		$this->holds->method('release')->willThrowException(
			new RefusedException(rule: 'case-not-held', sentence: 'This case is not on hold.', status: RefusedException::STATUS_REFUSED)
		);

		$this->expectException(exception: UnexpectedValueException::class);
		$this->node->execute(
			call: new FlowNodeCall(items: [['json' => ['id' => 'case-1']]], config: ['act' => 'release'], context: [])
		);
	}//end testARefusedReleaseFailsTheStep()

	/**
	 * A config without a known act is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownActIsRefused(): void {
		$this->expectException(exception: UnexpectedValueException::class);
		$this->node->validateConfig(config: ['act' => 'pause']);
	}//end testAnUnknownActIsRefused()

	/**
	 * The case schema runs the node from its hold and release-hold actions, for the handler only.
	 *
	 * @return void
	 */
	public function testTheCaseDeclaresHoldAndReleaseHold(): void {
		$schema  = ShippedRegisterSchema::schema(slug: 'case');
		$actions = $schema['configuration']['x-openregister-action'];

		$this->assertSame(expected: 'dossiq.case-hold', actual: $actions['hold']['steps'][0]['type']);
		$this->assertSame(expected: ['act' => 'hold'], actual: $actions['hold']['steps'][0]['config']);
		$this->assertSame(expected: ['reason'], actual: $actions['hold']['inputs']['required']);
		$this->assertSame(expected: ['act' => 'release'], actual: $actions['release-hold']['steps'][0]['config']);
		$this->assertSame(expected: $schema['authorization']['handle'], actual: $schema['authorization']['hold']);
		$this->assertSame(expected: $schema['authorization']['handle'], actual: $schema['authorization']['release-hold']);
	}//end testTheCaseDeclaresHoldAndReleaseHold()

	/**
	 * The registrar spells the term guard's tag itself, so register() never autoloads the guard.
	 *
	 * @return void
	 */
	public function testTheRegistrarTagEqualsTheGuardTag(): void {
		$this->assertSame(expected: TermNotExceededGuard::TAG, actual: LifecycleRegistrar::TERM_GUARD_TAG);
	}//end testTheRegistrarTagEqualsTheGuardTag()
}//end class
