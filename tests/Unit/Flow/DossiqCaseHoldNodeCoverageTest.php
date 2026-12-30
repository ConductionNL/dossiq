<?php

/**
 * DossiqCaseHoldNode metadata and refusal tests.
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
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Flow;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Flow\DossiqCaseHoldNode;
use OCA\Dossiq\Service\Lifecycle\CaseHoldActs;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\WorkflowEngine\IManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * The node's flow-editor metadata and its refusals.
 */
#[CoversClass(\OCA\Dossiq\Flow\DossiqCaseHoldNode::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Flow\FlowItemCaseId::class)]
#[UsesClass(\OCA\Dossiq\Flow\FlowStepRefusal::class)]
class DossiqCaseHoldNodeCoverageTest extends TestCase {

	/**
	 * Hold and release.
	 *
	 * @var CaseHoldActs&MockObject
	 */
	private CaseHoldActs&MockObject $holds;

	/**
	 * The URL generator.
	 *
	 * @var IURLGenerator&MockObject
	 */
	private IURLGenerator&MockObject $urls;

	/**
	 * The node under test.
	 *
	 * @var DossiqCaseHoldNode
	 */
	private DossiqCaseHoldNode $node;

	/**
	 * Set up the node; translations are prefixed so a missed translation shows.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->holds = $this->createMock(CaseHoldActs::class);
		$this->urls = $this->createMock(IURLGenerator::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'T:' . $text);
		$this->node = new DossiqCaseHoldNode(holds: $this->holds, l10n: $l10n, urls: $this->urls);
	}//end setUp()

	/**
	 * Id, name, description and icon are what the flow editor shows.
	 *
	 * @return void
	 */
	public function testMetadata(): void {
		$this->urls->expects($this->once())
			->method('imagePath')
			->with('dossiq', 'app-dark.svg')
			->willReturn('/apps/dossiq/img/app-dark.svg');

		$this->assertSame(expected: 'dossiq.case-hold', actual: $this->node->getId());
		$this->assertSame(expected: 'T:Put a case on hold', actual: $this->node->getDisplayName());
		$this->assertSame(
			expected: 'T:Hold the case until a date, or take it off hold, with a reason in its journal.',
			actual: $this->node->getDescription()
		);
		$this->assertSame(expected: '/apps/dossiq/img/app-dark.svg', actual: $this->node->getIcon());
	}//end testMetadata()

	/**
	 * Admin and user scopes are offered; any other scope is not.
	 *
	 * @return void
	 */
	public function testScopes(): void {
		$this->assertTrue(condition: $this->node->isAvailableForScope(scope: IManager::SCOPE_ADMIN));
		$this->assertTrue(condition: $this->node->isAvailableForScope(scope: IManager::SCOPE_USER));
		$this->assertFalse(condition: $this->node->isAvailableForScope(scope: 99));
	}//end testScopes()

	/**
	 * An item without a case id fails the step before any act runs.
	 *
	 * @return void
	 */
	public function testItemWithoutCaseFails(): void {
		$this->holds->expects($this->never())->method('hold');

		$this->expectException(exception: UnexpectedValueException::class);
		$this->expectExceptionMessage(message: 'T:The step needs a case.');
		$this->node->execute(call: new FlowNodeCall(items: [['json' => ['title' => 'x']]], config: ['act' => 'hold'], context: []));
	}//end testItemWithoutCaseFails()

	/**
	 * A refusal without a sentence fails the step with its code, keeping the refusal as previous.
	 *
	 * @return void
	 */
	public function testRefusalWithoutSentenceUsesItsCode(): void {
		$refusal = new RefusedException(rule: 'case-not-held', sentence: '');
		$this->holds->expects($this->once())
			->method('release')
			->with('uuid-9', 'done')
			->willThrowException($refusal);

		try {
			$this->node->execute(
				call: new FlowNodeCall(
					items: [['json' => ['uuid' => 'uuid-9']]],
					config: ['act' => 'release'],
					context: ['inputs' => ['reason' => 'done']]
				)
			);
			$this->fail(message: 'The refusal should fail the step.');
		} catch (UnexpectedValueException $e) {
			$this->assertSame(expected: 'case_not_held', actual: $e->getMessage());
			$this->assertSame(expected: $refusal, actual: $e->getPrevious());
		}
	}//end testRefusalWithoutSentenceUsesItsCode()
}//end class
