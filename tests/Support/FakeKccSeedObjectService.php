<?php

/**
 * In-memory ObjectService fake for the KCC werkplek seed tests.
 *
 * Lives in tests/Support (PSR-4 autoloaded) so every test that uses it loads
 * it regardless of which other test files ran first.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * In-memory ObjectService fake supporting only the calls the seed pipeline needs.
 */
class FakeKccSeedObjectService {
	/** @var array<string, array<string, array<string, mixed>>> */
	public array $store = [];

	/**
	 * Store the object under its schema, assigning an id when it has none.
	 *
	 * @param array<string, mixed> $object        Object.
	 * @param ObjectSaveOptions    $options       Save options carrying the target.
	 * @param bool                 $_rbac         Ignored.
	 * @param bool                 $_multitenancy Ignored.
	 *
	 * @return array<string, mixed>
	 */
	public function saveObject(
		array $object,
		ObjectSaveOptions $options=new ObjectSaveOptions(),
		bool $_rbac=true,
		bool $_multitenancy=true
	): array {
		$schema = $options->target->schema;
		$id = (string)($object['id'] ?? ('row-' . count($this->store[$schema] ?? [])));
		$object['id'] = $id;
		$this->store[$schema][$id] = $object;
		return $object;
	}

	/**
	 * @param string $register Register id.
	 * @param string $schema Schema id.
	 * @param array<string, mixed> $filters Filters.
	 * @return array<int, array<string, mixed>>
	 */
	public function findObjects(string $register, string $schema, array $filters = []): array {
		return array_values($this->store[$schema] ?? []);
	}

	/**
	 * Slug-aware search bridge mirroring ObjectService::searchObjectsBySlug().
	 *
	 * @param string $registerSlug Register slug.
	 * @param string $schemaSlug Schema slug.
	 * @param array<string, mixed> $filters Filters.
	 * @return array<int, array<string, mixed>>
	 */
	public function searchObjectsBySlug(string $registerSlug, string $schemaSlug, array $filters = []): array {
		return $this->findObjects(register: $registerSlug, schema: $schemaSlug, filters: $filters);
	}

	/**
	 * Numeric-ID search bridge mirroring ObjectService::searchObjects().
	 *
	 * @param array<string, mixed> $query Query carrying `@self` register/schema.
	 * @return array<int, array<string, mixed>>
	 */
	public function searchObjects(array $query = []): array {
		$schema = (string)(($query['@self'] ?? [])['schema'] ?? '');
		return $this->findObjects(register: '', schema: $schema);
	}
}
