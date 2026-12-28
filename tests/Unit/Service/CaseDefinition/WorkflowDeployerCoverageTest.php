<?php

/**
 * WorkflowDeployer unreadable-entry coverage tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseDefinition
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
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDefinition;

use OCA\Dossiq\Service\CaseDefinition\RowTarget;
use OCA\Dossiq\Service\CaseDefinition\WorkflowDeployer;
use OCA\Dossiq\Service\CaseDefinition\WorkflowEntry;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionMethod;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * An archive entry that cannot be read fails the deployment and rolls back what was created.
 *
 * A real ZipArchive never answers false for an entry it lists, so the entries
 * are handed to the deployment step directly.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseDefinition\WorkflowDeployer::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDefinition\RowTarget::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDefinition\WorkflowEntry::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDefinition\TemplateToStore::class)]
class WorkflowDeployerCoverageTest extends TestCase {

	/**
	 * An entry that cannot be read is an error naming it, and the earlier created template is deleted.
	 *
	 * @return void
	 */
	public function testUnreadableEntryFailsAndRollsBack(): void {
		$objects = new class {
			/**
			 * What was done, in order.
			 *
			 * @var array<int, string>
			 */
			public array $calls = [];

			/**
			 * Save.
			 *
			 * @param array<string, mixed> $object        The object.
			 * @param ObjectSaveOptions    $options       The options.
			 * @param boolean              $_rbac         RBAC.
			 * @param boolean              $_multitenancy Multitenancy.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(
				array $object,
				ObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): array {
				$this->calls[] = 'save '.($object['title'] ?? '');
				return ['@self' => ['uuid' => 'uuid-'.($object['title'] ?? '')]];
			}//end saveObject()

			/**
			 * Delete.
			 *
			 * @param ObjectDeletion $deletion        The deletion.
			 * @param boolean        $_rbac           RBAC.
			 * @param boolean        $_multitenancy   Multitenancy.
			 * @param boolean        $_retentionSweep Retention sweep.
			 *
			 * @return boolean
			 */
			public function deleteObject(
				ObjectDeletion $deletion,
				bool $_rbac = true,
				bool $_multitenancy = true,
				bool $_retentionSweep = false
			): bool {
				$this->calls[] = 'delete '.$deletion->uuid;
				return true;
			}//end deleteObject()
		};

		$deployer = new WorkflowDeployer(logger: new NullLogger(), settings: $this->createMock(originalClassName: SettingsService::class));
		$target   = new RowTarget(objectService: $objects, register: 'dossiq', schema: 'workflowTemplate', strategy: 'replace');
		$entries  = [
			'workflows/a.json' => new WorkflowEntry(name: 'workflows/a.json', content: '{"title": "a"}'),
			'workflows/b.json' => new WorkflowEntry(name: 'workflows/b.json', content: false),
		];

		$result = (new ReflectionMethod(objectOrMethod: $deployer, method: 'deployEntries'))->invoke($deployer, $target, $entries);

		$this->assertSame(
			expected: ['status' => 'error', 'message' => "Workflow 'workflows/b.json' could not be read from the archive."],
			actual: $result
		);
		$this->assertSame(expected: ['save a', 'delete uuid-a'], actual: $objects->calls);
	}//end testUnreadableEntryFailsAndRollsBack()
}//end class
