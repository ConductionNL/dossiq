<?php

/**
 * Tests for CaseTypeIdentifierListener.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\CaseTypeIdentifierListener;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A new case type without an identifier gets one from its title (CT-01a).
 */
#[CoversClass(\OCA\Dossiq\Listener\CaseTypeIdentifierListener::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\PreSaveCheck::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SchemaMembership::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
class CaseTypeIdentifierListenerTest extends TestCase {

	/**
	 * The listener over a register holding these identifiers.
	 *
	 * @param array<int, string> $taken  Identifiers case types already carry.
	 * @param bool               $broken Whether the lookup throws.
	 *
	 * @return CaseTypeIdentifierListener The listener.
	 */
	private function listener(array $taken = [], bool $broken = false): CaseTypeIdentifierListener {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnMap([['case_type_schema', 'case-type-schema-id']]);

		$store = $this->createMock(originalClassName: CaseTypeStore::class);
		$store->method('versionsWithIdentifier')->willReturnCallback(
			static function (string $identifier) use ($taken, $broken): array {
				if ($broken === true) {
					throw new RuntimeException(message: 'store down');
				}

				// A search that ignored the filter answers everything; the
				// listener must compare on the row.
				return array_map(static fn (string $id): array => ['identifier' => $id], $taken);
			}
		);

		return new CaseTypeIdentifierListener(
			settingsService: $settings,
			store: $store,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end listener()

	/**
	 * A case type entity.
	 *
	 * @param array<string, mixed> $payload  Its fields.
	 * @param string               $schemaId Its schema.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function entity(array $payload, string $schemaId = 'case-type-schema-id'): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject($payload);
		$entity->setSchema($schemaId);
		$entity->setUuid('new');

		return $entity;
	}//end entity()

	/**
	 * @return void
	 */
	public function testANewCaseTypeWithoutAnIdentifierGetsOneFromItsTitle(): void {
		$event = new ObjectCreatingEvent(object: $this->entity(payload: ['title' => 'Omgevingsvergunning (bouwen & slopen)']));

		$this->listener()->handle($event);

		$this->assertSame(expected: 'omgevingsvergunning-bouwen-slopen', actual: $event->getModifiedData()['identifier']);
	}//end testANewCaseTypeWithoutAnIdentifierGetsOneFromItsTitle()

	/**
	 * @return void
	 */
	public function testATakenIdentifierGetsTheNextNumber(): void {
		$event = new ObjectCreatingEvent(object: $this->entity(payload: ['title' => 'Klacht']));

		$this->listener(taken: ['klacht', 'klacht-2'])->handle($event);

		$this->assertSame(expected: 'klacht-3', actual: $event->getModifiedData()['identifier']);
	}//end testATakenIdentifierGetsTheNextNumber()

	/**
	 * @return void
	 */
	public function testATranslatedTitleAndAccentsMakeAPlainSlug(): void {
		$event = new ObjectCreatingEvent(object: $this->entity(payload: ['title' => ['nl' => 'Bezwaar café', 'en' => 'Objection']]));

		$this->listener()->handle($event);

		$this->assertSame(expected: 'bezwaar-cafe', actual: $event->getModifiedData()['identifier']);
	}//end testATranslatedTitleAndAccentsMakeAPlainSlug()

	/**
	 * @return void
	 */
	public function testAGivenIdentifierIsKept(): void {
		$event = new ObjectCreatingEvent(object: $this->entity(payload: ['title' => 'Klacht', 'identifier' => 'klacht-v2']));

		$this->listener()->handle($event);

		$this->assertArrayNotHasKey(key: 'identifier', array: $event->getModifiedData());
	}//end testAGivenIdentifierIsKept()

	/**
	 * @return void
	 */
	public function testAnUpdateIsLeftAlone(): void {
		$event = new ObjectUpdatingEvent(
			newObject: $this->entity(payload: ['title' => 'Klacht']),
			oldObject: $this->entity(payload: ['title' => 'Klacht'])
		);

		$this->listener()->handle($event);

		$this->assertArrayNotHasKey(key: 'identifier', array: $event->getModifiedData());
	}//end testAnUpdateIsLeftAlone()

	/**
	 * @return void
	 */
	public function testAnotherSchemaIsLeftAlone(): void {
		$event = new ObjectCreatingEvent(object: $this->entity(payload: ['title' => 'Ontvangen'], schemaId: 'status-type-schema-id'));

		$this->listener()->handle($event);

		$this->assertArrayNotHasKey(key: 'identifier', array: $event->getModifiedData());
	}//end testAnotherSchemaIsLeftAlone()

	/**
	 * @return void
	 */
	public function testAnUnreadableRegisterGivesARandomSuffix(): void {
		$event = new ObjectCreatingEvent(object: $this->entity(payload: ['title' => 'Klacht']));

		$this->listener(broken: true)->handle($event);

		$this->assertMatchesRegularExpression(pattern: '/^klacht-[0-9a-f]{8}$/', string: $event->getModifiedData()['identifier']);
	}//end testAnUnreadableRegisterGivesARandomSuffix()

	/**
	 * @return void
	 */
	public function testATitleWithoutLettersGivesAGenericSlug(): void {
		$listener = $this->listener();

		$this->assertSame(expected: 'case-type', actual: $listener->slugOf(title: '  ***  '));
	}//end testATitleWithoutLettersGivesAGenericSlug()
}//end class
