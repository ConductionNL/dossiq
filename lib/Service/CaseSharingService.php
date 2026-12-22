<?php

/**
 * Dossiq Case Sharing Service
 *
 * Service for managing case shares, token generation, and permission enforcement.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\CaseSharingServiceInterface;
use OCA\Dossiq\Service\CaseShare\ShareStore;
use OCA\Dossiq\Service\Custody\CaseTransferConsentGate;
use OCA\Dossiq\Service\Sharing\CaseAccessLinkService;
use OCA\Dossiq\Service\Sharing\CaseLinkShares;
use OCA\Dossiq\Service\Sharing\FederatedCaseShareService;
use OCA\Dossiq\Service\Sharing\OpenRegisterSharingGateway;
use Psr\Log\LoggerInterface;
use Override;

/**
 * Entry point for case sharing, and the owner of the in-app partner hand-off.
 *
 * Dossiq shares a case in three distinct ways, each with its own trust model,
 * and this class is the seam between them:
 *
 *  - a PUBLIC access link, delegated to {@see CaseAccessLinkService}, which
 *    mints nothing itself: OpenRegister owns the anchor, the expiry, the
 *    password and the revoke (openregister#3817);
 *  - a PARTNER-organisation hand-off, owned here, because org-to-org case
 *    hand-off inside one instance is zaak-domain logic and carries no public
 *    token (ADR-022);
 *  - a FEDERATED (OCM) share, delegated to {@see FederatedCaseShareService},
 *    which crosses an org boundary and therefore shares a redacted snapshot
 *    rather than the live case.
 *
 * Access decisions for all three are OpenRegister's, asked through {@see CaseAccessQuestionInterface}, and every
 * reach into OpenRegister goes through {@see OpenRegisterSharingGateway}.
 *
 * @spec openspec/specs/federated-case-collaboration/spec.md
 */
class CaseSharingService implements CaseSharingServiceInterface {
	/**
	 * Hard-coded allow-list of case-summary fields that may ever cross a
	 * federation boundary. A field NOT in this list is rejected outright by
	 * {@see createFederatedShare()} — never silently dropped. `@self` and
	 * `relations` are deliberately never included: the fleet lesson is that
	 * a relations mirror can leak writeOnly fields, so it is excluded by
	 * construction rather than filtered after the fact.
	 *
	 * This constant stays on CaseSharingService: it is the documented source
	 * of truth that `src/utils/federatedShareHelpers.js` mirrors by name.
	 *
	 * @var string[]
	 */
	public const FEDERATION_ALLOWED_FIELDS = [
		'title',
		'description',
		'status',
		'caseType',
		'priority',
		'dueDate',
		'requestedDate',
	];

	/**
	 * Constructor for the CaseSharingService.
	 *
	 * @param SettingsService $settingsService The settings service
	 * @param OpenRegisterSharingGateway $gateway OpenRegister resolution for the sharing surface
	 * @param CaseAccessQuestionInterface $caseAccess Asks OpenRegister whether the caller may act on the case
	 * @param CaseAccessLinkService $accessLinks Public access links over the case
	 * @param CaseLinkShares $linkShares The share records those links are stored on
	 * @param FederatedCaseShareService $federatedShares Cross-org (OCM) case shares
	 * @param CaseTransferConsentGate $consent Whether this case may reach this partner at all
	 * @param LoggerInterface $logger The logger
	 *
	 * @return void
	 */
	public function __construct(
		private SettingsService $settingsService,
		private OpenRegisterSharingGateway $gateway,
		private CaseAccessQuestionInterface $caseAccess,
		private CaseAccessLinkService $accessLinks,
		private CaseLinkShares $linkShares,
		private FederatedCaseShareService $federatedShares,
		private CaseTransferConsentGate $consent,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Check whether a given user may access a case for sharing purposes.
	 *
	 * The case's declared `handle` verb decides (its assignee, administrators),
	 * asked of OpenRegister; no OpenRegister is no (case-access-declared-not-guarded 3.3).
	 *
	 * @param string $caseId The case UUID
	 * @param string $userId The caller's user ID
	 *
	 * @return bool True when the user may proceed
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[Override]
	public function canUserAccessCase(string $caseId, string $userId): bool {
		return $this->caseAccess->allowsUserToHandle(caseId: $caseId, userId: $userId);
	}//end canUserAccessCase()

	/**
	 * Share a case with somebody who has no account, by minting an
	 * OpenRegister access link over it.
	 *
	 * Each document named on the share mints its own `file` link, so an
	 * outsider who needs one report does not receive the dossier.
	 *
	 * @param string $caseId The UUID of the case to share
	 * @param string $label Human-readable label for the link
	 * @param string $createdBy User ID of the creator
	 * @param string|null $expiresAt ISO 8601 date the share stops opening
	 * @param array<int, string> $capabilities What the holder may do
	 * @param string|null $password An optional password, checked at use
	 * @param array<int, string> $sharedDocuments File ids to share beside the case
	 * @param array<string, mixed> $extra Extra fields to record on the share
	 *
	 * @return array The stored share plus the link, or an error array.
	 *
	 * @spec openspec/specs/case-share-via-shares-leaf/spec.md#requirement-a-case-share-mints-an-openregister-access-link-req-cal-01
	 */
	#[Override]
	public function createTokenShare(
		string $caseId,
		string $label,
		string $createdBy,
		?string $expiresAt = null,
		array $capabilities = CaseAccessLinkService::DEFAULT_CAPABILITIES,
		?string $password = null,
		array $sharedDocuments = [],
		array $extra = [],
	): array {
		$share = [
			'caseId' => $caseId,
			'label' => $label,
			'createdBy' => $createdBy,
			'expiresAt' => $expiresAt,
			'password' => $password,
			'extra' => $extra,
		];

		return $this->mintTokenShare(share: $share, grant: ['capabilities' => $capabilities, 'documents' => $sharedDocuments]);
	}//end createTokenShare()

	/**
	 * Mint the link and the document links of a token share, then record it.
	 *
	 * @param array<string, mixed>                                                  $share The share being created.
	 * @param array{capabilities: array<int, string>, documents: array<int, string>} $grant What the holder may do,
	 *                                                                                     and the file ids to share
	 *                                                                                     beside the case.
	 *
	 * @return array<string, mixed> The recorded share, or `{error}`.
	 */
	private function mintTokenShare(array $share, array $grant): array {
		$link = $this->mintCaseLink(share: $share, capabilities: $grant['capabilities']);
		if (isset($link['error']) === true) {
			return $link;
		}

		$share['link'] = $link;
		$share['documents'] = $this->documentLinks(share: $share, fileIds: $grant['documents']);

		return $this->recordTokenShare(share: $share);
	}//end mintTokenShare()

	/**
	 * Mint the access link over the case itself.
	 *
	 * @param array<string, mixed> $share        The share being made.
	 * @param array<int, string>   $capabilities What the holder may do.
	 *
	 * @return array<string, mixed> The link, or an error array.
	 */
	private function mintCaseLink(array $share, array $capabilities): array {
		return $this->accessLinks->mintCaseLink(
			caseId: $share['caseId'],
			userId: $share['createdBy'],
			capabilities: $capabilities,
			terms: ['expiresAt' => $share['expiresAt'], 'password' => $share['password'], 'label' => $this->linkLabel(share: $share)]
		);
	}//end mintCaseLink()

	/**
	 * The label the links carry: the share's label, or none when it is blank.
	 *
	 * @param array<string, mixed> $share The share being made.
	 *
	 * @return string|null
	 */
	private function linkLabel(array $share): ?string {
		if ($share['label'] === '') {
			return null;
		}

		return $share['label'];
	}//end linkLabel()

	/**
	 * Mint one `file` link per document named on the share; a document that
	 * gets no link is logged and left out.
	 *
	 * @param array<string, mixed> $share   The share being made, with its case link.
	 * @param array<int, mixed>    $fileIds The documents named on it.
	 *
	 * @return array<int, array<string, mixed>> The document links.
	 */
	private function documentLinks(array $share, array $fileIds): array {
		$documents = [];
		foreach ($fileIds as $fileId) {
			$document = $this->documentLink(share: $share, fileId: $fileId);
			if ($document !== null) {
				$documents[] = $document;
			}
		}

		return $documents;
	}//end documentLinks()

	/**
	 * Mint the link for one document, or log why it got none.
	 *
	 * @param array<string, mixed> $share  The share being made, with its case link.
	 * @param mixed                $fileId The document.
	 *
	 * @return array<string, mixed>|null The document link, or null.
	 */
	private function documentLink(array $share, mixed $fileId): ?array {
		$fileLink = $this->mintDocumentLink(share: $share, fileId: (string)$fileId);
		if (isset($fileLink['error']) === true) {
			$context = ['caseId' => $share['caseId'], 'fileId' => $fileId, 'error' => $fileLink['error']];
			$this->logger->warning('Dossiq: a document named on a case share did not get a link', $context);
			return null;
		}

		return [
			'fileId' => (string)$fileId,
			'linkId' => ($fileLink['id'] ?? null),
			'linkUuid' => ($fileLink['uuid'] ?? null),
			'url' => ($fileLink['url'] ?? null),
		];
	}//end documentLink()

	/**
	 * Mint the file link for one document named on a share, under the share's
	 * expiry (the case link's own when it has one), password and label.
	 *
	 * @param array<string, mixed> $share  The share being minted.
	 * @param string               $fileId The document's file id.
	 *
	 * @return array<string, mixed> The minted link, or `{error}`.
	 */
	private function mintDocumentLink(array $share, string $fileId): array {
		return $this->accessLinks->mintFileLink(
			caseId: $share['caseId'],
			fileId: $fileId,
			userId: $share['createdBy'],
			terms: [
				'expiresAt' => ($share['link']['expiresAt'] ?? $share['expiresAt']),
				'password'  => $share['password'],
				'label'     => $this->linkLabel(share: $share),
			]
		);
	}//end mintDocumentLink()

	/**
	 * Record the share with its links, or withdraw the links when it cannot be recorded.
	 *
	 * @param array<string, mixed> $share The share, with its case link and document links.
	 *
	 * @return array The stored share plus the link, or an error array.
	 */
	private function recordTokenShare(array $share): array {
		$stored = $this->linkShares->store(
			caseId: $share['caseId'],
			label: $share['label'],
			createdBy: $share['createdBy'],
			link: $share['link'],
			documents: $share['documents'],
			extra: $share['extra']
		);

		if (isset($stored['error']) === true) {
			return $this->withdrawUnrecorded(share: $share, stored: $stored);
		}

		return ['share' => $stored, 'link' => $share['link'], 'url' => ($share['link']['url'] ?? '')];
	}//end recordTokenShare()

	/**
	 * Withdraw the links of a share whose record could not be written.
	 *
	 * 🔴 THE LINK IS ALREADY LIVE AT THIS POINT. `mintCaseLink()` runs before
	 * the record is written, so a failed write used to leave a published access
	 * link on the case with no row pointing at it: invisible in the sharing tab,
	 * unrevokable there, and the caller told the share failed. Measured
	 * 2026-09-19 on a live instance, where `case_share_schema` was unwritten and
	 * every attempt to share a case published a link and answered 502.
	 *
	 * So the mint is undone before the refusal is returned, and the ids
	 * OpenRegister would not pull are named rather than dropped.
	 *
	 * @param array<string, mixed> $share  The share, with its case link and document links.
	 * @param array<string, mixed> $stored The refusal the record store gave.
	 *
	 * @return array<string, mixed> The refusal, naming any link left live.
	 */
	private function withdrawUnrecorded(array $share, array $stored): array {
		$refused = $this->linkShares->revokeMinted(link: $share['link'], documents: $share['documents'], userId: $share['createdBy']);
		$this->logger->error(
			'Dossiq: a case share could not be recorded, so its links were withdrawn',
			['caseId' => $share['caseId'], 'error' => $stored['error'], 'linksNotRevoked' => $refused]
		);

		if ($refused !== []) {
			$stored['linksNotRevoked'] = $refused;
		}

		return $stored;
	}//end withdrawUnrecorded()

	/**
	 * Create a partner organization-based case share.
	 *
	 * @param string $caseId The UUID of the case to share
	 * @param string $partnerId The UUID of the partner organization
	 * @param string $permissionLevel The permission level slug
	 * @param string $createdBy User ID of the creator
	 * @param string $message An optional note to the receiving organisation
	 * @param array<string> $fieldExclusions Case fields the partner does not see, from FEDERATION_ALLOWED_FIELDS
	 *
	 * @return array The created share data, or an error array
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[Override]
	public function createPartnerShare(string $caseId, string $partnerId, string $permissionLevel, string $createdBy,
		string $message='', array $fieldExclusions=[]): array {
		$request = ['caseId' => $caseId, 'partnerId' => $partnerId, 'permissionLevel' => $permissionLevel, 'createdBy' => $createdBy,
			'message' => $message, 'excluded' => $fieldExclusions];

		return $this->sharePartnerWithKnownFields(store: $this->configuredStoreOrError(), request: $request);
	}//end createPartnerShare()

	/**
	 * Share with the partner when the store is configured and every excluded field is one the allow-list names.
	 *
	 * @param ShareStore|array<string, string> $store   The configured share register, or the error answer.
	 * @param array<string, mixed>             $request The share request, `excluded` as the caller gave it.
	 *
	 * @return array<string, mixed> The share, or `{error}`.
	 */
	private function sharePartnerWithKnownFields(ShareStore|array $store, array $request): array {
		if (is_array($store) === true) {
			return $store;
		}

		// A field the allow-list does not name is refused, never dropped: a
		// handler who meant to hide it must not find it shared after all.
		$excluded = array_values(array_unique(array_map('strval', $request['excluded'])));
		$unknown  = array_values(array_diff($excluded, self::FEDERATION_ALLOWED_FIELDS));
		if ($unknown !== []) {
			return ['error' => 'Unknown case field: '.implode(', ', $unknown)];
		}

		$request['excluded'] = $excluded;

		return $this->sharePartner(store: $store, request: $request);
	}//end sharePartnerWithKnownFields()

	/**
	 * The configured share register, or the error that says why there is none.
	 *
	 * @return ShareStore|array<string, string> The store, or an error array.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function configuredStoreOrError(): ShareStore|array {
		$objectService = $this->gateway->objectService();
		if ($objectService === null) {
			return ['error' => 'OpenRegister is not available'];
		}

		$store = $this->shareStore(objectService: $objectService);
		if ($store->isConfigured() === false) {
			return ['error' => 'Service unavailable'];
		}

		return $store;
	}//end configuredStoreOrError()

	/**
	 * Ask the consent gate, then write the partner share with the scope it named.
	 *
	 * 🔴 NO SHARE WITHOUT A SCOPE (REQ-CST-02). A partner share crosses the
	 * organisation boundary by definition, so the consent gate always runs
	 * here, and the scope the consent names is written onto the share in the
	 * same act. Recording a scope that nothing carries is the defect row 13.28
	 * names; asking the gate twice and writing whichever answer came back
	 * second is how the refusal and the share end up disagreeing.
	 *
	 * @param ShareStore           $store   The configured share register.
	 * @param array<string, mixed> $request The partner share asked for.
	 *
	 * @return array The created share data, or an error array.
	 */
	private function sharePartner(ShareStore $store, array $request): array {
		$verdict = $this->consent->assess(caseId: $request['caseId'], sourceOrganisation: '', receivingOrg: $request['partnerId']);
		if ($verdict['allowed'] === false) {
			return ['error' => $verdict['sentence'], 'rule' => $verdict['rule']];
		}

		$result = $store->save(share: $this->partnerShareFields(request: $request, verdict: $verdict));
		$this->logger->info(
			'Dossiq: Partner share created',
			['caseId' => $request['caseId'], 'partnerId' => $request['partnerId'], 'shareId' => $result->getUuid()]
		);

		return $result->jsonSerialize();
	}//end sharePartner()

	/**
	 * The partner share record, carrying the consent it rests on.
	 *
	 * Partner-organisation handover is zaak-domain logic (org-to-org case
	 * hand-off), NOT public token sharing: it stays in-app per ADR-022. It
	 * carries no public token: the bespoke token mechanism moved to the OR
	 * shares leaf (createTokenShare) and is the only public surface.
	 *
	 * @param array<string, mixed> $request The partner share asked for.
	 * @param array<string, mixed> $verdict The consent gate's verdict.
	 *
	 * @return array<string, mixed> The fields to save.
	 */
	private function partnerShareFields(array $request, array $verdict): array {
		$shareData = [
			'caseId' => $request['caseId'],
			'shareType' => 'partner',
			'partnerId' => $request['partnerId'],
			'permissionLevel' => $request['permissionLevel'],
			'createdBy' => $request['createdBy'],
			'consentId' => trim((string)($verdict['consent']['id'] ?? ($verdict['consent']['uuid'] ?? ''))),
			'consentScope' => $verdict['scope'],
			'consentUntil' => $verdict['until'],
		];

		return ($shareData + self::optionalShareFields(request: $request));
	}//end partnerShareFields()

	/**
	 * The partner share's optional fields: a message when one was written, and
	 * the excluded fields when any are.
	 *
	 * @param array<string, mixed> $request The partner share request.
	 *
	 * @return array<string, string> The optional fields set.
	 */
	private static function optionalShareFields(array $request): array {
		$fields = [];
		if (trim($request['message']) !== '') {
			$fields['message'] = trim($request['message']);
		}

		if ($request['excluded'] !== []) {
			$fields['fieldExclusions'] = json_encode($request['excluded']);
		}

		return $fields;
	}//end optionalShareFields()

	/**
	 * The share register and schema as configured, bound to the object service.
	 *
	 * @param object $objectService The OpenRegister object service.
	 *
	 * @return ShareStore
	 */
	private function shareStore(object $objectService): ShareStore {
		return new ShareStore(
			objectService: $objectService,
			register: $this->settingsService->getConfigValue('register'),
			schema: $this->settingsService->getConfigValue('case_share_schema'),
		);
	}//end shareStore()

	/**
	 * Look up the caseId for a given share UUID.
	 *
	 * Used by the controller to perform the per-case RBAC check before revocation.
	 * Returns null if the share cannot be found or OR is unavailable.
	 *
	 * @param string $shareId The share UUID
	 *
	 * @return string|null The caseId, or null when unavailable
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[Override]
	public function getCaseIdForShare(string $shareId): ?string {
		$store = $this->configuredStore();
		try {
			$shareData = ($store?->read(shareId: $shareId) ?? []);
			if (isset($shareData['caseId']) === true) {
				return (string)$shareData['caseId'];
			}

			return null;
		} catch (\Throwable $e) {
			$this->logger->debug('CaseSharingService: getCaseIdForShare failed', ['shareId' => $shareId, 'exception' => $e->getMessage()]);
			return null;
		}//end try
	}//end getCaseIdForShare()

	/**
	 * The share store when OpenRegister is there and the register and schema are set.
	 *
	 * @return ShareStore|null The store, or null.
	 */
	private function configuredStore(): ?ShareStore {
		$objectService = $this->gateway->objectService();
		if ($objectService === null) {
			return null;
		}

		$store = $this->shareStore(objectService: $objectService);
		if ($store->isConfigured() === false) {
			return null;
		}

		return $store;
	}//end configuredStore()

	/**
	 * Revoke a case share by marking it as revoked in OpenRegister.
	 *
	 * @param string $shareId The UUID of the share to revoke
	 * @param string $userId The user ID performing the revocation
	 *
	 * @return array The updated share data
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[Override]
	public function revokeShare(string $shareId, string $userId): array {
		$store = $this->configuredStoreOrError();
		if (is_array($store) === true) {
			return $store;
		}

		$shareData = $store->read(shareId: $shareId);
		if ($shareData === null) {
			return ['error' => 'Share not found'];
		}

		return $this->markRevoked(store: $store, revocation: ['shareId' => $shareId, 'userId' => $userId, 'share' => $shareData]);
	}//end revokeShare()

	/**
	 * Pull the share's links, then write it as revoked by this user.
	 *
	 * @param ShareStore           $store      The share register.
	 * @param array<string, mixed> $revocation The share id, the revoking user and the share as it stands.
	 *
	 * @return array<string, mixed> The revoked share, naming any link left live.
	 */
	private function markRevoked(ShareStore $store, array $revocation): array {
		$shareData = $revocation['share'];
		$refused = $this->linkShares->revokeLinksOf(share: $shareData, userId: $revocation['userId']);

		$shareData['status'] = 'revoked';
		$shareData['revokedBy'] = $revocation['userId'];
		$shareData['revokedAt'] = date('c');

		$result = $store->save(share: $shareData);

		$this->logger->info('Dossiq: Case share revoked', ['shareId' => $revocation['shareId'], 'revokedBy' => $revocation['userId']]);

		$revoked = $this->gateway->toArray($result);
		if ($refused !== []) {
			$revoked['linksNotRevoked'] = $refused;
		}

		return $revoked;
	}//end markRevoked()

	/**
	 * Create a federated case share: a purpose-built, field-scoped snapshot
	 * of the case shared with a remote org over OpenRegister's OCM
	 * federation leaf.
	 *
	 * @param string $caseId The UUID of the case to share
	 * @param string $remoteCloudId The federated target (slug@host)
	 * @param array<string> $sharedFields Requested case field names
	 * @param array<string> $sharedDocuments Requested document references
	 * @param string $permissionLevel Permission level slug (informational; the OR grant is always 'read')
	 * @param string $createdBy User ID of the share creator
	 *
	 * @return array The created federated share data, or an error array
	 *
	 * @spec openspec/specs/federated-case-collaboration/spec.md#federated-case-share-is-a-redacted-snapshot-never-the-live-case
	 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md
	 */
	#[Override]
	public function createFederatedShare(
		string $caseId,
		string $remoteCloudId,
		array $sharedFields,
		array $sharedDocuments,
		string $permissionLevel,
		string $createdBy,
	): array {
		// A case type that requires consent for sharing lets the case reach
		// another organisation only when a valid consent names that receiver.
		$verdict = $this->consent->assessSharing(caseId: $caseId, party: $remoteCloudId);
		if ($verdict['allowed'] === false) {
			return ['error' => $verdict['sentence'], 'rule' => $verdict['rule']];
		}

		return $this->federatedShares->createFederatedShare(
			caseId: $caseId,
			remoteCloudId: $remoteCloudId,
			sharedFields: $sharedFields,
			sharedDocuments: $sharedDocuments,
			permissionLevel: $permissionLevel,
			createdBy: $createdBy
		);
	}//end createFederatedShare()

	/**
	 * Revoke a federated case share.
	 *
	 * @param string $shareId The UUID of the caseFederatedShare to revoke
	 * @param string $userId The user ID performing the revocation
	 *
	 * @return array The updated share data, or an error array
	 *
	 * @spec openspec/specs/federated-case-collaboration/spec.md#federated-share-revocation-is-immediate-and-single-sourced
	 */
	#[Override]
	public function revokeFederatedShare(string $shareId, string $userId): array {
		return $this->federatedShares->revokeFederatedShare(shareId: $shareId, userId: $userId);
	}//end revokeFederatedShare()

	/**
	 * Look up the caseId for a given federated share UUID (for the
	 * controller's per-case RBAC check before revocation).
	 *
	 * @param string $shareId The federated share UUID
	 *
	 * @return string|null The caseId, or null when unavailable/not found
	 *
	 * @spec openspec/specs/federated-case-collaboration/spec.md#federated-share-revocation-is-immediate-and-single-sourced
	 */
	#[Override]
	public function getCaseIdForFederatedShare(string $shareId): ?string {
		return $this->federatedShares->getCaseIdForFederatedShare(shareId: $shareId);
	}//end getCaseIdForFederatedShare()
}//end class
