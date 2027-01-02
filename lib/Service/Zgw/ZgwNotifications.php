<?php

/**
 * The notifications a ZGW write publishes.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

use OCA\Dossiq\Service\NotificatieService;
use OCA\Dossiq\Service\ZgwService;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Publishes the notification of a ZGW create, update or delete on the API's channel,
 * under the resource's register key.
 *
 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
 */
class ZgwNotifications {

	/**
	 * Per ZGW API, the register key of each resource.
	 *
	 * @var array<string, array<string, string>>
	 */
	private readonly array $resourceKeys;

	/**
	 * Constructor.
	 *
	 * @param NotificatieService                   $notificationService The notification service
	 * @param LoggerInterface                      $logger              Logs a delete whose notification failed
	 * @param array<string, array<string, string>>|null $resourceKeys   Per ZGW API, the register key of each resource
	 *                                                                  (null: every mapped resource)
	 */
	public function __construct(
		private readonly NotificatieService $notificationService,
		private readonly LoggerInterface $logger,
		?array $resourceKeys = null,
	) {
		$this->resourceKeys = ($resourceKeys ?? ZgwService::resourceMap());
	}//end __construct()

	/**
	 * Publish a ZGW notification (non-blocking).
	 *
	 * @param string $zgwApi      The ZGW API group
	 * @param string $resource    The ZGW resource name
	 * @param string $resourceUrl The resource URL
	 * @param string $action      The action (create, update, destroy)
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
	 */
	public function publish(string $zgwApi, string $resource, string $resourceUrl, string $action): void {
		$this->notificationService->publish(
			channel: $zgwApi,
			target: [
				'hoofdObject' => $resourceUrl,
				'resource' => ($this->resourceKeys[$zgwApi][$resource] ?? $resource),
				'resourceUrl' => $resourceUrl,
			],
			action: $action
		);
	}//end publish()

	/**
	 * Publish the notification of a delete that happened, logging a failure instead of answering it.
	 *
	 * @param IRequest $request  The request
	 * @param string   $zgwApi   The ZGW API group
	 * @param string   $resource The ZGW resource name
	 * @param string   $uuid     The deleted object
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-guards-refuse-when-unsure/specs/zgw-business-rules-compliance/spec.md
	 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
	 */
	public function deleted(IRequest $request, string $zgwApi, string $resource, string $uuid): void {
		try {
			$baseUrl = (new ZgwRequestParts())->baseUrl(request: $request, zgwApi: $zgwApi, resource: $resource);
			$this->publish(zgwApi: $zgwApi, resource: $resource, resourceUrl: $baseUrl . '/' . $uuid, action: 'destroy');
		} catch (\Throwable $e) {
			$this->logger->error(
				'ZGW delete of {resource} {uuid} happened, but its notification failed: ' . $e->getMessage(),
				['resource' => $resource, 'uuid' => $uuid, 'exception' => $e]
			);
		}
	}//end deleted()
}//end class
