<?php

/**
 * Dossiq Notificatie Service
 *
 * Handles ZGW notification (NRC) publishing: finds the subscriptions
 * (abonnementen) listening on the channel and hands one delivery per
 * subscription to Integriq, which owns every outbound call (hydra ADR-094).
 *
 * PER ABONNEMENT (decisions of 29 Nov 2026, dossiq-delivers-nothing phase 3):
 * each abonnement gets a Source of its own in Integriq
 * ({@see self::SOURCE_EVENT} with `forRecord()`), holding its callback URL and
 * its Authorization value; the delivery request ({@see self::DELIVERY_EVENT},
 * kind `zgw-notificatie`) names that Source and carries only the notification
 * body. No URL and no credential travels in a payload, and the callback's
 * host is judged by Integriq (Nextcloud's remote-host rule) where the Source
 * is made, so dossiq keeps no HTTP client and no address list of its own here.
 * Without Integriq nothing is delivered, and that is logged.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zgw-api-mapping/spec.md
 * @spec openspec/changes/archive/2026-12-24-dossiq-delivers-nothing/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use DateTime;
use OCA\Dossiq\Kernel\AppIdentity;
use OCP\EventDispatcher\IEventDispatcher;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Service for publishing ZGW notifications to subscribers, through Integriq.
 *
 * @spec openspec/specs/zgw-api-mapping/spec.md
 * @spec openspec/changes/archive/2026-12-24-dossiq-delivers-nothing/tasks.md
 */
class NotificatieService {

	/**
	 * Integriq's find-or-create Source command, named rather than imported so dossiq runs without Integriq.
	 *
	 * @var string
	 */
	public const SOURCE_EVENT = 'OCA\\Integriq\\Event\\SourceRequestedEvent';

	/**
	 * Integriq's delivery-request command (ADR-041), named for the same reason.
	 *
	 * @var string
	 */
	public const DELIVERY_EVENT = 'OCA\\Integriq\\Event\\DeliveryRequestedEvent';

	/**
	 * What this service delivers, as named on the Integriq seam.
	 *
	 * @var string
	 */
	public const DELIVERY_KIND = 'zgw-notificatie';

	/**
	 * The prefix of the discriminator that names an abonnement's own Source.
	 *
	 * @var string
	 */
	public const DISCRIMINATOR_PREFIX = 'abonnement-';

	/**
	 * The request timeout an abonnement's Source gets, in seconds (the old direct POST's).
	 *
	 * @var int
	 */
	private const TIMEOUT = 10;

	/**
	 * The OpenRegister ObjectService (loaded dynamically).
	 *
	 * @var object|null
	 */
	private $objectService = null;

	/**
	 * Constructor.
	 *
	 * @param ZgwMappingService $zgwMappingService The ZGW mapping service
	 * @param LoggerInterface $logger The logger
	 * @param IEventDispatcher $dispatcher Carries the Source and delivery requests to Integriq
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-24-dossiq-delivers-nothing/tasks.md
	 */
	public function __construct(
		private readonly ZgwMappingService $zgwMappingService,
		private readonly LoggerInterface $logger,
		private readonly IEventDispatcher $dispatcher,
	) {
		$this->loadOpenRegisterServices();
	}//end __construct()

	/**
	 * Load OpenRegister services dynamically.
	 *
	 * @return void
	 */
	private function loadOpenRegisterServices(): void {
		try {
			$container = \OC::$server;
			$this->objectService = $container->get(
				'OCA\OpenRegister\Service\ObjectService'
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'NotificatieService: OpenRegister not available',
				['exception' => $e->getMessage()]
			);
		}
	}//end loadOpenRegisterServices()

	/**
	 * Publish a notification for a ZGW resource change.
	 *
	 * Finds all subscriptions matching the kanaal and delivers the
	 * notification payload via HTTP POST to each callback URL.
	 *
	 * @param string               $channel         The channel name (e.g. 'zaken', 'documenten')
	 * @param array<string, string> $target         What changed: `hoofdObject` (the main object URL),
	 *                                              `resource` (the resource name, e.g. 'case', 'status')
	 *                                              and `resourceUrl` (the resource URL).
	 * @param string               $action          The action ('create', 'update', 'destroy')
	 * @param array                $characteristics Optional filter attributes for matching
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function publish(string $channel, array $target, string $action, array $characteristics = []): void {
		$notification = [
			'notificationChannel' => $channel,
			'hoofdObject' => ($target['hoofdObject'] ?? ''),
			'resource' => ($target['resource'] ?? ''),
			'resourceUrl' => ($target['resourceUrl'] ?? ''),
			'action' => $action,
			'aanmaakdatum' => (new DateTime())->format('c'),
			'kenmerken' => $characteristics,
		];

		$this->deliverOrWarn(notification: $notification);
	}//end publish()

	/**
	 * Deliver the notification, logging a warning when delivery fails.
	 *
	 * @param array $notification The notification payload
	 *
	 * @return void
	 */
	private function deliverOrWarn(array $notification): void {
		try {
			$this->deliver(notification: $notification);
		} catch (\Exception $e) {
			$this->logger->warning(
				'Failed to deliver notification',
				[
					'notificationChannel' => $notification['notificationChannel'],
					'action' => $notification['action'],
					'exception' => $e->getMessage(),
				]
			);
		}
	}//end deliverOrWarn()

	/**
	 * Find matching subscriptions and deliver the notification.
	 *
	 * @param array $notification The notification payload
	 *
	 * @return void
	 */
	private function deliver(array $notification): void {
		if ($this->objectService === null) {
			return;
		}

		$abonnementMapping = $this->zgwMappingService->getMapping(
			resourceKey: 'abonnement'
		);
		if ($abonnementMapping === null) {
			return;
		}

		$subscriptions = $this->subscriptions(abonnementMapping: $abonnementMapping);

		$this->deliverToAll(subscriptions: $subscriptions, notification: $notification);
	}//end deliver()

	/**
	 * Every stored subscription.
	 *
	 * @param array $abonnementMapping The abonnement mapping (`sourceRegister`, `sourceSchema`)
	 *
	 * @return array The subscriptions, as stored
	 */
	private function subscriptions(array $abonnementMapping): array {
		$query = $this->objectService->buildSearchQuery(
			requestParams: [],
			register: $abonnementMapping['sourceRegister'],
			schema: $abonnementMapping['sourceSchema']
		);
		$result = $this->objectService->searchObjectsPaginated(query: $query);

		return $result['results'] ?? [];
	}//end subscriptions()

	/**
	 * Deliver the notification to each subscription.
	 *
	 * @param array $subscriptions The subscriptions, as stored
	 * @param array $notification  The notification payload
	 *
	 * @return void
	 */
	private function deliverToAll(array $subscriptions, array $notification): void {
		foreach ($subscriptions as $subscription) {
			$subData = $subscription;
			if (is_array($subscription) === false) {
				$subData = $subscription->jsonSerialize();
			}

			$this->deliverToSubscription(
				subscription: $subData,
				notification: $notification
			);
		}
	}//end deliverToAll()

	/**
	 * Hand the notification for one subscription to Integriq, if the subscription listens to its channel.
	 *
	 * @param array $subscription The subscription data
	 * @param array $notification The notification payload
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-24-dossiq-delivers-nothing/tasks.md
	 */
	private function deliverToSubscription(array $subscription, array $notification): void {
		$target = $this->deliveryTarget(subscription: $subscription, notification: $notification);
		if ($target === null) {
			return;
		}

		$sourceId = $this->sourceFor(
			abonnementId: $target['abonnementId'],
			callbackUrl: $target['callbackUrl'],
			auth: (string)($subscription['auth'] ?? ''),
		);
		if ($sourceId === null) {
			return;
		}

		$this->requestDelivery(abonnementId: $target['abonnementId'], sourceId: $sourceId, notification: $notification);
	}//end deliverToSubscription()

	/**
	 * The callback and abonnement of a subscription that listens to the notification and can be delivered to.
	 *
	 * Null when it does not listen, has no callback or id, or Integriq (which makes the outbound call) is not installed.
	 *
	 * @param array $subscription The subscription data
	 * @param array $notification The notification payload
	 *
	 * @return array{callbackUrl: string, abonnementId: string}|null
	 *
	 * @spec openspec/changes/archive/2026-12-24-dossiq-delivers-nothing/tasks.md
	 */
	private function deliveryTarget(array $subscription, array $notification): ?array {
		if ($this->listensTo(subscription: $subscription, notification: $notification) === false) {
			return null;
		}

		$address = $this->addressOf(subscription: $subscription);
		if ($address === null) {
			return null;
		}

		if ($this->integriqInstalled() === false) {
			$this->logger->warning(
				'Notification not delivered: Integriq, which makes outbound calls, is not installed',
				['notificationChannel' => $notification['notificationChannel'], 'abonnement' => $address['abonnementId']]
			);
			return null;
		}

		return $address;
	}//end deliveryTarget()

	/**
	 * The callback URL and id of a subscription, or null when either is missing.
	 *
	 * @param array $subscription The subscription data
	 *
	 * @return array{callbackUrl: string, abonnementId: string}|null
	 *
	 * @spec openspec/changes/archive/2026-12-24-dossiq-delivers-nothing/tasks.md
	 */
	private function addressOf(array $subscription): ?array {
		$callbackUrl = trim((string)($subscription['callbackUrl'] ?? ''));
		$abonnementId = self::subscriptionId(subscription: $subscription);
		if ($callbackUrl === '' || $abonnementId === '') {
			return null;
		}

		return ['callbackUrl' => $callbackUrl, 'abonnementId' => $abonnementId];
	}//end addressOf()

	/**
	 * Whether Integriq's source and delivery events exist in this instance.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-24-dossiq-delivers-nothing/tasks.md
	 */
	private function integriqInstalled(): bool {
		return class_exists('\\' . self::SOURCE_EVENT) === true && class_exists('\\' . self::DELIVERY_EVENT) === true;
	}//end integriqInstalled()

	/**
	 * The uuid of the abonnement's own Source in Integriq, found, created or updated on request.
	 *
	 * @param string $abonnementId The abonnement's uuid.
	 * @param string $callbackUrl  Its callback URL.
	 * @param string $auth         Its Authorization value, or '' for none.
	 *
	 * @return string|null The Source uuid, or null after logging why there is none.
	 *
	 * @spec openspec/changes/archive/2026-12-24-dossiq-delivers-nothing/tasks.md
	 */
	private function sourceFor(string $abonnementId, string $callbackUrl, string $auth): ?string {
		// Integriq with integriq#4150 or later: forRecord() asks for the abonnement's own Source.
		$eventClass = '\\' . self::SOURCE_EVENT;
		$event = (new $eventClass(
			sourceApp: AppIdentity::APP_ID,
			baseUrl: $callbackUrl,
			purpose: 'the ZGW notificaties callback of an abonnement',
			timeoutSeconds: self::TIMEOUT,
		))->forRecord(discriminator: self::discriminator(abonnementId: $abonnementId), authorization: $auth);

		try {
			$this->dispatcher->dispatchTyped($event);
		} catch (Throwable $e) {
			$event->refuse(refusal: 'the request failed: ' . $e->getMessage());
		}

		$sourceId = trim((string)$event->getSourceId());
		if ($event->isHandled() === false || $sourceId === '') {
			// Integriq refuses a callback whose host this instance may not call, a fragment, or a slug it does not own.
			$this->logger->warning(
				'Notification not delivered: Integriq refused the callback',
				['abonnement' => $abonnementId, 'callbackUrl' => substr($callbackUrl, 0, 100), 'reason' => (string)$event->getRefusal()]
			);
			return null;
		}

		return $sourceId;
	}//end sourceFor()

	/**
	 * Ask Integriq to deliver the notification to the abonnement's Source.
	 *
	 * @param string $abonnementId The abonnement's uuid.
	 * @param string $sourceId     Its Source in Integriq.
	 * @param array  $notification The notification payload
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-24-dossiq-delivers-nothing/tasks.md
	 */
	private function requestDelivery(string $abonnementId, string $sourceId, array $notification): void {
		$event = $this->deliveryEvent(abonnementId: $abonnementId, sourceId: $sourceId, notification: $notification);

		try {
			$this->dispatcher->dispatchTyped($event);
		} catch (Throwable $e) {
			$this->logger->warning('Notification delivery request failed', ['abonnement' => $abonnementId, 'exception' => $e->getMessage()]);
			return;
		}

		if ($event->isHandled() === false || (int)$event->getMatchedSubscriptions() === 0) {
			$this->logger->warning(
				'Notification not delivered: Integriq did not route it',
				['abonnement' => $abonnementId, 'notificationChannel' => $notification['notificationChannel']]
			);
			return;
		}

		$this->logger->info(
			'Notification handed to Integriq',
			['abonnement' => $abonnementId, 'notificationChannel' => $notification['notificationChannel'], 'eventId' => (string)$event->getResultId()]
		);
	}//end requestDelivery()

	/**
	 * The delivery request for one abonnement: its Source and the notification, nothing else.
	 *
	 * @param string $abonnementId The abonnement's uuid.
	 * @param string $sourceId     Its Source in Integriq.
	 * @param array  $notification The notification payload
	 *
	 * @return object The DeliveryRequestedEvent.
	 */
	private function deliveryEvent(string $abonnementId, string $sourceId, array $notification): object {
		$eventClass = '\\' . self::DELIVERY_EVENT;
		$mapping = (array)$this->zgwMappingService->getMapping(resourceKey: 'abonnement');

		return new $eventClass(
			sourceApp: AppIdentity::APP_ID,
			subjectRegister: (string)($mapping['sourceRegister'] ?? ''),
			subjectSchema: (string)($mapping['sourceSchema'] ?? ''),
			subjectId: $abonnementId,
			subjectLabel: 'abonnement ' . $abonnementId,
			deliveryKind: self::DELIVERY_KIND,
			channel: (string)$notification['notificationChannel'],
			payload: ['targetSource' => $sourceId, 'body' => $notification],
			correlationId: bin2hex(random_bytes(16)),
			externalReference: (string)$notification['resourceUrl'],
		);
	}//end deliveryEvent()

	/**
	 * The uuid of a stored subscription.
	 *
	 * @param array $subscription The subscription data
	 *
	 * @return string The uuid, or '' when it has none.
	 */
	private static function subscriptionId(array $subscription): string {
		$id = ($subscription['id'] ?? $subscription['uuid'] ?? $subscription['@self']['id'] ?? '');

		return trim((string)$id);
	}//end subscriptionId()

	/**
	 * The discriminator of an abonnement's own Source: letters, digits and dashes only.
	 *
	 * @param string $abonnementId The abonnement's uuid.
	 *
	 * @return string The discriminator.
	 *
	 * @spec openspec/changes/archive/2026-12-24-dossiq-delivers-nothing/tasks.md
	 */
	public static function discriminator(string $abonnementId): string {
		$safe = trim((string)preg_replace('/[^A-Za-z0-9-]+/', '-', $abonnementId), '-');

		return substr(self::DISCRIMINATOR_PREFIX . strtolower($safe), 0, 64);
	}//end discriminator()

	/**
	 * Whether the subscription listens to the notification's channel.
	 *
	 * @param array $subscription The subscription.
	 * @param array $notification The notification.
	 *
	 * @return bool
	 */
	private function listensTo(array $subscription, array $notification): bool {
		foreach (($subscription['kanalen'] ?? []) as $channelConfig) {
			if (($channelConfig['name'] ?? '') === $notification['notificationChannel']) {
				return true;
			}
		}

		return false;
	}//end listensTo()
}//end class
