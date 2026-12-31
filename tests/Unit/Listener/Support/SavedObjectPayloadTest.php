<?php

/**
 * Tests for reading a saved object's array off an event value.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener\Support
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

namespace OCA\Dossiq\Tests\Unit\Listener\Support;

use JsonSerializable;
use OCA\Dossiq\Listener\Support\SavedObjectPayload;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An array or a serialisable entity becomes the object's array with a top-level id; anything else is nothing.
 *
 * @spec openspec/specs/termijnbewaking-op-engine-timers/spec.md
 */
#[CoversTrait(\OCA\Dossiq\Listener\Support\SavedObjectPayload::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SchemaMembership::class)]
class SavedObjectPayloadTest extends TestCase {

	/**
	 * A host for the trait.
	 *
	 * @return object
	 */
	private function host(): object {
		return new class {
			use SavedObjectPayload;

			/**
			 * The object array of an entity.
			 *
			 * @param mixed $entity The entity.
			 *
			 * @return array<string, mixed>|null
			 */
			public function arrayOf(mixed $entity): ?array {
				return $this->objectArray(entity: $entity);
			}//end arrayOf()

			/**
			 * Whether the event's saved object is certainly outside the schema.
			 *
			 * @param Event  $event      The event.
			 * @param string $configured The configured schema.
			 *
			 * @return bool
			 */
			public function outside(Event $event, string $configured): bool {
				return $this->savedOutsideSchema(event: $event, configured: $configured);
			}//end outside()
		};
	}//end host()

	/**
	 * A serialisable entity.
	 *
	 * @param mixed $data What it serialises to.
	 *
	 * @return JsonSerializable
	 */
	private function entity(mixed $data): JsonSerializable {
		return new class ($data) implements JsonSerializable {
			/**
			 * Constructor.
			 *
			 * @param mixed $data What it serialises to.
			 */
			public function __construct(private readonly mixed $data) {
			}

			/**
			 * Serialise.
			 *
			 * @return mixed
			 */
			public function jsonSerialize(): mixed {
				return $this->data;
			}
		};
	}//end entity()

	/**
	 * Every shape answers as it always did.
	 *
	 * @return void
	 */
	public function testEveryShapeBecomesItsArrayOrNothing(): void {
		$host = $this->host();

		$this->assertSame(['a' => 1, 'id' => ''], $host->arrayOf(['a' => 1]));
		$this->assertSame(['id' => 'x-1'], $host->arrayOf(['id' => 'x-1']));
		$this->assertSame(['@self' => ['id' => 's-1'], 'id' => 's-1'], $host->arrayOf(['@self' => ['id' => 's-1']]));
		$this->assertSame(['id' => '7', '@self' => ['id' => 's-1']], $host->arrayOf(['id' => 7, '@self' => ['id' => 's-1']]));
		$this->assertSame(['b' => 2, 'id' => 'e-1'], $host->arrayOf($this->entity(['b' => 2, 'id' => 'e-1'])));
		$this->assertNull($host->arrayOf($this->entity('not an array')));
		$this->assertNull($host->arrayOf(new \stdClass()));
		$this->assertNull($host->arrayOf('a string'));
		$this->assertNull($host->arrayOf(null));
	}//end testEveryShapeBecomesItsArrayOrNothing()

	/**
	 * An event carrying the given saved object.
	 *
	 * @param mixed $object What getObject() answers.
	 *
	 * @return Event
	 */
	private function savedEvent(mixed $object): Event {
		return new class ($object) extends Event {
			/**
			 * @param mixed $object The saved object.
			 */
			public function __construct(private readonly mixed $object) {
				parent::__construct();
			}

			/**
			 * The saved object.
			 *
			 * @return mixed
			 */
			public function getObject(): mixed {
				return $this->object;
			}
		};
	}//end savedEvent()

	/**
	 * An entity naming its schema.
	 *
	 * @param mixed $schema What getSchema() answers.
	 *
	 * @return object
	 */
	private function schemaEntity(mixed $schema): object {
		return new class ($schema) {
			/**
			 * @param mixed $schema The schema.
			 */
			public function __construct(private readonly mixed $schema) {
			}

			/**
			 * The schema.
			 *
			 * @return mixed
			 */
			public function getSchema(): mixed {
				return $this->schema;
			}
		};
	}//end schemaEntity()

	/**
	 * Only an entity whose string schema differs from a configured one is certainly outside it.
	 *
	 * @return void
	 */
	public function testSavedOutsideSchemaAnswersOnlyWhenTheEntityCanTell(): void {
		$host = $this->host();

		$this->assertTrue($host->outside($this->savedEvent($this->schemaEntity('60')), ''), 'no configured schema: every object is outside it');
		$this->assertFalse($host->outside($this->savedEvent(new \stdClass()), '60'), 'an entity without getSchema cannot tell');
		$this->assertFalse($host->outside($this->savedEvent(['schema' => '61']), '60'), 'an array payload cannot tell');
		$this->assertFalse($host->outside($this->savedEvent($this->schemaEntity(61)), '60'), 'a non-string schema cannot tell');
		$this->assertFalse($host->outside($this->savedEvent($this->schemaEntity('60')), '60'));
		$this->assertTrue($host->outside($this->savedEvent($this->schemaEntity('61')), '60'));
	}//end testSavedOutsideSchemaAnswersOnlyWhenTheEntityCanTell()
}//end class
