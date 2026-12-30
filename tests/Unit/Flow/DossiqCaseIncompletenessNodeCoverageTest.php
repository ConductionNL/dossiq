<?php

/**
 * DossiqCaseIncompletenessNode metadata and guard tests.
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

use OCA\Dossiq\Flow\DossiqCaseIncompletenessNode;
use OCA\Dossiq\Service\Lifecycle\CaseIncompleteness;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\WorkflowEngine\IManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

#[CoversClass(\OCA\Dossiq\Flow\DossiqCaseIncompletenessNode::class)]
#[UsesClass(\OCA\Dossiq\Flow\FlowItemCaseId::class)]
class DossiqCaseIncompletenessNodeCoverageTest extends TestCase {

	/**
	 * Records the empty fields.
	 *
	 * @var CaseIncompleteness&MockObject
	 */
	private CaseIncompleteness&MockObject $incompleteness;

	/**
	 * The icon path generator.
	 *
	 * @var IURLGenerator&MockObject
	 */
	private IURLGenerator&MockObject $urls;

	/**
	 * The node under test.
	 *
	 * @var DossiqCaseIncompletenessNode
	 */
	private DossiqCaseIncompletenessNode $node;

	/**
	 * Builds the node with an echoing l10n.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->incompleteness = $this->createMock(CaseIncompleteness::class);
		$this->urls           = $this->createMock(IURLGenerator::class);
		$l10n                 = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'T:'.$text);
		$this->node = new DossiqCaseIncompletenessNode(
			incompleteness: $this->incompleteness,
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

		$this->assertSame(expected: 'dossiq.case-incompleteness', actual: $this->node->getId());
		$this->assertSame(expected: 'T:Record what the case is missing', actual: $this->node->getDisplayName());
		$this->assertStringStartsWith(prefix: 'T:Record which required fields', string: $this->node->getDescription());
		$this->assertSame(expected: '/icon.svg', actual: $this->node->getIcon());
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
		$this->incompleteness->expects($this->never())->method('record');
		$this->node->validateConfig(config: ['x' => 'y']);
		$this->addToAssertionCount(count: 1);
	}//end testValidateConfigAcceptsAnything()

	/**
	 * An item without a case id fails the step.
	 *
	 * @return void
	 */
	public function testItemWithoutCaseFails(): void {
		$this->incompleteness->expects($this->never())->method('record');

		$this->expectException(exception: UnexpectedValueException::class);
		$this->expectExceptionMessage(message: 'T:The step needs a case.');
		$this->node->execute(call: new FlowNodeCall(items: [['json' => []]], config: [], context: []));
	}//end testItemWithoutCaseFails()

	/**
	 * Non-array fields are treated as none, and the uuid stands in for the id.
	 *
	 * @return void
	 */
	public function testNonArrayFieldsBecomeEmpty(): void {
		$this->incompleteness->expects($this->once())->method('record')
			->with('u-1', [])->willReturn(['incomplete' => false]);

		$out = $this->node->execute(
			call: new FlowNodeCall(items: [['json' => ['uuid' => 'u-1']]], config: [], context: ['inputs' => ['fields' => 'bsn']])
		);

		$this->assertSame(expected: ['incomplete' => false], actual: $out[0]['json']['incompleteness']);
	}//end testNonArrayFieldsBecomeEmpty()
}//end class
