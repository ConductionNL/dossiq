<?php

/**
 * Tests that a committee referral references its advice task.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Objection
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

namespace OCA\Dossiq\Tests\Unit\Service\Objection;

use OCA\Dossiq\Service\Advice\AdviceTaskStore;
use OCA\Dossiq\Service\AdviceDelegationService;
use OCA\Dossiq\Service\Objection\AdvisoryCommitteeService;
use OCA\Dossiq\Service\Audit\RecordEntryTrail;
use OCA\Dossiq\Service\Objection\PanelIndependenceChecker;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A referral to the committee writes its advice task and holds its uuid (advice-onto-task 4.4).
 *
 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-objections-awb-record-stays-on-dossiq-req-adv-task-02
 */
#[CoversClass(\OCA\Dossiq\Service\Objection\AdvisoryCommitteeService::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\InternalWriteMarker::class)]
#[UsesClass(\OCA\Dossiq\Service\Advice\AdviceTransitionGuards::class)]
#[UsesClass(\OCA\Dossiq\Service\Advice\AdviceTransitionWriter::class)]
class AdvisoryCommitteeReferralTaskTest extends TestCase {

	/**
	 * The patches the object service received.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $patches = [];

	/**
	 * Refer objection obj-1 to committee com-1 with the given task store and patch behaviour.
	 *
	 * @param AdviceTaskStore|null $tasks      The advice task store, or none.
	 * @param bool                 $patchFails Whether the patch throws.
	 * @param array<int, string>   $warnings   Collects the warnings logged.
	 *
	 * @return array<string, mixed> The referral as answered.
	 */
	private function refer(?AdviceTaskStore $tasks, bool $patchFails = false, array &$warnings = []): array {
		$this->patches = [];
		$patches = &$this->patches;
		$store = new class($patches, $patchFails) {
			/**
			 * @param array<int, mixed> $patches    Collects the patches.
			 * @param bool              $patchFails Whether a patch throws.
			 */
			public function __construct(private array &$patches, private bool $patchFails) {
			}

			/**
			 * A committee that accepts referrals.
			 *
			 * @param string                 $id             The id.
			 * @param ObjectFindOptions|null $options        Unused.
			 * @param bool                   $_rbac          Unused.
			 * @param bool                   $_multitenancy  Unused.
			 *
			 * @return mixed
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): mixed {
				return ['id' => $id, 'active' => true];
			}

			/**
			 * The saved request, as req-1.
			 *
			 * @param array<string, mixed> $object         The request.
			 * @param ObjectSaveOptions    $options        Unused.
			 * @param bool                 $_rbac          Unused.
			 * @param bool                 $_multitenancy  Unused.
			 *
			 * @return mixed
			 */
			public function saveObject(
				array $object,
				ObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): mixed {
				return ['@self' => ['id' => 'req-1']] + $object;
			}

			/**
			 * Records the patch, or throws when told to.
			 *
			 * @param ObjectPatch $patch          The patch.
			 * @param bool        $_rbac          Unused.
			 * @param bool        $_multitenancy  Unused.
			 *
			 * @return mixed
			 */
			public function patchObject(ObjectPatch $patch, bool $_rbac = true, bool $_multitenancy = true): mixed {
				if ($this->patchFails === true) {
					throw new RuntimeException('patch failed');
				}

				$this->patches[] = ['id' => $patch->objectId, 'data' => $patch->data];
				return ['@self' => ['id' => $patch->objectId], 'patched' => $patch->data];
			}
		};

		$config = ['register' => 'reg', 'bac_advice_request_schema' => 'req', 'bezwaaradviescommissie_schema' => 'com'];
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);

		$service = new AdvisoryCommitteeService(
			settingsService: $settings,
			logger: $logger,
			adviceDelegation: $this->createMock(originalClassName: AdviceDelegationService::class),
			auditTrail: $this->createMock(originalClassName: RecordEntryTrail::class),
			independence: $this->createMock(originalClassName: PanelIndependenceChecker::class),
			adviceTasks: $tasks,
		);

		return $service->assignToCommittee(objectionId: 'obj-1', commissieId: 'com-1', payload: ['panel' => ['p1']]);
	}//end refer()

	/**
	 * A task store that answers the given task uuid for the referral it is handed.
	 *
	 * @param string $taskId The uuid to answer.
	 *
	 * @return AdviceTaskStore
	 */
	private function tasks(string $taskId): AdviceTaskStore {
		$tasks = $this->createMock(originalClassName: AdviceTaskStore::class);
		$tasks->expects($this->once())->method('fileObjectionReferral')->willReturnCallback(
			function (array $request, string $rowId) use ($taskId): string {
				$this->assertSame(expected: 'req-1', actual: $rowId);
				$this->assertSame(expected: 'obj-1', actual: $request['bezwaar']);
				$this->assertSame(expected: 'com-1', actual: $request['committee']);
				return $taskId;
			}
		);

		return $tasks;
	}//end tasks()

	/**
	 * With a written task the request is patched to reference it.
	 *
	 * @return void
	 */
	public function testTheReferralReferencesItsTask(): void {
		$answer = $this->refer(tasks: $this->tasks(taskId: 'task-9'));

		$this->assertSame(expected: [['id' => 'req-1', 'data' => ['task' => 'task-9']]], actual: $this->patches);
		$this->assertSame(expected: ['task' => 'task-9'], actual: $answer['patched']);
	}//end testTheReferralReferencesItsTask()

	/**
	 * No task written (the schema store), or no task store at all: the request is left as saved.
	 *
	 * @return void
	 */
	public function testWithoutATaskTheRequestIsLeftAlone(): void {
		$answer = $this->refer(tasks: $this->tasks(taskId: ''));
		$this->assertSame(expected: [], actual: $this->patches);
		$this->assertArrayNotHasKey(key: 'task', array: $answer);

		$answer = $this->refer(tasks: null);
		$this->assertSame(expected: [], actual: $this->patches);
		$this->assertSame(expected: 'assigned', actual: $answer['status']);
	}//end testWithoutATaskTheRequestIsLeftAlone()

	/**
	 * A failed reference is logged and never fails the referral.
	 *
	 * @return void
	 */
	public function testAFailedReferenceDoesNotFailTheReferral(): void {
		$warnings = [];
		$answer = $this->refer(tasks: $this->tasks(taskId: 'task-9'), patchFails: true, warnings: $warnings);

		$this->assertSame(expected: 'assigned', actual: $answer['status']);
		$this->assertCount(expectedCount: 1, haystack: $warnings);
		$this->assertStringContainsString(needle: 'not referenced', haystack: $warnings[0]);
	}//end testAFailedReferenceDoesNotFailTheReferral()
}//end class
