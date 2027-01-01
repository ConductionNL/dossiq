<?php

/**
 * Publishing a workflow definition activates it and retires the previous active version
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
 * What publishing a draft writes: the draft goes live and the previous active version is deprecated.
 */
#[CoversClass(\OCA\Dossiq\Service\WorkflowDefinitionService::class)]
#[UsesClass(\OCA\Dossiq\Service\Workflow\DefinitionLifecycleRows::class)]
#[UsesClass(\OCA\Dossiq\Service\Workflow\WorkflowJsonProperty::class)]
class WorkflowPublishWritesTest extends TestCase {

	/**
	 * Publishing a draft makes it published, active and no longer a draft, and deprecates the active version before it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zaaktype-versioning/spec.md
	 */
	public function testPublishingActivatesTheDraftAndDeprecatesThePreviousActiveVersion(): void {
		$draft    = ['id' => 'wf-3', 'caseType' => 'omgevingsvergunning', 'version' => 3, 'isDraft' => true, 'isActive' => false];
		$draft   += ['transitions' => '[]'];
		$previous = ['id' => 'wf-2', 'caseType' => 'omgevingsvergunning', 'version' => 2, 'isDraft' => false, 'isActive' => true];
		$previous += ['lifecycleStatus' => 'published'];

		$saves      = [];
		$repository = $this->createMock(type: WorkflowDefinitionRepository::class);
		$repository->method('isConfiguredFor')->willReturn(true);
		$repository->method('findById')->willReturn($draft);
		$repository->method('listVersionsForCaseType')->willReturn([$previous]);
		$repository->method('save')->willReturnCallback(
			static function (array $payload, ?string $uuid = null) use (&$saves): array {
				$saves[(string)$uuid] = $payload;
				return $payload + ['id' => $uuid];
			}
		);
		$repository->expects($this->once())->method('pinWorkflowDefinition')->with('omgevingsvergunning', 'wf-3');

		$guard = $this->createMock(type: WorkflowLifecycleGuard::class);
		$guard->method('isPublishableDraft')->willReturn(true);
		$guard->method('variantOf')->willReturn('default');
		$guard->method('statusOf')->willReturn('published');
		$guard->method('defaultAmong')->willReturn($previous);
		$guard->method('defaultDefinitionIdFor')->willReturn('');

		$stamper = $this->createMock(type: TransitionAuthorizationStamper::class);
		$stamper->method('stamp')->willReturn([]);

		$service = new WorkflowDefinitionService(
			repository: $repository,
			guard: $guard,
			stamper: $stamper,
			json: new WorkflowJsonProperty(),
			logger: $this->createMock(type: LoggerInterface::class),
		);

		$result = $service->publish('wf-3');

		self::assertNotNull(actual: $result);
		$live = $saves['wf-3'];
		self::assertSame(expected: ['published', true, false], actual: [$live['lifecycleStatus'], $live['isActive'], $live['isDraft']]);
		self::assertSame(expected: ['deprecated', false], actual: [$saves['wf-2']['lifecycleStatus'], $saves['wf-2']['isActive']]);
	}//end testPublishingActivatesTheDraftAndDeprecatesThePreviousActiveVersion()
}//end class
