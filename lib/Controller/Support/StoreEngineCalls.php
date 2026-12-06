<?php

/**
 * Dossiq StoreEngineCalls
 *
 * Dossiq's calls on OpenRegister's store engine: search, resolve and publish.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dossiq-store-surface/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\OpenRegister\AppHost\Service\GenericStoreService;
use OCA\OpenRegister\AppHost\Service\StoreDescriptor;
use OCA\OpenRegister\AppHost\Service\StoreListing;
use OCA\OpenRegister\AppHost\Store\StoreActionAuthorizer;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUser;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Search, resolve and publish through the engine's store service, with dossiq's descriptor.
 *
 * @spec openspec/specs/dossiq-store-surface/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
class StoreEngineCalls {

	/**
	 * Constructor.
	 *
	 * @param GenericStoreService        $storeService     Engine-owned store discovery client.
	 * @param LoggerInterface            $logger           PSR logger.
	 * @param StoreActionAuthorizer|null $actionAuthorizer Decides who may publish (OpenRegister); absent, nobody may.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly GenericStoreService $storeService,
		private readonly LoggerInterface $logger,
		private readonly ?StoreActionAuthorizer $actionAuthorizer = null,
	) {
	}//end __construct()

	/**
	 * Dossiq's store parameters.
	 *
	 * @return StoreDescriptor
	 *
	 * @spec openspec/specs/dossiq-store-surface/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function descriptor(): StoreDescriptor {
		return new StoreDescriptor(
			listing: new StoreListing(
				appId: AppIdentity::APP_ID,
				schema: 'case-type-template',
				defaultRegister: 'dossiq',
				cardFields: [
					'slug' => 'slug',
					'title' => 'title',
					'description' => 'description',
					'kind' => 'kind',
					'category' => 'category',
					'version' => 'version',
					'publisher' => 'publisher',
				]
			)
		);
	}//end descriptor()

	/**
	 * The cards the engine finds for a query and kind.
	 *
	 * @param string|null $query The search text.
	 * @param string|null $kind  The kind filter.
	 *
	 * @return JSONResponse 200 with `{outcome, cards}`, also when the registry is unreachable.
	 *
	 * @spec openspec/specs/dossiq-store-surface/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function search(?string $query, ?string $kind): JSONResponse {
		try {
			$result = $this->storeService->search(
				descriptor: $this->descriptor(),
				query: $query,
				kind: $kind
			);
		} catch (Throwable $e) {
			return $this->searchFailed(exception: $e);
		}

		return new JSONResponse(
			data: ['outcome' => $result['outcome'], 'cards' => $result['cards']],
			statusCode: Http::STATUS_OK
		);
	}//end search()

	/**
	 * Detail to the log, generic outcome to the browser: a registry's
	 * internals are not the caller's business.
	 *
	 * @param Throwable $exception The failure.
	 *
	 * @return JSONResponse 200 with the unreachable outcome and no cards.
	 *
	 * @spec openspec/specs/dossiq-store-surface/spec.md
	 */
	private function searchFailed(Throwable $exception): JSONResponse {
		$this->logger->error('Dossiq store: search failed: ' . $exception->getMessage());
		return new JSONResponse(
			data: ['outcome' => GenericStoreService::OUTCOME_UNREACHABLE, 'cards' => []],
			statusCode: Http::STATUS_OK
		);
	}//end searchFailed()

	/**
	 * The store item for a slug, or null when the engine cannot resolve it (logged).
	 *
	 * @param string $slug The remote item slug.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/dossiq-store-surface/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function resolve(string $slug): ?array {
		try {
			return $this->storeService->resolve(descriptor: $this->descriptor(), slug: $slug);
		} catch (Throwable $e) {
			$this->logger->error('Dossiq store: resolve failed: ' . $e->getMessage());
			return null;
		}
	}//end resolve()

	/**
	 * Publish an item for a signed-in caller, or refuse one the store does not admit.
	 *
	 * @param IUser $user The caller.
	 * @param mixed $item The posted item.
	 *
	 * @return JSONResponse `{outcome, slug}`; 403 not admitted, 400 without an item.
	 *
	 * @spec openspec/specs/dossiq-store-surface/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function publish(IUser $user, mixed $item): JSONResponse {
		$descriptor = $this->descriptor();
		$refusal = $this->publishRefusal(descriptor: $descriptor, user: $user);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->publishItem(descriptor: $descriptor, item: $item);
	}//end publish()

	/**
	 * Refuse (403) a caller the store's publish groups do not admit, and
	 * everyone when no authorizer is wired.
	 *
	 * @param StoreDescriptor $descriptor This app's store descriptor.
	 * @param IUser           $user       The caller.
	 *
	 * @return JSONResponse|null The refusal, or null when the caller may publish.
	 *
	 * @spec openspec/specs/dossiq-store-surface/spec.md
	 */
	private function publishRefusal(StoreDescriptor $descriptor, IUser $user): ?JSONResponse {
		if ($this->actionAuthorizer === null
			|| $this->actionAuthorizer->canPublish(descriptor: $descriptor, user: $user) === false
		) {
			return new JSONResponse(
				data: ['outcome' => 'forbidden', 'slug' => ''],
				statusCode: Http::STATUS_FORBIDDEN
			);
		}

		return null;
	}//end publishRefusal()

	/**
	 * Hand the item to the engine; without an item it is a 400.
	 *
	 * @param StoreDescriptor $descriptor This app's store descriptor.
	 * @param mixed           $item       The posted item.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/dossiq-store-surface/spec.md
	 */
	private function publishItem(StoreDescriptor $descriptor, mixed $item): JSONResponse {
		if (is_array($item) === false) {
			return new JSONResponse(
				data: ['outcome' => GenericStoreService::OUTCOME_NOT_PUBLISHABLE, 'slug' => ''],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		return new JSONResponse(
			data: $this->storeService->publish(descriptor: $descriptor, payload: $item),
			statusCode: Http::STATUS_OK
		);
	}//end publishItem()
}//end class
