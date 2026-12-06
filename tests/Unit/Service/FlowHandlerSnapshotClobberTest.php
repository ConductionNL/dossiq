<?php

/**
 * A flow handler's save must not clobber what another writer stored after the snapshot.
 *
 * THE CLASS UNDER TEST IS A DEFECT CLASS, not one handler. Every flow handler
 * receives the case as a snapshot (the flow item's json, taken when the token
 * reached the step) and used to save that whole snapshot back. `saveObject()`
 * is PUT-semantic, so the save erased everything that landed on the stored case
 * after the snapshot was taken. Measured live on the closure rig (case
 * a53cfc92/dc16d6dd, audits 512→515 and 725→728, same second): the document
 * step wrote `besluitDocument` to storage, and the status step one hop later,
 * holding the older snapshot, full-saved it away again.
 *
 * The field, decision and document handlers that had the same test are gone:
 * OpenRegister's object-write step and Filinq's field write PATCH the stored
 * object, which is this property by construction. So every case-saving
 * handler dossiq still has gets the same test: seed a store, let "another
 * writer" add a field the snapshot does not carry, run the handler with the
 * stale snapshot, and require BOTH the handler's own field and the other
 * writer's field on the stored case afterwards.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Lifecycle\StatusEdgeMover;
use OCA\Dossiq\Service\CaseFieldWriter;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Transitions\SetStatusHandler;
use OCA\Dossiq\Service\Transitions\StatusTypeLookup;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

class FlowHandlerSnapshotClobberTest extends TestCase {

	/**
	 * The stale snapshot every handler is handed.
	 *
	 * It predates the other writer's work, so it carries NO besluitDocument —
	 * exactly the state a flow item holds one step after the document was made.
	 *
	 * @var array<string, mixed>
	 */
	private const SNAPSHOT = [
		'id' => 'case-1',
		'caseType' => 'ct-1',
		'title' => 'Dakkapel Kerkstraat 14',
	];

	/**
	 * What another writer stored AFTER the snapshot was taken.
	 *
	 * @var array<string, mixed>
	 */
	private const LATER_WRITE = [
		'besluitDocument' => 'Besluit op de aanvraag Dakkapel Kerkstraat 14',
	];

	/**
	 * An object service double over one stored case.
	 *
	 * It models the REAL service's write semantics, because a softer fake
	 * cannot fail this suite: `saveObject()` replaces the stored case with the
	 * payload (PUT — an absent property is gone), `patchObject()` merges the
	 * payload onto the stored case (the fleet's PATCH seam), and `find()`
	 * answers the current stored case.
	 *
	 * @param array<string, mixed> $stored The initial stored case.
	 *
	 * @return object The double; read `$double->stored` for the outcome.
	 */
	private function storeWith(array $stored): object {
		return new class($stored) {

			/**
			 * @param array<string, mixed> $stored The stored case.
			 */
			public function __construct(public array $stored) {
			}

			/**
			 * PUT-semantic, like the real one: the payload IS the new row.
			 *
			 * @param array<string, mixed> $object   The full payload.
			 * @param string               $register The register.
			 * @param string               $schema   The schema.
			 *
			 * @return ObjectEntity The saved entity.
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$this->stored = $object;

				return $this->entity();
			}

			/**
			 * PATCH-semantic, like the real one: the payload merges onto the row.
			 *
			 * @param string               $objectId The case id.
			 * @param array<string, mixed> $data     The partial payload.
			 * @param string|null          $register The register.
			 * @param string|null          $schema   The schema.
			 *
			 * @return ObjectEntity The patched entity.
			 */
			public function patchObject(ObjectPatch $patch, bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
				$objectId = $patch->objectId;
				$data = $patch->data;
				$register = $patch->target->register;
				$schema = $patch->target->schema;
				foreach ($data as $field => $value) {
					$this->stored[$field] = $value;
				}

				return $this->entity();
			}

			/**
			 * @param int|string  $id       The case id.
			 * @param array|null  $_extend  Unused.
			 * @param bool        $files    Unused.
			 * @param string|null $register The register.
			 * @param string|null $schema   The schema.
			 *
			 * @return ObjectEntity The stored entity.
			 */
			public function find(int|string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				return $this->entity();
			}

			/**
			 * @return ObjectEntity The stored case as an entity.
			 */
			private function entity(): ObjectEntity {
				$entity = new ObjectEntity();
				$entity->setUuid((string) ($this->stored['id'] ?? 'case-1'));
				$entity->setObject($this->stored);

				return $entity;
			}
		};
	}//end storeWith()

	/**
	 * Settings wired to this object service and the usual register/schema.
	 *
	 * @param object $objectService The object service double.
	 *
	 * @return SettingsService The settings double.
	 */
	private function settingsOver(object $objectService): SettingsService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ($key === 'register') ? 'dossiq' : 'case'
		);

		return $settings;
	}//end settingsOver()

	/**
	 * Both fields must be on the stored case afterwards.
	 *
	 * @param object               $store The object service double.
	 * @param array<string, mixed> $own   The handler's own expected fields.
	 *
	 * @return void
	 */
	private function assertNothingWasClobbered(object $store, array $own): void {
		foreach (self::LATER_WRITE as $field => $value) {
			self::assertSame(
				$value,
				($store->stored[$field] ?? null),
				sprintf(
					'The handler\'s save erased "%s", which another writer stored after the snapshot was taken.',
					$field
				)
			);
		}

		foreach ($own as $field => $value) {
			self::assertSame($value, ($store->stored[$field] ?? null), sprintf('The handler\'s own field "%s" must be stored.', $field));
		}
	}//end assertNothingWasClobbered()

	/**
	 * 🔴 The live defect: setStatus one hop after the document step.
	 */
	public function testSetStatusPreservesAFieldWrittenAfterTheSnapshot(): void {
		$store = $this->storeWith(array_merge(self::SNAPSHOT, self::LATER_WRITE));

		$lookup = $this->createMock(StatusTypeLookup::class);
		$lookup->method('idForName')->willReturn('status-uuid-9');

		// OpenRegister's move along the edge, standing in: like its engine it
		// writes the move's field on the STORED case, never the snapshot.
		$edges = $this->createMock(StatusEdgeMover::class);
		$edges->method('moveTo')->willReturnCallback(
			static function (array $case, string $statusId) use ($store): ?string {
				(new CaseFieldWriter())->write(objectService: $store, register: 'dossiq', schema: 'case', case: $case, changes: ['status' => $statusId]);

				return null;
			}
		);

		$handler = new SetStatusHandler(
			$this->settingsOver($store),
			$lookup,
			$edges,
			new NullLogger()
		);

		$result = $handler->handle(
			actionConfig: ['type' => 'setStatus', 'status' => 'Afgehandeld'],
			case: self::SNAPSHOT,
			transitionContext: []
		);

		self::assertTrue($result->succeeded);
		$this->assertNothingWasClobbered($store, ['status' => 'status-uuid-9']);
	}//end testSetStatusPreservesAFieldWrittenAfterTheSnapshot()
}//end class
