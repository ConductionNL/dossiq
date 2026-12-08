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
		],
		'ct-2' => [
			['id' => 's-9', 'name' => 'Ontvangen', 'caseType' => 'ct-2'],
		],
	];

	/**
	 * Build the listener over a fixed store of statuses.
	 *
	 * @param bool $broken Whether reading the statuses fails.
	 *
	 * @return StatusTypeUniqueNameListener The listener.
	 */
	private function listener(bool $broken = false): StatusTypeUniqueNameListener {
		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => $key === 'status_type_schema' ? 'status-type-schema-id' : ''
		);

		$store = $this->createMock(CaseTypeStore::class);
		if ($broken === true) {
			$store->method('rowsOfType')->willThrowException(new RuntimeException('store down'));
		} else {
			$store->method('rowsOfType')->willReturnCallback(
				static fn (string $schemaKey, string $caseTypeId): array => self::STORED[$caseTypeId] ?? []
			);
		}

		$store->method('rowId')->willReturnCallback(static fn (array $row): string => (string)($row['id'] ?? ''));
		$store->method('referenceId')->willReturnCallback(static fn (mixed $value): string => is_string($value) === true ? trim($value) : '');

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		return new StatusTypeUniqueNameListener($settings, $store, $l10n, $this->createMock(LoggerInterface::class));
	}//end listener()

	/**
	 * A status entity as the object API would write it.
	 *
	 * @param string               $uuid     The status id.
	 * @param array<string, mixed> $payload  Its fields.
	 * @param string               $schemaId Its schema.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function entity(string $uuid, array $payload, string $schemaId = 'status-type-schema-id'): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject($payload);
		$entity->setSchema($schemaId);
		$entity->setUuid($uuid);

		return $entity;
	}//end entity()

	/**
	 * Adding a status with a name the case type has is refused, in any case.
	 *
	 * @return void
	 */
	public function testANewStatusWithANameTheCaseTypeHasIsRefused(): void {
		$event = new ObjectCreatingEvent($this->entity('new', ['name' => ' ontvangen ', 'caseType' => 'ct-1']));
		$this->listener()->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$errors = $event->getErrors();
		$this->assertSame([StatusTypeUniqueNameListener::ERROR_CODE], $errors['codes']);
		$this->assertSame(['message'], array_keys(array_filter($errors, 'is_string')));
		$this->assertSame('This case type already has a status called ontvangen; choose another name.', $errors['message']);
	}//end testANewStatusWithANameTheCaseTypeHasIsRefused()

	/**
	 * A translatable name clashes on its text.
	 *
	 * @return void
	 */
	public function testATranslatableNameClashesOnItsText(): void {
		$event = new ObjectCreatingEvent($this->entity('new', ['name' => ['nl' => 'In behandeling'], 'caseType' => 'ct-1']));
		$this->listener()->handle($event);

		$this->assertTrue($event->isPropagationStopped());
	}//end testATranslatableNameClashesOnItsText()

	/**
	 * Renaming a status to a sibling's name is refused.
	 *
	 * @return void
	 */
	public function testRenamingAStatusToASiblingsNameIsRefused(): void {
		$event = new ObjectUpdatingEvent(
			$this->entity('s-2', ['name' => 'Ontvangen', 'caseType' => 'ct-1']),
			$this->entity('s-2', self::STORED['ct-1'][1])
		);
		$this->listener()->handle($event);

		$this->assertTrue($event->isPropagationStopped());
	}//end testRenamingAStatusToASiblingsNameIsRefused()

	/**
	 * The same name on another case type, a new name, and the status's own
	 * row all save.
	 *
	 * @return void
	 */
	public function testOtherCaseTypesNewNamesAndItselfSave(): void {
		$cases = [
			new ObjectCreatingEvent($this->entity('new', ['name' => 'Ontvangen', 'caseType' => 'ct-3'])),
			new ObjectCreatingEvent($this->entity('new', ['name' => 'Besluit', 'caseType' => 'ct-1'])),
			new ObjectUpdatingEvent(
				$this->entity('s-1', ['name' => 'Ontvangen', 'caseType' => 'ct-1', 'colour' => 'red']),
				$this->entity('s-9-old', ['name' => 'Iets anders', 'caseType' => 'ct-1'])
			),
		];
		foreach ($cases as $event) {
			$this->listener()->handle($event);
			$this->assertFalse($event->isPropagationStopped());
			$this->assertSame([], $event->getErrors());
		}
	}//end testOtherCaseTypesNewNamesAndItselfSave()

	/**
	 * An update that keeps a stored duplicate name (a reorder) still saves.
	 *
	 * @return void
	 */
	public function testAnUpdateThatKeepsTheStoredNameSaves(): void {
		$event = new ObjectUpdatingEvent(
			$this->entity('s-dup', ['name' => 'Ontvangen', 'caseType' => 'ct-1', 'order' => 4]),
			$this->entity('s-dup', ['name' => 'Ontvangen', 'caseType' => 'ct-1', 'order' => 3])
		);
		$this->listener()->handle($event);

		$this->assertFalse($event->isPropagationStopped());
	}//end testAnUpdateThatKeepsTheStoredNameSaves()

	/**
	 * Other schemas, and a store that cannot be read, never block a save.
	 *
	 * @return void
	 */
	public function testOtherSchemasAndAnUnreadableStoreNeverBlock(): void {
		$other = new ObjectCreatingEvent($this->entity('x', ['name' => 'Ontvangen', 'caseType' => 'ct-1'], 'case-schema-id'));
		$this->listener()->handle($other);
		$this->assertFalse($other->isPropagationStopped());

		$broken = new ObjectCreatingEvent($this->entity('new', ['name' => 'Ontvangen', 'caseType' => 'ct-1']));
		$this->listener(broken: true)->handle($broken);
		$this->assertFalse($broken->isPropagationStopped());
	}//end testOtherSchemasAndAnUnreadableStoreNeverBlock()
}//end class
