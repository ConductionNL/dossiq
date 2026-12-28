<?php

/**
 * DossiqTxWriteObjectNode coverage tests.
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
 * @spec openspec/specs/automatic-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Flow;

use OCA\Dossiq\Flow\DossiqTxWriteObjectNode;
use OCA\Dossiq\Service\Transitions\WriteObjectHandler;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * The write-object node's identity and the configuration it requires.
 */
#[UsesClass(\OCA\Dossiq\Flow\DossiqTransitionNode::class)]
#[UsesClass(\OCA\Dossiq\Flow\DossiqFlowNodeBase::class)]
#[CoversClass(\OCA\Dossiq\Flow\DossiqTxWriteObjectNode::class)]
class DossiqTxWriteObjectNodeCoverageTest extends TestCase {

	/**
	 * The node under test, with a translator that marks what it translates.
	 *
	 * @return DossiqTxWriteObjectNode
	 */
	private function node(): DossiqTxWriteObjectNode {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array|string $parameters = []): string => '['.vsprintf($text, (array)$parameters).']'
		);

		return new DossiqTxWriteObjectNode(
			handler: $this->createMock(originalClassName: WriteObjectHandler::class),
			l10n: $l10n,
			urls: $this->createMock(originalClassName: IURLGenerator::class)
		);
	}//end node()

	/**
	 * The node's id, name and description.
	 *
	 * @return void
	 */
	public function testIdentity(): void {
		$node = $this->node();

		$this->assertSame(expected: 'dossiq.writeObject', actual: $node->getId());
		$this->assertSame(expected: '[Write an object from the case]', actual: $node->getDisplayName());
		$this->assertSame(
			expected: '[Create, update or upsert an object in a register from the case; the case\'s answers are available as answers.<name>.]',
			actual: $node->getDescription()
		);
	}//end testIdentity()

	/**
	 * Register, schema and operation are each required.
	 *
	 * @return void
	 */
	public function testRegisterSchemaAndOperationAreRequired(): void {
		$node = $this->node();
		$full = ['register' => 'dossiq', 'schema' => 'permit', 'operation' => 'upsert'];
		$node->validateConfig(config: $full);

		$refused = [];
		foreach (array_keys($full) as $key) {
			try {
				$node->validateConfig(config: ([$key => ' '] + $full));
			} catch (UnexpectedValueException $e) {
				$refused[] = $e->getMessage();
			}
		}

		$this->assertSame(
			expected: [
				'[[Write an object from the case] needs a value for "register".]',
				'[[Write an object from the case] needs a value for "schema".]',
				'[[Write an object from the case] needs a value for "operation".]',
			],
			actual: $refused
		);
	}//end testRegisterSchemaAndOperationAreRequired()
}//end class
