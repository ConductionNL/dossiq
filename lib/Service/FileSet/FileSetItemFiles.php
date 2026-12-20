<?php

/**
 * Dossiq file set item files
 *
 * The two files of one item of a frozen file set: the original as it came in
 * and the file that went out (`originalRef` and `deliveredRef` on the item),
 * for the generic document compare (decision 182). Any case type whose
 * publication freezes a file set uses it; the Woo case type's delivered set is
 * the first (woo-delivered-set-is-a-record REQ-WDS-004). Both are read through
 * the case document loader the publish and the re-verification use, so the
 * compare shows the bytes the hashes are about.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\FileSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/document-compare/spec.md#requirement-an-original-and-the-file-that-went-out-are-compared-side-by-side-req-dcp-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\FileSet;

use OCA\Dossiq\Kernel\Contracts\FileSetItemFilesInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureCaseDocumentsInterface;
use Override;

/**
 * Reads the original and the delivered file of one item of a frozen file set.
 *
 * @spec openspec/specs/document-compare/spec.md#requirement-an-original-and-the-file-that-went-out-are-compared-side-by-side-req-dcp-001
 */
class FileSetItemFiles implements FileSetItemFilesInterface {

	/**
	 * The two sides of an item, in reading order.
	 *
	 * @var array<int, string>
	 */
	public const SIDES = ['original', 'delivered'];

	/**
	 * MIME types by extension, for a document that names no format.
	 *
	 * @var array<string, string>
	 */
	private const MIME_BY_EXTENSION = [
		'pdf'  => 'application/pdf',
		'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		'odt'  => 'application/vnd.oasis.opendocument.text',
		'txt'  => 'text/plain',
		'eml'  => 'message/rfc822',
	];

	/**
	 * Constructor.
	 *
	 * @param DisclosureCaseDocumentsInterface $documents Reads a case document with its file bytes
	 *                                                   (generic in behaviour; refactor programme).
	 */
	public function __construct(
		private readonly DisclosureCaseDocumentsInterface $documents,
	) {
	}//end __construct()

	/**
	 * Name and type of both files of one item, or null when the set has no such item.
	 *
	 * @param array<string, mixed> $set   The stored set.
	 * @param int                  $index The item's position in `items`.
	 *
	 * @return array<string, array{fileName: string, mimeType: string, readable: bool}>|null
	 *
	 * @spec openspec/specs/document-compare/spec.md#requirement-an-original-and-the-file-that-went-out-are-compared-side-by-side-req-dcp-001
	 */
	#[Override]
	public function describe(array $set, int $index): ?array {
		$item = $this->item(set: $set, index: $index);
		if ($item === null) {
			return null;
		}

		$sides = [];
		foreach (self::SIDES as $side) {
			$sides[$side] = $this->summary(file: $this->load(item: $item, side: $side));
		}

		return $sides;
	}//end describe()

	/**
	 * Name, type and readability of one loaded side.
	 *
	 * @param array{bytes: ?string, fileName: string, mimeType: string} $file The loaded side.
	 *
	 * @return array{fileName: string, mimeType: string, readable: bool}
	 */
	private function summary(array $file): array {
		return [
			'fileName' => $file['fileName'],
			'mimeType' => $file['mimeType'],
			'readable' => $file['bytes'] !== null,
		];
	}//end summary()

	/**
	 * The bytes, name and type of one side of one item, or null when there is nothing to read.
	 *
	 * @param array<string, mixed> $set   The stored set.
	 * @param int                  $index The item's position in `items`.
	 * @param string               $side  `original` or `delivered`.
	 *
	 * @return array{bytes: string, fileName: string, mimeType: string}|null
	 *
	 * @spec openspec/specs/document-compare/spec.md#requirement-an-original-and-the-file-that-went-out-are-compared-side-by-side-req-dcp-001
	 */
	#[Override]
	public function read(array $set, int $index, string $side): ?array {
		$item = $this->item(set: $set, index: $index);
		if ($item === null || in_array($side, self::SIDES, true) === false) {
			return null;
		}

		$file = $this->load(item: $item, side: $side);
		if ($file['bytes'] === null) {
			return null;
		}

		return ['bytes' => $file['bytes'], 'fileName' => $file['fileName'], 'mimeType' => $file['mimeType']];
	}//end read()

	/**
	 * One item of the set, or null.
	 *
	 * @param array<string, mixed> $set   The stored set.
	 * @param int                  $index The position.
	 *
	 * @return array<string, mixed>|null
	 */
	private function item(array $set, int $index): ?array {
		$items = $set['items'] ?? [];
		if (is_array($items) === false || $index < 0) {
			return null;
		}

		$item = ($items[$index] ?? null);
		if (is_array($item) === false) {
			return null;
		}

		return $item;
	}//end item()

	/**
	 * Load one side of an item through the document loader.
	 *
	 * @param array<string, mixed> $item The item.
	 * @param string               $side `original` or `delivered`.
	 *
	 * @return array{bytes: ?string, fileName: string, mimeType: string}
	 */
	private function load(array $item, string $side): array {
		$document = $this->document(item: $item, side: $side);
		$fileName = (string)($document['fileName'] ?? ($document['title'] ?? ''));
		if ($fileName === '') {
			$fileName = $this->fallbackName(item: $item, side: $side);
		}

		return [
			'bytes'    => $this->bytesOf(document: $document),
			'fileName' => $fileName,
			'mimeType' => $this->mimeType(document: $document, fileName: $fileName),
		];
	}//end load()

	/**
	 * The document behind one side of an item, or null when the item names none.
	 *
	 * @param array<string, mixed> $item The item.
	 * @param string               $side `original` or `delivered`.
	 *
	 * @return array<string, mixed>|null
	 */
	private function document(array $item, string $side): array|null {
		$ref = (string)($item[$side . 'Ref'] ?? '');
		if ($ref === '') {
			return null;
		}

		return $this->documents->load(documentId: $ref);
	}//end document()

	/**
	 * The name of a side whose document carries none: the item's own file name for the delivered side, else the side.
	 *
	 * @param array<string, mixed> $item The item.
	 * @param string               $side `original` or `delivered`.
	 *
	 * @return string
	 */
	private function fallbackName(array $item, string $side): string {
		$name = '';
		if ($side === 'delivered') {
			$name = (string)($item['fileName'] ?? '');
		}

		if ($name === '') {
			return $side;
		}

		return $name;
	}//end fallbackName()

	/**
	 * The document's decoded bytes, or null when it has none or they are not base64.
	 *
	 * @param array<string, mixed>|null $document The document.
	 *
	 * @return string|null
	 */
	private function bytesOf(array|null $document): string|null {
		if (is_array($document) === false || empty($document['content']) === true) {
			return null;
		}

		$decoded = base64_decode((string)$document['content'], true);
		if ($decoded === false) {
			return null;
		}

		return $decoded;
	}//end bytesOf()

	/**
	 * The document's own format, else a type from the file name's extension.
	 *
	 * @param array<string, mixed>|null $document The document row.
	 * @param string                    $fileName The file name.
	 *
	 * @return string
	 */
	private function mimeType(?array $document, string $fileName): string {
		$format = (string)($document['format'] ?? '');
		if ($format !== '') {
			return $format;
		}

		$extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

		return self::MIME_BY_EXTENSION[$extension] ?? 'application/octet-stream';
	}//end mimeType()
}//end class
