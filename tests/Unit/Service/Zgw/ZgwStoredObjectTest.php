<?php

/**
 * Tests for ZgwStoredObject: the stored object an update or delete acts on.
 *
 * @category  Tests
 * @package   OCA\Dossiq\Tests\Unit\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\ZgwService;
use OCA\Dossiq\Service\Zgw\DecidiqBesluitRecords;
use OCA\Dossiq\Service\Zgw\ResourceRoute;
use OCA\Dossiq\Service\Zgw\ZgwStoredObject;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;

/**
 * decidiq first, then the mapped schema serialised; the ZGW service's answers when nothing is read.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceRoute::class)]
#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwStoredObject::class)]
final class ZgwStoredObjectTest extends TestCase {

	use StubsZgwServiceParts;

	/**
	 * The reads of the local store: id, register and schema.
	 *
	 * @var string[]
	 */
	private array $reads = [];

	/**
	 * The reader over a local store holding 'local' as an entity, 'plain' as an array and failing on 'down'.
	 *
	 * @return ZgwStoredObject
	 */
	private function reader(): ZgwStoredObject {
		$reads = &$this->reads;
		$store = new class($reads) {
			/**
			 * @param array $reads The recorded reads.
			 */
			public function __construct(private array &$reads) {
			}

			/**
			 * @param string            $id      The object id.
			 * @param ObjectFindOptions $options The register and schema.
			 *
			 * @return mixed The stored object, or null.
			 */
			public function find(string $id, ObjectFindOptions $options): mixed {
				$this->reads[] = $id . ' ' . $options->register . '/' . $options->schema;
				return match ($id) {
					'local' => new class {
						/**
						 * @return array The serialised entity.
						 */
						public function jsonSerialize(): array {
							return ['id' => 'local', 'from' => 'entity'];
						}
					},
					'plain' => ['id' => 'plain'],
					'down' => throw new RuntimeException(message: 'store down'),
					default => null,
				};
			}
		};

		$zgw = $this->createMock(originalClassName: ZgwService::class);
		$this->answersOf($zgw)->method('notFound')->willReturn(new JSONResponse(data: ['marker' => 'not found'], statusCode: 404));
		$this->answersOf($zgw)->method('storeFailure')->willReturnCallback(
			static fn (\Throwable $error, string $operation, string $object): JSONResponse => new JSONResponse(
				data: ['marker' => $operation . ': ' . $error->getMessage()],
				statusCode: 503
			)
		);

		return new ZgwStoredObject(zgw: $zgw, objectService: $store);
	}//end reader()

	/**
	 * Read one id with no decidiq records.
	 *
	 * @param string $uuid The object id.
	 *
	 * @return array|JSONResponse The object, or the answer.
	 */
	private function read(string $uuid): array|JSONResponse {
		$route = new ResourceRoute(request: $this->createMock(originalClassName: IRequest::class), api: 'zaken', resource: 'zaken', uuid: $uuid);
		return $this->reader()->read(
			route: $route,
			mappingConfig: ['sourceRegister' => 'r', 'sourceSchema' => 's'],
			operation: 'ZGW delete',
			records: static fn (): ?DecidiqBesluitRecords => null
		);
	}//end read()

	/**
	 * The mapped schema is read and an entity comes back serialised, an array as it is.
	 *
	 * @return void
	 */
	public function testTheMappedSchemaIsReadAndAnEntitySerialised(): void {
		self::assertSame(expected: ['id' => 'local', 'from' => 'entity'], actual: $this->read(uuid: 'local'));
		self::assertSame(expected: ['id' => 'plain'], actual: $this->read(uuid: 'plain'));
		self::assertSame(expected: ['local r/s', 'plain r/s'], actual: $this->reads);
	}//end testTheMappedSchemaIsReadAndAnEntitySerialised()

	/**
	 * Nothing stored is the 404; a failing read the store failure answer for the operation.
	 *
	 * @return void
	 */
	public function testNothingStoredIsNotFoundAndAFailingReadTheStoreFailure(): void {
		self::assertSame(expected: ['marker' => 'not found'], actual: $this->read(uuid: 'gone')->getData());
		self::assertSame(expected: ['marker' => 'ZGW delete: store down'], actual: $this->read(uuid: 'down')->getData());
	}//end testNothingStoredIsNotFoundAndAFailingReadTheStoreFailure()

	/**
	 * A besluit decidiq holds is read there and the local store is not asked; a failing lookup is the store failure.
	 *
	 * @return void
	 */
	public function testDecidiqIsReadFirst(): void {
		$route   = new ResourceRoute(request: $this->createMock(originalClassName: IRequest::class), api: 'besluiten', resource: 'besluiten', uuid: 'b1');
		$records = $this->createMock(originalClassName: DecidiqBesluitRecords::class);
		$records->method('find')->willReturn(['id' => 'b1', 'heldBy' => 'decidiq']);
		$mapping = ['sourceRegister' => 'r', 'sourceSchema' => 's'];

		$holding = static fn (): DecidiqBesluitRecords => $records;
		$held    = $this->reader()->read(route: $route, mappingConfig: $mapping, operation: 'ZGW update', records: $holding);
		self::assertSame(expected: ['id' => 'b1', 'heldBy' => 'decidiq'], actual: $held);
		self::assertSame(expected: [], actual: $this->reads);

		$failing = static fn (): ?DecidiqBesluitRecords => throw new RuntimeException(message: 'decidiq down');
		$answer  = $this->reader()->read(route: $route, mappingConfig: $mapping, operation: 'ZGW update', records: $failing);
		self::assertSame(expected: ['marker' => 'ZGW update: decidiq down'], actual: $answer->getData());
	}//end testDecidiqIsReadFirst()
}//end class
