<?php

/**
 * Dossiq Subsidieregister Exporter.
 *
 * Builds the Wet open overheid (art. 3.3 lid 2 onder f) subsidieregister
 * feed (REQ-SUB-006): a structured, JSON-LD-annotated list of granted and
 * settled subsidies for publication on the gemeentewebsite. Individual
 * applicants (natuurlijke personen) are anonymised per the VNG AVG-richtlijn;
 * legal persons are listed by name. The feed-shaping logic is pure and
 * unit-tested; the data is supplied by the calling controller/service.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Grant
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

namespace OCA\Dossiq\Service\Grant;

use OCA\Dossiq\Kernel\Contracts\GrantRegisterExporterInterface;
use Override;

/**
 * Wet open overheid subsidieregister feed builder.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-06-13-subsidieverlening-keten/specs.md
 */
class GrantRegisterExporter implements GrantRegisterExporterInterface {
	/**
	 * JSON-LD context for linked-data consumers.
	 */
	public const JSON_LD_CONTEXT = 'https://standaarden.overheid.nl/owms/terms/';

	/**
	 * Anonymise an applicant for the public feed (REQ-SUB-006). Legal
	 * persons (with a KvK reference) keep their name; natuurlijke personen
	 * are reduced to "Particulier".
	 *
	 * @param array<string, mixed> $request The application record.
	 *
	 * @return string The display name for the public register.
	 *
	 * @spec openspec/changes/archive/2026-06-13-subsidieverlening-keten/specs.md
	 */
	public function publicOntvanger(array $request): string {
		$kvk = (string)($request['applicantKvkRef'] ?? '');
		if ($kvk !== '') {
			return (string)($request['aanvragerNaam'] ?? ('KvK ' . $kvk));
		}

		// No KvK -> treated as a natural person and anonymised.
		return 'Particulier';
	}//end publicOntvanger()

	/**
	 * Map one subsidy dossier into a feed entry (REQ-SUB-006).
	 *
	 * @param array<string, mixed> $request The application record.
	 * @param array<string, mixed> $regeling The regeling record.
	 * @param array<string, mixed> $decision The (latest) decision record.
	 *
	 * @return array<string, mixed> The feed entry.
	 *
	 * @spec openspec/changes/archive/2026-06-13-subsidieverlening-keten/specs.md
	 */
	#[Override]
	public function toFeedEntry(array $request, array $regeling, array $decision): array {
		return $this->decidedEntry(decision: $decision, parties: ['regeling' => $regeling, 'ontvanger' => $this->publicOntvanger(request: $request)]);
	}//end toFeedEntry()

	/**
	 * The feed entry of a decided subsidy, for its regeling and public recipient.
	 *
	 * @param array<string, mixed>                                      $decision The (latest) decision record.
	 * @param array{regeling: array<string, mixed>, ontvanger: string} $parties  The regeling record and the public recipient.
	 *
	 * @return array<string, mixed> The feed entry.
	 */
	private function decidedEntry(array $decision, array $parties): array {
		$regeling = $parties['regeling'];
		$determined = (string)($decision['beschikkingtype'] ?? '') === 'vaststellingsbeschikking';
		$status = 'granted';
		if ($determined === true) {
			$status = 'determined';
		}

		return [
			'@type' => 'Subsidie',
			'regeling' => (string)($regeling['schemeName'] ?? ''),
			'ontvanger' => $parties['ontvanger'],
			'amount' => (float)($decision['grantedAmount'] ?? 0),
			'looptijd' => [
				'start' => (string)($decision['termStart'] ?? ''),
				'eind' => (string)($decision['termEnd'] ?? ''),
			],
			'doel' => (string)($regeling['targetGroup'] ?? ''),
			'status' => $status,
			'basis' => (string)($decision['legalBasis'] ?? ''),
		];
	}//end decidedEntry()

	/**
	 * Build a complete, paginated JSON-LD feed document (REQ-SUB-006).
	 *
	 * @param array<int, array<string, mixed>> $entries The pre-built feed entries.
	 * @param int $limit Page size.
	 * @param int $offset Page offset.
	 *
	 * @return array<string, mixed> The feed document.
	 *
	 * @spec openspec/changes/archive/2026-06-13-subsidieverlening-keten/specs.md
	 */
	#[Override]
	public function buildFeed(array $entries, int $limit = 100, int $offset = 0): array {
		$limit = max(1, $limit);
		$offset = max(0, $offset);

		// The array_values() that used to wrap the page was a no-op:
		// array_slice() without $preserve_keys already renumbers from 0.
		return $this->feedDocument(
			counts: ['total' => count($entries), 'limit' => $limit, 'offset' => $offset],
			page: array_slice($entries, $offset, $limit)
		);
	}//end buildFeed()

	/**
	 * The JSON-LD feed document around one page of entries.
	 *
	 * @param array{total: int, limit: int, offset: int} $counts The entry total, page size and page offset.
	 * @param array<int, array<string, mixed>>           $page   The page of entries.
	 *
	 * @return array<string, mixed> The feed document.
	 */
	private function feedDocument(array $counts, array $page): array {
		return [
			'@context' => self::JSON_LD_CONTEXT,
			'@type' => 'Subsidieregister',
			'total' => $counts['total'],
			'limit' => $counts['limit'],
			'offset' => $counts['offset'],
			'results' => $page,
		];
	}//end feedDocument()
}//end class
