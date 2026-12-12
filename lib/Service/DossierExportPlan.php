<?php

/**
 * Dossiq dossier export plan.
 *
 * Produces the numbered export plan of a case's dossier, for example the
 * dossier of an appeal that goes to the administrative court. It delegates
 * document gathering and ordering to {@see DossierCompiler} (which follows
 * the case's linked cases), then gives each document a stable, sequentially
 * numbered export filename (`01-primair-besluit.pdf`, `02-bezwaarschrift.pdf`,
 * ...) in the order the compiler returns.
 *
 * The plan it returns is the deterministic, fully testable core of the
 * export. The actual byte-level ZIP assembly (streaming file content out
 * of Nextcloud Files into a `ZipResponse`) is performed by the
 * controller against a live instance — this service contains no file IO,
 * so it is unit-testable without a running Nextcloud.
 *
 * When docudesk is available a merged PDF can additionally be produced
 * from the same plan; the ZIP/plan is always the baseline regardless.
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Kernel\Contracts\DossierExportPlanInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Override;

/**
 * Builds the ordered, numbered export plan of a case's dossier.
 *
 * @spec openspec/specs/bezwaar-beroep-workflow/spec.md
 */
class DossierExportPlan implements DossierExportPlanInterface {
	/**
	 * Constructor.
	 *
	 * @param DossierCompiler $fileCompiler The dossier compiler.
	 * @param LoggerInterface $logger Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DossierCompiler $fileCompiler,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Build the export plan of a case's dossier.
	 *
	 * @param string $caseId UUID of the case.
	 *
	 * @return array{
	 *     case: string,
	 *     documentCount: int,
	 *     entries: array<int, array{
	 *         sequence: int,
	 *         filename: string,
	 *         title: string,
	 *         source: string,
	 *         sourceCase: string
	 *     }>
	 * } The deterministic export plan.
	 *
	 * @throws RuntimeException When the dossier cannot be compiled.
	 *
	 * @spec openspec/specs/bezwaar-beroep-workflow/spec.md
	 */
	#[Override]
	public function buildPlan(string $caseId): array {
		$documents = $this->fileCompiler->compile(caseId: $caseId);

		$entries = [];
		$sequence = 0;
		foreach ($documents as $document) {
			$sequence++;
			$entries[] = $this->entryOf(document: $document, sequence: $sequence);
		}

		if ($entries === []) {
			$this->logger->info('DossierExportPlan: dossier export requested for a case with no documents', ['case' => $caseId]);
		}

		return ['case' => $caseId, 'documentCount' => count($entries), 'entries' => $entries];
	}//end buildPlan()

	/**
	 * The export entry of one document.
	 *
	 * @param array<string, mixed> $document The caseDocument record.
	 * @param int                  $sequence The 1-based export sequence.
	 *
	 * @return array{sequence: int, filename: string, title: string, source: string, sourceCase: string} The entry.
	 *
	 * @spec openspec/specs/bezwaar-beroep-workflow/spec.md
	 */
	private function entryOf(array $document, int $sequence): array {
		$title = trim((string)($document['title'] ?? 'document'));
		$source = trim((string)($document['document'] ?? ''));

		$displayTitle = 'document';
		if ($title !== '') {
			$displayTitle = $title;
		}

		return [
			'sequence' => $sequence,
			'filename' => $this->buildFilename(sequence: $sequence, named: ['title' => $title, 'source' => $source]),
			'title' => $displayTitle,
			'source' => $source,
			'sourceCase' => (string)($document['_sourceCase'] ?? ''),
		];
	}//end entryOf()

	/**
	 * Build a stable, sequentially numbered export filename.
	 *
	 * The sequence is zero-padded to two digits; the title is slugified
	 * and the original file extension (when present on the source URI) is
	 * preserved, defaulting to `.pdf` for court submission.
	 *
	 * @param int                                  $sequence The 1-based export sequence.
	 * @param array{title: string, source: string} $named    `title` the document title; `source` the source document URI.
	 *
	 * @return string The export filename, e.g. `01-primair-besluit.pdf`.
	 */
	private function buildFilename(int $sequence, array $named): string {
		[$title, $source] = [$named['title'], $named['source']];
		$slug = strtolower($title);
		$slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
		$slug = trim($slug, '-');
		if ($slug === '') {
			$slug = 'document';
		}

		$extension = $this->extractExtension(source: $source);

		return sprintf('%02d-%s.%s', $sequence, $slug, $extension);
	}//end buildFilename()

	/**
	 * Extract a file extension from a source URI, defaulting to pdf.
	 *
	 * @param string $source The source URI.
	 *
	 * @return string The (lower-case, alphanumeric) extension.
	 */
	private function extractExtension(string $source): string {
		if ($source === '') {
			return 'pdf';
		}

		$path = (string)(parse_url($source, PHP_URL_PATH) ?? $source);
		$extension = strtolower((string)pathinfo($path, PATHINFO_EXTENSION));
		$extension = preg_replace('/[^a-z0-9]/', '', $extension) ?? '';

		if ($extension === '') {
			return 'pdf';
		}

		return $extension;
	}//end extractExtension()
}//end class
