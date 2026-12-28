<?php

/**
 * Own test for ZrcCaseReadAccess, who may read which zaak through the ZRC (zrc-006a, zrc-006b)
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

use OCA\Dossiq\Controller\Support\ZrcCaseReadAccess;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;

/**
 * Unrestricted, unscoped, confidential, unreadable and listed zaken.
 *
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\ZrcCaseReadAccess::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\CaseConfidentiality::class)]
final class ZrcCaseReadAccessTest extends TestCase {

	use StubsObjectStoreBridge;

	use StubsZgwServiceParts;

	/**
	 * The denied response the controller hands in.
	 *
	 * @var JSONResponse
	 */
	private JSONResponse $denied;

	/**
	 * Set up the denied response.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->denied = new JSONResponse(data: ['code' => 'permission_denied'], statusCode: 403);
	}//end setUp()

	/**
	 * A consumer without restrictions reads the zaak without it being looked up.
	 *
	 * @return void
	 */
	public function testAnUnrestrictedConsumerReadsWithoutALookup(): void {
		$zgw = $this->zgw(autorisaties: null, row: new \LogicException('not looked up'));
		$zgw->expects($this->never())->method('loadMappingConfig');

		$this->assertNull(actual: $this->gate(zgw: $zgw)->refusal(uuid: 'z-1'));
	}//end testAnUnrestrictedConsumerReadsWithoutALookup()

	/**
	 * Without zaken.lezen the zaak is denied and a list is emptied.
	 *
	 * @return void
	 */
	public function testWithoutReadScopeTheZaakIsDeniedAndTheListEmptied(): void {
		$gate = $this->gate(zgw: $this->zgw(autorisaties: [['scopes' => ['zaken.aanmaken']]], row: []));

		$this->assertSame(expected: $this->denied, actual: $gate->refusal(uuid: 'z-1'));

		$list = $gate->filtered(response: new JSONResponse(data: ['count' => 1, 'results' => [['url' => 'a']]]));
		$this->assertSame(expected: ['count' => 0, 'results' => []], actual: $list->getData());
	}//end testWithoutReadScopeTheZaakIsDeniedAndTheListEmptied()

	/**
	 * A zaak above the consumer's maximum confidentiality is denied, one at it is read.
	 *
	 * @return void
	 */
	public function testTheZaakConfidentialityDecides(): void {
		$auth = [['scopes' => ['zaken.lezen'], 'maxVertrouwelijkheidaanduiding' => 'intern']];

		$secret = $this->gate(zgw: $this->zgw(autorisaties: $auth, row: ['confidentiality' => 'geheim']));
		$this->assertSame(expected: $this->denied, actual: $secret->refusal(uuid: 'z-1'));

		$internal = $this->gate(zgw: $this->zgw(autorisaties: $auth, row: ['vertrouwelijkheidaanduiding' => 'intern']));
		$this->assertNull(actual: $internal->refusal(uuid: 'z-1'));
	}//end testTheZaakConfidentialityDecides()

	/**
	 * A zaak that cannot be read is denied (fail-closed), expected or not.
	 *
	 * @return void
	 */
	public function testAnUnreadableZaakIsDenied(): void {
		$auth = [['scopes' => ['zaken.lezen']]];

		$missing = $this->gate(zgw: $this->zgw(autorisaties: $auth, row: new \InvalidArgumentException('gone')));
		$this->assertSame(expected: $this->denied, actual: $missing->refusal(uuid: 'z-1'));

		$down = $this->gate(zgw: $this->zgw(autorisaties: $auth, row: new \RuntimeException('down')));
		$this->assertSame(expected: $this->denied, actual: $down->refusal(uuid: 'z-1'));
	}//end testAnUnreadableZaakIsDenied()

	/**
	 * A list keeps only the zaken the consumer may read, and counts them.
	 *
	 * @return void
	 */
	public function testAListKeepsTheReadableZaken(): void {
		$auth = [['scopes' => ['zaken.lezen'], 'maxVertrouwelijkheidaanduiding' => 'intern']];
		$gate = $this->gate(zgw: $this->zgw(autorisaties: $auth, row: []));

		$list = $gate->filtered(
			response: new JSONResponse(
				data: [
					'count' => 3,
					'results' => [
						['url' => 'a'],
						['url' => 'b', 'vertrouwelijkheidaanduiding' => 'geheim'],
						['url' => 'c', 'vertrouwelijkheidaanduiding' => 'intern'],
					],
				]
			)
		);

		$this->assertSame(
			expected: ['count' => 2, 'results' => [['url' => 'a'], ['url' => 'c', 'vertrouwelijkheidaanduiding' => 'intern']]],
			actual: $list->getData()
		);
	}//end testAListKeepsTheReadableZaken()

	/**
	 * The gate over the given service, answering the test's denied response.
	 *
	 * @param ZgwServiceInterface $zgw The ZGW service.
	 *
	 * @return ZrcCaseReadAccess
	 */
	private function gate(ZgwServiceInterface $zgw): ZrcCaseReadAccess {
		return new ZrcCaseReadAccess(
			zgwService: $zgw,
			request: $this->createMock(originalClassName: IRequest::class),
			denied: fn (): JSONResponse => $this->denied,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			openRegister: $this->bridgeOf($zgw)
		);
	}//end gate()

	/**
	 * A ZGW service with the given autorisaties over a store answering the given row.
	 *
	 * @param array|null $autorisaties The consumer's autorisaties, null for unrestricted.
	 * @param mixed      $row          The stored zaak, or a Throwable to throw.
	 *
	 * @return ZgwServiceInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private function zgw(?array $autorisaties, mixed $row): ZgwServiceInterface {
		$zgw = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$this->authOf($zgw)->method('authorisaties')->willReturn($autorisaties);
		$zgw->method('loadMappingConfig')->willReturn(['sourceRegister' => '7', 'sourceSchema' => '8']);
		$this->bridgeOf($zgw)->method('objectService')->willReturn($this->store(row: $row));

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
			 * @param string $uuid    The zaak.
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
