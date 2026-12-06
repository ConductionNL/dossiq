<?php

/**
 * The approval node asks for the inputs' act as the signed-in person, and the
 * case schema declares request-approval on it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Flow;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Flow\DossiqCaseApprovalNode;
use OCA\Dossiq\Kernel\Contracts\ApprovalRequestInterface;
use OCA\Dossiq\Tests\Unit\Fixtures\ShippedRegisterSchema;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

class DossiqCaseApprovalNodeTest extends TestCase {

	/**
	 * The node under test, with the given approvals service and anna signed in.
	 *
	 * @param ApprovalRequestInterface $approvals The approvals service.
	 *
	 * @return DossiqCaseApprovalNode The node.
	 */
	private function node(ApprovalRequestInterface $approvals): DossiqCaseApprovalNode {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new DossiqCaseApprovalNode(
			approvals: $approvals,
			userSession: $session,
			l10n: $this->createMock(originalClassName: IL10N::class),
			urls: $this->createMock(originalClassName: IURLGenerator::class),
		);
	}//end node()

	/**
	 * The node asks for the inputs' act on the item's case as the signed-in person.
	 *
	 * @return void
	 */
	public function testItRaisesTheInputsActAsTheSignedInPerson(): void {
		$approvals = $this->createMock(originalClassName: ApprovalRequestInterface::class);
		$approvals->expects($this->once())->method('raise')
			->with('case-1', 'besluit', 'anna')
			->willReturn(['act' => 'besluit', 'decisionRef' => 'd-1', 'raisedAt' => '2026-12-05']);

		$out = $this->node(approvals: $approvals)->execute(
			call: new FlowNodeCall(items: [['json' => ['id' => 'case-1']]], config: [], context: ['inputs' => ['act' => 'besluit']])
		);

		$this->assertSame(expected: 'd-1', actual: $out[0]['json']['approval']['decisionRef']);
	}//end testItRaisesTheInputsActAsTheSignedInPerson()

	/**
	 * A refused request fails the step.
	 *
	 * @return void
	 */
	public function testARefusedRequestFailsTheStep(): void {
		$approvals = $this->createMock(originalClassName: ApprovalRequestInterface::class);
		$approvals->method('raise')->willThrowException(
			new RefusedException(rule: 'act-not-gated', sentence: 'This act needs no approval.', status: RefusedException::STATUS_REFUSED)
		);

		$this->expectException(exception: UnexpectedValueException::class);
		$this->node(approvals: $approvals)->execute(
			call: new FlowNodeCall(items: [['json' => ['id' => 'case-1']]], config: [], context: ['inputs' => ['act' => 'x']])
		);
	}//end testARefusedRequestFailsTheStep()

	/**
	 * The case declares request-approval, run by the node, for the handler only.
	 *
	 * @return void
	 */
	public function testTheCaseDeclaresRequestApproval(): void {
		$schema = ShippedRegisterSchema::schema(slug: 'case');
		$action = $schema['configuration']['x-openregister-action']['request-approval'];

		$this->assertSame(expected: 'dossiq.case-approval', actual: $action['steps'][0]['type']);
		$this->assertSame(expected: ['act'], actual: $action['inputs']['required']);
		$this->assertSame(expected: $schema['authorization']['handle'], actual: $schema['authorization']['request-approval']);
	}//end testTheCaseDeclaresRequestApproval()
}//end class
