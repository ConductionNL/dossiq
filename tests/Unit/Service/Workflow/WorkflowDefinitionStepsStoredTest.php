<?php

/**
 * A workflow definition stores its steps and transitions in order
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Workflow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/workflow-definition-engine/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Workflow;

use OCA\Dossiq\Service\Workflow\TransitionAuthorizationStamper;
use OCA\Dossiq\Service\Workflow\WorkflowDefinitionRepository;
use OCA\Dossiq\Service\Workflow\WorkflowJsonProperty;
use OCA\Dossiq\Service\Workflow\WorkflowLifecycleGuard;
use OCA\Dossiq\Service\WorkflowDefinitionService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The stored shape of a workflow definition's steps and transitions.
 */
#[CoversClass(\OCA\Dossiq\Service\WorkflowDefinitionService::class)]
#[UsesClass(\OCA\Dossiq\Service\Workflow\DefinitionLifecycleRows::class)]
#[UsesClass(\OCA\Dossiq\Service\Workflow\WorkflowJsonProperty::class)]
class WorkflowDefinitionStepsStoredTest extends TestCase {

	/**
	 * A definition with ordered statuses, steps and transitions is stored and read back intact.
	 *
	 * @return void
	 */
	public function testStepsAndTransitionsAreStoredInOrderAndReadBackIntact(): void {
		$steps = [
			['id' => 'received', 'title' => 'Ontvangen', 'order' => 1],
			['id' => 'check', 'title' => 'Check completeness', 'order' => 2],
			['id' => 'review', 'title' => 'Technical review', 'order' => 3],
		];
		$transitions = [
			['from' => 'received', 'to' => 'check'],
			['from' => 'check', 'to' => 'review'],
		];

		$stored = null;
		$repository = $this->createMock(WorkflowDefinitionRepository::class);
		$repository->method('nextVersionFor')->willReturn(1);
		$repository->method('save')->willReturnCallback(
			static function (array $payload) use (&$stored): array {
				$stored = $payload + ['id' => 'wf-1'];
				return $stored;
			}
		);
		$repository->method('findById')->with('wf-1')->willReturnCallback(
			static function () use (&$stored): ?array {
				return $stored;
			}
		);

		$service = new WorkflowDefinitionService(
			repository: $repository,
			guard: $this->createMock(WorkflowLifecycleGuard::class),
			stamper: $this->createMock(TransitionAuthorizationStamper::class),
			json: new WorkflowJsonProperty(),
			logger: $this->createMock(LoggerInterface::class),
		);

		$service->createDraft(
			['caseType' => 'omgevingsvergunning', 'title' => 'Omgevingsvergunning', 'steps' => $steps, 'transitions' => $transitions]
		);
		$read = $service->getDefinition('wf-1');

		self::assertSame($steps, json_decode((string)$read['steps'], true));
		self::assertSame($transitions, json_decode((string)$read['transitions'], true));
		self::assertSame('omgevingsvergunning', $read['caseType']);
	}//end testStepsAndTransitionsAreStoredInOrderAndReadBackIntact()
}//end class
