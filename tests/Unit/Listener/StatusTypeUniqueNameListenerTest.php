<?php

/**
 * StatusTypeUniqueNameListener unit tests.
 *
 * #6409: two statuses of one case type cannot share a name. The same name on
 * another case type, and an update that keeps the stored name, still save.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\StatusTypeUniqueNameListener;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\Dossiq\Listener\StatusTypeUniqueNameListener
 * @uses \OCA\Dossiq\Listener\Support\PreSaveCheck
 * @uses \OCA\Dossiq\Listener\Support\SchemaMembership
 * @uses \OCA\Dossiq\Service\Support\LanguageMapText
 */
class StatusTypeUniqueNameListenerTest extends TestCase {

	/**
	 * The stored statuses per case type.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private const STORED = [
		'ct-1' => [
			['id' => 's-1', 'name' => 'Ontvangen', 'caseType' => 'ct-1'],
			['id' => 's-2', 'name' => ['nl' => 'In behandeling', 'en' => 'In progress'], 'caseType' => 'ct-1'],
			['id' => 's-dup', 'name' => 'Ontvangen', 'caseType' => 'ct-1'],
		],
		'ct-2' => [
			['id' => 's-9', 'name' => 'Ontvangen', 'caseType' => 'ct-2'],
		],
		'ct-4' => [
			['name' => 'Afgerond', 'caseType' => 'ct-4'],
			['id' => 's-7', 'name' => 'Afgerond', 'caseType' => 'ct-4'],
		],
	];

	/**
	 * How often the listener read a case type's statuses.
	 *
	 * @var int
	 */
	private int $reads = 0;

	/**
	 * Build the listener over a fixed store of statuses.
	 *
	 * @param bool $broken Whether reading the statuses fails.
	 *
	 * @return StatusTypeUniqueNameListener The listener.
	 */
	private function listener(bool $broken = false): StatusTypeUniqueNameListener {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnMap([['status_type_schema', 'status-type-schema-id']]);

		$store = $this->createMock(originalClassName: CaseTypeStore::class);
		$store->method('rowsOfType')->willReturnCallback(
			function (string $schemaKey, string $caseTypeId) use ($broken): array {
				$this->reads++;
				if ($broken === true) {
					throw new RuntimeException(message: 'store down: ' . $schemaKey);
				}

				return (self::STORED[$caseTypeId] ?? []);
			}
		);
		$store->method('rowId')->willReturnCallback(static fn (array $row): string => (string)($row['id'] ?? ''));
		$store->method('referenceId')->willReturnCallback(static fn (mixed $value): string => trim((string)$value));

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		return new StatusTypeUniqueNameListener(
			settingsService: $settings,
			store: $store,
			l10n: $l10n,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end listener()

	/**
	 * A status entity as the object API would write it.
	 *
	 * @param string|null          $uuid     The status id, or null for none yet.
	 * @param array<string, mixed> $payload  Its fields.
	 * @param string               $schemaId Its schema.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function entity(?string $uuid, array $payload, string $schemaId = 'status-type-schema-id'): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject($payload);
		$entity->setSchema($schemaId);
		if ($uuid !== null) {
			$entity->setUuid($uuid);
		}

		return $entity;
	}//end entity()

	/**
	 * Adding a status with a name the case type has is refused, in any case.
	 *
	 * @return void
	 */
	public function testANewStatusWithANameTheCaseTypeHasIsRefused(): void {
		$event = new ObjectCreatingEvent(object: $this->entity(uuid: 'new', payload: ['name' => ' ontvangen ', 'caseType' => 'ct-1']));
		$this->listener()->handle($event);

		$this->assertTrue(condition: $event->isPropagationStopped());
		$errors = $event->getErrors();
		$this->assertSame(expected: [StatusTypeUniqueNameListener::ERROR_CODE], actual: $errors['codes']);
		$this->assertSame(expected: ['name' => $errors['message']], actual: $errors['fields']);
		$this->assertSame(expected: ['message'], actual: array_keys(array_filter($errors, 'is_string')));
		$this->assertSame(expected: 'This case type already has a status called ontvangen; choose another name.', actual: $errors['message']);
	}//end testANewStatusWithANameTheCaseTypeHasIsRefused()

	/**
	 * A translatable name clashes on its text.
	 *
	 * @return void
	 */
	public function testATranslatableNameClashesOnItsText(): void {
		$event = new ObjectCreatingEvent(object: $this->entity(uuid: 'new', payload: ['name' => ['nl' => 'In behandeling'], 'caseType' => 'ct-1']));
		$this->listener()->handle($event);

		$this->assertTrue(condition: $event->isPropagationStopped());
	}//end testATranslatableNameClashesOnItsText()

	/**
	 * Renaming a status to a sibling's name is refused.
	 *
	 * @return void
	 */
	public function testRenamingAStatusToASiblingsNameIsRefused(): void {
		$event = new ObjectUpdatingEvent(
			newObject: $this->entity(uuid: 's-2', payload: ['name' => 'Ontvangen', 'caseType' => 'ct-1']),
			oldObject: $this->entity(uuid: 's-2', payload: self::STORED['ct-1'][1])
		);
		$this->listener()->handle($event);

		$this->assertTrue(condition: $event->isPropagationStopped());
	}//end testRenamingAStatusToASiblingsNameIsRefused()

	/**
	 * The same name on another case type, a new name, and the status's own
	 * row all save.
	 *
	 * @return void
	 */
	public function testOtherCaseTypesNewNamesAndItselfSave(): void {
		$cases = [
			new ObjectCreatingEvent(object: $this->entity(uuid: 'new', payload: ['name' => 'Ontvangen', 'caseType' => 'ct-3'])),
			new ObjectCreatingEvent(object: $this->entity(uuid: 'new', payload: ['name' => 'Besluit', 'caseType' => 'ct-1'])),
			new ObjectUpdatingEvent(
				newObject: $this->entity(uuid: 's-1', payload: ['name' => 'Ontvangen', 'caseType' => 'ct-1', 'colour' => 'red']),
				oldObject: $this->entity(uuid: 's-9-old', payload: ['name' => 'Iets anders', 'caseType' => 'ct-1'])
			),
		];
		foreach ($cases as $event) {
			$this->listener()->handle($event);
			$this->assertFalse(condition: $event->isPropagationStopped());
			$this->assertSame(expected: [], actual: $event->getErrors());
		}
	}//end testOtherCaseTypesNewNamesAndItselfSave()

	/**
	 * A rename to a sibling's name is refused even when the event's old object
	 * already carries the new name: the stored row decides (case-types CT-16e).
	 *
	 * @return void
	 */
	public function testARenameIsRefusedWhenTheOldObjectAlreadyHoldsTheNewName(): void {
		$event = new ObjectUpdatingEvent(
			newObject: $this->entity(uuid: 's-2', payload: ['name' => 'ontvangen', 'caseType' => 'ct-1']),
			oldObject: $this->entity(uuid: 's-2', payload: ['name' => 'ontvangen', 'caseType' => 'ct-1'])
		);
		$this->listener()->handle($event);

		$this->assertTrue(condition: $event->isPropagationStopped());
	}//end testARenameIsRefusedWhenTheOldObjectAlreadyHoldsTheNewName()

	/**
	 * An update that keeps a stored duplicate name (a reorder) still saves.
	 *
	 * @return void
	 */
	public function testAnUpdateThatKeepsTheStoredNameSaves(): void {
		$event = new ObjectUpdatingEvent(
			newObject: $this->entity(uuid: 's-dup', payload: ['name' => 'Ontvangen', 'caseType' => 'ct-1', 'order' => 4]),
			oldObject: $this->entity(uuid: 's-dup', payload: ['name' => 'Ontvangen', 'caseType' => 'ct-1', 'order' => 3])
		);
		$this->listener()->handle($event);

		$this->assertFalse(condition: $event->isPropagationStopped());
	}//end testAnUpdateThatKeepsTheStoredNameSaves()

	/**
	 * Other schemas, and a store that cannot be read, never block a save.
	 *
	 * @return void
	 */
	public function testOtherSchemasAndAnUnreadableStoreNeverBlock(): void {
		$case = $this->entity(uuid: 'x', payload: ['name' => 'Ontvangen', 'caseType' => 'ct-1'], schemaId: 'case-schema-id');
		$other = new ObjectCreatingEvent(object: $case);
		$this->listener()->handle($other);
		$this->assertFalse(condition: $other->isPropagationStopped());

		$broken = new ObjectCreatingEvent(object: $this->entity(uuid: 'new', payload: ['name' => 'Ontvangen', 'caseType' => 'ct-1']));
		$this->listener(broken: true)->handle($broken);
		$this->assertFalse(condition: $broken->isPropagationStopped());
	}//end testOtherSchemasAndAnUnreadableStoreNeverBlock()

	/**
	 * A status without a case type or without a name is not checked at all:
	 * the case type's statuses are never read for it.
	 *
	 * @return void
	 */
	public function testAStatusWithoutCaseTypeOrNameIsNotChecked(): void {
		foreach ([['name' => 'Ontvangen'], ['caseType' => 'ct-1'], ['name' => '  ', 'caseType' => 'ct-1']] as $payload) {
			$event = new ObjectCreatingEvent(object: $this->entity(uuid: 'new', payload: $payload));
			$this->listener()->handle($event);
			$this->assertFalse(condition: $event->isPropagationStopped());
		}

		$this->assertSame(expected: 0, actual: $this->reads);
	}//end testAStatusWithoutCaseTypeOrNameIsNotChecked()

	/**
	 * A status that has no id yet never counts as a stored row that keeps its
	 * name, not even when a stored row without an id has that name: the
	 * sibling with the name still refuses it.
	 *
	 * @return void
	 */
	public function testAStatusWithoutAnIdIsNotTakenForAStoredRow(): void {
		$event = new ObjectCreatingEvent(object: $this->entity(uuid: null, payload: ['name' => 'afgerond', 'caseType' => 'ct-4']));
		$this->listener()->handle($event);

		$this->assertSame(expected: 1, actual: $this->reads);
		$this->assertTrue(condition: $event->isPropagationStopped());
	}//end testAStatusWithoutAnIdIsNotTakenForAStoredRow()
}//end class
