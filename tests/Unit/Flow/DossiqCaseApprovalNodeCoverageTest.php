<?php

/**
 * DossiqCaseApprovalNode metadata, guard and refusal-message tests.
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

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Flow\DossiqCaseApprovalNode;
use OCA\Dossiq\Kernel\Contracts\ApprovalRequestInterface;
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

#[CoversClass(\OCA\Dossiq\Flow\DossiqCaseApprovalNode::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Flow\FlowItemCaseId::class)]
#[UsesClass(\OCA\Dossiq\Flow\FlowStepRefusal::class)]
class DossiqCaseApprovalNodeCoverageTest extends TestCase {

	/**
	 * The approvals service.
	 *
	 * @var ApprovalRequestInterface&MockObject
	 */
	private ApprovalRequestInterface&MockObject $approvals;

	/**
	 * The session.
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
	 * @var DossiqCaseApprovalNode
	 */
	private DossiqCaseApprovalNode $node;

	/**
	 * Builds the node with an echoing l10n.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->approvals = $this->createMock(ApprovalRequestInterface::class);
		$this->session   = $this->createMock(IUserSession::class);
		$this->urls      = $this->createMock(IURLGenerator::class);
		$l10n            = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'T:'.$text);
		$this->node = new DossiqCaseApprovalNode(
			approvals: $this->approvals,
			userSession: $this->session,
			l10n: $l10n,
			urls: $this->urls,
		);
	}//end setUp()

	/**
	 * Signs anna in.
	 *
	 * @return void
	 */
	private function signIn(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$this->session->method('getUser')->willReturn($user);
	}//end signIn()

	/**
	 * The node describes itself for the flow editor.
	 *
	 * @return void
	 */
	public function testMetadata(): void {
		$this->urls->expects($this->once())->method('imagePath')
			->with('dossiq', 'app-dark.svg')->willReturn('/apps/dossiq/img/app-dark.svg');

		$this->assertSame(expected: 'dossiq.case-approval', actual: $this->node->getId());
		$this->assertSame(expected: 'T:Ask for an approval', actual: $this->node->getDisplayName());
		$this->assertStringStartsWith(prefix: 'T:Ask for the approval a gated act', string: $this->node->getDescription());
		$this->assertSame(expected: '/apps/dossiq/img/app-dark.svg', actual: $this->node->getIcon());
		$this->assertTrue(condition: $this->node->isAvailableForScope(scope: IManager::SCOPE_ADMIN));
		$this->assertTrue(condition: $this->node->isAvailableForScope(scope: IManager::SCOPE_USER));
		$this->assertFalse(condition: $this->node->isAvailableForScope(scope: 2));
	}//end testMetadata()

	/**
	 * Any config is accepted.
	 *
	 * @return void
	 */
	public function testValidateConfigAcceptsAnything(): void {
		$this->approvals->expects($this->never())->method('raise');
		$this->node->validateConfig(config: ['anything' => 1]);
		$this->addToAssertionCount(count: 1);
	}//end testValidateConfigAcceptsAnything()

	/**
	 * Nobody signed in fails before asking anything.
	 *
	 * @return void
	 */
	public function testNobodySignedInFails(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->approvals->expects($this->never())->method('raise');

		$this->expectException(exception: UnexpectedValueException::class);
		$this->expectExceptionMessage(message: 'T:Sign in first.');
		$this->node->execute(call: new FlowNodeCall(items: [['json' => ['id' => 'c']]], config: [], context: []));
	}//end testNobodySignedInFails()

	/**
	 * An item without a case id fails the step.
	 *
	 * @return void
	 */
	public function testItemWithoutCaseFails(): void {
		$this->signIn();
		$this->approvals->expects($this->never())->method('raise');

		$this->expectException(exception: UnexpectedValueException::class);
		$this->expectExceptionMessage(message: 'T:The step needs a case.');
		$this->node->execute(call: new FlowNodeCall(items: [['json' => ['id' => '  ']]], config: [], context: []));
	}//end testItemWithoutCaseFails()

	/**
	 * The uuid is used when the id is absent, with an empty act when no inputs are given.
	 *
	 * @return void
	 */
	public function testUuidFallback(): void {
		$this->signIn();
		$this->approvals->expects($this->once())->method('raise')
			->with('uuid-9', '', 'anna')->willReturn(['ok' => true]);

		$out = $this->node->execute(call: new FlowNodeCall(items: [['json' => ['uuid' => 'uuid-9']]], config: [], context: []));

		$this->assertSame(expected: ['uuid' => 'uuid-9', 'approval' => ['ok' => true]], actual: $out[0]['json']);
	}//end testUuidFallback()

	/**
	 * A refusal without a sentence surfaces its code, untranslated.
	 *
	 * @return void
	 */
	public function testRefusalWithoutSentenceUsesTheCode(): void {
		$this->signIn();
		$this->approvals->method('raise')->willThrowException(
			new RefusedException(rule: 'act-not-gated', sentence: '')
		);

		try {
			$this->node->execute(call: new FlowNodeCall(items: [['json' => ['id' => 'c']]], config: [], context: ['inputs' => ['act' => 'x']]));
			$this->fail(message: 'Expected the step to fail.');
		} catch (UnexpectedValueException $e) {
			$this->assertSame(expected: 'act_not_gated', actual: $e->getMessage());
			$this->assertInstanceOf(expected: RefusedException::class, actual: $e->getPrevious());
		}
	}//end testRefusalWithoutSentenceUsesTheCode()

	/**
	 * A refusal with a sentence surfaces it translated.
	 *
	 * @return void
	 */
	public function testRefusalWithSentenceIsTranslated(): void {
		$this->signIn();
		$this->approvals->method('raise')->willThrowException(
			new RefusedException(rule: 'act-not-gated', sentence: 'No approval needed.')
		);

		$this->expectExceptionMessage(message: 'T:No approval needed.');
		$this->node->execute(call: new FlowNodeCall(items: [['json' => ['id' => 'c']]], config: [], context: []));
	}//end testRefusalWithSentenceIsTranslated()
}//end class
