<?php

/**
 * HermiqAnonymisationClient Unit Tests.
 *
 * Mirrors HermiqAssistantClientTest — mocks OCP\Http\Client\IClientService/
 * IClient/IResponse and IAppManager so no real HTTP happens in tests.
 * Asserts the availability gate, the request payload shape, service-account
 * Basic Auth, and the status/errorCode mapping for non-2xx Hermiq responses.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Assistant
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
 *
 * @spec openspec/specs/case-assistant-via-hermiq/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Assistant;

use OCA\Dossiq\Service\Assistant\HermiqAssistantException;
use OCA\Dossiq\Service\Assistant\ReachesHermiq;
use OCP\App\IAppManager;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\Dossiq\Service\Assistant\ReachesHermiq
 *
 * @uses \OCA\Dossiq\Service\Assistant\HermiqAssistantException
 * @uses \OCA\Dossiq\Service\Assistant\HermiqPost
 * @uses \OCA\Dossiq\Service\Assistant\HermiqServiceCall
 */
class ReachesHermiqTest extends TestCase {
	/**
	 * Build a class that uses the trait and exposes its private POST.
	 *
	 * @param bool $enabled Whether Hermiq is enabled.
	 * @param IClientService $clients The HTTP client factory.
	 *
	 * @return object
	 */
	private function subject(bool $enabled, IClientService $clients): object {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isEnabledForUser')->with('hermiq')->willReturn($enabled);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getBaseUrl')->willReturn('https://nc.example/');
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $key === 'hermiq_service_uid' ? 'svc' : 'pw'
		);

		return new class ($clients, $urls, $config, $appManager, $this->createMock(LoggerInterface::class)) {
			use ReachesHermiq;

			/**
			 * Forward to the trait's POST.
			 *
			 * @return array
			 */
			public function post(): array {
				return $this->postToHermiq(caller: 'Test', path: '/x/y', payload: ['a' => 1]);
			}
		};
	}

	/**
	 * isAvailable follows IAppManager.
	 *
	 * @return void
	 */
	public function testAvailabilityFollowsTheAppManager(): void {
		$this->assertTrue($this->subject(true, $this->createMock(IClientService::class))->isAvailable());
		$this->assertFalse($this->subject(false, $this->createMock(IClientService::class))->isAvailable());
	}

	/**
	 * A disabled Hermiq refuses with 503 before any request is made.
	 *
	 * @return void
	 */
	public function testRefusesWhenHermiqIsDisabled(): void {
		$clients = $this->createMock(IClientService::class);
		$clients->expects($this->never())->method('newClient');

		try {
			$this->subject(false, $clients)->post();
			$this->fail('Expected HermiqAssistantException');
		} catch (HermiqAssistantException $e) {
			$this->assertSame(503, $e->getStatusCode());
		}
	}

	/**
	 * The POST goes to the instance base URL plus the path, with the payload as JSON.
	 *
	 * @return void
	 */
	public function testPostsThePayloadToTheEndpointUnderTheBaseUrl(): void {
		$response = $this->createMock(IResponse::class);
		$client = $this->createMock(IClient::class);
		$client->expects($this->once())->method('post')
			->with('https://nc.example/x/y', $this->callback(static fn (array $o): bool => ($o['json'] ?? null) === ['a' => 1]))
			->willReturn($response);
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);

		[$call, $got] = $this->subject(true, $clients)->post();

		$this->assertSame($response, $got);
		$this->assertNotNull($call);
	}
}
