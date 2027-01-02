<?php

/**
 * AnswersRegisterLookups unit tests.
 *
 * Covers what the BRK and WOZ lookup controllers share: a request parameter that is
 * a non-empty string, and one lookup answered as its status, entity, dormant flag and
 * extras, or as a logged 500 when it throws.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec exclude unit test of a shared private step; each using controller carries its own spec
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\AnswersRegisterLookups;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\Dossiq\Controller\Support\AnswersRegisterLookups
 */
class AnswersRegisterLookupsTest extends TestCase {

	/**
	 * A user of the trait.
	 *
	 * @param IRequest        $request The request.
	 * @param LoggerInterface $logger  The logger.
	 * @param IUserSession    $session The user session.
	 *
	 * @return object The user.
	 */
	private function controller(IRequest $request, LoggerInterface $logger, IUserSession $session): object {
		return new class($request, $logger, $session) {
			use AnswersRegisterLookups;

			/**
			 * @param IRequest        $request     The request.
			 * @param LoggerInterface $logger      The logger.
			 * @param IUserSession    $userSession The user session.
			 */
			public function __construct(
				public IRequest $request,
				public LoggerInterface $logger,
				public IUserSession $userSession,
			) {
			}

			/**
			 * @param string $name The parameter.
			 *
			 * @return string|null
			 */
			public function param(string $name): ?string {
				return $this->nonEmptyString(name: $name);
			}

			/**
			 * @param callable $lookup The lookup.
			 *
			 * @return mixed The response.
			 */
			public function answer(callable $lookup): mixed {
				return $this->lookupResponse(lookup: $lookup, entityKey: 'parcel', logLabel: 'BRK parcel lookup', failureMsg: 'BRK parcel lookup failed');
			}

			/**
			 * @return mixed The refusal or null.
			 */
			public function refusal(): mixed {
				return $this->requireUser();
			}
		};
	}//end controller()

	/**
	 * Only a non-empty string parameter is returned.
	 *
	 * @return void
	 */
	public function testOnlyANonEmptyStringParameterIsRead(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnMap(
			[
				['set', null, 'value'],
				['empty', null, ''],
				['array', null, ['x']],
				['absent', null, null],
			]
		);
		$controller = $this->controller($request, $this->createMock(LoggerInterface::class), $this->createMock(IUserSession::class));

		$this->assertSame('value', $controller->param('set'));
		$this->assertNull($controller->param('empty'));
		$this->assertNull($controller->param('array'));
		$this->assertNull($controller->param('absent'));
	}//end testOnlyANonEmptyStringParameterIsRead()

	/**
	 * A lookup is answered as 200 with its status, entity, dormant flag and extras.
	 *
	 * @return void
	 */
	public function testALookupIsAnsweredWithItsStatusEntityDormantAndExtras(): void {
		$controller = $this->controller(
			$this->createMock(IRequest::class),
			$this->createMock(LoggerInterface::class),
			$this->createMock(IUserSession::class)
		);
		$result = new class {
			public string $lookupStatus = 'FOUND';

			public array $parcel = ['id' => '1'];

			public bool $dormant = false;

			public array $extras = ['tier' => 'test'];
		};

		$response = $controller->answer(fn () => $result);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			['lookupStatus' => 'FOUND', 'parcel' => ['id' => '1'], 'dormant' => false, 'extras' => ['tier' => 'test']],
			$response->getData()
		);
	}//end testALookupIsAnsweredWithItsStatusEntityDormantAndExtras()

	/**
	 * A lookup that throws is a 500 with the given text, logged once with its label.
	 *
	 * @return void
	 */
	public function testALookupThatThrowsIsALogged500(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('Dossiq BRK parcel lookup failed: boom');
		$controller = $this->controller($this->createMock(IRequest::class), $logger, $this->createMock(IUserSession::class));

		$response = $controller->answer(static function (): never {
			throw new RuntimeException('boom');
		});

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['error' => 'BRK parcel lookup failed'], $response->getData());
	}//end testALookupThatThrowsIsALogged500()

	/**
	 * A caller without a session is refused with a 401.
	 *
	 * @return void
	 */
	public function testACallerWithoutASessionIsRefused(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$controller = $this->controller($this->createMock(IRequest::class), $this->createMock(LoggerInterface::class), $session);

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $controller->refusal()->getStatus());
	}//end testACallerWithoutASessionIsRefused()
}//end class
