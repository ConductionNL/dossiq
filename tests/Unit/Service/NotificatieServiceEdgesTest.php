<?php

/**
 * NotificatieService edges: no OpenRegister, no mapping, failing search, object rows, failing or unrouted dispatches.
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
use OCA\Dossiq\Tests\Support\FunctionShadow;
use OCA\Integriq\Event\DeliveryRequestedEvent;
use OCA\Integriq\Event\SourceRequestedEvent;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use PHPUnit\Framework\Attributes\CoversClass;

require_once __DIR__ . '/../../Support/function-shadows.php';

#[CoversClass(\OCA\Dossiq\Service\NotificatieService::class)]
class NotificatieServiceEdgesTest extends TestCase {

	/**
	 * The server container before the test swapped it.
	 *
	 * @var mixed
	 */
	private mixed $server = null;

	/**
	 * Every log line, as [level, message, context].
	 *
	 * @var array<int, array{0: string, 1: string, 2: array}>
	 */
	private array $logged = [];

	/**
	 * The events handed to Integriq, in order.
	 *
	 * @var array<int, object>
	 */
	private array $dispatched = [];

	/**
	 * Keep the server so tearDown can put it back.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->server = \OC::$server;
		$this->logged = [];
		$this->dispatched = [];
	}//end setUp()

	/**
	 * Put the server back.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		\OC::$server = $this->server;
		parent::tearDown();
	}//end tearDown()

	/**
	 * Without OpenRegister the service says so once, and publishing then reads no mapping and dispatches nothing.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterNothingIsLookedUpOrDelivered(): void {
		\OC::$server = new class {
			/**
			 * Resolve nothing.
			 *
			 * @param string $name The service.
			 *
			 * @return object
			 */
			public function get(string $name): object {
				throw new \RuntimeException('Could not resolve ' . $name);
			}//end get()
		};
		$mapping = $this->createMock(ZgwMappingService::class);
		$mapping->expects($this->never())->method('getMapping');

		$service = new NotificatieService(zgwMappingService: $mapping, logger: $this->logger(), dispatcher: $this->dispatcher());
		$this->publishOn(service: $service);

		self::assertSame(
			expected: [['warning', 'NotificatieService: OpenRegister not available', ['exception' => 'Could not resolve OCA\OpenRegister\Service\ObjectService']]],
			actual: $this->logged
		);
		self::assertSame(expected: [], actual: $this->dispatched);
	}//end testWithoutOpenRegisterNothingIsLookedUpOrDelivered()

	/**
	 * Without an abonnement mapping the store is never searched.
	 *
	 * @return void
	 */
	public function testWithoutAMappingTheStoreIsNotSearched(): void {
		$store = $this->store(subscriptions: [$this->abonnement()]);
		$mapping = $this->createMock(ZgwMappingService::class);
		$mapping->expects($this->once())->method('getMapping')->with('abonnement')->willReturn(null);

		$this->publishOn(service: $this->service(store: $store, mapping: $mapping));

		self::assertSame(expected: [], actual: $store->calls);
		self::assertSame(expected: [], actual: $this->dispatched);
	}//end testWithoutAMappingTheStoreIsNotSearched()

	/**
	 * A search that fails is logged with the channel and action, and does not escape publish().
	 *
	 * @return void
	 */
	public function testAFailingSearchIsLoggedAndSwallowed(): void {
		$store = $this->store(subscriptions: [], failure: new \RuntimeException('index down'));

		$this->publishOn(service: $this->service(store: $store));

		self::assertSame(
			expected: [['warning', 'Failed to deliver notification', ['notificationChannel' => 'zaken', 'action' => 'create', 'exception' => 'index down']]],
			actual: $this->logged
		);
	}//end testAFailingSearchIsLoggedAndSwallowed()

	/**
	 * Abonnementen stored as objects are serialised; their uuid or @self id names them; the full notification
	 * and the abonnement's register and schema travel on the delivery request.
	 *
	 * @return void
	 */
	public function testObjectRowsAndFallbackIdsAreDeliveredWithTheWholeNotification(): void {
		$row = new class(['uuid' => ' U-1 ', 'kanalen' => [['name' => 'zaken']], 'callbackUrl' => ' https://a.example/cb ']) implements \JsonSerializable {
			/**
			 * @param array $data The stored data.
			 */
			public function __construct(private array $data) {
			}

			/**
			 * The stored data.
			 *
			 * @return array
			 */
			public function jsonSerialize(): array {
				return $this->data;
			}
		};
		$store = $this->store(subscriptions: [
			$row,
			['@self' => ['id' => 'S-2'], 'kanalen' => [['name' => 'zaken']], 'callbackUrl' => 'https://b.example/cb'],
		]);

		$this->publishOn(service: $this->service(store: $store), characteristics: ['bronorganisatie' => '123']);

		self::assertSame(
			expected: [['buildSearchQuery', [], 'r', 's'], ['searchObjectsPaginated', ['q' => 1]]],
			actual: $store->calls
		);
		self::assertCount(expectedCount: 4, haystack: $this->dispatched);
		[$source1, $delivery1, $source2, $delivery2] = $this->dispatched;
		self::assertSame(expected: 'https://a.example/cb', actual: $source1->getBaseUrl());
		self::assertSame(expected: 'abonnement-u-1', actual: $source1->getDiscriminator());
		self::assertSame(expected: '', actual: $source1->getAuthorization());
		self::assertSame(expected: 'the ZGW notificaties callback of an abonnement', actual: $source1->getPurpose());
		self::assertSame(expected: 10, actual: $source1->getTimeoutSeconds());
		self::assertSame(expected: 'U-1', actual: $delivery1->getSubjectId());
		self::assertSame(expected: 'abonnement U-1', actual: $delivery1->getSubjectLabel());
		self::assertSame(expected: 'r', actual: $delivery1->getSubjectRegister());
		self::assertSame(expected: 's', actual: $delivery1->getSubjectSchema());
		self::assertSame(expected: 'dossiq', actual: $delivery1->getSourceApp());
		self::assertSame(expected: 'https://zaken.example.com/zaken/1/status', actual: $delivery1->getExternalReference());
		self::assertMatchesRegularExpression(pattern: '/^[0-9a-f]{32}$/', string: $delivery1->getCorrelationId());
		self::assertNotSame(expected: $delivery1->getCorrelationId(), actual: $delivery2->getCorrelationId());
		self::assertSame(expected: 'abonnement-s-2', actual: $source2->getDiscriminator());
		self::assertSame(expected: 'S-2', actual: $delivery2->getSubjectId());

		$body = $delivery1->getPayload()['body'];
		self::assertSame(
			expected: ['notificationChannel', 'hoofdObject', 'resource', 'resourceUrl', 'action', 'aanmaakdatum', 'kenmerken'],
			actual: array_keys($body)
		);
		self::assertSame(expected: 'https://zaken.example.com/zaken/1', actual: $body['hoofdObject']);
		self::assertSame(expected: 'status', actual: $body['resource']);
		self::assertSame(expected: ['bronorganisatie' => '123'], actual: $body['kenmerken']);
		self::assertNotFalse(condition: \DateTime::createFromFormat(\DateTimeInterface::ATOM, $body['aanmaakdatum']));

		self::assertSame(
			expected: [
				['info', 'Notification handed to Integriq', ['abonnement' => 'U-1', 'notificationChannel' => 'zaken', 'eventId' => 'ev-1']],
				['info', 'Notification handed to Integriq', ['abonnement' => 'S-2', 'notificationChannel' => 'zaken', 'eventId' => 'ev-1']],
			],
			actual: $this->logged
		);
	}//end testObjectRowsAndFallbackIdsAreDeliveredWithTheWholeNotification()

	/**
	 * An abonnement on another channel, with no channels, without a callback or without any id is skipped silently.
	 *
	 * @return void
	 */
	public function testAbonnementenThatCannotBeDeliveredToAreSkipped(): void {
		$store = $this->store(subscriptions: [
			$this->abonnement(extra: ['kanalen' => [['name' => 'documenten'], ['naam' => 'zaken']]]),
			$this->abonnement(extra: ['kanalen' => null]),
			$this->abonnement(extra: ['callbackUrl' => '   ']),
			$this->abonnement(extra: ['id' => ' ']),
		]);

		$this->publishOn(service: $this->service(store: $store));

		self::assertSame(expected: [], actual: $this->dispatched);
		self::assertSame(expected: [], actual: $this->logged);
	}//end testAbonnementenThatCannotBeDeliveredToAreSkipped()

	/**
	 * A Source request that throws is a refusal carrying the failure, and no delivery is asked for.
	 *
	 * @return void
	 */
	public function testAFailingSourceRequestIsARefusal(): void {
		$this->publishOn(service: $this->service(store: $this->store(subscriptions: [$this->abonnement()]), source: 'throw'));

		self::assertCount(expectedCount: 1, haystack: $this->dispatched);
		self::assertSame(
			expected: [[
				'warning',
				'Notification not delivered: Integriq refused the callback',
				['abonnement' => 'AB-1', 'callbackUrl' => 'https://subscriber.example.com/callback', 'reason' => 'the request failed: integriq broke'],
			]],
			actual: $this->logged
		);
	}//end testAFailingSourceRequestIsARefusal()

	/**
	 * A Source answered with a blank id counts as refused; the logged callback is cut at 100 characters.
	 *
	 * @return void
	 */
	public function testAHandledSourceWithoutAnIdIsRefused(): void {
		$long = 'https://subscriber.example.com/' . str_repeat('x', 200);
		$this->publishOn(service: $this->service(
			store: $this->store(subscriptions: [$this->abonnement(extra: ['callbackUrl' => $long])]),
			source: 'blank'
		));

		self::assertCount(expectedCount: 1, haystack: $this->dispatched);
		self::assertSame(expected: substr($long, 0, 100), actual: $this->logged[0][2]['callbackUrl']);
		self::assertSame(expected: '', actual: $this->logged[0][2]['reason']);
	}//end testAHandledSourceWithoutAnIdIsRefused()

	/**
	 * A delivery request that throws is logged with the failure.
	 *
	 * @return void
	 */
	public function testAFailingDeliveryRequestIsLogged(): void {
		$this->publishOn(service: $this->service(store: $this->store(subscriptions: [$this->abonnement()]), delivery: 'throw'));

		self::assertCount(expectedCount: 2, haystack: $this->dispatched);
		self::assertSame(
			expected: [['warning', 'Notification delivery request failed', ['abonnement' => 'AB-1', 'exception' => 'delivery broke']]],
			actual: $this->logged
		);
	}//end testAFailingDeliveryRequestIsLogged()

	/**
	 * Unhandled, or handled with no matching subscription: the delivery was not routed, and that is logged.
	 *
	 * @return void
	 */
	public function testAnUnroutedDeliveryIsLogged(): void {
		foreach (['unhandled', 'unmatched'] as $answer) {
			$this->logged = [];
			$this->publishOn(service: $this->service(store: $this->store(subscriptions: [$this->abonnement()]), delivery: $answer));

			self::assertSame(
				expected: [['warning', 'Notification not delivered: Integriq did not route it', ['abonnement' => 'AB-1', 'notificationChannel' => 'zaken']]],
				actual: $this->logged,
				message: $answer
			);
		}
	}//end testAnUnroutedDeliveryIsLogged()

	/**
	 * Without Integriq's events nothing is asked of Integriq, and the skipped abonnement is logged.
	 *
	 * @return void
	 */
	public function testWithoutIntegriqNothingIsDispatchedAndTheSkipIsLogged(): void {
		$service = $this->service(store: $this->store(subscriptions: [$this->abonnement()]));

		FunctionShadow::with(
			'class_exists',
			static fn (string $class): bool => $class !== '\\' . NotificatieService::DELIVERY_EVENT && \class_exists($class),
			fn () => $this->publishOn(service: $service)
		);

		self::assertSame(expected: [], actual: $this->dispatched);
		self::assertSame(
			expected: [['warning', 'Notification not delivered: Integriq, which makes outbound calls, is not installed', ['notificationChannel' => 'zaken', 'abonnement' => 'AB-1']]],
			actual: $this->logged
		);
	}//end testWithoutIntegriqNothingIsDispatchedAndTheSkipIsLogged()

	/**
	 * A service whose container resolves the given store.
	 *
	 * @param object                 $store    The object store double.
	 * @param ZgwMappingService|null $mapping  The mapping service, or one answering register 'r' and schema 's'.
	 * @param string                 $source   How Integriq answers a Source request: 'ok', 'throw' or 'blank'.
	 * @param string                 $delivery How Integriq answers a delivery: 'ok', 'throw', 'unhandled' or 'unmatched'.
	 *
	 * @return NotificatieService
	 */
	private function service(object $store, ?ZgwMappingService $mapping = null, string $source = 'ok', string $delivery = 'ok'): NotificatieService {
		\OC::$server = new class($store) {
			/**
			 * @param object $store The object store.
			 */
			public function __construct(private object $store) {
			}

			/**
			 * Resolve the object service.
			 *
			 * @param string $name The service.
			 *
			 * @return object
			 */
			public function get(string $name): object {
				return $this->store;
			}
		};

		if ($mapping === null) {
			$mapping = $this->createMock(ZgwMappingService::class);
			$mapping->method('getMapping')->willReturn(['sourceRegister' => 'r', 'sourceSchema' => 's']);
		}

		return new NotificatieService(zgwMappingService: $mapping, logger: $this->logger(), dispatcher: $this->dispatcher(source: $source, delivery: $delivery));
	}//end service()

	/**
	 * A dispatcher that records each event and answers as asked.
	 *
	 * @param string $source   How a Source request is answered.
	 * @param string $delivery How a delivery request is answered.
	 *
	 * @return IEventDispatcher
	 */
	private function dispatcher(string $source = 'ok', string $delivery = 'ok'): IEventDispatcher {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (object $event) use ($source, $delivery): void {
				$this->dispatched[] = $event;
				if ($event instanceof SourceRequestedEvent) {
					match ($source) {
						'throw' => throw new \RuntimeException('integriq broke'),
						'blank' => $event->setSource(sourceId: '  ', sourceSlug: 'x', created: false),
						default => $event->setSource(sourceId: 'src-1', sourceSlug: 'url-x', created: true),
					};
					return;
				}

				if ($delivery === 'throw') {
					throw new \RuntimeException('delivery broke');
				}

				/** @var DeliveryRequestedEvent $event */
				$event->setHandled(handled: $delivery !== 'unhandled');
				$event->setResultId(resultId: 'ev-1');
				$event->setMatchedSubscriptions(matchedSubscriptions: (int)($delivery !== 'unmatched'));
			}
		);

		return $dispatcher;
	}//end dispatcher()

	/**
	 * A logger that records into $this->logged.
	 *
	 * @return AbstractLogger
	 */
	private function logger(): AbstractLogger {
		$logged = &$this->logged;

		return new class($logged) extends AbstractLogger {
			/**
			 * @param array $logged Where lines go.
			 */
			public function __construct(private array &$logged) {
			}

			/**
			 * Record a line.
			 *
			 * @param mixed              $level   The level.
			 * @param string|\Stringable $message The message.
			 * @param array              $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|\Stringable $message, array $context = []): void {
				$this->logged[] = [(string)$level, (string)$message, $context];
			}
		};
	}//end logger()

	/**
	 * An object store double holding the given abonnementen and recording its calls.
	 *
	 * @param array           $subscriptions The stored abonnementen.
	 * @param \Throwable|null $failure       What the search throws, if anything.
	 *
	 * @return object
	 */
	private function store(array $subscriptions, ?\Throwable $failure = null): object {
		return new class($subscriptions, $failure) {
			/**
			 * The calls made.
			 *
			 * @var array<int, array>
			 */
			public array $calls = [];

			/**
			 * @param array           $subscriptions The stored abonnementen.
			 * @param \Throwable|null $failure       What the search throws.
			 */
			public function __construct(private array $subscriptions, private ?\Throwable $failure) {
			}

			/**
			 * Record the query.
			 *
			 * @param array  $requestParams The request parameters.
			 * @param string $register      The register.
			 * @param string $schema        The schema.
			 *
			 * @return array
			 */
			public function buildSearchQuery(array $requestParams, string $register, string $schema): array {
				$this->calls[] = ['buildSearchQuery', $requestParams, $register, $schema];
				return ['q' => 1];
			}

			/**
			 * Every stored abonnement, or the failure.
			 *
			 * @param array $query The query.
			 *
			 * @return array
			 */
			public function searchObjectsPaginated(array $query): array {
				$this->calls[] = ['searchObjectsPaginated', $query];
				if ($this->failure !== null) {
					throw $this->failure;
				}

				return ['results' => $this->subscriptions];
			}
		};
	}//end store()

	/**
	 * Publish one "zaken create" notification of a status.
	 *
	 * @param NotificatieService $service         The service.
	 * @param array              $characteristics The kenmerken.
	 *
	 * @return void
	 */
	private function publishOn(NotificatieService $service, array $characteristics = []): void {
		$service->publish(
			channel: 'zaken',
			target: [
				'hoofdObject' => 'https://zaken.example.com/zaken/1',
				'resource' => 'status',
				'resourceUrl' => 'https://zaken.example.com/zaken/1/status',
			],
			action: 'create',
			characteristics: $characteristics
		);
	}//end publishOn()

	/**
	 * A stored abonnement on channel "zaken".
	 *
	 * @param array<string, mixed> $extra Fields to override.
	 *
	 * @return array<string, mixed>
	 */
	private function abonnement(array $extra = []): array {
		return array_merge(
			['id' => 'AB-1', 'kanalen' => [['name' => 'zaken']], 'callbackUrl' => 'https://subscriber.example.com/callback'],
			$extra
		);
	}//end abonnement()
}//end class
