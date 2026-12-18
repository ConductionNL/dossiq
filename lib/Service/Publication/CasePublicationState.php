<?php

/**
 * Dossiq case publication state
 *
 * The two things publishing reads and writes on the case itself
 * (woo-publish-decision-from-the-case D-1 and D-2): which decision on the case
 * is the one to publish, and the publication state the case shows
 * (stored names in {@see PublishedCaseFields}). Split from
 * OutcomePublisher so the publication flow reads on its own.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Publication
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-the-publish-endpoints-find-the-cases-woo-decision-req-wpi-005
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Publication;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\WithheldListRecorderInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureRecordedDeliveryInterface;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the case's publishable decision and writes the case's publication state.
 *
 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-the-publish-endpoints-find-the-cases-woo-decision-req-wpi-005
 */
class CasePublicationState {

	use SearchesObjects;

	/**
	 * The failure a delivery answers when its set cannot be written first.
	 */
	public const SET_NOT_WRITTEN = DisclosureRecordedDeliveryInterface::SET_NOT_WRITTEN;

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Register, schemas and OpenRegister.
	 * @param LoggerInterface $logger          Logger.
	 * @param IURLGenerator|null $urlGenerator Makes the publication link absolute.
	 * @param DisclosureRecordedDeliveryInterface|null $deliveredSets Records what each delivery sent out (woo-delivered-set-is-a-record).
	 * @param WithheldListRecorderInterface|null $withheldRecorder Records what a publication withheld in opencatalogi.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly LoggerInterface $logger,
		private readonly ?IURLGenerator $urlGenerator = null,
		private readonly ?DisclosureRecordedDeliveryInterface $deliveredSets = null,
		private readonly ?WithheldListRecorderInterface $withheldRecorder = null,
	) {
	}//end __construct()

	/**
	 * Record what the publication withheld, configured for the publishing case type.
	 *
	 * The case type configures the generic withheld list (decision 182,
	 * {@see PublishedCaseFields}): one classification is withheld in full,
	 * one assessment field holds its grounds. The answer is reported, never thrown: the publication is not
	 * undone because its list could not be recorded. An empty assessment list
	 * clears the publication's list (a withdrawal).
	 *
	 * @param string                           $publicationId The publication.
	 * @param array<int, array<string, mixed>> $assessments   The case's assessments, [] to clear.
	 *
	 * @return array{record: array<string, mixed>, note: string} The recorder's answer and the case's sentence.
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-a-published-woo-decision-records-its-withheld-documents-in-opencatalogi-req-wrw-001
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-without-opencatalogis-receiving-side-nothing-is-recorded-req-wrw-002
	 */
	public function recordWithheld(string $publicationId, array $assessments): array {
		if ($this->withheldRecorder === null) {
			return ['record' => ['status' => 'not-recorded', 'reason' => WithheldListRecorderInterface::REASON_TOO_OLD], 'note' => ''];
		}

		$record = $this->withheldRecorder->record(
			publicationId: $publicationId,
			entries: (new WithheldEntries())->fromAssessments(
				assessments: $assessments,
				withheldValue: PublishedCaseFields::WITHHELD_VALUE,
				groundsField: PublishedCaseFields::WITHHELD_GROUNDS,
			),
		);

		return ['record' => $record, 'note' => $this->withheldRecorder->describe(answer: $record)];
	}//end recordWithheld()

	/**
	 * Deliver through `$send`, recording the set around it when a writer is wired.
	 *
	 * @param string                           $caseId     The case.
	 * @param string                           $decisionId The decision.
	 * @param array<int, array<string, mixed>> $items      What goes out, one entry per document.
	 * @param callable(): string               $send       Creates or updates the publication; answers its id.
	 *
	 * @return array{publicationId: string, setId: string}
	 *
	 * @throws \Throwable The send's failure, after the pending set is gone; SET_NOT_WRITTEN when the set cannot be written.
	 *
	 * @spec openspec/specs/woo-delivered-set/spec.md#requirement-every-delivery-writes-a-set-with-its-own-identity-and-manifest-req-wds-001
	 */
	public function deliver(string $caseId, string $decisionId, array $items, callable $send): array {
		if ($this->deliveredSets === null) {
			return ['publicationId' => (string)$send(), 'setId' => ''];
		}

		return $this->deliveredSets->deliver(caseId: $caseId, decisionId: $decisionId, delivered: $items, send: $send);
	}//end deliver()

	/**
	 * Stamp the withdraw on the publication's frozen set; a failure is logged, the withdraw stands.
	 *
	 * @param string $caseId        The case.
	 * @param string $publicationId The withdrawn publication.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-delivered-set/spec.md#requirement-a-frozen-set-and-its-assessments-refuse-change-req-wds-002
	 */
	public function markWithdrawn(string $caseId, string $publicationId): void {
		try {
			$this->deliveredSets?->markWithdrawn(caseId: $caseId, publicationId: $publicationId);
		} catch (Throwable $e) {
			$this->logger->error(
				'OutcomePublisher: the delivered set could not record the withdraw',
				['app' => AppIdentity::APP_ID, 'publicationId' => $publicationId, 'error' => $e->getMessage()]
			);
		}
	}//end markWithdrawn()

	/**
	 * An absolute link for the resident, or the path when no URL generator is wired.
	 *
	 * @param string $path The instance-local path.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-publication-status-surfaced-on-the-woo-assessment-view
	 */
	public function absolute(string $path): string {
		if ($this->urlGenerator === null) {
			return $path;
		}

		return $this->urlGenerator->getAbsoluteURL($path);
	}//end absolute()

	/**
	 * The case's one publishable decision: the decision on the case that carries the marker field.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array{decisionId: string, refusal: array<string, mixed>}
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-the-publish-endpoints-find-the-cases-woo-decision-req-wpi-005
	 */
	public function resolveDecision(string $caseId): array {
		$ids = $this->publishableDecisionIds(caseId: $caseId);

		$ids = array_values(array_filter(array_unique($ids)));

		return $this->oneDecisionAnswer(ids: $ids);
	}//end resolveDecision()

	/**
	 * The ids of the decisions on the case that carry the marker field.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<int, string> The ids, as read; empty when OpenRegister is unavailable.
	 */
	private function publishableDecisionIds(string $caseId): array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return [];
		}

		$rows = $this->searchObjectsAsArrays(
			objectService: $objectService,
			register: $this->settingsService->getConfigValue('register'),
			schema: $this->settingsService->getConfigValue('decision_schema'),
			filters: ['case' => $caseId, '_limit' => 50],
		);

		return $this->markedIds(rows: $rows, caseId: $caseId);
	}//end publishableDecisionIds()

	/**
	 * The ids of the rows that belong to the case and carry the marker field.
	 *
	 * @param array<int, array<string, mixed>> $rows   The decision rows.
	 * @param string                           $caseId The case UUID.
	 *
	 * @return array<int, string>
	 */
	private function markedIds(array $rows, string $caseId): array {
		$ids = [];
		foreach ($rows as $row) {
			if ((string)($row['case'] ?? '') !== $caseId || empty($row[PublishedCaseFields::DECISION_MARKER]) === true) {
				continue;
			}

			$ids[] = (string)($row['@self']['id'] ?? $row['id'] ?? $row['uuid'] ?? '');
		}

		return $ids;
	}//end markedIds()

	/**
	 * The one decision id, or the refusal for none or several.
	 *
	 * @param array<int, string> $ids The distinct, non-empty decision ids.
	 *
	 * @return array{decisionId: string, refusal: array<string, mixed>}
	 */
	private function oneDecisionAnswer(array $ids): array {
		if (count($ids) === 1) {
			return ['decisionId' => $ids[0], 'refusal' => []];
		}

		if ($ids === []) {
			return ['decisionId' => '', 'refusal' => ['available' => false, 'reason' => PublishedCaseFields::NO_DECISION]];
		}

		return ['decisionId' => '', 'refusal' => ['available' => false, 'reason' => PublishedCaseFields::SEVERAL_DECISIONS, 'decisionIds' => $ids]];
	}//end oneDecisionAnswer()

	/**
	 * Mirror the publication state onto the case (design D-2), through the PATCH seam.
	 *
	 * @param string               $caseId  The case UUID.
	 * @param array<string, mixed> $changes The two fields.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-publication-status-surfaced-on-the-woo-assessment-view
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-requester-sees-where-the-decision-became-public-req-wds-003
	 */
	public function writeCaseState(string $caseId, array $changes): void {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null || $caseId === '') {
			return;
		}

		// The requester's link follows the same write (woo-dossier-shared-with-the-requester REQ-WDS-003).
		$changes = array_merge($changes, (new PublicationResultLink())->changesFor(state: $changes));

		try {
			$this->patchObjectAsArray(
				objectService: $objectService,
				register: $this->settingsService->getConfigValue('register'),
				schema: $this->settingsService->getConfigValue('case_schema'),
				id: $caseId,
				changes: $changes,
			);
		} catch (Throwable $e) {
			// The decision holds the truth; the case mirror is corrected by the next write.
			$this->logger->warning(
				'OutcomePublisher: the case could not show its publication state',
				['app' => AppIdentity::APP_ID, 'caseId' => $caseId, 'error' => $e->getMessage()],
			);
		}
	}//end writeCaseState()
}//end class
