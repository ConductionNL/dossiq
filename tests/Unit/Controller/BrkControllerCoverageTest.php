<?php

/**
 * BrkController coverage tests
 *
 * The apartment-right sequence number passed through on a parcel lookup, and
 * the 400/500 paths of the object lookup.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/archive/2026-07-14-brk-woz-register-adapters/proposal.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\BrkController;
use OCA\Dossiq\Service\External\Brk\BrkAdapterInterface;
use OCA\Dossiq\Service\External\Brk\BrkLookupResult;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[UsesClass(\OCA\Dossiq\Service\External\Brk\BrkLookupResult::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\SignedIn::class)]
#[CoversClass(\OCA\Dossiq\Controller\BrkController::class)]
class BrkControllerCoverageTest extends TestCase {

	/**
	 * @var BrkAdapterInterface&MockObject
	 */
	private BrkAdapterInterface $brkAdapter;

	/**
	 * @var IRequest&MockObject
	 */
	private IRequest $request;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * @var BrkController
	 */
	private BrkController $controller;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->brkAdapter = $this->createMock(originalClassName: BrkAdapterInterface::class);
		$this->request = $this->createMock(originalClassName: IRequest::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('test-user');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$this->controller = new BrkController(
			appName: 'dossiq',
			request: $this->request,
			brkAdapter: $this->brkAdapter,
			userSession: $session,
			logger: $this->logger,
		);
	}//end setUp()

	/**
	 * Request params for a parcel with the given sequence number.
	 *
	 * @param mixed $sequence The appartementsrechtVolgnummer value.
	 *
	 * @return void
	 */
	private function params(mixed $sequence): void {
		$this->request->method('getParam')->willReturnCallback(
			static function (string $key, $default = null) use ($sequence) {
				return match ($key) {
					'kadastraleGemeenteCode' => 'VBSTD',
					'sectie' => 'A',
					'perceelnummer' => '1234',
					'appartementsrechtVolgnummer' => $sequence,
					default => $default,
				};
			}
		);
	}//end params()

	/**
	 * parcel: a non-empty sequence number is passed to the adapter.
	 *
	 * @return void
	 */
	public function testParcelPassesTheSequenceNumber(): void {
		$this->params(sequence: 'A0001');
		$this->brkAdapter->expects($this->once())->method('lookupByKadastraleAanduiding')
			->with('VBSTD', 'A', '1234', 'A0001')
			->willReturn(new BrkLookupResult(lookupStatus: 'FOUND', parcel: ['sectie' => 'A'], dormant: false));

		$this->assertSame(expected: Http::STATUS_OK, actual: $this->controller->parcel()->getStatus());
	}//end testParcelPassesTheSequenceNumber()

	/**
	 * parcel: an empty or non-string sequence number is passed as null.
	 *
	 * @return void
	 */
	public function testParcelPassesNullForANonStringSequenceNumber(): void {
		$this->params(sequence: ['x']);
		$this->brkAdapter->expects($this->once())->method('lookupByKadastraleAanduiding')
			->with('VBSTD', 'A', '1234', null)
			->willReturn(new BrkLookupResult(lookupStatus: 'FOUND', parcel: [], dormant: false));

		$this->controller->parcel();
	}//end testParcelPassesNullForANonStringSequenceNumber()

	/**
	 * object: an empty id is a 400 and the adapter is not called.
	 *
	 * @return void
	 */
	public function testObjectReturns400OnEmptyId(): void {
		$this->brkAdapter->expects($this->never())->method('lookupObject');

		$response = $this->controller->object('');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'id is required'], actual: $response->getData());
	}//end testObjectReturns400OnEmptyId()

	/**
	 * object: an adapter exception is a logged 500 that does not leak the message.
	 *
	 * @return void
	 */
	public function testObjectReturns500OnAdapterException(): void {
		$this->brkAdapter->method('lookupObject')->willThrowException(new RuntimeException('boom'));
		$this->logger->expects($this->once())->method('error')->with('Dossiq BRK object lookup failed: boom');

		$response = $this->controller->object('10280123450000');

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'BRK object lookup failed'], actual: $response->getData());
	}//end testObjectReturns500OnAdapterException()
}//end class
