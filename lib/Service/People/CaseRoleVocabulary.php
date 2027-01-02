<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\People;

use OCA\Dossiq\Kernel\Contracts\CaseRoleVocabularyInterface;
use OCA\Dossiq\Kernel\Contracts\DossierRegisterInterface;
use OCA\Dossiq\Service\Custody\DossierRegisters;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\DelegatesToDossierRegister;
use OCA\Dossiq\Service\Support\LanguageMapText;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Override;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * The instance's role types, written onto the case schema as the roles a
 * person can hold on a case.
 *
 * OpenRegister refuses a link whose role is not in the schema's
 * `configuration.linkRoles`, and the picker offers exactly what is there.
 * Keys are role type uuids, so the projection resolves the role type
 * without guessing and a renamed role type keeps its links.
 *
 * @spec openspec/specs/people-on-the-case/spec.md#requirement-req-poc-002-the-case-schema-shall-declare-the-instances-role-types-as-its-link-vocabulary
 */
class CaseRoleVocabulary implements CaseRoleVocabularyInterface {

	use SearchesObjects;
	use DelegatesToDossierRegister {
		context as private requireRegister;
	}

	/**
	 * How many role types one read takes.
	 */
	private const PAGE_SIZE = 200;

	/**
	 * OpenRegister's schema mapper, resolved the way every other OpenRegister
	 * class in this app is: through SettingsService, which answers null rather
	 * than throwing when the app is not installed (ADR-083).
	 */
	private const SCHEMA_MAPPER = 'OCA\\OpenRegister\\Db\\SchemaMapper';

	/**
	 * The register and the configured schemas, read and refused the one shared way.
	 *
	 * @var DossierRegisterInterface
	 */
	private readonly DossierRegisterInterface $dossierRegister;

	/**
	 * @param SettingsService $settingsService OpenRegister access and the configured register and schemas.
	 * @param PartyVocabulary $parties The kinds of party a case takes and the roles they may hold.
	 * @param LoggerInterface $logger Says why a sync did nothing.
	 * @param LanguageMapText $text A translatable title or name as one string.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly PartyVocabulary $parties,
		private readonly LoggerInterface $logger,
		private readonly LanguageMapText $text = new LanguageMapText(),
	) {
		$this->dossierRegister = DossierRegisters::over(settingsService: $settingsService);
	}//end __construct()

	/**
	 * Write the role types onto the case schema as its link vocabulary.
	 *
	 * @return int How many roles the vocabulary now holds, -1 when it could not be written.
	 *
	 * @spec openspec/specs/people-on-the-case/spec.md#requirement-req-poc-002-the-case-schema-shall-declare-the-instances-role-types-as-its-link-vocabulary
	 * @spec openspec/specs/roles-decisions/spec.md#requirement-every-case-type-offers-the-generic-party-roles-req-role-012
	 */
	#[Override]
	public function sync(): int {
		try {
			$roles = $this->vocabulary();
			$schema = $this->caseSchema();
		} catch (Throwable $e) {
			$this->logger->info('Dossiq people: the case role vocabulary was not written: ' . $e->getMessage());
			return -1;
		}

		if ($schema === null) {
			return -1;
		}

		return $this->synced(schema: $schema, roles: $roles);
	}//end sync()

	/**
	 * Write the vocabulary onto the case schema unless it already carries it.
	 *
	 * @param object                            $schema The case schema entity.
	 * @param array<int, array<string, string>> $roles  The vocabulary.
	 *
	 * @return int How many roles the vocabulary now holds, -1 when it could not be written.
	 */
	private function synced(object $schema, array $roles): int {
		$configuration = $this->configurationOf(stored: $schema);
		$kinds = $this->parties->kinds();
		if ($this->alreadyCarries(configuration: $configuration, roles: $roles, kinds: $kinds) === true) {
			return count($roles);
		}

		$configuration['linkRoles'] = $roles;
		$configuration['partyKinds'] = $kinds;

		return $this->written(schema: $schema, configuration: $configuration);
	}//end synced()

	/**
	 * Store the schema with its new configuration and say what the write achieved.
	 *
	 * @param object               $schema        The case schema entity.
	 * @param array<string, mixed> $configuration The configuration with the vocabulary in it.
	 *
	 * @return int How many roles the vocabulary holds, -1 when the roles were dropped.
	 */
	private function written(object $schema, array $configuration): int {
		$schema->setConfiguration($configuration);

		return $this->verdictOn(
			stored: $this->configurationOf(stored: $this->schemaMapper()->update($schema)),
			roles: $configuration['linkRoles']
		);
	}//end written()

	/**
	 * The configuration a stored schema came back with, [] when it answers none.
	 *
	 * Read back rather than trusted: OpenRegister drops a configuration key its
	 * own vocabulary does not know, in silence, which is what made the
	 * documented `x-contactRoles` a no-op for a year.
	 *
	 * @param mixed $stored Whatever the mapper answered.
	 *
	 * @return array<string, mixed> The configuration as stored.
	 */
	private function configurationOf(mixed $stored): array {
		if (is_object($stored) === false || is_callable([$stored, 'getConfiguration']) === false) {
			return [];
		}

		return (array)call_user_func([$stored, 'getConfiguration']);
	}//end configurationOf()

	/**
	 * Whether the schema already carries exactly this vocabulary.
	 *
	 * Asked before writing, so a sync that changes nothing writes nothing and
	 * a role type saved twice does not touch the case schema twice.
	 *
	 * @param array<string, mixed> $configuration The schema's configuration.
	 * @param array<int, array<string, string>> $roles The vocabulary.
	 * @param array<int, array<string, mixed>> $kinds The party kinds.
	 *
	 * @return bool True when nothing would change.
	 */
	private function alreadyCarries(array $configuration, array $roles, array $kinds): bool {
		return (($configuration['linkRoles'] ?? null) === $roles
			&& ($configuration['partyKinds'] ?? null) === $kinds);
	}//end alreadyCarries()

	/**
	 * What the write actually achieved.
	 *
	 * Losing the link roles is fatal to this sync: people can be linked in no
	 * role at all until that OpenRegister carries the people-on-objects
	 * vocabulary. Losing the party kinds is not: the case then accepts a party
	 * of any kind, which is exactly what it did before they were declared.
	 *
	 * @param array<string, mixed> $stored The configuration as stored.
	 * @param array<int, array<string, string>> $roles The vocabulary that was written.
	 *
	 * @return int How many roles the vocabulary holds, -1 when the roles were dropped.
	 */
	private function verdictOn(array $stored, array $roles): int {
		if ((array)($stored['linkRoles'] ?? []) === [] && $roles !== []) {
			$this->logger->warning(
				'Dossiq people: the case schema did not keep its link roles. OpenRegister drops a '
				. 'configuration key it does not know, so people can be linked in no role until it '
				. 'carries the people-on-objects vocabulary.'
			);
			return -1;
		}

		$this->warnOnDroppedKinds(stored: $stored);

		return count($roles);
	}//end verdictOn()

	/**
	 * Warn when the stored configuration lost its party kinds; that is not fatal to the sync.
	 *
	 * @param array<string, mixed> $stored The configuration as stored.
	 *
	 * @return void
	 */
	private function warnOnDroppedKinds(array $stored): void {
		if ((array)($stored['partyKinds'] ?? []) === []) {
			$this->logger->warning(
				'Dossiq people: the case schema did not keep its party kinds. This OpenRegister does '
				. 'not carry the party model yet, so a party of any kind is accepted and the Roles '
				. 'widget falls back to the role keys.'
			);
		}
	}//end warnOnDroppedKinds()

	/**
	 * The whole link vocabulary: this instance's role types first, then the
	 * generic party roles every case type offers.
	 *
	 * The order is what the picker shows, and an organisation's own seats
	 * come before the ones the law names, because the first question on a
	 * case is who is handling it. A role type that already claims a generic
	 * key wins: the generic entry is not listed twice.
	 *
	 * @return array<int, array<string, string>> The entries.
	 *
	 * @spec openspec/specs/roles-decisions/spec.md#requirement-every-case-type-offers-the-generic-party-roles-req-role-012
	 */
	public function vocabulary(): array {
		$entries = $this->roleEntries();
		$taken = array_column($entries, 'key');

		foreach ($this->parties->roles() as $role) {
			if (in_array($role['key'], $taken, true) === false) {
				$entries[] = $role;
			}
		}

		return $entries;
	}//end vocabulary()

	/**
	 * The published role types as vocabulary entries, keyed by uuid.
	 *
	 * Every role type, page by page, read regardless of who asks: the
	 * vocabulary belongs to the instance, and a sync triggered by one user's
	 * save must not shrink it to what that user may see.
	 *
	 * @return array<int, array<string, string>> The entries, ordered by label.
	 *
	 * @spec openspec/specs/people-on-the-case/spec.md#requirement-req-poc-002-the-case-schema-shall-declare-the-instances-role-types-as-its-link-vocabulary
	 */
	public function roleEntries(): array {
		$entries = array_values($this->pagedEntries());
		usort($entries, static fn (array $a, array $b): int => strcasecmp($a['label'], $b['label']));

		return $entries;
	}//end roleEntries()

	/**
	 * Every role type as a vocabulary entry keyed by uuid, read page by page.
	 *
	 * @return array<string, array<string, string>> The entries.
	 */
	private function pagedEntries(): array {
		[$objectService, $register] = $this->requireRegister();
		$source = [$objectService, $register, $this->schema(key: 'role_type_schema')];

		$entries = [];
		$offset = 0;
		do {
			$rows    = $this->rolePage(source: $source, offset: $offset);
			$before  = count($entries);
			$fetched = count($rows);
			$entries = $this->withEntries(entries: $entries, rows: $rows);

			$offset += self::PAGE_SIZE;
			// A full page that added nothing new is a service ignoring the
			// offset: reading on would answer the same page forever.
			$grew = count($entries) > $before;
		} while ($fetched >= self::PAGE_SIZE && $grew === true);

		return $entries;
	}//end pagedEntries()

	/**
	 * One page of role type rows, read regardless of who asks.
	 *
	 * @param array{0: object, 1: string, 2: string} $source The object service, register and role type schema.
	 * @param int                                    $offset Where the page starts.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function rolePage(array $source, int $offset): array {
		return $this->searchObjectsAsArraysUnscoped(
			objectService: $source[0],
			register: $source[1],
			schema: $source[2],
			filters: ['_limit' => self::PAGE_SIZE, '_offset' => $offset],
		);
	}//end rolePage()

	/**
	 * The entries with one page of role type rows added, keyed by uuid.
	 *
	 * @param array<string, array<string, string>> $entries The entries so far.
	 * @param array<int, array<string, mixed>>     $rows    One page of role type rows.
	 *
	 * @return array<string, array<string, string>> The entries.
	 */
	private function withEntries(array $entries, array $rows): array {
		foreach ($rows as $row) {
			$entry = $this->entryOf(row: $row);
			if ($entry !== []) {
				$entries[$entry['key']] = $entry;
			}
		}

		return $entries;
	}//end withEntries()

	/**
	 * One role type as a vocabulary entry.
	 *
	 * @param array<string, mixed> $row The role type row.
	 *
	 * @return array<string, string> The entry, [] when the row has no uuid.
	 */
	private function entryOf(array $row): array {
		$self = (array)($row['@self'] ?? []);
		$key = trim((string)($row['id'] ?? ($self['id'] ?? '')));
		if ($key === '') {
			return [];
		}

		$entry = ['key' => $key, 'label' => $this->labelOf(row: $row, key: $key)];
		$description = $this->text->textOf(value: ($row['description'] ?? null));
		if ($description !== '') {
			$entry['description'] = $description;
		}

		return $entry;
	}//end entryOf()

	/**
	 * A role type's label: its name, or its uuid when it has none.
	 *
	 * @param array<string, mixed> $row The role type row.
	 * @param string               $key Its uuid.
	 *
	 * @return string The label.
	 */
	private function labelOf(array $row, string $key): string {
		$label = $this->text->textOf(value: ($row['name'] ?? null));
		if ($label === '') {
			return $key;
		}

		return $label;
	}//end labelOf()

	/**
	 * The case schema entity as stored, or null when it cannot be read.
	 *
	 * OpenRegister's mapper caches find() per request and update() leaves that
	 * cache alone, so after another caller saves its own copy of the schema (a
	 * register import does, after its update event already ran this sync),
	 * find() still answers the copy this sync wrote. The cache is cleared and
	 * the schema read again, so the comparison is against the stored row.
	 *
	 * @return object|null The schema.
	 *
	 * @spec openspec/specs/people-on-the-case/spec.md#requirement-the-case-schemas-role-vocabulary-survives-a-rewrite-of-the-schema
	 */
	private function caseSchema(): ?object {
		try {
			$mapper = $this->schemaMapper();
			$key = $this->schema(key: 'case_schema');
			$schema = $mapper->find($key);
			if (is_callable([$mapper, 'clearFindCache']) === false || is_callable([$schema, 'getId']) === false) {
				return $schema;
			}

			$mapper->clearFindCache((int)$schema->getId());
			return $mapper->find($key);
		} catch (Throwable $e) {
			$this->logger->info('Dossiq people: the case schema could not be read: ' . $e->getMessage());
			return null;
		}
	}//end caseSchema()

	/**
	 * OpenRegister's schema mapper.
	 *
	 * @return object The mapper.
	 *
	 * @throws RuntimeException When OpenRegister is not available.
	 */
	private function schemaMapper(): object {
		$mapper = $this->settingsService->getOpenRegisterClass(class: self::SCHEMA_MAPPER);
		if ($mapper === null) {
			throw new RuntimeException('OpenRegister is not available');
		}

		return $mapper;
	}//end schemaMapper()
}//end class
