<?php

/**
 * Dossiq Woo case documents
 *
 * THE DOCUMENTS OF A WOO CASE ARE WHERE THE CASE UPLOAD PUTS THEM. A document
 * uploaded on a case is an `informatieobject` (config key
 * `dossier_informatieobject_schema`) carrying the Nextcloud `fileId`, linked
 * to the case by a `zaakinformatieobject` row (`case`, `informatieobject`).
 * The Woo assessment and the publication used to read `document_schema`
 * rows with a `case` field, which nothing on a case writes, so a real case
 * had no documents to assess and nothing to publish (found by the e2e Woo
 * journey, portaliq#1001). Both now ask this class.
 *
 * Rows of `document_schema` that carry `case` are still read, after the
 * informatieobjecten, so an instance that kept documents there loses nothing.
 *
 * @category Woo
 * @package  OCA\Dossiq\Disclosure
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-the-publication-carries-the-woo-journey-fields-req-wpi-007
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Disclosure;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureCaseDocumentsInterface;
use OCA\Dossiq\Service\Support\FindsFilesById;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\Files\IRootFolder;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Lists a case's documents and loads one with its file content.
 *
 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-the-publication-carries-the-woo-journey-fields-req-wpi-007
 */
class DisclosureCaseDocuments implements DisclosureCaseDocumentsInterface {

	/**
	 * Rows read per search page.
	 */
	private const PAGE_SIZE = 500;

	/**
	 * Pages read at most per schema (100,000 rows), so a search that keeps answering full pages still ends.
	 */
	private const MAX_PAGES = 200;

	use FindsFilesById;
	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Register, schemas and OpenRegister.
	 * @param IRootFolder     $rootFolder      Reads a document's file by its id.
	 * @param LoggerInterface $logger          Logger.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly IRootFolder $rootFolder,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The ids of every document on a case.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<int, string> Informatieobject ids first, then legacy document ids.
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-the-publication-carries-the-woo-journey-fields-req-wpi-007
	 */
	#[Override]
	public function idsFor(string $caseId): array {
		$connection = $this->connection();
		if ($connection === null || $caseId === '') {
			return [];
		}

		$scope = ($connection + ['caseId' => $caseId]);
		$ids   = array_merge(
			$this->idsIn(scope: $scope, configKey: 'dossier_zaakinformatieobject_schema', idKeys: ['informatieobject']),
			$this->idsIn(scope: $scope, configKey: 'document_schema', idKeys: ['id', 'uuid']),
		);

		return array_values(array_unique(array_filter($ids)));
	}//end idsFor()

	/**
	 * One document, with its file content base64-encoded in `content`, or null.
	 *
	 * @param string $documentId An informatieobject id, or a legacy document id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-the-publication-carries-the-woo-journey-fields-req-wpi-007
	 */
	#[Override]
	public function load(string $documentId): ?array {
		$document = $this->meta(documentId: $documentId);
		if ($document === null) {
			return null;
		}

		return $this->withContent(document: $document);
	}//end load()

	/**
	 * One document's row, without reading its file, or null.
	 *
	 * @param string $documentId An informatieobject id, or a legacy document id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-review-depth-is-set-per-document-type-on-the-case-type-and-recorded-req-wrt-004
	 */
	#[Override]
	public function meta(string $documentId): ?array {
		$connection = $this->connection();
		if ($connection === null || $documentId === '') {
			return null;
		}

		foreach (['dossier_informatieobject_schema', 'document_schema'] as $key) {
			$schema = $this->settingsService->getConfigValue($key);
			if ($schema === '') {
				continue;
			}

			$document = $this->find(objectService: $connection['objectService'], register: $connection['register'], schema: $schema, id: $documentId);
			if ($document !== null) {
				return $document;
			}
		}

		return null;
	}//end meta()

	/**
	 * The OpenRegister ObjectService and the dossiq register, or null when either is missing.
	 *
	 * @return array{objectService: object, register: string}|null
	 */
	private function connection(): ?array {
		$objectService = $this->settingsService->getObjectService();
		$register      = $this->settingsService->getConfigValue('register');
		if ($objectService === null || $register === '') {
			return null;
		}

		return ['objectService' => $objectService, 'register' => $register];
	}//end connection()

	/**
	 * The ids the rows of one configured schema carry for a case.
	 *
	 * @param array{objectService: object, register: string, caseId: string} $scope     The search scope.
	 * @param string                                                          $configKey The setting that names the schema.
	 * @param array<int, string>                                              $idKeys    The row keys tried in order for the id.
	 *
	 * @return array<int, string> The ids, an empty string for a row that names none.
	 */
	private function idsIn(array $scope, string $configKey, array $idKeys): array {
		$schema = $this->settingsService->getConfigValue($configKey);
		if ($schema === '') {
			return [];
		}

		$ids = [];
		foreach ($this->search(scope: $scope, schema: $schema) as $row) {
			$ids[] = $this->firstSet(row: $row, keys: $idKeys);
		}

		return $ids;
	}//end idsIn()

	/**
	 * The first of the keys the row holds a value for, as a string; empty when none.
	 *
	 * @param array<string, mixed> $row  The row.
	 * @param array<int, string>   $keys The keys, in order.
	 *
	 * @return string
	 */
	private function firstSet(array $row, array $keys): string {
		foreach ($keys as $key) {
			if (isset($row[$key]) === true) {
				return (string)$row[$key];
			}
		}

		return '';
	}//end firstSet()

	/**
	 * The rows of one schema that name the case, every page of them.
	 *
	 * A case can hold thousands of documents (a Woo request's corpus), so the
	 * search reads page after page until one comes back short; reading one page
	 * only would leave every document past it out of review, recall and publication.
	 *
	 * @param array{objectService: object, register: string, caseId: string} $scope  The OpenRegister ObjectService, the dossiq
	 *                                                                             register and the case uuid.
	 * @param string                                                          $schema The schema.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-the-recall-is-estimated-from-an-elusion-sample-with-its-uncertainty-req-wrs-002
	 */
	private function search(array $scope, string $schema): array {
		$caseId = $scope['caseId'];
		$rows = [];
		try {
			for ($page = 1; $page <= self::MAX_PAGES; $page++) {
				$batch = $this->searchObjectsAsArrays(
					objectService: $scope['objectService'],
					register: $scope['register'],
					schema: $schema,
					filters: ['case' => $caseId, '_limit' => self::PAGE_SIZE, '_page' => $page],
				);
				array_push($rows, ...$batch);
				if (count($batch) < self::PAGE_SIZE) {
					break;
				}
			}
		} catch (Throwable $e) {
			$this->logger->warning('DisclosureCaseDocuments: the case documents could not be read', ['schema' => $schema, 'error' => $e->getMessage()]);
			return [];
		}

		return array_values(array_filter($rows, fn (array $row): bool => (string)($row['case'] ?? '') === $caseId));
	}//end search()

	/**
	 * One row, or null.
	 *
	 * @param object $objectService The OpenRegister ObjectService.
	 * @param string $register      The dossiq register.
	 * @param string $schema        The schema.
	 * @param string $id            The id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function find(object $objectService, string $register, string $schema, string $id): ?array {
		try {
			return $this->findObjectAsArray(objectService: $objectService, register: $register, schema: $schema, id: $id);
		} catch (Throwable $e) {
			return null;
		}
	}//end find()

	/**
	 * The document with its file read into `content`, when it names a file and has none.
	 *
	 * @param array<string, mixed> $document The row.
	 *
	 * @return array<string, mixed>
	 */
	private function withContent(array $document): array {
		$fileId = (int)($document['fileId'] ?? 0);
		if (empty($document['content']) === false || $fileId <= 0) {
			return $document;
		}

		try {
			$file = $this->fileById(fileService: $this->settingsService->getFileService(), rootFolder: $this->rootFolder, fileId: $fileId);
			if ($file !== null) {
				$document['content'] = base64_encode($file->getContent());
			}
		} catch (Throwable $e) {
			$this->logger->warning('DisclosureCaseDocuments: a document file could not be read', ['fileId' => $fileId, 'error' => $e->getMessage()]);
		}

		return $document;
	}//end withContent()
}//end class
