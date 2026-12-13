<?php

/**
 * An object write forgets only the reads of the schema it wrote to.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\CaseTypeStoreInterface;
use OCA\Dossiq\Kernel\Contracts\StatusTypeLookupInterface;
use OCA\Dossiq\Listener\RequestReadsForgetListener;
use OCA\Dossiq\Service\Term\TermDefinitions;
use OCA\Dossiq\Service\TermDeclarationReader;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;

/**
 * Tests for RequestReadsForgetListener.
 */
class RequestReadsForgetListenerTest extends TestCase {
	/**
	 * An object of the given schema.
	 *
	 * @param string|null $schema The schema id.
	 *
	 * @return ObjectEntity
	 */
	private static function objectOf(?string $schema): ObjectEntity {
		$object = new ObjectEntity();
		$object->setSchema($schema);
		return $object;
	}//end objectOf()

	/**
	 * A created case forgets the case schema's reads only.
	 *
	 * @return void
	 */
	public function testACreatedObjectForgetsItsOwnSchemaOnly(): void {
		$store = $this->createMock(originalClassName: CaseTypeStoreInterface::class);
		$store->expects($this->never())->method('forget');
		$store->expects($this->once())->method('forgetSchema')->with('50');
		$statusTypes = $this->createMock(originalClassName: StatusTypeLookupInterface::class);
		$statusTypes->expects($this->never())->method('forget');
		$statusTypes->expects($this->once())->method('forgetSchema')->with('50');

		$listener = new RequestReadsForgetListener(store: $store, statusTypes: $statusTypes);
		$listener->handle(new ObjectCreatedEvent(self::objectOf(schema: '50')));
	}//end testACreatedObjectForgetsItsOwnSchemaOnly()

	/**
	 * An update forgets the schema before and after the write.
	 *
	 * @return void
	 */
	public function testAnUpdateForgetsTheOldAndTheNewSchema(): void {
		$forgotten = [];
		$store = $this->createMock(originalClassName: CaseTypeStoreInterface::class);
		$store->method('forgetSchema')->willReturnCallback(
			static function (string $schemaId) use (&$forgotten): void {
				$forgotten[] = $schemaId;
			}
		);
		$statusTypes = $this->createMock(originalClassName: StatusTypeLookupInterface::class);

		$listener = new RequestReadsForgetListener(store: $store, statusTypes: $statusTypes);
		$listener->handle(new ObjectUpdatedEvent(self::objectOf(schema: '43'), self::objectOf(schema: '44')));

		sort($forgotten);
		$this->assertSame(expected: ['43', '44'], actual: $forgotten);
	}//end testAnUpdateForgetsTheOldAndTheNewSchema()

	/**
	 * An update without an old row forgets the new row's schema only, not everything.
	 *
	 * @return void
	 */
	public function testAnUpdateWithoutAnOldRowForgetsTheNewSchemaOnly(): void {
		$forgotten = [];
		$store = $this->createMock(originalClassName: CaseTypeStoreInterface::class);
		$store->method('forgetSchema')->willReturnCallback(
			static function (string $schemaId) use (&$forgotten): void {
				$forgotten[] = $schemaId;
			}
		);
		$store->expects($this->never())->method('forget');
		$statusTypes = $this->createMock(originalClassName: StatusTypeLookupInterface::class);
		$statusTypes->expects($this->never())->method('forget');

		$listener = new RequestReadsForgetListener(store: $store, statusTypes: $statusTypes);
		$listener->handle(new ObjectUpdatedEvent(self::objectOf(schema: '43'), null));

		$this->assertSame(expected: ['43'], actual: $forgotten);
	}//end testAnUpdateWithoutAnOldRowForgetsTheNewSchemaOnly()

	/**
	 * An object whose schema cannot be told forgets everything, as before.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutSchemaForgetsEverything(): void {
		$store = $this->createMock(originalClassName: CaseTypeStoreInterface::class);
		$store->expects($this->once())->method('forget');
		$store->expects($this->never())->method('forgetSchema');
		$statusTypes = $this->createMock(originalClassName: StatusTypeLookupInterface::class);
		$statusTypes->expects($this->once())->method('forget');

		$listener = new RequestReadsForgetListener(store: $store, statusTypes: $statusTypes);
		$listener->handle(new ObjectCreatedEvent(self::objectOf(schema: null)));
	}//end testAnObjectWithoutSchemaForgetsEverything()

	/**
	 * Any other event forgets nothing.
	 *
	 * @return void
	 */
	public function testAnotherEventForgetsNothing(): void {
		$store = $this->createMock(originalClassName: CaseTypeStoreInterface::class);
		$store->expects($this->never())->method('forget');
		$store->expects($this->never())->method('forgetSchema');
		$statusTypes = $this->createMock(originalClassName: StatusTypeLookupInterface::class);

		$listener = new RequestReadsForgetListener(store: $store, statusTypes: $statusTypes);
		$listener->handle(new Event());
	}//end testAnotherEventForgetsNothing()
	/**
	 * The term reads kept in this request are told which schema was written, or to forget everything.
	 *
	 * @return void
	 */
	public function testTheTermReadsForgetTheWrittenSchema(): void {
		$store       = $this->createMock(originalClassName: CaseTypeStoreInterface::class);
		$statusTypes = $this->createMock(originalClassName: StatusTypeLookupInterface::class);
		$told        = [];
		$definitions = $this->createMock(originalClassName: TermDefinitions::class);
		$definitions->method('forgetSchema')->willReturnCallback(
			static function (string $schemaId) use (&$told): void {
				$told[] = 'definitions:'.$schemaId;
			}
		);
		$declarations = $this->createMock(originalClassName: TermDeclarationReader::class);
		$declarations->method('forgetSchema')->willReturnCallback(
			static function (string $schemaId) use (&$told): void {
				$told[] = 'declarations:'.$schemaId;
			}
		);

		$listener = new RequestReadsForgetListener(store: $store, statusTypes: $statusTypes, definitions: $definitions, declarations: $declarations);
		$listener->handle(new ObjectCreatedEvent(self::objectOf(schema: '50')));
		$listener->handle(new ObjectCreatedEvent(self::objectOf(schema: null)));

		$this->assertSame(expected: ['definitions:50', 'declarations:50', 'definitions:', 'declarations:'], actual: $told);
	}//end testTheTermReadsForgetTheWrittenSchema()
}//end class
