<?php

/**
 * Which case type an intake path opens.
 *
 * Decision 182: a procedure is configuration. A path that opens a case (a
 * portal action, a drain of old intake objects) is named by a key, and ONE
 * app setting, `portal_filing_case_types`, maps each key to a case type: its
 * identifier (its slug) or its uuid. This class turns a key into the uuid a
 * case's `caseType` stores, so no code names a procedure and an instance can
 * point a path at its own case type, add one, or switch one off.
 *
 * The setting is a JSON object, for example
 * `{"createBezwaar": "bezwaar", "createKlacht": "klacht-behandeling"}`; that
 * example is also what an instance that sets nothing gets. A key the setting
 * maps to the empty string opens nothing.
 *
 * 🔴 AN UNKNOWN CASE TYPE ANSWERS THE EMPTY STRING AND IS LOGGED. A caller
 * that then wrote a case would be refused for the missing `caseType`; a caller
 * that offers a form leaves the form out instead of offering one that always
 * fails.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Intake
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
 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-a-portal-filing-must-not-be-held-in-an-intermediate-object
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Intake;

use OCA\Dossiq\Kernel\Contracts\IntakeCaseTypesInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\LanguageMapText;
use OCA\Dossiq\Service\Support\ReadsConfiguredSource;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Resolves a configured case type reference to its uuid.
 *
 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-a-portal-filing-must-not-be-held-in-an-intermediate-object
 */
class IntakeCaseTypes implements IntakeCaseTypesInterface {

	use SearchesObjects;
	use ReadsConfiguredSource;

	/**
	 * The setting mapping each case-opening path to its case type.
	 *
	 * @var string
	 */
	public const SETTING = 'portal_filing_case_types';

	/**
	 * How many versions of one case type are read to find the current one.
	 */
	private const VERSIONS = 25;

	/**
	 * Enough case types for any instance's catalogue, when reading which ones declare a portal start or a joint filing.
	 */
	private const CATALOGUE = 500;

	/**
	 * What an instance that sets nothing gets: the portal actions dossiq
	 * declares, each on the case type dossiq ships for it.
	 *
	 * @var string
	 */
	public const SHIPPED = '{"createBezwaar": "bezwaar", "createKlacht": "klacht-behandeling", "startWooVerzoekAlgemeen": "woo-verzoek"}';

	/**
	 * What this request already resolved, by reference.
	 *
	 * @var array<string, string>
	 */
	private array $resolved = [];

	/**
	 * The case type catalogue this request already read, or null.
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	private ?array $catalogue = null;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Reads the setting and reaches OpenRegister.
	 * @param LoggerInterface $logger          Records a reference no case type answers to.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The uuid of the case type a path opens.
	 *
	 * @param string $path The path's key: a portal action id.
	 *
	 * @return string The case type uuid, or the empty string when none answers.
	 *
	 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-a-portal-filing-must-not-be-held-in-an-intermediate-object
	 */
	public function caseTypeFor(string $path): string {
		$reference = ($this->configured()[$path] ?? '');
		if ($reference === '') {
			return '';
		}

		if (array_key_exists($reference, $this->resolved) === false) {
			$this->resolved[$reference] = $this->lookup(reference: $reference);
		}

		if ($this->resolved[$reference] === '') {
			// The shipped default names dossiq's own case types; an instance that does not
			// install one of them (a register of companies has no Woo) is not misconfigured.
			$context = ['setting' => self::SETTING, 'path' => $path, 'reference' => $reference];
			if ($this->usesShippedDefault() === true) {
				$this->logger->debug('Dossiq intake: no case type answers to the shipped reference', $context);
				return '';
			}

			$this->logger->warning('Dossiq intake: no case type answers to the configured reference', $context);
		}

		return $this->resolved[$reference];
	}//end caseTypeFor()

	/**
	 * Every configured path with the case type it opens.
	 *
	 * @return array<string, string> Path key to case type uuid; a path whose case type is unknown is left out.
	 *
	 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-a-portal-filing-must-not-be-held-in-an-intermediate-object
	 */
	#[Override]
	public function caseTypes(): array {
		$caseTypes = [];
		foreach (array_keys($this->configured()) as $path) {
			$caseType = $this->caseTypeFor(path: (string)$path);
			if ($caseType !== '') {
				$caseTypes[(string)$path] = $caseType;
			}
		}

		return $caseTypes;
	}//end caseTypes()

	/**
	 * The current version of every case type a resident may start from the portal.
	 *
	 * A case type says so in `portalStart` (its label, the line under it and
	 * what the form asks), which is configuration: which procedures a
	 * resident starts online is the organisation's choice, not the app's.
	 * Of the versions sharing an identifier only the one nothing supersedes
	 * counts, so a superseded version offers nothing. A failed read is not
	 * hidden as "nothing to start", for the reason {@see self::jointFilings()}
	 * gives.
	 *
	 * @return array<int, array<string, mixed>> The case type rows.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	#[Override]
	public function startable(): array {
		$source = $this->configuredSource(schemaKey: 'case_type_schema');
		if ($source === null) {
			return [];
		}

		$rows = $this->catalogue(source: $source);

		$byIdentifier = [];
		foreach ($rows as $row) {
			if (is_array($row) === true && $this->declaresStart(row: $row) === true) {
				$byIdentifier[trim((string)($row['identifier'] ?? ($row['id'] ?? '')))][] = $row;
			}
		}

		return array_values(array_map(fn (array $versions): array => $this->currentVersion(rows: $versions), $byIdentifier));
	}//end startable()

	/**
	 * Whether a case type row declares a portal start with a label.
	 *
	 * @param array<string, mixed> $row The case type row.
	 *
	 * @return bool
	 */
	private function declaresStart(array $row): bool {
		$start = ($row['portalStart'] ?? null);

		return is_array($start) === true && is_string($start['label'] ?? null) === true && trim($start['label']) !== '';
	}//end declaresStart()

	/**
	 * The setting as a map of path key to case type reference.
	 *
	 * A setting that does not read as a JSON object is logged and treated as
	 * empty: it opens nothing, rather than quietly opening the shipped types
	 * an administrator meant to replace.
	 *
	 * @return array<string, string> Path key to reference.
	 */
	private function configured(): array {
		$raw = $this->rawSetting();
		if ($raw === '') {
			$raw = self::SHIPPED;
		}

		$map = json_decode($raw, true);
		if (is_array($map) === false) {
			$this->logger->warning('Dossiq intake: the setting does not read as a JSON object', ['setting' => self::SETTING]);
			return [];
		}

		$configured = [];
		foreach ($map as $path => $reference) {
			if (is_string($reference) === true) {
				$configured[(string)$path] = trim($reference);
			}
		}

		return $configured;
	}//end configured()

	/**
	 * The setting as the instance set it, trimmed; empty when it set nothing.
	 *
	 * @return string The raw setting.
	 */
	private function rawSetting(): string {
		return trim($this->settingsService->getConfigValue(self::SETTING, self::SHIPPED));
	}//end rawSetting()

	/**
	 * Whether the paths come from the shipped default rather than the instance's own setting.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/case-intake-destination/spec.md
	 */
	private function usesShippedDefault(): bool {
		$raw = $this->rawSetting();
		return ($raw === '' || $raw === self::SHIPPED);
	}//end usesShippedDefault()

	/**
	 * Find a case type by uuid, or by its identifier.
	 *
	 * @param string $reference A uuid or an identifier.
	 *
	 * @return string The uuid, or the empty string.
	 */
	private function lookup(string $reference): string {
		if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $reference) === 1) {
			return $reference;
		}

		$source = $this->configuredSource(schemaKey: 'case_type_schema');
		if ($source === null) {
			return '';
		}

		return $this->searchIdentifier(source: $source, reference: $reference);
	}//end lookup()

	/**
	 * Find a case type uuid by its identifier.
	 *
	 * @param array{0: object, 1: string, 2: string} $source    The object service, register and case type schema.
	 * @param string                                 $reference The identifier.
	 *
	 * @return string The uuid, or the empty string.
	 */
	private function searchIdentifier(array $source, string $reference): string {
		try {
			$rows = $this->caseTypeRows(source: $source, filters: ['identifier' => $reference, '_limit' => self::VERSIONS]);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq intake: the case type could not be looked up',
				['reference' => $reference, 'exception' => $e->getMessage()]
			);
			return '';
		}

		$row = $this->currentVersion(rows: $rows);

		return trim((string)($row['id'] ?? ($row['@self']['id'] ?? '')));
	}//end searchIdentifier()

	/**
	 * The joint filings the current case types declare, one per identifier.
	 *
	 * Read as the system, like the lookup: the citizen manifest is built for
	 * a resident who may read no case type. A failed read is not hidden as
	 * "no joint filings": a store that cannot list case types cannot serve
	 * the resident's cases either, and the error says so where it happens.
	 *
	 * @return array<int, array{caseType: string, identifier: string, label: string, summary: string, nameLabel: string}>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-joint-case-naming-the-co-applicant-req-portal-034
	 */
	#[Override]
	public function jointFilings(): array {
		$source = $this->configuredSource(schemaKey: 'case_type_schema');
		if ($source === null) {
			return [];
		}

		$rows = $this->catalogue(source: $source);

		return (new JointFilingDeclarations())->filings(rows: $rows);
	}//end jointFilings()

	/**
	 * The current case types that take a report filed without an account, as portaliq offers them to an author.
	 *
	 * A case type takes one when its `portalReportDeclaration` names a
	 * custodian group (the check the intake makes, {@see PortalReportCase::declares()}).
	 * Of the versions sharing an identifier only the current one is offered,
	 * with the register and schema it lives in, so a report block placed on it
	 * reads the declaration from the same place the intake does.
	 *
	 * @return array<int, array{id: string, label: string, register: string, schema: string}>
	 *
	 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
	 */
	#[Override]
	public function reportable(): array {
		$source = $this->configuredSource(schemaKey: 'case_type_schema');
		if ($source === null) {
			return [];
		}

		$offered = [];
		foreach ($this->reportVersions(source: $source) as $versions) {
			$row = $this->currentVersion(rows: $versions);
			$id  = trim((string)($row['id'] ?? ($row['@self']['id'] ?? '')));
			if ($id === '') {
				continue;
			}

			$offered[] = [
				'id' => $id,
				// A title is stored as a language map ({"nl": "..."}) on an installed package.
				'label' => (new LanguageMapText())->textOr(value: ($row['title'] ?? null), fallback: $id),
				'register' => (string)$source[1],
				'schema' => (string)$source[2],
			];
		}

		return $offered;
	}//end reportable()

	/**
	 * The versions of every case type that declares a report, grouped by identifier.
	 *
	 * @param array{0: object, 1: string, 2: string} $source The object service, register and case type schema.
	 *
	 * @return array<string, array<int, array<string, mixed>>> The versions by identifier.
	 *
	 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
	 */
	private function reportVersions(array $source): array {
		$byIdentifier = [];
		foreach ($this->catalogue(source: $source) as $row) {
			if (is_array($row) === true && $this->declaresReport(row: $row) === true) {
				$byIdentifier[trim((string)($row['identifier'] ?? ($row['id'] ?? '')))][] = $row;
			}
		}

		return $byIdentifier;
	}//end reportVersions()

	/**
	 * Whether a case type row declares that it takes reports: a declaration that names a custodian group.
	 *
	 * @param array<string, mixed> $row The case type row.
	 *
	 * @return bool
	 */
	private function declaresReport(array $row): bool {
		$declaration = ($row[PortalReportCase::DECLARATION] ?? null);

		return is_array($declaration) === true && trim((string)($declaration['custodianGroup'] ?? '')) !== '';
	}//end declaresReport()

	/**
	 * Every case type row, read once per request: the citizen manifest asks for the startable ones, the joint filings and
	 * the report case types, and each would otherwise read the whole catalogue again.
	 *
	 * @param array{0: object, 1: string, 2: string} $source The object service, register and case type schema.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function catalogue(array $source): array {
		if ($this->catalogue === null) {
			$this->catalogue = $this->caseTypeRows(source: $source, filters: ['_limit' => self::CATALOGUE]);
		}

		return $this->catalogue;
	}//end catalogue()

	/**
	 * Case type rows matching the filters, read across the register.
	 *
	 * @param array{0: object, 1: string, 2: string} $source  The object service, register and case type schema.
	 * @param array<string, mixed>                   $filters The search.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function caseTypeRows(array $source, array $filters): array {
		[$objectService, $register, $schema] = $source;

		return $this->searchObjectsAsArraysUnscoped(objectService: $objectService, register: $register, schema: $schema, filters: $filters);
	}//end caseTypeRows()

	/**
	 * Of the versions sharing an identifier, the one nothing has superseded.
	 *
	 * 🔴 EVERY VERSION OF A CASE TYPE CARRIES ITS IDENTIFIER. The first row the
	 * search answered was taken, so a portal filing could open a case on a
	 * superseded version (live, 28 Nov: Woo requests on version 1, which
	 * allows no suspension, while version 2 does). A new case goes on the
	 * version nothing supersedes, as the Woo intake files it (woo-request-intake,
	 * "A request is filed on the current version of the case type"). When every
	 * row names a successor, the first row is kept.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows sharing the identifier.
	 *
	 * @return array<string, mixed> The current version, or [] when there is none.
	 *
	 * @spec openspec/specs/woo-request-intake/spec.md#requirement-a-request-is-filed-on-the-current-version-of-the-case-type
	 */
	private function currentVersion(array $rows): array {
		foreach ($rows as $row) {
			if (is_array($row) === true && trim((string)($row['supersededBy'] ?? '')) === '') {
				return $row;
			}
		}

		$first = ($rows[0] ?? []);
		if (is_array($first) === false) {
			return [];
		}

		return $first;
	}//end currentVersion()
}//end class
