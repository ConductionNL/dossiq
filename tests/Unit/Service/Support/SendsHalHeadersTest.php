<?php

/**
 * SendsHalHeaders — the HAL request headers of an integration.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Kernel\Contracts\IntegrationModeInterface;
use OCA\Dossiq\Service\Support\SendsHalHeaders;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\TestCase;

/**
 * With and without a configured API key.
 *
 * @covers \OCA\Dossiq\Service\Support\SendsHalHeaders
 */
final class SendsHalHeadersTest extends TestCase {

	/**
	 * The headers for an integration whose key is as given.
	 *
	 * @param string $apiKey The configured key.
	 *
	 * @return array<string, string>
	 */
	private function headersWith(string $apiKey): array {
		$mode = $this->createMock(IntegrationModeInterface::class);
		$mode->method('setting')->with('woz', 'apiKey')->willReturn($apiKey);
		$subject = new class($mode) {
			use SendsHalHeaders {
				halHeaders as public;
			}

			/**
			 * Constructor.
			 *
			 * @param IntegrationModeInterface $mode The integration mode.
			 */
			public function __construct(private readonly IntegrationModeInterface $mode) {
			}
		};

		return $subject->halHeaders('woz');
	}//end headersWith()

	/**
	 * The key is sent only when configured.
	 *
	 * @return void
	 */
	public function testHeaders(): void {
		self::assertSame(['Accept' => 'application/hal+json', 'X-Api-Key' => 'k1'], $this->headersWith('k1'));
		self::assertSame(['Accept' => 'application/hal+json'], $this->headersWith(''));
	}//end testHeaders()

	/**
	 * One object is read with a 10 second timeout and the integration's own headers.
	 *
	 * @return void
	 */
	public function testFetchHalObjectSendsTheIntegrationHeaders(): void {
		$mode = $this->createMock(IntegrationModeInterface::class);
		$mode->method('setting')->with('brk', 'apiKey')->willReturn('k2');
		$response = $this->createMock(IResponse::class);
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->with('https://example.test/object/1', ['timeout' => 10, 'headers' => ['Accept' => 'application/hal+json', 'X-Api-Key' => 'k2']])
			->willReturn($response);
		$clientService = $this->createMock(IClientService::class);
		$clientService->method('newClient')->willReturn($client);
		$subject = new class($mode, $clientService) {
			use SendsHalHeaders {
				fetchHalObject as public;
			}

			/**
			 * Constructor.
			 *
			 * @param IntegrationModeInterface $mode          The integration mode.
			 * @param IClientService           $clientService The HTTP client factory.
			 */
			public function __construct(
				private readonly IntegrationModeInterface $mode,
				private readonly IClientService $clientService,
			) {
			}
		};

		self::assertSame($response, $subject->fetchHalObject('https://example.test/object/1', 'brk'));
	}//end testFetchHalObjectSendsTheIntegrationHeaders()
}//end class
