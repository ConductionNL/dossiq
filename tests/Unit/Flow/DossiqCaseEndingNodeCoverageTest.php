<?php

/**
 * DossiqCaseEndingNode metadata and refusal tests.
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
use OCA\Dossiq\Flow\DossiqCaseEndingNode;
use OCA\Dossiq\Service\Lifecycle\CaseEndingActs;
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
 * Covers what DossiqCaseEndingNodeTest leaves out.
 */
#[CoversClass(\OCA\Dossiq\Flow\DossiqCaseEndingNode::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Flow\FlowItemCaseId::class)]
#[UsesClass(\OCA\Dossiq\Flow\FlowStepRefusal::class)]
class DossiqCaseEndingNodeCoverageTest extends TestCase {

	/**
	 * Finish, abort and archive.
	 *
	 * @var CaseEndingActs&MockObject
	 */
	private CaseEndingActs&MockObject $endings;

	/**
	 * The URL generator.
	 *
	 * @var IURLGenerator&MockObject
	 */
	private IURLGenerator&MockObject $urls;

	/**
	 * The node under test.
	 *
	 * @var DossiqCaseEndingNode
	 */
	private DossiqCaseEndingNode $node;

	/**
	 * Set up the node.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->endings = $this->createMock(CaseEndingActs::class);
		$this->urls = $this->createMock(IURLGenerator::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => '[nl] ' . $text);
		$this->node = new DossiqCaseEndingNode(endings: $this->endings, l10n: $l10n, urls: $this->urls);
	}//end setUp()

	/**
	 * The node describes itself, translated, with the app icon, for admins and users.
	 *
	 * @return void
	 */
	public function testMetadata(): void {
		$this->urls->expects($this->once())->method('imagePath')->with('dossiq', 'app-dark.svg')->willReturn('/apps/dossiq/img/app-dark.svg');

		$this->assertSame(expected: 'dossiq.case-ending', actual: $this->node->getId());
		$this->assertSame(expected: '[nl] End or archive a case', actual: $this->node->getDisplayName());
		$this->assertStringStartsWith(prefix: '[nl] Finish or abort the case', string: $this->node->getDescription());
		$this->assertSame(expected: '/apps/dossiq/img/app-dark.svg', actual: $this->node->getIcon());
		$this->assertTrue(condition: $this->node->isAvailableForScope(scope: IManager::SCOPE_ADMIN));
		$this->assertTrue(condition: $this->node->isAvailableForScope(scope: IManager::SCOPE_USER));
		$this->assertFalse(condition: $this->node->isAvailableForScope(scope: 99));
	}//end testMetadata()

	/**
	 * An item without a case id fails the step before any act runs.
	 *
	 * @return void
	 */
	public function testAnItemWithoutACaseFailsTheStep(): void {
		$this->endings->expects($this->never())->method('finish');

		$this->expectException(exception: UnexpectedValueException::class);
		$this->expectExceptionMessage(message: '[nl] The step needs a case.');

		$this->node->execute(call: new FlowNodeCall(items: [['json' => ['id' => '  ']]], config: ['act' => 'finish'], context: []));
	}//end testAnItemWithoutACaseFailsTheStep()

	/**
	 * A refusal without a sentence fails the step with its rule message, untranslated.
	 *
	 * @return void
	 */
	public function testARefusalWithoutASentenceUsesItsMessage(): void {
		$refusal = new RefusedException(rule: 'case-already-ended', sentence: '');
		$this->endings->method('archive')->willThrowException($refusal);

		try {
			$this->node->execute(call: new FlowNodeCall(items: [['json' => ['uuid' => 'case-1']]], config: ['act' => 'archive'], context: []));
			$this->fail(message: 'Expected the step to fail');
		} catch (UnexpectedValueException $e) {
			$this->assertSame(expected: 'case_already_ended', actual: $e->getMessage());
			$this->assertSame(expected: $refusal, actual: $e->getPrevious());
		}
	}//end testARefusalWithoutASentenceUsesItsMessage()
}//end class
