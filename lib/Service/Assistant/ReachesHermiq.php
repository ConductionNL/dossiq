<?php

/**
 * Dossiq Reaches Hermiq.
 *
 * The parts every thin Hermiq client shares: its collaborators, the
 * availability gate and the authenticated JSON POST to one Hermiq endpoint.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Assistant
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
 *
 * @spec openspec/specs/case-assistant-via-hermiq/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Assistant;

use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;

/**
 * Shared plumbing of the thin clients that call a local Hermiq endpoint.
 *
 * @spec openspec/specs/case-assistant-via-hermiq/spec.md
 */
trait ReachesHermiq {
	/**
	 * Constructor.
	 *
	 * @param IClientService  $clientService HTTP client factory.
	 * @param IURLGenerator   $urlGenerator  Resolves this Nextcloud instance's own base URL.
	 * @param IAppConfig      $appConfig     App config (service-account credentials).
	 * @param IAppManager     $appManager    Resolves whether Hermiq is installed+enabled.
	 * @param LoggerInterface $logger        Structured logger.
	 */
	public function __construct(
		private readonly IClientService $clientService,
		private readonly IURLGenerator $urlGenerator,
		private readonly IAppConfig $appConfig,
		private readonly IAppManager $appManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether Hermiq is installed and enabled for the current user.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/case-assistant-via-hermiq/spec.md
	 */
	public function isAvailable(): bool {
		return $this->appManager->isEnabledForUser('hermiq');
	}//end isAvailable()

	/**
	 * POST one JSON payload to a Hermiq endpoint as the service account.
	 *
	 * @param string               $caller  The client's name, for the log.
	 * @param string               $path    The endpoint path on this instance.
	 * @param array<string, mixed> $payload The JSON body.
	 *
	 * @return array{0: HermiqServiceCall, 1: IResponse} The call and its response.
	 *
	 * @throws HermiqAssistantException On misconfiguration or transport failure.
	 */
	private function postToHermiq(string $caller, string $path, array $payload): array {
		$call = new HermiqServiceCall(logger: $this->logger, caller: $caller);
		$call->requireAvailable(available: $this->isAvailable());
		$credentials = $call->credentialsFrom(appConfig: $this->appConfig);
		$call->requireCredentials(credentials: $credentials);

		$url = rtrim($this->urlGenerator->getBaseUrl(), '/') . $path;
		$post = new HermiqPost(url: $url, options: $call->postOptions(credentials: $credentials, json: $payload));

		return [$call, $call->send(clients: $this->clientService, post: $post)];
	}//end postToHermiq()
}//end trait
