<?php

/**
 * Dossiq starting documents
 *
 * A document type may name the file a document of that type starts from
 * (`documentType.startingFile`, a path under the app's shipped settings). A
 * handler makes such a document on a case: the file is copied onto the case,
 * filed under the type, and opened in the office editor by the caller.
 *
 * Generic: which types offer a starting document, and what the file holds,
 * is configuration in a package or an example set. No code names a type.
 *
 * When the administrator switches it on, the copy takes the organisation's
 * house style (StartingDocumentStyler, from HouseStyleSource): the name,
 * colours and logo the type declares the file carries
 * (`documentType.startingFileStyle`).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseDocuments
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseDocuments;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Service\Access\CaseRecordLookup;
use OCA\Dossiq\Kernel\Contracts\CaseDocumentsServiceInterface;
use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\Support\LanguageMapText;
use OCP\L10N\IFactory;

/**
 * Lists and files the starting documents a case's case type offers.
 *
 * @spec openspec/specs/case-management/spec.md
 */
class StartingDocuments {

	/**
	 * The document type field naming the starting file.
	 */
	public const FIELD = 'startingFile';

	/**
	 * The directory every starting file must lie under: the app's shipped settings.
	 */
	private const ROOT = __DIR__ . '/../../Settings';

	/**
	 * Mime types by extension, for the document record's format.
	 */
	private const FORMATS = [
		'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
		'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
		'odt' => 'application/vnd.oasis.opendocument.text',
		'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
		'odp' => 'application/vnd.oasis.opendocument.presentation',
	];

	/**
	 * Constructor.
	 *
	 * @param CaseRecordLookup     $cases           Reads the case.
	 * @param CaseTypeStore        $caseTypes       Reads case type references and their document types.
	 * @param CaseTypeResolver     $resolver        The case type and its ancestors.
	 * @param CaseDocumentsServiceInterface $documents       Files a document on a case.
	 * @param IFactory             $l10nFactory     The reader's language, for the type's name.
	 * @param CaseFolderNames      $folderNames     The names already in the case's folder.
	 * @param HouseStyleSource     $houseStyle      The house style a copy follows, when switched on.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CaseRecordLookup $cases,
		private readonly CaseTypeStore $caseTypes,
		private readonly CaseTypeResolver $resolver,
		private readonly CaseDocumentsServiceInterface $documents,
		private readonly IFactory $l10nFactory,
		private readonly CaseFolderNames $folderNames,
		private readonly HouseStyleSource $houseStyle,
	) {
	}//end __construct()

	/**
	 * The document types of a case's case type that name a starting file which exists.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return list<array{id: string, name: string, description: string}> The types, in the case type's order.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function forCase(string $caseId): array {
		$offered = [];
		foreach ($this->typesOf(case: $this->caseRow(caseId: $caseId)) as $type) {
			if ($this->pathOf(type: $type) === null) {
				continue;
			}

			$offered[] = [
				'id' => (string)($type['id'] ?? ''),
				'name' => $this->textOf(value: ($type['name'] ?? null)),
				'description' => $this->textOf(value: ($type['description'] ?? null)),
			];
		}

		return $offered;
	}//end forCase()

	/**
	 * Copy a type's starting file onto the case as a new document of that type.
	 *
	 * @param string $caseId         The case uuid.
	 * @param string $documentTypeId The document type the case type offers.
	 *
	 * @return int The new file's id, or 0 when the case type offers no such starting document.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function file(string $caseId, string $documentTypeId): int {
		$case = $this->caseRow(caseId: $caseId);
		$type = $this->offeredType(case: $case, documentTypeId: $documentTypeId);
		$path = $this->pathOf(type: $type);
		if ($path === null) {
			return 0;
		}

		$content = $this->styled(type: $type, content: (string)file_get_contents($path));
		$name = $this->textOf(value: ($type['name'] ?? null));
		$summary = $this->documents->uploadDocument(
			caseId: $caseId,
			fileName: $this->freeName(caseId: $caseId, fileName: $this->fileName(name: $name, case: $case, path: $path)),
			content: $content,
			metadata: [
				'informatieobjecttype' => $documentTypeId,
				'title' => $name,
				'format' => $this->formatOf(path: $path),
				'direction' => 'internal',
			],
		);

		$record = $this->documents->getInformatieobject(infoObjectId: (string)($summary['id'] ?? ''));

		return (int)($record['fileId'] ?? 0);
	}//end file()

	/**
	 * The starting file in the organisation's house style, when switched on and the type declares what to swap.
	 *
	 * @param array<string, mixed> $type    The document type row.
	 * @param string               $content The starting file's bytes.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-starting-document-can-follow-the-organisations-house-style
	 */
	private function styled(array $type, string $content): string {
		$style = ($type[StartingDocumentStyler::FIELD] ?? null);
		if (is_array($style) === false || $style === []) {
			return $content;
		}

		$house = $this->houseStyle->current();
		if ($house === null) {
			return $content;
		}

		return (new StartingDocumentStyler(house: $house))->apply(content: $content, style: $style);
	}//end styled()

	/**
	 * A name or description in the reader's language: the rows carry language maps.
	 *
	 * @param mixed $value A string or a language map.
	 *
	 * @return string
	 */
	private function textOf(mixed $value): string {
		return (new LanguageMapText())->textOf(value: $value, language: $this->l10nFactory->findLanguage(AppIdentity::APP_ID));
	}//end textOf()

	/**
	 * The case row, or [] when it cannot be read.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<string, mixed>
	 */
	private function caseRow(string $caseId): array {
		return $this->cases->caseRow(caseId: $caseId);
	}//end caseRow()

	/**
	 * The document types of the case's case type.
	 *
	 * @param array<string, mixed> $case The case row.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function typesOf(array $case): array {
		$reference = $this->caseTypes->referenceId(value: ($case['caseType'] ?? ''));
		if ($reference === '') {
			return [];
		}

		// The type's own document types first, then what its ancestors add.
		$types = [];
		foreach ($this->resolver->chainFor(caseTypeId: $reference) as $caseType) {
			$rows = $this->caseTypes->rowsOfType(schemaKey: 'document_type_schema', caseTypeId: $this->caseTypes->rowId(row: $caseType));
			foreach ($rows as $row) {
				$types[(string)($row['id'] ?? '')] ??= $row;
			}
		}

		return array_values($types);
	}//end typesOf()

	/**
	 * The document type with this id among the case type's own, or [].
	 *
	 * @param array<string, mixed> $case           The case row.
	 * @param string               $documentTypeId The document type uuid.
	 *
	 * @return array<string, mixed>
	 */
	private function offeredType(array $case, string $documentTypeId): array {
		foreach ($this->typesOf(case: $case) as $type) {
			if ($documentTypeId !== '' && (string)($type['id'] ?? '') === $documentTypeId) {
				return $type;
			}
		}

		return [];
	}//end offeredType()

	/**
	 * The starting file of a type, when it names one that lies under the shipped settings.
	 *
	 * The declared path is resolved and refused when it leaves the settings
	 * directory, so a type can never offer a file elsewhere on the server.
	 *
	 * @param array<string, mixed> $type The document type row.
	 *
	 * @return string|null The absolute path, or null.
	 */
	private function pathOf(array $type): ?string {
		$declared = trim((string)($type[self::FIELD] ?? ''));
		$root = realpath(self::ROOT);
		if ($root === false || $this->isOffered(declared: $declared) === false) {
			return null;
		}

		$path = realpath($root . '/' . ltrim($declared, '/'));
		if ($this->isFileUnder(path: $path, root: $root) === false) {
			return null;
		}

		return $path;
	}//end pathOf()

	/**
	 * Whether a declared starting file is named and has a format the app offers.
	 *
	 * @param string $declared The declared path, trimmed.
	 *
	 * @return bool True when it may be resolved.
	 */
	private function isOffered(string $declared): bool {
		return $declared !== '' && isset(self::FORMATS[$this->extensionOf(path: $declared)]) === true;
	}//end isOffered()

	/**
	 * Whether a resolved path is a file inside the root directory.
	 *
	 * @param string|false $path The resolved path, or false when it did not resolve.
	 * @param string       $root The resolved root directory.
	 *
	 * @return bool True when the file lies under the root.
	 *
	 * @psalm-assert-if-true string $path
	 */
	private function isFileUnder(string|false $path, string $root): bool {
		return $path !== false && str_starts_with($path, $root . DIRECTORY_SEPARATOR) === true && is_file($path) === true;
	}//end isFileUnder()

	/**
	 * The new file's name: the type's name and the case number, with the starting file's extension.
	 *
	 * @param string               $name The document type's name.
	 * @param array<string, mixed> $case The case row.
	 * @param string               $path The starting file.
	 *
	 * @return string
	 */
	private function fileName(string $name, array $case, string $path): string {
		$number = trim((string)($case['identifier'] ?? ''));
		$base = trim($name . ' ' . $number);
		$base = trim((string)preg_replace('/[\\\\\/:*?"<>|]+/', ' ', $base));
		if ($base === '') {
			$base = pathinfo($path, PATHINFO_FILENAME);
		}

		return $base . '.' . $this->extensionOf(path: $path);
	}//end fileName()

	/**
	 * The file name, numbered when the case already holds a document by that name.
	 *
	 * Storing a file under a name the case folder already holds replaces that
	 * file, so a second click would put the blank starting file over the work
	 * done in the first: `Collegeadvies 2026-0001 (2).docx` instead.
	 *
	 * @param string $caseId   The case uuid.
	 * @param string $fileName The wanted name.
	 *
	 * @return string
	 */
	private function freeName(string $caseId, string $fileName): string {
		// The names in the case's folder, where the new file lands; the whole
		// dossier only when the folder cannot be listed.
		$names = $this->folderNames->namesOf(caseId: $caseId);
		if ($names === null) {
			$names = array_map(
				static fn (mixed $document): string => (string)($document['fileName'] ?? ''),
				(array)($this->documents->getDossierForCase(caseId: $caseId)['informatieobjecten'] ?? [])
			);
		}

		$taken = [];
		foreach ($names as $name) {
			$taken[strtolower($name)] = true;
		}

		$base = pathinfo($fileName, PATHINFO_FILENAME);
		$extension = pathinfo($fileName, PATHINFO_EXTENSION);
		$candidate = $fileName;
		for ($number = 2; isset($taken[strtolower($candidate)]) === true; $number++) {
			$candidate = $base . ' (' . $number . ').' . $extension;
		}

		return $candidate;
	}//end freeName()

	/**
	 * The mime type of a starting file.
	 *
	 * @param string $path The file.
	 *
	 * @return string
	 */
	private function formatOf(string $path): string {
		return self::FORMATS[$this->extensionOf(path: $path)] ?? 'application/octet-stream';
	}//end formatOf()

	/**
	 * The lower-case extension of a path.
	 *
	 * @param string $path The path.
	 *
	 * @return string
	 */
	private function extensionOf(string $path): string {
		return strtolower(pathinfo($path, PATHINFO_EXTENSION));
	}//end extensionOf()
}//end class
