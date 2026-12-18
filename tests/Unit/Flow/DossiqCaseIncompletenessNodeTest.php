<?php

/**
 * The incompleteness node records the action's fields on the case, and the
 * case schema declares record-incompleteness on it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Flow;

use OCA\Dossiq\Flow\DossiqCaseIncompletenessNode;
use OCA\Dossiq\Service\Lifecycle\CaseIncompleteness;
use OCA\Dossiq\Tests\Unit\Fixtures\ShippedRegisterSchema;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

class DossiqCaseIncompletenessNodeTest extends TestCase {

	/**
	 * The node passes the inputs' fields to CaseIncompleteness and puts the answer on the item.
	 *
	 * @return void
	 */
	public function testItRecordsTheInputsFields(): void {
		$incompleteness = $this->createMock(originalClassName: CaseIncompleteness::class);
		$incompleteness->expects($this->once())->method('record')
			->with('case-1', ['bsn', 'adres'])
			->willReturn(['incomplete' => true]);
		$node = new DossiqCaseIncompletenessNode(
			incompleteness: $incompleteness,
			l10n: $this->createMock(originalClassName: IL10N::class),
			urls: $this->createMock(originalClassName: IURLGenerator::class),
		);

		$out = $node->execute(
			call: new FlowNodeCall(items: [['json' => ['id' => 'case-1']]], config: [], context: ['inputs' => ['fields' => ['bsn', 'adres']]])
		);

		$this->assertSame(expected: ['incomplete' => true], actual: $out[0]['json']['incompleteness']);
	}//end testItRecordsTheInputsFields()

	/**
	 * The case declares record-incompleteness, run by the node, for the handler only.
	 *
	 * @return void
	 */
	public function testTheCaseDeclaresRecordIncompleteness(): void {
		$schema = ShippedRegisterSchema::schema(slug: 'case');
		$action = $schema['configuration']['x-openregister-action']['record-incompleteness'];

		$this->assertSame(expected: 'dossiq.case-incompleteness', actual: $action['steps'][0]['type']);
		$this->assertSame(expected: 'array', actual: $action['inputs']['properties']['fields']['type']);
		$this->assertSame(expected: $schema['authorization']['handle'], actual: $schema['authorization']['record-incompleteness']);
	}//end testTheCaseDeclaresRecordIncompleteness()
}//end class
