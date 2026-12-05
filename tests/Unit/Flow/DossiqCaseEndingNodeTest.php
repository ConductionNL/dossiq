<?php

/**
 * The case ending node runs CaseEndingActs with the action's inputs, and the
 * case schema declares finish, abort and archive on it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Flow;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Flow\DossiqCaseEndingNode;
use OCA\Dossiq\Service\Lifecycle\CaseEndingActs;
use OCA\Dossiq\Tests\Unit\Fixtures\ShippedRegisterSchema;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

class DossiqCaseEndingNodeTest extends TestCase {

	/**
	 * Finish, abort and archive.
	 *
	 * @var CaseEndingActs&MockObject
	 */
	private CaseEndingActs&MockObject $endings;

	/**
	 * The node under test.
	 *
	 * @var DossiqCaseEndingNode
	 */
	private DossiqCaseEndingNode $node;

	/**
	 * Set up the node with a mocked CaseEndingActs.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->endings = $this->createMock(originalClassName: CaseEndingActs::class);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$this->node = new DossiqCaseEndingNode(
			endings: $this->endings,
			l10n: $l10n,
			urls: $this->createMock(originalClassName: IURLGenerator::class),
		);
	}//end setUp()

	/**
	 * A finish step finishes the item's case with the inputs' reason, result and status.
	 *
	 * @return void
	 */
	public function testFinishPassesTheInputs(): void {
		$this->endings->expects($this->once())->method('finish')
			->with('case-1', 'Besluit verzonden', 'rt-1', 'st-9')
			->willReturn(['act' => 'finish']);

		$out = $this->node->execute(
			call: new FlowNodeCall(
				items: [['json' => ['id' => 'case-1']]],
				config: ['act' => 'finish'],
				context: ['inputs' => ['reason' => 'Besluit verzonden', 'resultTypeId' => 'rt-1', 'status' => 'st-9']],
			)
		);

		$this->assertSame(expected: ['act' => 'finish'], actual: $out[0]['json']['ending']);
	}//end testFinishPassesTheInputs()

	/**
	 * An abort step aborts, and an archive step archives with only the reason.
	 *
	 * @return void
	 */
	public function testAbortAndArchiveRunTheirOwnAct(): void {
		$this->endings->expects($this->once())->method('abort')
			->with('case-1', 'Ingetrokken', '', '')->willReturn(['act' => 'abort']);
		$this->endings->expects($this->once())->method('archive')
			->with('case-2', 'Termijn verstreken')->willReturn(['act' => 'archive']);
		$this->endings->expects($this->never())->method('finish');

		$this->node->execute(
			call: new FlowNodeCall(items: [['json' => ['id' => 'case-1']]], config: ['act' => 'abort'], context: ['inputs' => ['reason' => 'Ingetrokken']])
		);
		$out = $this->node->execute(
			call: new FlowNodeCall(items: [['json' => ['uuid' => 'case-2']]], config: ['act' => 'archive'], context: ['inputs' => ['reason' => 'Termijn verstreken']])
		);

		$this->assertSame(expected: 'archive', actual: $out[0]['json']['ending']['act']);
	}//end testAbortAndArchiveRunTheirOwnAct()

	/**
	 * A refused finish fails the step with the refusal's sentence.
	 *
	 * @return void
	 */
	public function testARefusedFinishFailsTheStepWithItsSentence(): void {
		$this->endings->method('finish')->willThrowException(
			new RefusedException(rule: 'case-incomplete', sentence: 'This case is missing data.', status: RefusedException::STATUS_REFUSED)
		);

		$this->expectException(exception: UnexpectedValueException::class);
		$this->expectExceptionMessage(message: 'This case is missing data.');
		$this->node->execute(
			call: new FlowNodeCall(items: [['json' => ['id' => 'case-1']]], config: ['act' => 'finish'], context: [])
		);
	}//end testARefusedFinishFailsTheStepWithItsSentence()

	/**
	 * A config without a known act is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownActIsRefused(): void {
		$this->expectException(exception: UnexpectedValueException::class);
		$this->node->validateConfig(config: ['act' => 'close']);
	}//end testAnUnknownActIsRefused()

	/**
	 * The case schema runs the node from finish, abort and archive, for the handler, and archive also for administrators.
	 *
	 * @return void
	 */
	public function testTheCaseDeclaresFinishAbortAndArchive(): void {
		$schema  = ShippedRegisterSchema::schema(slug: 'case');
		$actions = $schema['configuration']['x-openregister-action'];

		foreach (['finish', 'abort', 'archive'] as $act) {
			$this->assertSame(expected: 'dossiq.case-ending', actual: $actions[$act]['steps'][0]['type']);
			$this->assertSame(expected: ['act' => $act], actual: $actions[$act]['steps'][0]['config']);
			$this->assertSame(expected: ['reason'], actual: $actions[$act]['inputs']['required']);
		}

		$this->assertSame(expected: $schema['authorization']['handle'], actual: $schema['authorization']['finish']);
		$this->assertSame(expected: $schema['authorization']['handle'], actual: $schema['authorization']['abort']);
		$this->assertSame(expected: array_merge($schema['authorization']['handle'], ['admin']), actual: $schema['authorization']['archive']);

		$this->assertSame(expected: ['!' => [['var' => 'object.endDate']]], actual: $actions['finish']['when']);
		$this->assertSame(expected: ['!!' => [['var' => 'object.endDate']]], actual: $actions['archive']['when']);
	}//end testTheCaseDeclaresFinishAbortAndArchive()
}//end class
