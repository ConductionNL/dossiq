<?php

/**
 * Dossiq outcome publisher
 *
 * Bridges an assembled decision ({@see AssessedDecision}) to
 * OpenCatalogi's publication model. Builds a disclosure-safe publication
 * payload (redacted documents only, never unredacted originals or withheld
 * documents), creates/updates the publication via
 * {@see OCA\Dossiq\Service\Publication\OpenCatalogiApiClient}, and
 * writes the resulting publication id/url/status back onto the dossiq
 * `decision` object through a single `ObjectService::saveObject()` call.
 *
 * OpenCatalogi is a same-instance peer app, consumed only if installed and
 * enabled — there is no hard dependency. Absence of the app, of
 * OpenRegister, or of any publishable document all degrade gracefully
 * (`checkAvailability()`), never throwing an exception into the case
 * flow. The publishing case type's stored names are in
 * {@see PublishedCaseFields}.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Publication;

use OCA\Dossiq\Kernel\Contracts\DisclosureDossierReturnInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosurePublicationServiceInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Publication\CatalogTransport;
use OCA\Dossiq\Service\Publication\OpenCatalogiApiClient;
use OCA\Dossiq\Service\Publication\PublicationSources;
use OCP\App\IAppManager;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Publishes a case's decision through OpenCatalogi.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
class OutcomePublisher implements DisclosurePublicationServiceInterface {

	/**
	 * The OpenCatalogi app identifier.
	 */
	private const OPENCATALOGI_APP_ID = 'opencatalogi';

	/**
	 * Stored name, see PublishedCaseFields::CASE_REQUEST.
	 */
	private const CASE_REQUEST = PublishedCaseFields::CASE_REQUEST;

	/**
	 * Stored name, see PublishedCaseFields::CASE_STATUS.
	 */
	private const CASE_STATUS = PublishedCaseFields::CASE_STATUS;

	/**
	 * Stored name, see PublishedCaseFields::CASE_URL.
	 */
	private const CASE_URL = PublishedCaseFields::CASE_URL;

	/**
	 * Stored name, see PublishedCaseFields::CASE_WITHHELD_NOTE.
	 */
	private const CASE_WITHHELD_NOTE = PublishedCaseFields::CASE_WITHHELD_NOTE;

	/**
	 * Stored name, see PublishedCaseFields::DECISION_PUBLICATION.
	 */
	private const DECISION_PUBLICATION = PublishedCaseFields::DECISION_PUBLICATION;

	/**
	 * Stored name, see PublishedCaseFields::REQUEST_PERIOD_FROM.
	 */
	private const REQUEST_PERIOD_FROM = PublishedCaseFields::REQUEST_PERIOD_FROM;

	/**
	 * Stored name, see PublishedCaseFields::REQUEST_PERIOD_TO.
	 */
	private const REQUEST_PERIOD_TO = PublishedCaseFields::REQUEST_PERIOD_TO;

	/**
	 * Stored name, see PublishedCaseFields::SETTING_CATALOG_SLUG.
	 */
	private const SETTING_CATALOG_SLUG = PublishedCaseFields::SETTING_CATALOG_SLUG;

	/**
	 * Stored name, see PublishedCaseFields::UNTITLED_PREFIX.
	 */
	private const UNTITLED_PREFIX = PublishedCaseFields::UNTITLED_PREFIX;

	/**
	 * The `publicationKind` of a publication made from the publishing case type (C6).
	 */
	public const PUBLICATION_KIND = PublishedCaseFields::PUBLICATION_KIND;

	/**
	 * What happened to a published Woo decision on its publication date, from the
	 * DiWoo documenthandelingen list: it was adopted. OpenCatalogi refuses a Woo
	 * publication without it (DiWoo completeness, its REQ-DWP-003).
	 */
	public const DOCUMENT_HANDLING = 'vaststelling';

	/**
	 * The case's publication state once the decision is assembled (design D-2).
	 */
	public const STATUS_READY = 'ready';

	/**
	 * The case's publication state once the decision is public.
	 */
	public const STATUS_PUBLISHED = 'published';

	/**
	 * The case's publication state once the publication is withdrawn.
	 */
	public const STATUS_WITHDRAWN = 'withdrawn';

	/**
	 * Finds the case's publishable decision and mirrors the publication state onto the case.
	 *
	 * @var CasePublicationState
	 */
	private readonly CasePublicationState $caseLedger;

	/**
	 * Loads the case, the decision and the disclosable documents.
	 *
	 * @var PublicationSources
	 */
	private readonly PublicationSources $sources;

	/**
	 * Delivers the publication to the catalog, and withdraws it.
	 *
	 * @var CatalogTransport
	 */
	private readonly CatalogTransport $transport;

	/**
	 * What must hold before a publish goes out: pages seen, files readable, something to disclose.
	 *
	 * @var PublishPreconditions
	 */
	private readonly PublishPreconditions $preconditions;

	/**
	 * Builds, marks and saves the publication record on the decision.
	 *
	 * @var DecisionPublicationRecord
	 */
	private readonly DecisionPublicationRecord $record;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Settings service.
	 * @param OpenCatalogiApiClient $apiClient Thin HTTP client to OpenCatalogi's register.
	 * @param PublicationCategory $publicationCategory The decision type's information category.
	 * @param IAppManager $appManager Nextcloud app manager for feature detection.
	 * @param LoggerInterface $logger Logger.
	 * @param DisclosureDossierReturnInterface|null $dossierReturn Brings the decision back to its source dossier (C6).
	 * @param CasePublicationState|null $caseLedger Finds the case's publishable decision and writes the case's publication state.
	 * @param PublicationSources|null $sources Loads the case, the decision and the disclosable documents with their
	 *        file content; without it the documents are loaded without a case-documents reader, as before.
	 * @param PublishPreconditions|null $preconditions What must hold before a publish goes out: the required
	 *        pages seen, the files readable and, for an empty disclosable set, that the case records nothing
	 *        can be made public. Without it none of the optional checks is wired, as before.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		OpenCatalogiApiClient $apiClient,
		private readonly PublicationCategory $publicationCategory,
		private readonly IAppManager $appManager,
		LoggerInterface $logger,
		private readonly ?DisclosureDossierReturnInterface $dossierReturn = null,
		?CasePublicationState $caseLedger = null,
		?PublicationSources $sources = null,
		?PublishPreconditions $preconditions = null,
	) {
		$this->caseLedger = ($caseLedger ?? new CasePublicationState(settingsService: $settingsService, logger: $logger));
		$this->sources    = ($sources ?? new PublicationSources(settingsService: $settingsService));
		$this->transport  = new CatalogTransport(settingsService: $settingsService, apiClient: $apiClient, logger: $logger, caseLedger: $this->caseLedger);
		$this->preconditions = ($preconditions ?? new PublishPreconditions());
		$this->record        = new DecisionPublicationRecord(settingsService: $settingsService);
	}//end __construct()

	/**
	 * Check whether publishing is currently possible.
	 *
	 * @return array{available: bool, reason?: string} Availability status.
	 *
	 * @spec openspec/changes/archive/2026-07-13-woo-publication-via-opencatalogi/design.md#d5
	 */
	public function checkAvailability(): array {
		if ($this->isOpenCatalogiInstalled() === false) {
			return ['available' => false, 'reason' => 'opencatalogi_not_installed'];
		}

		if ($this->settingsService->getObjectService() === null) {
			return ['available' => false, 'reason' => 'openregister_unavailable'];
		}

		return ['available' => true];
	}//end checkAvailability()

	/**
	 * Whether OpenCatalogi is installed and enabled.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-07-13-woo-publication-via-opencatalogi/design.md#d5
	 */
	public function isOpenCatalogiInstalled(): bool {
		return $this->appManager->isInstalled(self::OPENCATALOGI_APP_ID)
			&& $this->appManager->isEnabledForUser(self::OPENCATALOGI_APP_ID);
	}//end isOpenCatalogiInstalled()

	/**
	 * Select the documents that may be disclosed in a publication.
	 *
	 * `niet_openbaar` documents are always excluded. `deels_openbaar`
	 * documents are included only via a finalized `redactedDocumentRef`
	 * (never their original content). `openbaar` documents are included
	 * as-is. See design.md D4 — this is the one place that enforces the
	 * "never publish an unredacted original" invariant.
	 *
	 * @param array<int, array<string, mixed>> $assessments The case's document assessments
	 *                                                      (`documentRef`,
	 *                                                      `classification`, optional
	 *                                                      `redactedDocumentRef`).
	 * @param callable $documentLoader `fn(string $documentRef): ?array`
	 *                                 resolves a document id to its
	 *                                 content/metadata.
	 *
	 * @return array<int, array<string, mixed>> Disclosable documents, each carrying the
	 *                                          resolved (redacted, where applicable) content.
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
	 */
	public function selectDisclosableDocuments(array $assessments, callable $documentLoader): array {
		return $this->sources->collectDelivery(assessments: $assessments, documentLoader: $documentLoader)['documents'];
	}//end selectDisclosableDocuments()

	/**
	 * The disclosable documents and, beside each, what the delivered set records of it.
	 *
	 * @param array<int, array<string, mixed>> $assessments    The case's document assessments.
	 * @param callable                         $documentLoader `fn(string $documentRef): ?array`.
	 *
	 * @return array{documents: array<int, array<string, mixed>>, items: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
	 * @spec openspec/specs/woo-delivered-set/spec.md#requirement-every-delivery-writes-a-set-with-its-own-identity-and-manifest-req-wds-001
	 */
	public function collectDelivery(array $assessments, callable $documentLoader): array {
		return $this->sources->collectDelivery(assessments: $assessments, documentLoader: $documentLoader);
	}//end collectDelivery()

	/**
	 * Build the OpenCatalogi publication payload for a decision.
	 *
	 * @param array<string, mixed> $case The case object.
	 * @param array<string, mixed> $decision The assembled decision object.
	 *
	 * @return array<string, mixed> The publication payload.
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-the-publication-carries-the-woo-journey-fields-req-wpi-007
	 */
	public function buildPayload(array $case, array $decision): array {
		$payload = $this->basePayload(case: $case, decision: $decision);
		return array_merge($payload, self::sourceFields(case: $case, caseId: $payload['caseReference']));
	}//end buildPayload()

	/**
	 * The fields every publication carries.
	 *
	 * @param array<string, mixed> $case     The case.
	 * @param array<string, mixed> $decision The decision.
	 *
	 * @return array<string, mixed> The fields, `caseReference` among them.
	 */
	private function basePayload(array $case, array $decision): array {
		$category = $this->publicationCategory->forDecision(decision: $decision);
		$caseId = (string)($case['id'] ?? $case['uuid'] ?? $decision['case'] ?? '');

		return [
			'title' => (string)($case['title'] ?? $decision['title'] ?? self::UNTITLED_PREFIX . $caseId),
			'summary' => (string)($decision['description'] ?? ''),
			'description' => (string)($decision['explanation'] ?? $decision['description'] ?? ''),
			// Public read access is `publicationDate <= now` on a date-time
			// (opencatalogi publication schema), so the moment of publishing.
			'publicationDate' => date('c'),
			'status' => 'published',
			'publicationKind' => self::PUBLICATION_KIND,
			// OpenCatalogi's own information category: its Woo sitemap and the
			// search facet read it (hydra woo-citizen-journey C6, as settled).
			'wooCategory' => $category['code'],
			'soortHandeling' => self::DOCUMENT_HANDLING,
			'caseReference' => $caseId,
		];
	}//end basePayload()

	/**
	 * The fields only some publications carry: the case as source, the publishing organisation and the requested period.
	 *
	 * @param array<string, mixed> $case   The case.
	 * @param string               $caseId The case's id, '' when unknown.
	 *
	 * @return array<string, mixed> The fields that apply.
	 */
	private static function sourceFields(array $case, string $caseId): array {
		$fields = [];
		// The case is the publication's source: OpenCatalogi keeps it among the
		// publication's source identifiers, not public (opencatalogi
		// publication-relations-place-and-source-ids 3.1, REQ-PRS-002).
		if ($caseId !== '') {
			$fields['sourceIdentifiers'] = [['system' => 'dossiq', 'identifier' => $caseId, 'public' => false]];
		}

		// The organisation that publishes is the one that owns the case. OpenCatalogi
		// requires it on a published publication and reads its DiWoo publisher from it.
		$organisation = (string)($case['@self']['organisation'] ?? ($case['organisation'] ?? ''));
		if ($organisation !== '') {
			$fields['organization'] = $organisation;
		}

		$period = self::periodOf(case: $case);
		if ($period !== null) {
			$fields['period'] = $period;
		}

		return $fields;
	}//end sourceFields()

	/**
	 * The period the request asks about, or null when it names neither end.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return array{from: string, to: string}|null The period.
	 */
	private static function periodOf(array $case): array|null {
		$request = $case[self::CASE_REQUEST] ?? [];
		$from = (string)($request[self::REQUEST_PERIOD_FROM] ?? '');
		$to = (string)($request[self::REQUEST_PERIOD_TO] ?? '');
		if ($from === '' && $to === '') {
			return null;
		}

		return ['from' => $from, 'to' => $to];
	}//end periodOf()

	/**
	 * Publish (or republish) a case's decision to OpenCatalogi.
	 *
	 * Idempotent per decision: republishing an already-published decision
	 * updates the existing OpenCatalogi publication rather than creating a
	 * duplicate (see design.md D6). Without a decision id the case's one publishable
	 * decision is used (design D-1). Afterwards the case reads `published`
	 * with the link, and a request started from a dossier gets the
	 * publication back in that dossier (D-7).
	 *
	 * @param string $caseId The case UUID.
	 * @param string $decisionId The decision UUID, or '' to use the case's publishable decision.
	 *
	 * @return array<string, mixed> `{available: bool, reason?: string, decisionIds?, publicationId?, publicationUrl?}`.
	 *
	 * @throws RuntimeException When the decision or case cannot be loaded.
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-the-publish-endpoints-find-the-cases-woo-decision-req-wpi-005
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-a-decision-comes-back-to-the-dossier-it-was-asked-from-req-wpi-008
	 */
	public function publish(string $caseId, string $decisionId = ''): array {
		$decisionId = $this->publishableDecisionId(caseId: $caseId, decisionId: $decisionId);
		if (is_array($decisionId) === true) {
			return $decisionId;
		}

		$source = $this->publicationSource(caseId: $caseId, decisionId: $decisionId);
		if (isset($source['refusal']) === true) {
			return $source['refusal'];
		}

		$source    = ['caseId' => $caseId, 'payload' => $this->buildPayload(case: $source['case'], decision: $source['decision'])] + $source;
		$delivered = $this->delivered(source: $source, decisionId: $decisionId);
		if (isset($delivered['reason']) === true) {
			return ['available' => false, 'reason' => $delivered['reason']];
		}

		return $this->recordPublication(source: $source, delivered: $delivered);
	}//end publish()

	/**
	 * Deliver the decision's publication; the delivered set is written before anything goes out (REQ-WDS-001).
	 *
	 * @param array<string, mixed> $source     The case id, the payload, the decision and what to deliver.
	 * @param string               $decisionId The decision UUID.
	 *
	 * @return array<string, mixed> The transport's answer, with `reason` when nothing went out.
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
	 */
	private function delivered(array $source, string $decisionId): array {
		return $this->transport->deliver(
			caseId: $source['caseId'],
			decisionId: $decisionId,
			items: $source['delivery']['items'],
			publication: [
				'payload' => $source['payload'],
				'disclosable' => $source['delivery']['documents'],
				'existingId' => (string)($source['decision'][self::DECISION_PUBLICATION]['publicationId'] ?? ''),
			],
		);
	}//end delivered()

	/**
	 * The decision to publish, or the refusal when publishing cannot start.
	 *
	 * @param string $caseId     The case UUID.
	 * @param string $decisionId The decision UUID, or '' to use the case's publishable decision.
	 *
	 * @return string|array<string, mixed> The decision id, or the refusal.
	 */
	private function publishableDecisionId(string $caseId, string $decisionId): string|array {
		$availability = $this->checkAvailability();
		if ($availability['available'] === false) {
			return $availability;
		}

		if ($decisionId === '') {
			$resolved = $this->caseLedger->resolveDecision(caseId: $caseId);
			if ($resolved['decisionId'] === '') {
				return $resolved['refusal'];
			}

			$decisionId = $resolved['decisionId'];
		}

		$unseen = $this->preconditions->unseenPages(caseId: $caseId);
		if ($unseen !== []) {
			return ['available' => false, 'reason' => 'pages_unseen', 'unseen' => $unseen];
		}

		return $decisionId;
	}//end publishableDecisionId()

	/**
	 * The case, decision and delivery to publish from, or a refusal.
	 *
	 * @param string $caseId     The case UUID.
	 * @param string $decisionId The decision UUID.
	 *
	 * @return array<string, mixed> `{refusal}` or `{objectService, register, decisionSchema, case, decision, delivery}`.
	 *
	 * @throws RuntimeException When the decision or case cannot be loaded.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	private function publicationSource(string $caseId, string $decisionId): array {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		$decisionSchema = $this->settingsService->getConfigValue('decision_schema');

		[$case, $decision] = $this->sources->caseAndDecision(
			objectService: $objectService,
			from: ['register' => $register, 'decisionSchema' => $decisionSchema],
			ids: ['case' => $caseId, 'decision' => $decisionId],
		);

		$delivery = $this->sources->delivery(objectService: $objectService, register: $register, caseId: $caseId);
		$refusal = $this->preconditions->deliveryRefusal(case: $case, caseId: $caseId, delivery: $delivery);
		if ($refusal !== null) {
			return ['refusal' => $refusal];
		}

		return [
			'objectService' => $objectService,
			'register' => $register,
			'decisionSchema' => $decisionSchema,
			'decisionId' => $decisionId,
			'case' => $case,
			'decision' => $decision,
			'delivery' => $delivery,
		];
	}//end publicationSource()

	/**
	 * Record a delivered publication on the decision, the case and the dossier.
	 *
	 * @param array<string, mixed> $source    The publication source, with the case UUID (`caseId`) and the
	 *                                        publication payload (`payload`).
	 * @param array<string, mixed> $delivered The delivery result.
	 *
	 * @return array<string, mixed> The publish result.
	 */
	private function recordPublication(array $source, array $delivered): array {
		$publicationId = $delivered['publicationId'];
		$publicationUrl = $this->buildPublicationUrl(publicationId: $publicationId);
		$published = ['caseId' => $source['caseId'], 'publicationId' => $publicationId, 'publicationUrl' => $publicationUrl];

		$this->record->save(
			objectService: $source['objectService'],
			decisionId: $source['decisionId'],
			decision: $this->record->published(decision: $source['decision'], published: $published, category: $source['payload']['wooCategory']),
		);

		$withheld = $this->caseLedger->recordWithheld(publicationId: $publicationId, assessments: $source['delivery']['assessments']);
		$this->writePublishedCaseState(published: $published, withheldNote: $withheld['note']);

		$this->returnToDossier(source: $source, publicationId: $publicationId);

		return [
			'available' => true,
			'publicationId' => $publicationId,
			'publicationUrl' => $publicationUrl,
			'deliveredSet' => $delivered['setId'],
			'withheldRecord' => $withheld['record'],
		];
	}//end recordPublication()

	/**
	 * Write the published state onto the case.
	 *
	 * @param array<string, mixed> $published    The case UUID and the publication URL.
	 * @param mixed                $withheldNote The note on what was withheld.
	 *
	 * @return void
	 */
	private function writePublishedCaseState(array $published, mixed $withheldNote): void {
		$this->caseLedger->writeCaseState(
			caseId: $published['caseId'],
			changes: [
				self::CASE_STATUS => self::STATUS_PUBLISHED,
				self::CASE_URL => $this->caseLedger->absolute(path: $published['publicationUrl']),
				self::CASE_WITHHELD_NOTE => $withheldNote,
			],
		);
	}//end writePublishedCaseState()

	/**
	 * Return the publication to the dossier and tell the resident.
	 *
	 * @param array<string, mixed> $source        The publication source, with the case UUID and the payload.
	 * @param mixed                $publicationId The publication id.
	 *
	 * @return void
	 */
	private function returnToDossier(array $source, mixed $publicationId): void {
		$this->dossierReturn?->append(case: $source['case'], publicationId: $publicationId, title: (string)$source['payload']['title']);

		$this->dossierReturn?->tellTheResident(case: $source['case'], caseId: $source['caseId'], publicationId: $publicationId);
	}//end returnToDossier()

	/**
	 * Withdraw (depublish) a previously published decision.
	 *
	 * @param string $decisionId The decision UUID, or '' to use the case's publishable decision.
	 * @param string $caseId The case UUID; needed when no decision id is given.
	 *
	 * @return array<string, mixed> `{available: bool, reason?: string}`.
	 *
	 * @throws RuntimeException When the decision cannot be loaded.
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-the-publish-endpoints-find-the-cases-woo-decision-req-wpi-005
	 */
	public function withdraw(string $decisionId, string $caseId = ''): array {
		$availability = $this->checkAvailability();
		if ($availability['available'] === false) {
			return $availability;
		}

		$resolved = $this->decisionToWithdraw(decisionId: $decisionId, caseId: $caseId);
		if ($resolved['decisionId'] === '') {
			return $resolved['refusal'];
		}

		$decisionId = $resolved['decisionId'];

		return $this->withdrawDecision(decisionId: $decisionId, caseId: $caseId);
	}//end withdraw()

	/**
	 * Depublish the decision's publication and record the withdraw on the decision and the case.
	 *
	 * @param string $decisionId The decision UUID.
	 * @param string $caseId     The case UUID, used when the decision names none.
	 *
	 * @return array<string, mixed> `{available: bool, reason?: string}`.
	 *
	 * @throws RuntimeException When the decision cannot be loaded.
	 */
	private function withdrawDecision(string $decisionId, string $caseId): array {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		$decisionSchema = $this->settingsService->getConfigValue('decision_schema');

		$decision = $this->sources->decision(objectService: $objectService, register: $register, decisionSchema: $decisionSchema, decisionId: $decisionId);

		$publicationId = (string)($decision[self::DECISION_PUBLICATION]['publicationId'] ?? '');
		$refusal = $this->depublishRefusal(publicationId: $publicationId, decisionId: $decisionId);
		if ($refusal !== null) {
			return $refusal;
		}

		$decision = $this->record->withdrawn(decision: $decision);

		// The set stays frozen and records the withdraw (REQ-WDS-002).
		$this->caseLedger->markWithdrawn(caseId: (string)($decision['case'] ?? $caseId), publicationId: $publicationId);

		$this->record->save(objectService: $objectService, decisionId: $decisionId, decision: $decision);

		return $this->clearWithheld(publicationId: $publicationId, caseId: (string)($decision['case'] ?? $caseId));
	}//end withdrawDecision()

	/**
	 * Depublish the publication, answering why not when it could not.
	 *
	 * @param string $publicationId The publication uuid, or '' when the decision has none.
	 * @param string $decisionId    The decision UUID.
	 *
	 * @return array<string, mixed>|null The refusal, or null when the publication was withdrawn.
	 */
	private function depublishRefusal(string $publicationId, string $decisionId): ?array {
		if ($publicationId === '') {
			return ['available' => false, 'reason' => 'no_publication'];
		}

		$reason = $this->transport->depublish(publicationId: $publicationId, decisionId: $decisionId);
		if ($reason !== '') {
			return ['available' => false, 'reason' => $reason];
		}

		return null;
	}//end depublishRefusal()

	/**
	 * The decision to withdraw: the one given, or the case's publishable decision.
	 *
	 * @param string $decisionId The decision UUID, or '' to use the case's publishable decision.
	 * @param string $caseId     The case UUID; needed when no decision id is given.
	 *
	 * @return array<string, mixed> `{decisionId: string, refusal?: array}`; an empty id carries the refusal.
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-the-publish-endpoints-find-the-cases-woo-decision-req-wpi-005
	 */
	private function decisionToWithdraw(string $decisionId, string $caseId): array {
		if ($decisionId === '') {
			return $this->caseLedger->resolveDecision(caseId: $caseId);
		}

		return ['decisionId' => $decisionId];
	}//end decisionToWithdraw()

	/**
	 * Clear the withheld list of a withdrawn publication and record it on the case.
	 *
	 * @param string $publicationId The withdrawn publication.
	 * @param string $caseId        The case the decision belongs to.
	 *
	 * @return array<string, mixed> `{available: true, withheldRecord: mixed}`.
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
	 */
	private function clearWithheld(string $publicationId, string $caseId): array {
		// A withdrawn publication withholds nothing any more: its list is cleared.
		$withheld = $this->caseLedger->recordWithheld(publicationId: $publicationId, assessments: []);
		$this->caseLedger->writeCaseState(
			caseId: $caseId,
			changes: [self::CASE_STATUS => self::STATUS_WITHDRAWN, self::CASE_WITHHELD_NOTE => $withheld['note']],
		);

		return ['available' => true, 'withheldRecord' => $withheld['record']];
	}//end clearWithheld()

	/**
	 * Build a stable reference URL for a publication.
	 *
	 * @param string $publicationId The publication id.
	 *
	 * @return string The publication's URL.
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
	 */
	private function buildPublicationUrl(string $publicationId): string {
		$catalogSlug = $this->settingsService->getConfigValue(self::SETTING_CATALOG_SLUG, 'publication');

		return '/index.php/apps/opencatalogi/publications/' . $catalogSlug . '/' . $publicationId;
	}//end buildPublicationUrl()
}//end class
