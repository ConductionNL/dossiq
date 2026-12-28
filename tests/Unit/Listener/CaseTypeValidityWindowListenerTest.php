<?php

/**
 * Unit tests for CaseTypeValidityWindowListener (case-types CT-14f).
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-types/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\CaseTypeValidityWindowListener;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A case type whose validity ends before it starts is not saved.
 */
#[CoversClass(\OCA\Dossiq\Listener\CaseTypeValidityWindowListener::class)]
#[UsesClass(\OCA\Dossiq\Listener\CaseTypeSchema::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\PreSaveCheck::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SchemaMembership::class)]
class CaseTypeValidityWindowListenerTest extends TestCase {

	/**
	 * The listener, with the case type schema configured.
	 *
	 * @return CaseTypeValidityWindowListener
	 */
	private function listener(): CaseTypeValidityWindowListener {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => match ($key) {
				'register' => 'dossiq',
				'case_type_schema' => 'case-type-schema-id',
				default => $default,
			}
		);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);

		return new CaseTypeValidityWindowListener($settings, $l10n, $this->createMock(LoggerInterface::class));
	}//end listener()

	/**
	 * An object of the given schema.
	 *
	 * @param array<string, mixed> $payload  Its fields.
	 * @param string               $schemaId Its schema.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $payload, string $schemaId = 'case-type-schema-id'): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject($payload);
		$entity->setSchema($schemaId);
		$entity->setUuid('ct-1');

		return $entity;
	}//end entity()

	/**
	 * Create an object with the given window and return the event.
	 *
	 * @param array<string, mixed> $window   The validity fields.
	 * @param string               $schemaId Its schema.
	 *
	 * @return ObjectCreatingEvent
	 */
	private function create(array $window, string $schemaId = 'case-type-schema-id'): ObjectCreatingEvent {
		$event = new ObjectCreatingEvent($this->entity(['title' => 'Omgevingsvergunning'] + $window, $schemaId));
		$this->listener()->handle($event);

		return $event;
	}//end create()

	/**
	 * The scenario: valid from 1 January 2026, until 31 December 2025.
	 *
	 * @return void
	 */
	public function testAnEndBeforeTheStartIsRefusedWithTheSentence(): void {
		$event = $this->create(['validFrom' => '2026-01-01', 'validUntil' => '2025-12-31']);

		$this->assertTrue($event->isPropagationStopped(), 'the save must be stopped');
		$errors = $event->getErrors();
		$this->assertSame("'Valid until' must be after 'Valid from'", $errors['message']);
		$this->assertSame([CaseTypeValidityWindowListener::ERROR_CODE], $errors['codes']);
		$this->assertSame(['message'], array_keys(array_filter($errors, 'is_string')), 'only the message is printed');
	}//end testAnEndBeforeTheStartIsRefusedWithTheSentence()

	/**
	 * An update that moves the end before the start is refused too.
	 *
	 * @return void
	 */
	public function testAnUpdateIsCheckedAsWell(): void {
		$event = new ObjectUpdatingEvent(
			$this->entity(['validFrom' => '2026-01-01T00:00:00+00:00', 'validUntil' => '2025-06-30T00:00:00+00:00']),
			$this->entity(['validFrom' => '2026-01-01', 'validUntil' => '2027-12-31'])
		);
		$this->listener()->handle($event);

		$this->assertTrue($event->isPropagationStopped());
	}//end testAnUpdateIsCheckedAsWell()

	/**
	 * A later end, the same day, or no end is saved.
	 *
	 * @return void
	 */
	public function testAWindowThatEndsOnOrAfterItsStartIsSaved(): void {
		foreach ([
			['validFrom' => '2026-01-01', 'validUntil' => '2027-12-31'],
			['validFrom' => '2026-01-01', 'validUntil' => '2026-01-01'],
			['validFrom' => '2026-01-01'],
			['validUntil' => '2025-12-31'],
			['validFrom' => '2026-01-01', 'validUntil' => ''],
			['validFrom' => '2026-01-01', 'validUntil' => null],
		] as $window) {
			$event = $this->create($window);
			$this->assertFalse($event->isPropagationStopped(), json_encode($window));
			$this->assertSame([], $event->getErrors());
		}
	}//end testAWindowThatEndsOnOrAfterItsStartIsSaved()

	/**
	 * Another schema with the same field names is left alone.
	 *
	 * @return void
	 */
	public function testAnotherSchemaIsNotChecked(): void {
		$event = $this->create(['validFrom' => '2026-01-01', 'validUntil' => '2025-12-31'], 'deadline-definition-schema-id');

		$this->assertFalse($event->isPropagationStopped());
	}//end testAnotherSchemaIsNotChecked()
}//end class
