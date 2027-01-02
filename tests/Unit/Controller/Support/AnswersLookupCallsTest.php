<?php

/**
 * Unit tests for the AnswersLookupCalls trait.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\AnswersLookupCalls;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The session check and lookup envelope shared by the BRK and WOZ controllers.
 */
class AnswersLookupCallsTest extends TestCase {

	/**
	 * Build a harness that exposes the trait's private methods.
	 *
	 * @param IUserSession $session The session the harness holds.
	 *
	 * @return object
	 */
	private function harness(IUserSession $session): object {
		return new class($session) {
			use AnswersLookupCalls;

			public function __construct(private readonly IUserSession $userSession) {
			}

			public function user(): ?JSONResponse {
				return $this->requireUser();
			}

			public function envelope(string $status, string $key, array $object, bool $dormant, array $extras): JSONResponse {
				return $this->lookupEnvelope(
					lookupStatus: $status,
					objectKey: $key,
					object: $object,
					dormant: $dormant,
					extras: $extras,
				);
			}
		};
	}//end harness()

	/**
	 * A signed-out caller is refused with a 401.
	 *
	 * @return void
	 */
	public function testRequireUserRefusesSignedOutCaller(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$response = $this->harness($session)->user();

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}//end testRequireUserRefusesSignedOutCaller()

	/**
	 * The envelope puts the object under the key the caller names.
	 *
	 * @return void
	 */
	public function testEnvelopeUsesTheGivenObjectKey(): void {
		$response = $this->harness($this->createMock(IUserSession::class))->envelope('FOUND', 'parcel', ['id' => 7], false, ['tier' => 1]);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			['lookupStatus' => 'FOUND', 'parcel' => ['id' => 7], 'dormant' => false, 'extras' => ['tier' => 1]],
			$response->getData()
		);
	}//end testEnvelopeUsesTheGivenObjectKey()

	/**
	 * A dormant adapter is reported in the envelope, not as an HTTP error.
	 *
	 * @return void
	 */
	public function testEnvelopeReportsDormantAdapterAsOk(): void {
		$response = $this->harness($this->createMock(IUserSession::class))->envelope('LOOKUP_DEFERRED', 'wozObject', [], true, []);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertTrue($response->getData()['dormant']);
		$this->assertSame('LOOKUP_DEFERRED', $response->getData()['lookupStatus']);
	}//end testEnvelopeReportsDormantAdapterAsOk()
}//end class
