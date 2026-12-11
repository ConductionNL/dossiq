<?php

/**
 * Dossiq DecisionDocumentArchive.
 *
 * What is kept of a beschikking: its copy in durable storage with the TMLO
 * metadata it was archived with, and the verifiable audit packet.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\DecisionDocument
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionDocument;

use DateTimeImmutable;
use OCA\Dossiq\Service\DecisionDocument\ArchivalAdapterInterface;
use OCA\Dossiq\Service\DecisionDocument\AuditPacketBuilder;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository;
use OCA\Dossiq\Exception\RefusedException;
use RuntimeException;

/**
 * Archives a beschikking and assembles its audit packet.
 *
 * Moved unchanged out of BeschikkingService (method-decomposition slice 8fp),
 * which delegates `archive()` and `exportAuditPacket()` here.
 *
 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T13
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class DecisionDocumentArchive {

	/**
	 * Constructor.
	 *
	 * @param DecisionDocumentSteps    $steps           The declared lifecycle's guard, the core's answer to the move and the log (T08).
	 * @param DecisionDocumentRepository    $repository      Beschikking persistence.
	 * @param ArchivalAdapterInterface $archivalAdapter The OpenRegister archival adapter.
	 * @param AuditPacketBuilder       $auditPacket     Verifiable audit-pakket assembly.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DecisionDocumentSteps $steps,
		private readonly DecisionDocumentRepository $repository,
		private readonly ArchivalAdapterInterface $archivalAdapter,
		private readonly AuditPacketBuilder $auditPacket,
	) {
	}//end __construct()

	/**
	 * Assemble and PKCS#7-sign the verifiable audit-pakket ZIP. [T10]
	 *
	 * Delegates to {@see AuditPacketBuilder::build()}.
	 *
	 * @param string $decisionId The beschikking UUID.
	 *
	 * @return string The ZIP bytes.
	 *
	 * @throws RuntimeException On a missing beschikking or when ZIP support is unavailable.
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T10
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function auditPacket(string $decisionId): string {
		$decision = $this->repository->requireBeschikking(decisionId: $decisionId);

		return $this->auditPacket->build(decisionId: $decisionId, decision: $decision);
	}//end auditPacket()

	/**
	 * Archive a beschikking to durable storage and transition to gearchiveerd. [T13]
	 *
	 * @param string $decisionId The beschikking UUID.
	 *
	 * @return array<string, mixed> The updated beschikking.
	 *
	 * @throws RuntimeException On a missing beschikking or invalid transition.
	 * @throws RefusedException When the decision-document core refuses the move; nothing is ingested then.
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T13
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function archive(string $decisionId): array {
		$decision = $this->repository->requireBeschikking(decisionId: $decisionId);
		$current = (string)($decision['currentStatus'] ?? '');

		$stored = $this->steps->prepareArchive(decisionId: $decisionId, decision: $decision);
		$metadata = $this->tmloMetadata(decision: $decision);

		$fileId = (string)(($decision['compositeContent']['fileId'] ?? ''));
		$result = $this->archivalAdapter->ingest($decisionId, $fileId, $metadata);

		$decision['archive'] = $this->archiveRecord(result: $result, metadata: $metadata);
		$decision['currentStatus'] = $stored;

		$saved = $this->repository->save(decision: $decision);
		$this->steps->logArchived(decisionId: $decisionId, from: $current, stored: $stored);

		return $saved;
	}//end archive()

	/**
	 * The TMLO metadata the beschikking is archived with.
	 *
	 * @param array<string, mixed> $decision The beschikking.
	 *
	 * @return array<string, string> The TMLO metadata.
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T13
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function tmloMetadata(array $decision): array {
		return [
			'schema' => 'TMLO-1.2',
			'identificatieKenmerk' => (string)($decision['reference'] ?? ''),
			'aggregatieniveau' => 'Archiefstuk',
			'creatieDatum' => (string)(($decision['mandateGranted']['approvedDate'] ?? '')),
			'announcementDate' => (string)($decision['announcementDate'] ?? ''),
			'vertrouwelijkheid' => 'vertrouwelijk',
			'bewaartermijn' => 'P15Y',
		];
	}//end tmloMetadata()

	/**
	 * The `archive` record of an ingested beschikking.
	 *
	 * @param array<string, mixed>  $result   What the archive answered.
	 * @param array<string, string> $metadata The TMLO metadata.
	 *
	 * @return array<string, mixed> The archive record.
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T13
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function archiveRecord(array $result, array $metadata): array {
		return [
			'archivedOn' => (new DateTimeImmutable())->format('c'),
			'archiveId' => (string)$result['archiveId'],
			'tmloMetadata' => $metadata,
			'destructionDate' => (string)$result['destructionDate'],
		];
	}//end archiveRecord()
}//end class
