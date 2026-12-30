<?php

/**
 * DossiqCasePublicationNode metadata and guard tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Flow;

use OCA\Dossiq\Controller\Support\PublicationActs;
use OCA\Dossiq\Flow\DossiqCasePublicationNode;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use OCP\WorkflowEngine\IManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

#[CoversClass(\OCA\Dossiq\Flow\DossiqCasePublicationNode::class)]
#[UsesClass(\OCA\Dossiq\Flow\FlowItemCaseId::class)]
class DossiqCasePublicationNodeCoverageTest extends TestCase {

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
	 * The icon path generator.
	 *
	 * @var IURLGenerator&MockObject
	 */
	private IURLGenerator&MockObject $urls;

	/**
	 * The node under test.
	 *
	 * @var DossiqCasePublicationNode
	 */
	private DossiqCasePublicationNode $node;

	/**
	 * Builds the node with an echoing l10n.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->publications = $this->createMock(PublicationActs::class);
		$this->session      = $this->createMock(IUserSession::class);
		$this->urls         = $this->createMock(IURLGenerator::class);
		$l10n               = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'T:'.$text);
		$this->node = new DossiqCasePublicationNode(
			publications: $this->publications,
			session: $this->session,
			l10n: $l10n,
			urls: $this->urls,
		);
	}//end setUp()

	/**
	 * The node describes itself for the flow editor.
	 *
	 * @return void
	 */
	public function testMetadata(): void {
		$this->urls->expects($this->once())->method('imagePath')
			->with('dossiq', 'app-dark.svg')->willReturn('/icon.svg');

		$this->assertSame(expected: 'dossiq.case-publication', actual: $this->node->getId());
		$this->assertSame(expected: 'T:Publish a Woo decision', actual: $this->node->getDisplayName());
		$this->assertStringStartsWith(prefix: 'T:Publish the case\'s Woo decision', string: $this->node->getDescription());
		$this->assertSame(expected: '/icon.svg', actual: $this->node->getIcon());
		$this->assertTrue(condition: $this->node->isAvailableForScope(scope: IManager::SCOPE_ADMIN));
		$this->assertTrue(condition: $this->node->isAvailableForScope(scope: IManager::SCOPE_USER));
		$this->assertFalse(condition: $this->node->isAvailableForScope(scope: 2));
	}//end testMetadata()

	/**
	 * Without a signed-in handler nothing is published.
	 *
	 * @return void
	 */
	public function testNobodySignedInFails(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->publications->expects($this->never())->method('requireHandlerToPublish');

		$this->expectException(exception: UnexpectedValueException::class);
		$this->expectExceptionMessage(message: 'T:Only a signed-in handler can publish a decision.');
		$this->node->execute(call: new FlowNodeCall(items: [['json' => ['id' => 'c']]], config: ['act' => 'publish'], context: []));
	}//end testNobodySignedInFails()

	/**
	 * An item without a case id fails the step.
	 *
	 * @return void
	 */
	public function testItemWithoutCaseFails(): void {
		$this->session->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->publications->expects($this->never())->method('requireHandlerToWithdraw');

		$this->expectException(exception: UnexpectedValueException::class);
		$this->expectExceptionMessage(message: 'T:The step needs a case.');
		$this->node->execute(call: new FlowNodeCall(items: [['json' => ['id' => '']]], config: ['act' => 'withdraw'], context: []));
	}//end testItemWithoutCaseFails()
}//end class
