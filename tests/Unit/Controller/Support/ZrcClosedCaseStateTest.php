<?php

/**
 * Own test for ZrcClosedCaseState, the zaak-closed state of an existing ZRC resource (zrc-007)
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Controller\Support\ZrcClosedCaseState;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Service\Zgw\ZgwParentStateResolver;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;

/**
 * Open, closed, unmapped and unreadable resources.
 *
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\ZrcClosedCaseState::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwParentStateResolver::class)]
final class ZrcClosedCaseStateTest extends TestCase {

	use StubsObjectStoreBridge;

	use StubsZgwServiceParts;

	/**
	 * Without a mapping the state is unknown and nothing is denied.
	 *
	 * @return void
	 */
	public function testAnUnmappedResourceIsUnknownAndAllowed(): void {
		$zgw = $this->zgw(store: $this->store(row: []));
		$zgw->method('loadMappingConfig')->willReturn(null);

		$this->assertSame(
			expected: [null, true],
			actual: (new ZrcClosedCaseState(zgwService: $zgw, request: $this->createMock(originalClassName: IRequest::class), parentState: new ZgwParentStateResolver(zgwMappingService: $this->createMock(originalClassName: ZgwMappingServiceInterface::class), logger: $this->createMock(originalClassName: LoggerInterface::class)), logger: $this->createMock(originalClassName: LoggerInterface::class), openRegister: $this->bridgeOf($zgw)))
				->resolveCaseClosedForExisting(resource: 'statussen', uuid: 'u-1')
		);
	}//end testAnUnmappedResourceIsUnknownAndAllowed()

	/**
	 * An open zaak is open and never asks for the forced-update scope.
	 *
	 * @return void
	 */
	public function testAnOpenZaakNeedsNoForcedScope(): void {
		$zgw = $this->zgw(store: $this->store(row: ['id' => 'u-1']));
		$zgw->method('loadMappingConfig')->willReturn(['sourceRegister' => '7', 'sourceSchema' => '8']);
		$parentState = $this->createMock(originalClassName: ZgwParentStateResolver::class);
		$parentState->method('resolveZaakClosed')->willReturn(false);
		$this->authOf($zgw)->expects($this->never())->method('hasScope');

		$this->assertSame(
			expected: [false, true],
			actual: (new ZrcClosedCaseState(zgwService: $zgw, request: $this->createMock(originalClassName: IRequest::class), parentState: $parentState, logger: $this->createMock(originalClassName: LoggerInterface::class), openRegister: $this->bridgeOf($zgw)))
				->resolveCaseClosedForExisting(resource: 'statussen', uuid: 'u-1')
		);
	}//end testAnOpenZaakNeedsNoForcedScope()

	/**
	 * A closed zaak asks for the forced-update scope, and answers whether the caller holds it.
	 *
	 * @return void
	 */
	public function testAClosedZaakAsksForTheForcedScope(): void {
		foreach ([true, false] as $holdsScope) {
			$zgw = $this->zgw(store: $this->store(row: ['id' => 'u-1']));
			$zgw->method('loadMappingConfig')->willReturn(['sourceRegister' => '7', 'sourceSchema' => '8']);
			$parentState = $this->createMock(originalClassName: ZgwParentStateResolver::class);
			$parentState->method('resolveZaakClosed')->willReturn(true);
			$request = $this->createMock(originalClassName: IRequest::class);
			$this->authOf($zgw)->expects($this->once())->method('hasScope')
				->with($request, 'zrc', 'zaken.geforceerd-bijwerken')->willReturn($holdsScope);

			$this->assertSame(
				expected: [true, $holdsScope],
				actual: (new ZrcClosedCaseState(zgwService: $zgw, request: $request, parentState: $parentState, logger: $this->createMock(originalClassName: LoggerInterface::class), openRegister: $this->bridgeOf($zgw)))
					->resolveCaseClosedForExisting(resource: 'statussen', uuid: 'u-1')
			);
		}
	}//end testAClosedZaakAsksForTheForcedScope()

	/**
	 * A read that fails denies: closed, without the forced-update scope.
	 *
	 * @return void
	 */
	public function testAnUnreadableResourceDenies(): void {
		$zgw = $this->zgw(store: $this->store(row: new \RuntimeException('down')));
		$zgw->method('loadMappingConfig')->willReturn(['sourceRegister' => '7', 'sourceSchema' => '8']);

		$this->assertSame(
			expected: [true, false],
			actual: (new ZrcClosedCaseState(zgwService: $zgw, request: $this->createMock(originalClassName: IRequest::class), parentState: new ZgwParentStateResolver(zgwMappingService: $this->createMock(originalClassName: ZgwMappingServiceInterface::class), logger: $this->createMock(originalClassName: LoggerInterface::class)), logger: $this->createMock(originalClassName: LoggerInterface::class), openRegister: $this->bridgeOf($zgw)))
				->resolveCaseClosedForExisting(resource: 'statussen', uuid: 'u-1')
		);
	}//end testAnUnreadableResourceDenies()

	/**
	 * A ZGW service over the given store.
	 *
	 * @param object $store The object store.
	 *
	 * @return ZgwServiceInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private function zgw(object $store): ZgwServiceInterface {
		$zgw = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$this->bridgeOf($zgw)->method('objectService')->willReturn($store);

		return $zgw;
	}//end zgw()

	/**
	 * A store whose find answers the given row, or throws it.
	 *
	 * @param mixed $row The stored row, or a Throwable to throw.
	 *
	 * @return object
	 */
	private function store(mixed $row): object {
		return new class($row) {
			/**
			 * Constructor.
			 *
			 * @param mixed $row The stored row, or a Throwable to throw.
			 */
			public function __construct(private readonly mixed $row) {
			}//end __construct()

			/**
			 * The stored row.
			 *
			 * @param string $uuid    The resource.
			 * @param mixed  ...$args The find options.
			 *
			 * @return mixed
			 */
			public function find(string $uuid, mixed ...$args): mixed {
				if ($this->row instanceof \Throwable) {
					throw $this->row;
				}

				return $this->row;
			}//end find()
		};
	}//end store()
}//end class
