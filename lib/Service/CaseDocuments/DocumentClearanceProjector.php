<?php

/**
 * Writes the tenant's document clearances into the document schema's classification block.
 *
 * The `informatieobject` schema ships its clearance rule as
 * `x-openregister-classification` (register.d/99-document-clearance.json): the
 * eight levels, the public ceiling and the floor. Which groups clear which
 * level, and what an unmapped user is cleared for, is the tenant's: two
 * app-config values dossiq's settings page sets, `dossier_clearance_group_map`
 * and `dossier_default_clearance`. This class copies them into the block on the
 * live schema, after every register import and on every save of either value,
 * so OpenRegister enforces the tenant's map (design D-2).
 *
 * 🔴 BUILT FROM THE SHIPPED BLOCK, NOT THE LIVE ONE. The import does not
 * reliably round-trip schema-level annotation blocks, so the live schema may
 * carry no block at all; and taking the live block as the base would keep a
 * group the administrator has since taken off the map.
 *
 * 🔴 ONLY THIS ONE KEY IS TOUCHED, and the written value is recorded in the
 * schema's shipped baseline, so OpenRegister does not read the tenant's
 * clearances as a local change that holds back a later shipped change to the
 * block. A later import may put the shipped block back; the next run of this
 * class writes the clearances again, which is why it runs on every import and
 * not once.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseDocuments
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseDocuments;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use OCA\Dossiq\Service\Settings\SchemaSlugResolver;
use OCA\Dossiq\Service\Settings\ShippedAnnotationBaseline;
use OCA\Dossiq\Service\Support\SystemOperation;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Projects the tenant's clearance map onto the document schema's classification block.
 *
 * @spec openspec/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
 */
class DocumentClearanceProjector {

	/**
	 * The schema the block sits on.
	 */
	public const SCHEMA_SLUG = 'informatieobject';

	/**
	 * OpenRegister's classification annotation.
	 */
	public const ANNOTATION = 'x-openregister-classification';

	/**
	 * The app config key holding `<groupId>:<level>` pairs.
	 */
	public const GROUP_MAP_KEY = 'dossier_clearance_group_map';

	/**
	 * The app config key holding an unmapped user's clearance.
	 */
	public const DEFAULT_KEY = 'dossier_default_clearance';

	/**
	 * The clearance of an unmapped user when none, or no known level, is configured.
	 */
	private const FALLBACK_DEFAULT = 'intern';

	/**
	 * OpenRegister's schema mapper, by the name the container knows it under.
	 */
	private const SCHEMA_MAPPER = 'OCA\\OpenRegister\\Db\\SchemaMapper';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig         $appConfig The app config holding the tenant's map.
	 * @param SchemaSlugResolver $slugs     Resolves the document schema inside our own register.
	 * @param ContainerInterface $container The DI container, for OpenRegister's SchemaMapper.
	 * @param LoggerInterface    $logger    The logger.
	 *
	 * @spec openspec/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly SchemaSlugResolver $slugs,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Write the tenant's clearances into the live block when it differs.
	 *
	 * A failure is logged and answered false: a settings save or an upgrade
	 * must not fail because the schema could not be written, and the next save
	 * or import writes it again.
	 *
	 * @return bool True when the schema was rewritten.
	 *
	 * @spec openspec/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
	 */
	public function reapply(): bool {
		try {
			return $this->writeToSchema(schemaMapper: $this->schemaMapper());
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq: could not write the document clearances onto the document schema',
				['exception' => $e->getMessage()]
			);
		}

		return false;
	}//end reapply()

	/**
	 * The shipped block with the tenant's clearances and default in it.
	 *
	 * A default outside the block's levels falls back to `intern`, as the
	 * guard does, so a mistyped default does not hide every document.
	 *
	 * @param array<string, mixed>          $shipped The block as the register JSON ships it.
	 * @param array{map: string, default: string} $tenant  The raw group map and default clearance.
	 *
	 * @return array<string, mixed> The block to hold.
	 *
	 * @spec openspec/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
	 */
	public function block(array $shipped, array $tenant): array {
		$levels  = (array)($shipped['levels'] ?? []);
		$default = trim($tenant['default']);
		if (in_array($default, $levels, true) === false) {
			$default = self::FALLBACK_DEFAULT;
		}

		$shipped['clearances'] = (new ClearanceGroupMap())->clearances(raw: $tenant['map']);
		$shipped['default']    = $default;
		return $shipped;
	}//end block()

	/**
	 * The block the register JSON ships on the document schema, null when there is none.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
	 */
	public function shippedBlock(): ?array {
		$settings = __DIR__ . '/../../Settings';
		$base     = json_decode((string)file_get_contents($settings . '/dossiq_register.json'), true);
		if (is_array($base) === false) {
			return null;
		}

		[$merged] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $settings . '/register.d');
		$block    = ($merged['components']['schemas'][self::SCHEMA_SLUG]['configuration'][self::ANNOTATION] ?? null);
		if (is_array($block) === false) {
			return null;
		}

		return $block;
	}//end shippedBlock()

	/**
	 * The tenant's raw group map and default clearance.
	 *
	 * @return array{map: string, default: string}
	 *
	 * @spec openspec/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
	 */
	private function tenant(): array {
		return [
			'map' => $this->appConfig->getValueString(AppIdentity::APP_ID, self::GROUP_MAP_KEY, ''),
			'default' => $this->appConfig->getValueString(AppIdentity::APP_ID, self::DEFAULT_KEY, self::FALLBACK_DEFAULT),
		];
	}//end tenant()

	/**
	 * OpenRegister's schema mapper, null (and said so) on an instance without OpenRegister.
	 *
	 * @return object|null
	 *
	 * @spec openspec/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
	 */
	private function schemaMapper(): ?object {
		if ($this->container->has(self::SCHEMA_MAPPER) === true) {
			return $this->container->get(self::SCHEMA_MAPPER);
		}

		$this->logger->info('Dossiq: no OpenRegister SchemaMapper, so the document clearances were not written');
		return null;
	}//end schemaMapper()

	/**
	 * Write the block, letting failure throw.
	 *
	 * @param object|null $schemaMapper OpenRegister's schema mapper, null without OpenRegister.
	 *
	 * @return bool True when the schema was written.
	 *
	 * @spec openspec/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
	 */
	private function writeToSchema(?object $schemaMapper): bool {
		if ($schemaMapper === null) {
			return false;
		}

		$shipped = $this->shippedBlock();
		$schema  = $this->slugs->resolve(schemaMapper: $schemaMapper, slug: self::SCHEMA_SLUG);
		if ($shipped === null || $schema === null || method_exists($schema, 'setConfiguration') === false) {
			return false;
		}

		$desired = $this->block(shipped: $shipped, tenant: $this->tenant());
		$changed = $this->storeOnSchema(target: ['schema' => $schema, 'mapper' => $schemaMapper], block: $desired);

		$this->alignBaseline(block: $desired);

		return $changed;
	}//end writeToSchema()

	/**
	 * Put the block in the schema's configuration and save the schema, when that changes it.
	 *
	 * @param array{schema: object, mapper: object} $target The document schema and OpenRegister's schema mapper.
	 * @param array<string, mixed>                  $block  The clearance block.
	 *
	 * @return bool True when the schema was written.
	 */
	private function storeOnSchema(array $target, array $block): bool {
		$live          = self::liveConfiguration(schema: $target['schema']);
		$configuration = (new ShippedAnnotationBaseline())->withAnnotation(configuration: $live, annotation: self::ANNOTATION, block: $block);
		if ($configuration === $live) {
			return false;
		}

		$this->saveSchema(target: $target, configuration: $configuration);
		$this->logger->info(
			'Dossiq: wrote the document clearances onto the document schema',
			['clearances' => count($block['clearances']), 'default' => $block['default']]
		);

		return true;
	}//end storeOnSchema()

	/**
	 * Save the schema with this configuration, as a system operation.
	 *
	 * @param array{schema: object, mapper: object} $target        The document schema and OpenRegister's schema mapper.
	 * @param array<string, mixed>                  $configuration The configuration to store.
	 *
	 * @return void
	 */
	private function saveSchema(array $target, array $configuration): void {
		(new SystemOperation(container: $this->container))->run(
			static function () use ($target, $configuration): void {
				$target['schema']->setConfiguration($configuration);
				$target['mapper']->update($target['schema']);
			}
		);
	}//end saveSchema()

	/**
	 * The schema's configuration as it is stored, [] when it holds none.
	 *
	 * @param object $schema The document schema.
	 *
	 * @return array<string, mixed>
	 */
	private static function liveConfiguration(object $schema): array {
		$live = $schema->getConfiguration();
		if (is_array($live) === false) {
			return [];
		}

		return $live;
	}//end liveConfiguration()

	/**
	 * Record the block in the document schema's shipped baseline; a failure is logged.
	 *
	 * @param array<string, mixed> $block The block written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
	 */
	private function alignBaseline(array $block): void {
		try {
			(new ShippedAnnotationBaseline())->align(
				container: $this->container,
				target: ['slug' => self::SCHEMA_SLUG, 'annotation' => self::ANNOTATION, 'block' => $block],
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: the document schema\'s shipped baseline was not aligned with the document clearances',
				['exception' => $e->getMessage()]
			);
		}
	}//end alignBaseline()
}//end class
