<?php

/**
 * Tests for reading the object a created-object event carries.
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
use OCA\Dossiq\Listener\CaseLegalHoldListener;
use OCA\Dossiq\Listener\CasePhaseTermListener;
use OCA\Dossiq\Listener\CustodyCaseCreatedListener;
use OCA\Dossiq\Listener\PortalMessageTimelineListener;
use OCA\Dossiq\Listener\Support\EventObjectPayload;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every listener reads the event's object the same way: an array as it is, a
 * serialisable entity as its array, anything else as nothing.
 *
 * @spec openspec/specs/bezwaar-hearing/spec.md
 */
#[CoversClass(\OCA\Dossiq\Listener\Support\EventObjectPayload::class)]
#[UsesClass(\OCA\Dossiq\Listener\CaseLegalHoldListener::class)]
#[UsesClass(\OCA\Dossiq\Listener\CustodyCaseCreatedListener::class)]
#[UsesClass(\OCA\Dossiq\Listener\CasePhaseTermListener::class)]
#[UsesClass(\OCA\Dossiq\Listener\PortalMessageTimelineListener::class)]
#[UsesClass(\OCA\Dossiq\Listener\DependentTermListener::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
class EventObjectPayloadTest extends TestCase {

	/**
	 * Each listener and its private read.
	 *
	 * @return array<string, array{0: class-string, 1: string}>
	 */
	public static function listeners(): array {
		return [
			'legal hold' => [CaseLegalHoldListener::class, 'extractObject'],
			'phase term' => [CasePhaseTermListener::class, 'extractObject'],
			'custody' => [CustodyCaseCreatedListener::class, 'extractObject'],
			'portal message timeline' => [PortalMessageTimelineListener::class, 'payload'],
		];
	}//end listeners()

	/**
	 * The listener's read answers every event shape.
	 *
	 * @param class-string $class  The listener.
	 * @param string       $method Its private read.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('listeners')]
	public function testTheListenerReadsEveryShape(string $class, string $method): void {
		$listener = (new ReflectionClass($class))->newInstanceWithoutConstructor();
		$read = new ReflectionMethod($class, $method);

		foreach ($this->shapes() as $name => [$event, $expected]) {
			$this->assertSame($expected, $read->invoke($listener, $event), $name);
		}
	}//end testTheListenerReadsEveryShape()

	/**
	 * A creation reads true, an update false and any other event null.
	 *
	 * @return void
	 */
	public function testCreatedOrUpdatedNamesTheWriteKind(): void {
		$payload = new EventObjectPayload();
		$entity = new ObjectEntity();

		$this->assertTrue($payload->createdOrUpdated(event: new ObjectCreatedEvent($entity)));
		$this->assertFalse($payload->createdOrUpdated(event: new ObjectUpdatedEvent($entity, $entity)));
		$this->assertNull($payload->createdOrUpdated(event: new ObjectDeletedEvent($entity)));
		$this->assertNull($payload->createdOrUpdated(event: new Event()));
	}//end testCreatedOrUpdatedNamesTheWriteKind()

	/**
	 * The shared read answers every event shape.
	 *
	 * @return void
	 */
	public function testTheSharedReadAnswersEveryShape(): void {
		foreach ($this->shapes() as $name => [$event, $expected]) {
			$this->assertSame(expected: $expected, actual: (new EventObjectPayload())->payloadOf(event: $event), message: $name);
		}
	}//end testTheSharedReadAnswersEveryShape()

	/**
	 * Events and the array each one carries.
	 *
	 * @return array<string, array{0: Event, 1: array<string, mixed>|null}>
	 */
	private function shapes(): array {
		return [
			'an array' => [$this->carrying(object: ['id' => 'o-1']), ['id' => 'o-1']],
			'an empty array' => [$this->carrying(object: []), []],
			'a serialisable entity' => [$this->carrying(object: $this->entity(data: ['id' => 'e-1'])), ['id' => 'e-1']],
			'an entity serialising to a string' => [$this->carrying(object: $this->entity(data: 'e-1')), null],
			'a plain object' => [$this->carrying(object: new \stdClass()), null],
			'a string' => [$this->carrying(object: 'o-1'), null],
			'null' => [$this->carrying(object: null), null],
			'an event without an object' => [new Event(), null],
		];
	}//end shapes()

	/**
	 * An event whose getObject() returns the value.
	 *
	 * @param mixed $object The value.
	 *
	 * @return Event
	 */
	private function carrying(mixed $object): Event {
		return new class ($object) extends Event {
			/**
			 * Constructor.
			 *
			 * @param mixed $object The value.
			 */
			public function __construct(private readonly mixed $object) {
				parent::__construct();
			}

			/**
			 * The value.
			 *
			 * @return mixed
			 */
			public function getObject(): mixed {
				return $this->object;
			}
		};
	}//end carrying()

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
}//end class
