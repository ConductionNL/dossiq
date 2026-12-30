<?php

/**
 * NotificatieService unit tests: ZGW notificaties go through Integriq, one Source and one delivery per abonnement.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-24-dossiq-delivers-nothing/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\NotificatieService;
use OCA\Dossiq\Service\ZgwMappingService;
use OCA\Integriq\Event\DeliveryRequestedEvent;
use OCA\Integriq\Event\SourceRequestedEvent;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\NotificatieService::class)]
class NotificatieServiceTest extends TestCase {

	/**
	 * The events handed to Integriq, in order.
	 *
	 * @var array<int, object>
	 */
	private array $dispatched = [];

	/**
	 * A matching abonnement gets its own Source (callback + Authorization) and one delivery naming only that Source.
	 *
	 * @return void
	 */
	public function testAnAbonnementGetsItsOwnSourceAndOneDelivery(): void {
		$this->publish(subscriptions: [$this->abonnement()]);

		$this->assertCount(expectedCount: 2, haystack: $this->dispatched);
		[$source, $delivery] = $this->dispatched;
		$this->assertInstanceOf(expected: SourceRequestedEvent::class, actual: $source);
		$this->assertSame(expected: 'dossiq', actual: $source->getSourceApp());
		$this->assertSame(expected: 'https://subscriber.example.com:8443/callback?x=1', actual: $source->getBaseUrl());
		$this->assertSame(expected: 'abonnement-ab12-cd34', actual: $source->getDiscriminator());
		$this->assertSame(expected: 'Bearer abc', actual: $source->getAuthorization());

		$this->assertInstanceOf(expected: DeliveryRequestedEvent::class, actual: $delivery);
		$this->assertSame(expected: 'zgw-notificatie', actual: $delivery->getDeliveryKind());
		$this->assertSame(expected: 'zaken', actual: $delivery->getChannel());
		$this->assertSame(expected: 'AB12-CD34', actual: $delivery->getSubjectId());
		$payload = $delivery->getPayload();
		$this->assertSame(expected: ['targetSource', 'body'], actual: array_keys($payload));
		$this->assertSame(expected: 'src-1', actual: $payload['targetSource']);
		$this->assertSame(expected: 'create', actual: $payload['body']['action']);
		$this->assertSame(expected: 'zaak', actual: $payload['body']['resource']);
		$this->assertStringNotContainsString(needle: 'Bearer', haystack: (string)json_encode($payload));
		$this->assertStringNotContainsString(needle: 'subscriber.example.com', haystack: (string)json_encode($payload));
	}//end testAnAbonnementGetsItsOwnSourceAndOneDelivery()

	/**
	 * A refused Source (a host Integriq may not call) means no delivery request at all.
	 *
	 * @return void
	 */
	public function testARefusedSourceGetsNoDelivery(): void {
		$this->publish(subscriptions: [$this->abonnement()], refuse: true);

		$this->assertCount(expectedCount: 1, haystack: $this->dispatched);
		$this->assertInstanceOf(expected: SourceRequestedEvent::class, actual: $this->dispatched[0]);
	}//end testARefusedSourceGetsNoDelivery()

	/**
	 * Another channel, no callback, or no id: nothing is asked of Integriq.
	 *
	 * @return void
	 */
	public function testOnlyAMatchingAbonnementWithACallbackIsDeliveredTo(): void {
		$this->publish(subscriptions: [
			$this->abonnement(extra: ['kanalen' => [['name' => 'documenten']]]),
			$this->abonnement(extra: ['callbackUrl' => '']),
			$this->abonnement(extra: ['id' => '']),
		]);

		$this->assertCount(expectedCount: 0, haystack: $this->dispatched);
	}//end testOnlyAMatchingAbonnementWithACallbackIsDeliveredTo()

	/**
	 * An abonnement without auth gets a Source without an Authorization value.
	 *
	 * @return void
	 */
	public function testAnAbonnementWithoutAuthSendsNone(): void {
		$this->publish(subscriptions: [$this->abonnement(extra: ['auth' => ''])]);

		$this->assertSame(expected: '', actual: $this->dispatched[0]->getAuthorization());
		$this->assertCount(expectedCount: 2, haystack: $this->dispatched);
	}//end testAnAbonnementWithoutAuthSendsNone()

	/**
	 * The discriminator keeps only letters, digits and dashes, and stays within Integriq's 64.
	 *
	 * @return void
	 */
	public function testTheDiscriminatorIsSafe(): void {
		$this->assertSame(expected: 'abonnement-a-b', actual: NotificatieService::discriminator(abonnementId: '../A b/'));
		$this->assertLessThanOrEqual(64, actual: strlen(NotificatieService::discriminator(abonnementId: str_repeat('x', 200))));
	}//end testTheDiscriminatorIsSafe()

	/**
	 * Publish one "zaken create" notification over the given stored abonnementen.
	 *
	 * @param array<int, array<string, mixed>> $subscriptions The stored abonnementen.
	 * @param bool                             $refuse        Whether Integriq refuses the Source.
	 *
	 * @return void
	 */
	private function publish(array $subscriptions, bool $refuse = false): void {
		$this->dispatched = [];
		$mapping = $this->createMock(ZgwMappingService::class);
		$mapping->method('getMapping')->willReturn(['sourceRegister' => 'r', 'sourceSchema' => 's']);
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (object $event) use ($refuse): void {
				$this->dispatched[] = $event;
				if ($event instanceof SourceRequestedEvent && $refuse === false) {
					$event->setSource(sourceId: 'src-1', sourceSlug: 'url-x', created: true);
				} else if ($event instanceof SourceRequestedEvent) {
					$event->refuse(refusal: 'this instance does not allow calls to the host');
				} else if ($event instanceof DeliveryRequestedEvent) {
					$event->setHandled(handled: true);
					$event->setResultId(resultId: 'ev-1');
					$event->setMatchedSubscriptions(matchedSubscriptions: 1);
				}
			}
		);

		$service = new NotificatieService(
			zgwMappingService: $mapping,
			logger: $this->createMock(LoggerInterface::class),
			dispatcher: $dispatcher
		);
		$objects = new class($subscriptions) {
			/**
			 * @param array $subscriptions The stored abonnementen.
			 */
			public function __construct(private array $subscriptions) {
			}

			/**
			 * The query, which this double ignores.
			 *
			 * @param array  $requestParams The request parameters.
			 * @param string $register      The register.
			 * @param string $schema        The schema.
			 *
			 * @return array
			 */
			public function buildSearchQuery(array $requestParams, string $register, string $schema): array {
				return [];
			}

			/**
			 * Every stored abonnement.
			 *
			 * @param array $query The query.
			 *
			 * @return array
			 */
			public function searchObjectsPaginated(array $query): array {
				return ['results' => $this->subscriptions];
			}
		};
		(new \ReflectionProperty(NotificatieService::class, 'objectService'))->setValue($service, $objects);

		$service->publish(
			channel: 'zaken',
			target: [
				'hoofdObject' => 'https://zaken.example.com/zaken/1',
				'resource' => 'zaak',
				'resourceUrl' => 'https://zaken.example.com/zaken/1',
			],
			action: 'create'
		);
	}//end publish()

	/**
	 * A stored abonnement on channel "zaken".
	 *
	 * @param array<string, mixed> $extra Fields to override.
	 *
	 * @return array<string, mixed>
	 */
	private function abonnement(array $extra = []): array {
		return array_merge(
			[
				'id' => 'AB12-CD34',
				'kanalen' => [['name' => 'zaken']],
				'callbackUrl' => 'https://subscriber.example.com:8443/callback?x=1',
				'auth' => 'Bearer abc',
			],
			$extra
		);
	}//end abonnement()
}//end class
