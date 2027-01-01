<?php

/**
 * A workflow step stores its assignee role, checklist and automatic actions
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Workflow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/workflow-definition-engine/spec.md
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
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
 * The stored shape of one step's configuration.
 */
#[CoversClass(\OCA\Dossiq\Service\WorkflowDefinitionService::class)]
#[UsesClass(\OCA\Dossiq\Service\Workflow\DefinitionLifecycleRows::class)]
#[UsesClass(\OCA\Dossiq\Service\Workflow\WorkflowJsonProperty::class)]
class WorkflowStepConfigurationStoredTest extends TestCase {

	/**
	 * A step with an assignee role, a checklist and an automatic action is stored with all three.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/workflow-definition-engine/spec.md
	 */
	public function testAStepKeepsItsAssigneeRoleChecklistAndAutomaticActions(): void {
		$steps = [
			[
				'id'               => 'admissibility',
				'title'            => 'Determine Dispute Admissibility',
				'order'            => 1,
				'assigneeRole'     => 'BezwaarBeoordelaar',
				'checklist'        => ['Assess timeliness', 'Check procedural requirements', 'Assign evaluator'],
				'automaticActions' => [['type' => 'sendEmail', 'template' => 'request-info']],
			],
		];

		$stored     = null;
		$repository = $this->createMock(type: WorkflowDefinitionRepository::class);
		$repository->method('nextVersionFor')->willReturn(1);
		$repository->method('save')->willReturnCallback(
			static function (array $payload) use (&$stored): array {
				$stored = $payload + ['id' => 'wf-2'];
				return $stored;
			}
		);
		$repository->method('findById')->with('wf-2')->willReturnCallback(
			static function () use (&$stored): ?array {
				return $stored;
			}
		);

		$service = new WorkflowDefinitionService(
			repository: $repository,
			guard: $this->createMock(type: WorkflowLifecycleGuard::class),
			stamper: $this->createMock(type: TransitionAuthorizationStamper::class),
			json: new WorkflowJsonProperty(),
			logger: $this->createMock(type: LoggerInterface::class),
		);

		$service->createDraft(['caseType' => 'bezwaar', 'title' => 'Bezwaar', 'steps' => $steps, 'transitions' => []]);
		$read = json_decode((string)$service->getDefinition('wf-2')['steps'], true);

		self::assertSame(expected: $steps, actual: $read);
		self::assertSame(expected: 'BezwaarBeoordelaar', actual: $read[0]['assigneeRole']);
		self::assertCount(expectedCount: 3, haystack: $read[0]['checklist']);
		self::assertSame(expected: 'request-info', actual: $read[0]['automaticActions'][0]['template']);
	}//end testAStepKeepsItsAssigneeRoleChecklistAndAutomaticActions()
}//end class
