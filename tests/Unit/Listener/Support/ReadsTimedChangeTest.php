<?php

/**
 * ReadsTimedChange — the saved object when a timed field changed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener\Support;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\ReadsTimedChange;
use OCA\Dossiq\Listener\Support\SavedObjectPayload;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;

/**
 * In schema and changed, outside the schema, unchanged, and no object.
 *
 * @covers \OCA\Dossiq\Listener\Support\ReadsTimedChange
 * @uses \OCA\Dossiq\Listener\DeliberationStartGuard
 * @uses \OCA\Dossiq\Listener\Support\SchemaMembership
 */
final class ReadsTimedChangeTest extends TestCase {

	/**
	 * The trait's answer for an event carrying the given objects.
	 *
	 * @param mixed                     $saved     The saved object: an array or an entity.
	 * @param array<string, mixed>|null $previous  The previous object.
	 * @param string                    $schemaKey The configuration key naming the schema.
	 *
	 * @return array<string, mixed>|null
	 */
	private function changeOf(mixed $saved, ?array $previous, string $schemaKey = 'timed_schema'): ?array {
		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnMap([['timed_schema', '', 'timed'], ['unset_schema', '', '']]);
		$event = new class($saved, $previous) extends Event {
			/**
			 * Constructor.
			 *
			 * @param mixed                     $saved    The saved object.
			 * @param array<string, mixed>|null $previous The previous object.
			 */
			public function __construct(private readonly mixed $saved, private readonly ?array $previous) {
				parent::__construct();
			}

			/**
			 * The saved object.
			 *
			 * @return mixed
			 */
			public function getObject(): mixed {
				return $this->saved;
			}

			/**
			 * The previous object.
			 *
			 * @return array<string, mixed>|null
			 */
			public function getOldObject(): ?array {
				return $this->previous;
			}
		};
		$subject = new class($settings) {
			use SavedObjectPayload;
			use ReadsTimedChange {
				timedChange as public;
			}

			private const TIMED_FIELDS = ['deadline'];

			/**
			 * Constructor.
			 *
			 * @param SettingsServiceInterface $settingsService The settings.
			 */
			public function __construct(private readonly SettingsServiceInterface $settingsService) {
			}
		};

		return $subject->timedChange($event, $schemaKey);
	}//end changeOf()

	/**
	 * A changed timed field in the schema answers the saved object.
	 *
	 * @return void
	 */
	public function testAnswersAChangedObjectInTheSchema(): void {
		$saved = ['id' => 'a', 'schema' => 'timed', 'deadline' => '2026-12-01'];

		self::assertSame($saved, $this->changeOf($saved, ['id' => 'a', 'schema' => 'timed', 'deadline' => '2026-11-01']));
		self::assertSame($saved, $this->changeOf($saved, null));
	}//end testAnswersAChangedObjectInTheSchema()

	/**
	 * No object, another schema or an unchanged timed field answers null.
	 *
	 * @return void
	 */
	public function testAnswersNullOtherwise(): void {
		$saved = ['id' => 'a', 'schema' => 'timed', 'deadline' => '2026-12-01'];

		self::assertNull($this->changeOf(null, null));
		self::assertNull($this->changeOf(['id' => 'a', 'schema' => 'other', 'deadline' => 'x'], null));
		self::assertNull($this->changeOf($saved, $saved + ['note' => 'only this moved']));
	}//end testAnswersNullOtherwise()

	/**
	 * A saved entity of another schema is turned away without serialising it.
	 *
	 * @return void
	 */
	public function testEntityOutsideTheSchemaIsNotSerialised(): void {
		$entity = $this->entity(schema: 'other', data: ['id' => 'a', 'deadline' => '2026-12-01']);

		self::assertNull(actual: $this->changeOf(saved: $entity, previous: null));
		self::assertSame(expected: 0, actual: $entity->serialised);
	}//end testEntityOutsideTheSchemaIsNotSerialised()

	/**
	 * An unconfigured schema answers null without serialising the entity.
	 *
	 * @return void
	 */
	public function testUnconfiguredSchemaIsNotSerialised(): void {
		$entity = $this->entity(schema: 'timed', data: ['id' => 'a', 'deadline' => '2026-12-01']);

		self::assertNull(actual: $this->changeOf(saved: $entity, previous: null, schemaKey: 'unset_schema'));
		self::assertSame(expected: 0, actual: $entity->serialised);
	}//end testUnconfiguredSchemaIsNotSerialised()

	/**
	 * A saved entity of the schema is still read and answered as before.
	 *
	 * @return void
	 */
	public function testEntityInTheSchemaIsStillAnswered(): void {
		$entity = $this->entity(schema: 'timed', data: ['id' => 'a', 'deadline' => '2026-12-01']);

		$saved = $this->changeOf(saved: $entity, previous: ['id' => 'a', '@self' => ['schema' => 'timed'], 'deadline' => '2026-11-01']);

		self::assertSame(expected: '2026-12-01', actual: $saved['deadline'] ?? null);
		self::assertSame(expected: 1, actual: $entity->serialised);
	}//end testEntityInTheSchemaIsStillAnswered()

	/**
	 * An entity whose schema is a URL ending in the configured one passes the early check.
	 *
	 * @return void
	 */
	public function testEntityWithASchemaUrlIsStillAnswered(): void {
		$entity = $this->entity(schema: 'https://example.org/schemas/timed', data: ['id' => 'a', 'deadline' => '2026-12-01']);

		self::assertNotNull(actual: $this->changeOf(saved: $entity, previous: null));
	}//end testEntityWithASchemaUrlIsStillAnswered()

	/**
	 * A serialisable entity that counts how often it is serialised.
	 *
	 * @param string               $schema The entity's schema.
	 * @param array<string, mixed> $data   Its object data.
	 *
	 * @return object
	 */
	private function entity(string $schema, array $data): object {
		return new class($schema, $data) implements \JsonSerializable {
			/**
			 * How often jsonSerialize ran.
			 *
			 * @var integer
			 */
			public int $serialised = 0;

			/**
			 * Constructor.
			 *
			 * @param string               $schema The schema.
			 * @param array<string, mixed> $data   The data.
			 */
			public function __construct(private readonly string $schema, private readonly array $data) {
			}

			/**
			 * The schema.
			 *
			 * @return string|null
			 */
			public function getSchema(): ?string {
				return $this->schema;
			}

			/**
			 * The object with its @self.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				$this->serialised++;
				return $this->data + ['@self' => ['schema' => $this->schema]];
			}
		};
	}//end entity()
}//end class
