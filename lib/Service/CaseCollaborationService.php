<?php

/**
 * Dossiq Case Federated Collaboration Service
 *
 * Async, append-only collaboration activity stream scoped to one federated
 * case share, postable by both the owning org (local session) and the
 * remote org (the share's scoped bearer token). Real-time co-editing is
 * explicitly out of scope — see design.md §6.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/federated-case-collaboration/spec.md#shared-activity-stream-is-async-append-only-scoped-to-one-federated-share
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use DateTime;
use OCA\Dossiq\Kernel\Contracts\CaseCollaborationServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Post/list collaboration-activity entries on a federated case share.
 *
 * @spec openspec/specs/federated-case-collaboration/spec.md
 */
class CaseCollaborationService implements CaseCollaborationServiceInterface {

	/**
	 * What a token-authorised remote call reads and writes with: no read rules,
	 * no organisation. The remote org's instance calls the public route with no
	 * Nextcloud session, so OpenRegister's read rules would hide the share from
	 * it; the token, resolved against exactly one share, is the authorisation.
	 */
	private const TOKEN_SCOPE = ['_rbac' => false, '_multitenancy' => false];
	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService The settings service
	 * @param IAppManager $appManager The app manager
	 * @param ContainerInterface $container The DI container
	 * @param LoggerInterface $logger The logger
	 * @param TenantAuditTrailService $tenantAuditTrail Audit-trail emitter
	 *
	 * @return void
	 */
	public function __construct(
		private SettingsService $settingsService,
		private IAppManager $appManager,
		private ContainerInterface $container,
		private LoggerInterface $logger,
		private TenantAuditTrailService $tenantAuditTrail,
	) {
	}//end __construct()

	/**
	 * Post a local (session-authenticated) activity entry. The caller MUST
	 * already have authorised the request against the share's caseId
	 * (ADR-005) before calling this — this method trusts $actorUserId.
	 *
	 * @param string $federatedShareId The caseFederatedShare UUID
	 * @param string $actorUserId The posting user's NC user id
	 * @param string $message The activity message
	 *
	 * @return array The updated activity stream, or an error array
	 *
	 * @spec openspec/specs/federated-case-collaboration/spec.md#a-local-handler-posts-an-activity-entry
	 */
	public function postLocalActivity(string $federatedShareId, string $actorUserId, string $message): array {
		return $this->appendEntry(
			federatedShareId: $federatedShareId,
			entry: [
				'actor' => $actorUserId,
				'actorType' => 'local',
				'cloudId' => '',
				'message' => $message,
				'createdAt' => (new DateTime())->format('c'),
			],
		);
	}//end postLocalActivity()

	/**
	 * Post a remote activity entry, authenticated via the federated share's
	 * scoped bearer token. Fails closed on any resolution mismatch: unknown
	 * token, revoked/declined share, wrong direction, or a token minted for
	 * a DIFFERENT federated share.
	 *
	 * @param string $shareToken The scoped bearer token
	 * @param string $federatedShareId The caseFederatedShare UUID the caller claims to post to
	 * @param string $message The activity message
	 *
	 * @return array The updated activity stream, or an error array
	 *
	 * @spec openspec/specs/federated-case-collaboration/spec.md#a-remote-org-posts-an-activity-entry-via-its-scoped-token
	 * @spec openspec/specs/federated-case-collaboration/spec.md#scenario-the-token-not-a-session-is-what-lets-the-remote-org-in
	 */
	public function postRemoteActivity(string $shareToken, string $federatedShareId, string $message): array {
		$resolved = $this->resolveRemoteToken(shareToken: $shareToken, federatedShareId: $federatedShareId);
		if ($resolved === null) {
			return ['error' => 'Invalid, unauthorized or revoked federated share token'];
		}

		return $this->appendEntry(
			federatedShareId: $federatedShareId,
			scope: self::TOKEN_SCOPE,
			entry: [
				'actor' => $resolved['sharedWith'],
				'actorType' => 'remote',
				'cloudId' => $resolved['sharedWith'],
				'message' => $message,
				'createdAt' => (new DateTime())->format('c'),
			],
		);
	}//end postRemoteActivity()

	/**
	 * List the activity entries for a federated share (local, session
	 * already authorised by the controller).
	 *
	 * @param string $federatedShareId The caseFederatedShare UUID
	 *
	 * @return array The activity entries (empty array when none/unavailable)
	 *
	 * @spec openspec/specs/federated-case-collaboration/spec.md#shared-activity-stream-is-async-append-only-scoped-to-one-federated-share
	 */
	public function listActivity(string $federatedShareId): array {
		return $this->entriesOf(federatedShareId: $federatedShareId, scope: []);
	}//end listActivity()

	/**
	 * The activity entries of a federated share, read in the given scope.
	 *
	 * @param string              $federatedShareId The caseFederatedShare UUID
	 * @param array<string, bool> $scope            The scope-lifting flags, or none
	 *
	 * @return array The activity entries (empty array when none/unavailable)
	 *
	 * @spec openspec/specs/federated-case-collaboration/spec.md#scenario-the-token-not-a-session-is-what-lets-the-remote-org-in
	 */
	private function entriesOf(string $federatedShareId, array $scope): array {
		$activity = $this->findActivityObject(federatedShareId: $federatedShareId, scope: $scope);
		if ($activity === null) {
			return [];
		}

		return (array)($activity['entries'] ?? []);
	}//end entriesOf()

	/**
	 * List the activity entries for a federated share via a remote bearer
	 * token (same resolution guard as {@see postRemoteActivity()}).
	 *
	 * @param string $shareToken The scoped bearer token
	 * @param string $federatedShareId The caseFederatedShare UUID
	 *
	 * @return array The activity entries, or an error array
	 *
	 * @spec openspec/specs/federated-case-collaboration/spec.md#shared-activity-stream-is-async-append-only-scoped-to-one-federated-share
	 * @spec openspec/specs/federated-case-collaboration/spec.md#scenario-the-token-not-a-session-is-what-lets-the-remote-org-in
	 */
	public function listRemoteActivity(string $shareToken, string $federatedShareId): array {
		$resolved = $this->resolveRemoteToken(shareToken: $shareToken, federatedShareId: $federatedShareId);
		if ($resolved === null) {
			return ['error' => 'Invalid, unauthorized or revoked federated share token'];
		}

		return ['entries' => $this->entriesOf(federatedShareId: $federatedShareId, scope: self::TOKEN_SCOPE)];
	}//end listRemoteActivity()

	/**
	 * Append one entry to a federated share's activity stream, creating the
	 * `caseFederatedActivity` object on first use. Append-only: existing
	 * entries are never rewritten.
	 *
	 * @param string $federatedShareId The caseFederatedShare UUID
	 * @param array<string, mixed> $entry The entry to append
	 * @param array<string, bool> $scope The scope-lifting flags, or none
	 *
	 * @return array The updated activity object data, or an error array
	 *
	 * @spec openspec/specs/federated-case-collaboration/spec.md#scenario-the-token-not-a-session-is-what-lets-the-remote-org-in
	 */
	private function appendEntry(string $federatedShareId, array $entry, array $scope = []): array {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return ['error' => 'Federated case collaboration requires the OpenRegister federation leaf'];
		}

		$register = $this->settingsService->getConfigValue('register');
		$shareSchema = $this->settingsService->getConfigValue('case_federated_share_schema');
		$activitySchema = $this->settingsService->getConfigValue('case_federated_activity_schema');
		if (empty($register) === true || empty($shareSchema) === true || empty($activitySchema) === true) {
			return ['error' => 'Federated case collaboration is not configured'];
		}

		return $this->appendToShare(
			store: new FederatedActivityStore(
				objectService: $objectService,
				register: $register,
				shareSchema: $shareSchema,
				activitySchema: $activitySchema,
				scope: $scope,
			),
			federatedShareId: $federatedShareId,
			entry: $entry,
		);
	}//end appendEntry()

	/**
	 * Append one entry to a share that is found and not revoked.
	 *
	 * @param FederatedActivityStore $store            The object service, register and schemas
	 * @param string                 $federatedShareId The caseFederatedShare UUID
	 * @param array<string, mixed>   $entry            The entry to append
	 *
	 * @return array The updated activity object data, or an error array
	 *
	 * @spec openspec/specs/federated-case-collaboration/spec.md#scenario-the-token-not-a-session-is-what-lets-the-remote-org-in
	 */
	private function appendToShare(FederatedActivityStore $store, string $federatedShareId, array $entry): array {
		$shareObj = $store->shareObject(federatedShareId: $federatedShareId);
		if ($shareObj === null) {
			return ['error' => 'Federated share not found'];
		}

		$shareData = $this->asArray(value: $shareObj);

		if (($shareData['status'] ?? '') === 'revoked') {
			return ['error' => 'This federated share has been revoked'];
		}

		$activity = $this->activityWithEntry(federatedShareId: $federatedShareId, shareData: $shareData, entry: $entry, scope: $store->scope);

		return $this->storeActivity(store: $store, activity: $activity, entry: $entry);
	}//end appendToShare()

	/**
	 * The share's activity object, created when absent, with the entry appended.
	 *
	 * @param string               $federatedShareId The caseFederatedShare UUID
	 * @param array<string, mixed> $shareData        The share object data
	 * @param array<string, mixed> $entry            The entry to append
	 * @param array<string, bool>  $scope            The scope-lifting flags, or none
	 *
	 * @return array<string, mixed> The activity object, not yet saved
	 *
	 * @spec openspec/specs/federated-case-collaboration/spec.md#scenario-the-token-not-a-session-is-what-lets-the-remote-org-in
	 */
	private function activityWithEntry(string $federatedShareId, array $shareData, array $entry, array $scope): array {
		$activity = $this->findActivityObject(federatedShareId: $federatedShareId, scope: $scope);
		if ($activity === null) {
			$activity = [
				'federatedShareId' => $federatedShareId,
				'caseId' => (string)($shareData['caseId'] ?? ''),
				'entries' => [],
			];
		}

		$entries = (array)($activity['entries'] ?? []);
		$entries[] = $entry;
		$activity['entries'] = $entries;
		$activity['lastActivityAt'] = $entry['createdAt'];

		return $activity;
	}//end activityWithEntry()

	/**
	 * Save the activity object and emit the audit trail entry for the post.
	 *
	 * @param FederatedActivityStore $store    The object service, register and activity schema
	 * @param array<string, mixed>   $activity The activity object
	 * @param array<string, mixed>   $entry    The entry appended
	 *
	 * @return array The updated activity object data
	 *
	 * @spec openspec/specs/federated-case-collaboration/spec.md#scenario-the-token-not-a-session-is-what-lets-the-remote-org-in
	 */
	private function storeActivity(FederatedActivityStore $store, array $activity, array $entry): array {
		$result = $store->objectService->saveObject(
			$activity,
			new ObjectSaveOptions(target: new ObjectFindTarget(register: (int)$store->register, schema: (int)$store->activitySchema)),
			...$store->scope
		);
		$resultData = $this->asArray(value: $result);

		$this->tenantAuditTrail->emit(
			[
				'action' => 'federated_case_activity_posted',
				'actor' => $entry['actor'],
				'role' => $entry['actorType'],
				'resource' => (string)($activity['caseId'] ?? ''),
				'tenantId' => (string)($entry['cloudId'] ?? ''),
			]
		);

		return $resultData;
	}//end storeActivity()

	/**
	 * Normalise an OpenRegister return value to its array form — OR hands back
	 * either a plain array or a JsonSerializable entity depending on the call.
	 *
	 * @param mixed $value The array or JsonSerializable entity to normalise
	 *
	 * @return array The array form of the value
	 */
	private function asArray(mixed $value): array {
		if (is_array($value) === true) {
			return $value;
		}

		return $value->jsonSerialize();
	}//end asArray()

	/**
	 * Find the caseFederatedActivity object for a share, if any.
	 *
	 * @param string              $federatedShareId The caseFederatedShare UUID
	 * @param array<string, bool> $scope            The scope-lifting flags, or none
	 *
	 * @return array|null The activity object data, or null when none exists yet
	 *
	 * @spec openspec/specs/federated-case-collaboration/spec.md#scenario-the-token-not-a-session-is-what-lets-the-remote-org-in
	 */
	private function findActivityObject(string $federatedShareId, array $scope = []): ?array {
		$objectService = $this->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		$activitySchema = $this->settingsService->getConfigValue('case_federated_activity_schema');
		if ($objectService === null || empty($register) === true || empty($activitySchema) === true) {
			return null;
		}

		try {
			$matches = $objectService->findAll(
				['filters' => ['register' => (int)$register, 'schema' => (int)$activitySchema, 'federatedShareId' => $federatedShareId]],
				...$scope
			);
		} catch (\Throwable $e) {
			return null;
		}

		foreach ((array)$matches as $match) {
			if (is_array($match) === true) {
				return $match;
			}

			return $match->jsonSerialize();
		}

		return null;
	}//end findActivityObject()

	/**
	 * Resolve a remote bearer token against a claimed federated share id.
	 * Requires an OUTGOING, non-revoked/declined OR FederatedShare whose
	 * objectUri tail matches the claimed caseFederatedShare uuid exactly —
	 * a token minted for a different share can never post/read here.
	 *
	 * Permissions ('read' vs 'read-write') are deliberately NOT checked:
	 * the collaboration activity stream is a bounded side-channel distinct
	 * from case-object access (design.md §3) — a read-only case-summary
	 * share still lets its remote counterpart participate in the async
	 * activity stream.
	 *
	 * @param string $shareToken The scoped bearer token
	 * @param string $federatedShareId The claimed caseFederatedShare uuid
	 *
	 * @return array{sharedWith: string}|null The resolved grant, or null when invalid
	 */
	private function resolveRemoteToken(string $shareToken, string $federatedShareId): ?array {
		$shareMapper = $this->getFederatedShareMapper();
		if ($shareMapper === null || $this->namesAShare(shareToken: $shareToken, federatedShareId: $federatedShareId) === false) {
			return null;
		}

		try {
			$share = $shareMapper->findByToken($shareToken);
		} catch (\Throwable $e) {
			return null;
		}

		return $this->sharedWithOf(share: $share, federatedShareId: $federatedShareId);
	}//end resolveRemoteToken()

	/**
	 * Who an outgoing, live share of this federated share was made with.
	 *
	 * @param object $share            The federated share found by its token.
	 * @param string $federatedShareId The federated share id the caller names.
	 *
	 * @return array{sharedWith: string}|null Null when the share is not outgoing, not live, or of another id.
	 */
	private function sharedWithOf(object $share, string $federatedShareId): ?array {
		if ($share->getDirection() !== 'outgoing') {
			return null;
		}

		if (in_array($share->getStatus(), ['revoked', 'declined'], true) === true) {
			return null;
		}

		$objectUri = (string)$share->getObjectUri();
		$parts = explode('/', rtrim($objectUri, '/'));
		$uuid = (string)end($parts);
		if ($uuid !== $federatedShareId) {
			return null;
		}

		return ['sharedWith' => (string)$share->getSharedWith()];
	}//end sharedWithOf()

	/**
	 * Whether both the share token and the federated share id are given.
	 *
	 * @param string $shareToken       The share token.
	 * @param string $federatedShareId The federated share id.
	 *
	 * @return bool
	 */
	private function namesAShare(string $shareToken, string $federatedShareId): bool {
		return $shareToken !== '' && $federatedShareId !== '';
	}//end namesAShare()

	/**
	 * Resolve OpenRegister's ObjectService.
	 *
	 * @return object|null The ObjectService, or null when unavailable
	 */
	private function getObjectService(): ?object {
		if ($this->appManager->isInstalled('openregister') === false) {
			return null;
		}

		try {
			return $this->container->get('OCA\OpenRegister\Service\ObjectService');
		} catch (\Throwable $e) {
			$this->logger->warning(
				'CaseCollaborationService: ObjectService unavailable',
				['exception' => $e->getMessage()]
			);
			return null;
		}
	}//end getObjectService()

	/**
	 * Resolve OpenRegister's FederatedShareMapper. Returns null (fail
	 * closed) when OR or its federation classes are unavailable.
	 *
	 * @return object|null The OR FederatedShareMapper, or null
	 */
	private function getFederatedShareMapper(): ?object {
		if ($this->appManager->isInstalled('openregister') === false) {
			return null;
		}

		try {
			$mapper = $this->container->get('OCA\OpenRegister\Db\FederatedShareMapper');
			if (method_exists($mapper, 'findByToken') === false) {
				return null;
			}

			return $mapper;
		} catch (\Throwable $e) {
			$this->logger->warning(
				'CaseCollaborationService: OR FederatedShareMapper unavailable',
				['exception' => $e->getMessage()]
			);
			return null;
		}
	}//end getFederatedShareMapper()
}//end class
