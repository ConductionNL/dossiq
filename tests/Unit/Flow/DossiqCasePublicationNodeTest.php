<?php

/**
 * The case publication node runs PublicationActs as the caller, and the case
 * schema declares publish and withdraw-publication on it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Flow;

use OCA\Dossiq\Controller\Support\PublicationActs;
use OCA\Dossiq\Flow\DossiqCasePublicationNode;
use OCA\Dossiq\Tests\Unit\Fixtures\ShippedRegisterSchema;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

class DossiqCasePublicationNodeTest extends TestCase {

	/**
	 * Publish and withdraw as the handler.
	 *
	 * @var PublicationActs&MockObject
	 */
	private PublicationActs&MockObject $publications;

	/**
	 * Who runs the action.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $session;

	/**
	 * The node under test.
	 *
	 * @var DossiqCasePublicationNode
	 */
	private DossiqCasePublicationNode $node;

	/**
	 * Set up the node with a mocked PublicationActs and a signed-in caller.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->publications = $this->createMock(originalClassName: PublicationActs::class);
		$this->session      = $this->createMock(originalClassName: IUserSession::class);
		$this->session->method('getUser')->willReturn($this->createMock(originalClassName: IUser::class));
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$this->node = new DossiqCasePublicationNode(
			publications: $this->publications,
			session: $this->session,
			l10n: $l10n,
			urls: $this->createMock(originalClassName: IURLGenerator::class),
		);
	}//end setUp()

	/**
	 * A publish step publishes the item's case with the inputs' decision.
	 *
	 * @return void
	 */
	public function testPublishPassesTheDecision(): void {
		$this->publications->expects($this->once())->method('requireHandlerToPublish')
			->with('case-1', $this->anything(), 'dec-1')
			->willReturn(new JSONResponse(['available' => true, 'publicationId' => 'p-1']));

		$out = $this->node->execute(
			call: new FlowNodeCall(items: [['json' => ['id' => 'case-1']]], config: ['act' => 'publish'], context: ['inputs' => ['decisionId' => 'dec-1']])
		);

		$this->assertSame(expected: 'p-1', actual: $out[0]['json']['publication']['publicationId']);
	}//end testPublishPassesTheDecision()

	/**
	 * A refused withdraw fails the step with the route's sentence.
	 *
	 * @return void
	 */
	public function testARefusedWithdrawFailsWithTheRoutesSentence(): void {
		$this->publications->expects($this->never())->method('requireHandlerToPublish');
		$this->publications->expects($this->once())->method('requireHandlerToWithdraw')
			->with('case-1', $this->anything(), '')
			->willReturn(new JSONResponse(['available' => false, 'message' => 'This decision has not been published.'], 409));

		$this->expectException(exception: UnexpectedValueException::class);
		$this->expectExceptionMessage(message: 'This decision has not been published.');
		$this->node->execute(
			call: new FlowNodeCall(items: [['json' => ['id' => 'case-1']]], config: ['act' => 'withdraw'], context: [])
		);
	}//end testARefusedWithdrawFailsWithTheRoutesSentence()

	/**
	 * A config without a known act is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownActIsRefused(): void {
		$this->expectException(exception: UnexpectedValueException::class);
		$this->node->validateConfig(config: ['act' => 'depublish']);
	}//end testAnUnknownActIsRefused()

	/**
	 * The case schema runs the node from publish and withdraw-publication, for the handler only.
	 *
	 * @return void
	 */
	public function testTheCaseDeclaresPublishAndWithdraw(): void {
		$schema  = ShippedRegisterSchema::schema(slug: 'case');
		$actions = $schema['configuration']['x-openregister-action'];

		$this->assertSame(expected: ['act' => 'publish'], actual: $actions['publish']['steps'][0]['config']);
		$this->assertSame(expected: ['act' => 'withdraw'], actual: $actions['withdraw-publication']['steps'][0]['config']);
		$this->assertSame(expected: 'dossiq.case-publication', actual: $actions['withdraw-publication']['steps'][0]['type']);
		$this->assertSame(expected: $schema['authorization']['handle'], actual: $schema['authorization']['publish']);
		$this->assertSame(expected: $schema['authorization']['handle'], actual: $schema['authorization']['withdraw-publication']);
	}//end testTheCaseDeclaresPublishAndWithdraw()
}//end class
