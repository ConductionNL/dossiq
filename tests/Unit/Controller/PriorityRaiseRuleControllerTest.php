<?php

/**
 * PriorityRaiseRuleController tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/case-priority/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\PriorityRaiseRuleController;
use OCA\Dossiq\Kernel\Contracts\CasePriorityServiceInterface;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * The term-raise rule in words.
 */
class PriorityRaiseRuleControllerTest extends TestCase {

	/**
	 * A controller over a given declaration, with an identity translator.
	 *
	 * @param array<string, mixed> $rule The declaration the service answers.
	 *
	 * @return PriorityRaiseRuleController The controller.
	 */
	private function controller(array $rule): PriorityRaiseRuleController {
		$priority = $this->createMock(CasePriorityServiceInterface::class);
		$priority->method('termRaiseRule')->willReturn($rule);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));
		$l10n->method('n')->willReturnCallback(
			static fn (string $one, string $many, int $count): string => str_replace('%n', (string)$count, $count === 1 ? $one : $many)
		);

		return new PriorityRaiseRuleController('dossiq', $this->createMock(IRequest::class), $priority, $l10n);
	}//end controller()

	/**
	 * The shipped shape: two days out lifts to at least high, the day itself to urgent.
	 *
	 * @return void
	 */
	public function testWordsEachThresholdFurthestFirst(): void {
		$data = $this->controller(
			[
				'id'         => 'case-priority-term-raise',
				'thresholds' => [
					['daysToTerm' => 0, 'minimumPriority' => 'urgent'],
					['daysToTerm' => 2, 'minimumPriority' => 'high'],
				],
			]
		)->index()->getData();

		$this->assertSame('case-priority-term-raise', $data['id']);
		$this->assertFalse($data['empty']);
		$this->assertSame(
			[
				['label' => 'Within 2 days before the statutory term', 'value' => 'at least High'],
				['label' => 'On the day of the term', 'value' => 'Urgent'],
			],
			$data['rows']
		);
	}//end testWordsEachThresholdFurthestFirst()

	/**
	 * The priorities in queue order, highest first, with where they sort and their colour.
	 *
	 * @return void
	 */
	public function testListsThePrioritiesInQueueOrder(): void {
		$data = $this->controller(rule: [])->index()->getData();

		$this->assertSame(
			expected: [
				['label' => 'Urgent', 'value' => 'Top of the queue, red'],
				['label' => 'High', 'value' => 'Then, orange'],
				['label' => 'Normal', 'value' => 'Then, blue'],
				['label' => 'Low', 'value' => 'Bottom of the queue, grey'],
			],
			actual: $data['levels']
		);
	}//end testListsThePrioritiesInQueueOrder()

	/**
	 * A threshold with an unknown priority or no day is left out; none left is empty.
	 *
	 * @return void
	 */
	public function testSkipsUnusableThresholds(): void {
		$data = $this->controller(
			[
				'thresholds' => [
					['daysToTerm' => 1, 'minimumPriority' => 'critical'],
					['minimumPriority' => 'high'],
					'not a threshold',
				],
			]
		)->index()->getData();

		$this->assertSame([], $data['rows']);
		$this->assertTrue($data['empty']);
	}//end testSkipsUnusableThresholds()

	/**
	 * An unreadable declaration reads as no rule.
	 *
	 * @return void
	 */
	public function testUnreadableRuleIsEmpty(): void {
		$data = $this->controller([])->index()->getData();

		$this->assertSame('', $data['id']);
		$this->assertTrue($data['empty']);
	}//end testUnreadableRuleIsEmpty()
}//end class
