<?php

/**
 * Dossiq DecidiqDecisionRecords
 *
 * Finds, lists and corrects the BRC besluiten held in decidiq's register, in
 * the shape the BRC mapping reads, so the BRC can read both stores.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

use OCA\Dossiq\Service\CaseDateNormaliser;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use RuntimeException;

/**
 * The besluiten decidiq holds, read and written in the BRC's own field names.
 *
 * Only decisions of decidiq's ZGW besluit type count: decidiq's register holds
 * every kind of decision, and the BRC serves besluiten. The field projection is
 * the one DecidiqDecisionStore writes and DecisionMigrationService migrates with,
 * so a besluit reads the same whichever way it reached decidiq.
 *
 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
 */
class DecidiqDecisionRecords {

	/**
	 * decidiq's register slug.
	 *
	 * @var string
	 */
	private const REGISTER = 'decidiq';

	/**
	 * The provenance prefix `occ dossiq:migrate-besluiten` stamps on a migrated besluit.
	 *
	 * @var string
	 */
	public const MIGRATED_PREFIX = 'dossiq:';

	/**
	 * Besluit field (the BRC mapping's name) to decidiq's field, where they differ.
	 *
	 * @var array<string, string>
	 */
	private const RENAMED = [
		'description' => 'text',
		'explanation' => 'background',
		'decisionType' => 'besluittype',
		'case' => 'subjectId',
	];

	/**
	 * Besluit fields that keep their name in decidiq.
	 *
	 * @var string[]
	 */
	private const SAME_NAME = [
		'title',
		'decisionDate',
		'effectiveDate',
		'expiryDate',
		'publicationDate',
		'deliveryDate',
		'responsibleOrganisation',
		'governingBody',
	];

	/**
	 * Page size used to collect the migrated besluiten.
	 *
	 * @var integer
	 */
	private const SOURCE_PAGE = 500;

	/**
	 * Constructor.
	 *
	 * @param SettingsService      $settings Resolves decidiq's schema and the object store.
	 * @param CaseDateNormaliser   $dates    The one date write path.
	 * @param DecidiqDecisionStore $store    Reads a decision back as a besluit, the one read projection.
	 */
	public function __construct(
		private readonly SettingsService $settings,
		private readonly CaseDateNormaliser $dates,
		private readonly DecidiqDecisionStore $store,
	) {
	}//end __construct()

	/**
	 * Whether decidiq is installed and carries its decision schema.
	 *
	 * @return bool True when the BRC reads decidiq first
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	private function available(): bool {
		return $this->schemaId() !== '';
	}//end available()

	/**
	 * Whether a mapping's schema is decidiq's own, so its rows already are decidiq's.
	 *
	 * @param string $schema The mapping's `sourceSchema`.
	 *
	 * @return bool True when the local store and decidiq's are one and the same
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	private function isDecidiqSchema(string $schema): bool {
		$own = $this->schemaId();

		return $own !== '' && $schema === $own;
	}//end isDecidiqSchema()

	/**
	 * The besluit decidiq holds under this UUID, or null when it holds none.
	 *
	 * @param string $uuid The besluit UUID.
	 *
	 * @return array<string, mixed>|null The besluit in the BRC's field names
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	public function find(string $uuid): ?array {
		$decision = $this->findDecision(uuid: $uuid);
		if ($decision === null) {
			return null;
		}

		return $this->store->asBesluit(decision: $decision);
	}//end find()

	/**
	 * Whether a besluiten mapping reads decidiq beside its own schema: decidiq is
	 * present and the mapping does not already point at decidiq's schema.
	 *
	 * @param array<string, mixed> $mappingConfig The besluiten mapping.
	 *
	 * @return bool True when a lookup must ask decidiq as well as the mapped schema
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	public function readsBeside(array $mappingConfig): bool {
		return $this->available() === true
			&& $this->isDecidiqSchema(schema: (string) ($mappingConfig['sourceSchema'] ?? '')) === false;
	}//end readsBeside()

	/**
	 * The mapping that reaches the besluit under this UUID: decidiq's register and
	 * schema when decidiq holds it, else the given (local) mapping unchanged.
	 *
	 * The BRC's own delete and audit trail routes find a besluit by mapping; a
	 * besluit the BRC wrote to decidiq (REQ-BRC-022) is not in the local schema.
	 *
	 * @param string               $uuid          The besluit UUID.
	 * @param array<string, mixed> $mappingConfig The besluiten mapping (`sourceRegister`, `sourceSchema`).
	 *
	 * @return array<string, mixed> The mapping to find the besluit with
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	public function mappingFor(string $uuid, array $mappingConfig): array {
		if ($this->readsBeside(mappingConfig: $mappingConfig) === false || $this->findDecision(uuid: $uuid) === null) {
			return $mappingConfig;
		}

		return array_merge($mappingConfig, ['sourceRegister' => self::REGISTER, 'sourceSchema' => $this->schemaId()]);
	}//end mappingFor()

	/**
	 * Store a corrected besluit over the decision decidiq holds under this UUID.
	 *
	 * The decision's own fields (its type, lifecycle, outcome, provenance and
	 * subject block) are kept; only the besluit's fields are written over them.
	 *
	 * @param string               $uuid    The besluit UUID.
	 * @param array<string, mixed> $besluit The besluit, after the BRC inbound mapping.
	 *
	 * @return array<string, mixed> The stored besluit, in the BRC's field names
	 *
	 * @throws RuntimeException When decidiq holds no such besluit or OpenRegister is absent
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	public function save(string $uuid, array $besluit): array {
		$decision = $this->findDecision(uuid: $uuid);
		if ($decision === null) {
			throw new RuntimeException('decidiq holds no besluit '.$uuid.'.');
		}

		unset($decision['@self']);
		$saved = $this->objects()->saveObject(
			object: array_merge($decision, $this->asDecisionFields(besluit: $besluit), ['id' => $uuid]),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: self::REGISTER, schema: $this->schemaId()),
				uuid: $uuid
			)
		);

		return $this->store->asBesluit(decision: self::serialised(object: $saved));
	}//end save()

	/**
	 * One window of the besluiten decidiq holds that match the filters.
	 *
	 * @param array<string, mixed> $filters The filters, in the BRC's field names.
	 * @param int                  $offset  The first row.
	 * @param int                  $limit   The number of rows; 0 counts only.
	 *
	 * @return array{results: array<int, array<string, mixed>>, total: int} The besluiten and their total
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	public function page(array $filters, int $offset, int $limit): array {
		$paging = ['decisionType' => DecidiqDecisionStore::DECISION_TYPE, '_limit' => max(1, $limit), '_offset' => $offset];
		$params = array_merge($this->asDecisionFilters(filters: $filters), $paging);
		$result = $this->search(params: $params);

		$results = [];
		if ($limit > 0) {
			$results = $this->asBesluiten(decisions: ($result['results'] ?? []));
		}

		return ['results' => $results, 'total' => (int)($result['total'] ?? count($results))];
	}//end page()

	/**
	 * The decisions as BRC besluiten.
	 *
	 * @param iterable<mixed> $decisions The decidiq decisions.
	 *
	 * @return array<int, array<string, mixed>> The besluiten.
	 */
	private function asBesluiten(iterable $decisions): array {
		$besluiten = [];
		foreach ($decisions as $decision) {
			$besluiten[] = $this->store->asBesluit(decision: self::serialised(object: $decision));
		}

		return $besluiten;
	}//end asBesluiten()

	/**
	 * One window over both stores: decidiq's besluiten first, then the local ones.
	 *
	 * A local besluit migrated into decidiq is left out of the local half, so it
	 * is listed once, from decidiq. The total is the sum of both halves.
	 *
	 * @param array<string, mixed>                       $filters     The filters, in the BRC's field names.
	 * @param int                                        $offset      The first row of the window.
	 * @param int                                        $limit       The window size.
	 * @param callable(array<string, mixed>): array      $localSearch Searches the local schema with
	 *                                                                these parameters (`_limit`,
	 *                                                                `_offset` included) and answers
	 *                                                                `results` and `total`.
	 *
	 * @return array{results: array<int, mixed>, total: int} The window and the total over both stores
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	public function pageOverBothStores(array $filters, int $offset, int $limit, callable $localSearch): array {
		$decidiq = $this->page(filters: $filters, offset: $offset, limit: $limit);
		$room    = max(0, $limit - count($decidiq['results']));

		$local = $localSearch(
			array_merge(
				$this->withoutMigrated(filters: $filters),
				['_limit' => max(1, $room), '_offset' => max(0, $offset - $decidiq['total'])]
			)
		);

		$results = $decidiq['results'];
		if ($room > 0) {
			$results = array_merge($results, array_slice(array_values($local['results'] ?? []), 0, $room));
		}

		return ['results' => $results, 'total' => $decidiq['total'] + (int)($local['total'] ?? 0)];
	}//end pageOverBothStores()

	/**
	 * The local filters, leaving out every besluit migrated into decidiq.
	 *
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return array<string, mixed> The filters with the migrated UUIDs excluded
	 */
	private function withoutMigrated(array $filters): array {
		$sources = $this->migratedSources();
		if ($sources === []) {
			return $filters;
		}

		$self = $filters['@self'] ?? [];
		if (is_array($self) === false) {
			$self = [];
		}

		$self['uuid']      = ['notIn' => $sources];
		$filters['@self'] = $self;

		return $filters;
	}//end withoutMigrated()

	/**
	 * The local UUIDs of every besluit migrated into decidiq.
	 *
	 * Read from the `externalReference` `dossiq:<uuid>` the migration stamps, so a
	 * besluit held in both stores is listed once, from decidiq.
	 *
	 * @return string[] The local UUIDs
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	public function migratedSources(): array {
		$sources = [];
		$offset  = 0;
		do {
			$rows = $this->migratedPage(offset: $offset);
			$sources = array_merge($sources, $this->sourcesOf(decisions: $rows));
			$offset += self::SOURCE_PAGE;
			$full     = (count($rows) === self::SOURCE_PAGE);
		} while ($full === true);

		return array_values(array_unique($sources));
	}//end migratedSources()

	/**
	 * The local UUIDs the migrated decisions of one page came from.
	 *
	 * @param array $decisions The decisions of the page
	 *
	 * @return array The sources, without the decisions that name none
	 */
	private function sourcesOf(array $decisions): array {
		$sources = [];
		foreach ($decisions as $decision) {
			$source = $this->sourceOf(decision: $decision);
			if ($source !== null) {
				$sources[] = $source;
			}
		}

		return $sources;
	}//end sourcesOf()

	/**
	 * One page of the decisions stamped as migrated from the local store.
	 *
	 * @param int $offset The first row.
	 *
	 * @return array The decisions.
	 */
	private function migratedPage(int $offset): array {
		$result = $this->search(
			params: [
				'decisionType' => DecidiqDecisionStore::DECISION_TYPE,
				'externalReference' => ['like' => self::MIGRATED_PREFIX],
				'_limit' => self::SOURCE_PAGE,
				'_offset' => $offset,
			]
		);

		return ($result['results'] ?? []);
	}//end migratedPage()

	/**
	 * The local UUID a migrated decision was stamped with, or null.
	 *
	 * @param mixed $decision The decidiq decision.
	 *
	 * @return string|null The local UUID.
	 */
	private function sourceOf(mixed $decision): ?string {
		$reference = (string)(self::serialised(object: $decision)['externalReference'] ?? '');
		if (str_starts_with(haystack: $reference, needle: self::MIGRATED_PREFIX) === true) {
			return substr(string: $reference, offset: strlen(self::MIGRATED_PREFIX));
		}

		return null;
	}//end sourceOf()

	/**
	 * The decision decidiq holds under this UUID, when it is a ZGW besluit.
	 *
	 * @param string $uuid The UUID.
	 *
	 * @return array<string, mixed>|null The decision, or null
	 */
	private function findDecision(string $uuid): ?array {
		if ($uuid === '' || $this->available() === false) {
			return null;
		}

		$options = new ObjectFindOptions(register: self::REGISTER, schema: $this->schemaId());
		$found = $this->objects()->find($uuid, $options);
		if ($found === null) {
			return null;
		}

		$decision = self::serialised(object: $found);
		if (($decision['decisionType'] ?? '') !== DecidiqDecisionStore::DECISION_TYPE) {
			return null;
		}

		return $decision;
	}//end findDecision()

	/**
	 * Search decidiq's decision schema.
	 *
	 * @param array<string, mixed> $params The search parameters.
	 *
	 * @return array The paginated result (`results`, `total`)
	 */
	private function search(array $params): array {
		$objects = $this->objects();
		$query   = $objects->buildSearchQuery(
			requestParams: $params,
			register: self::REGISTER,
			schema: $this->schemaId()
		);

		return $objects->searchObjectsPaginated(query: $query);
	}//end search()

	/**
	 * A besluit's fields under decidiq's names, dates widened where decidiq declares a moment.
	 *
	 * @param array<string, mixed> $besluit The besluit.
	 *
	 * @return array<string, mixed> The decision fields
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	public function asDecisionFields(array $besluit): array {
		$fields = [];
		foreach (array_merge(array_combine(self::SAME_NAME, self::SAME_NAME), self::RENAMED) as $from => $to) {
			if (array_key_exists($from, $besluit) === true) {
				$fields[$to] = $besluit[$from];
			}
		}

		$date = $fields['decisionDate'] ?? null;
		if (is_string($date) === true && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
			$fields['decisionDate'] = $this->dates->toMoment(value: $date, field: 'besluitdatum');
		}

		return $fields;
	}//end asDecisionFields()

	/**
	 * List filters under decidiq's field names; keys outside the besluit pass unchanged.
	 *
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return array<string, mixed> The filters for decidiq
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	public function asDecisionFilters(array $filters): array {
		$mapped = [];
		foreach ($filters as $key => $value) {
			$mapped[(self::RENAMED[$key] ?? $key)] = $value;
		}

		return $mapped;
	}//end asDecisionFilters()

	/**
	 * decidiq's decision schema id, or '' when decidiq or its schema is absent.
	 *
	 * @return string The schema id
	 */
	private function schemaId(): string {
		return $this->settings->decidiqDecisionSchemaId();
	}//end schemaId()

	/**
	 * OpenRegister's object service.
	 *
	 * @return object The object service
	 *
	 * @throws RuntimeException When OpenRegister is not available
	 */
	private function objects(): object {
		$objects = $this->settings->getObjectService();
		if ($objects === null) {
			throw new RuntimeException('OpenRegister is not available to read decidiq\'s besluiten.');
		}

		return $objects;
	}//end objects()

	/**
	 * A stored object as an array.
	 *
	 * @param mixed $object The object, an array or an entity.
	 *
	 * @return array<string, mixed> The array
	 */
	private static function serialised(mixed $object): array {
		if (is_array($object) === true) {
			return $object;
		}

		if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
			return (array)$object->jsonSerialize();
		}

		return [];
	}//end serialised()
}//end class
