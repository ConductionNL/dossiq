<?php

/**
 * Dossiq repair step: shipped publication categories reach stored decision types
 *
 * A decision type names the information category its published decisions are
 * filed under (`publicationCategory`, decision 182, Q-R8-1). Until then the
 * category was a lookup table in code. A decision type the app ships carries
 * its category in the shipped register fragment; an instance that stored the
 * row before the property existed has the row without it. This step copies the
 * shipped category onto such a row, so each existing instance keeps the
 * category its decisions were published under.
 *
 * It writes only a row that has no complete category of its own, so an
 * administrator's choice survives, and a second run writes nothing.
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-a-decision-is-filed-under-its-decision-types-publication-category
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

use OCA\Dossiq\Service\Publication\PublicationCategory;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Copies each shipped decision type's publication category onto its stored row. Idempotent, non-fatal.
 *
 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-a-decision-is-filed-under-its-decision-types-publication-category
 */
class CopyShippedPublicationCategories implements IRepairStep {

	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Bridge to OpenRegister and the decision type schema.
	 * @param LoggerInterface $logger          Logger.
	 * @param string          $fragmentDir     The shipped register fragments; '' for the app's own.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly string $fragmentDir = '',
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-a-decision-is-filed-under-its-decision-types-publication-category
	 */
	#[Override]
	public function getName(): string {
		return 'Copy the shipped publication categories onto stored decision types';
	}//end getName()

	/**
	 * Copy every missing category. Never throws.
	 *
	 * @param IOutput $output Progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-a-decision-is-filed-under-its-decision-types-publication-category
	 */
	#[Override]
	public function run(IOutput $output): void {
		$job = $this->scope();
		if ($job === null) {
			$output->info('OpenRegister or the decision type schema is unavailable, skipping the publication categories.');
			return;
		}

		$copied = 0;
		foreach ($this->shippedCategories(categories: $job['categories']) as $id => $category) {
			if ($this->copyOne(job: ($job + ['id' => (string)$id, 'category' => $category])) === true) {
				$copied++;
			}
		}

		$output->info("Copied the publication category onto {$copied} stored decision type(s).");
	}//end run()

	/**
	 * The object service, the register, the decision type schema and a category reader, or null when OpenRegister or the schema is unavailable.
	 *
	 * @return array<string, mixed>|null The scope.
	 */
	private function scope(): ?array {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('decision_type_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return null;
		}

		return ['objectService' => $objectService, 'register' => $register, 'schema' => $schema, 'categories' => new PublicationCategory()];
	}//end scope()

	/**
	 * Copy the shipped category onto a stored decision type that has none.
	 *
	 * @param array<string, mixed> $job The object service, register, schema, category reader, and the decision type's id and shipped category.
	 *
	 * @return bool True when the category was copied.
	 */
	private function copyOne(array $job): bool {
		try {
			$stored = $this->storedRow(job: $job);
			if ($stored === [] || $job['categories']->fromRow(row: $stored) !== null) {
				return false;
			}

			$this->patchCategory(job: $job);
			return true;
		} catch (Throwable $e) {
			return $this->kept(id: $job['id'], error: $e);
		}
	}//end copyOne()

	/**
	 * Note a decision type that kept its row without a category.
	 *
	 * @param string    $id    The decision type's id.
	 * @param Throwable $error Why the copy failed.
	 *
	 * @return bool Always false: nothing was copied.
	 */
	private function kept(string $id, Throwable $error): bool {
		$this->logger->warning(
			'CopyShippedPublicationCategories: a decision type kept its row without a category',
			['decisionType' => $id, 'error' => $error->getMessage()]
		);

		return false;
	}//end kept()

	/**
	 * The stored row of a decision type, read as the system; empty when it is not there.
	 *
	 * @param array<string, mixed> $job The job {@see copyOne()} takes.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function storedRow(array $job): array {
		return (array)$this->runAsSystemIfAvailable(
			objectService: $job['objectService'],
			operation: fn (): array => (
				$this->findObjectAsArray(
					objectService: $job['objectService'],
					register: $job['register'],
					schema: $job['schema'],
					id: $job['id']
				) ?? []
			)
		);
	}//end storedRow()

	/**
	 * Write the shipped category onto a stored decision type, as the system.
	 *
	 * @param array<string, mixed> $job The job {@see copyOne()} takes.
	 *
	 * @return void
	 */
	private function patchCategory(array $job): void {
		$this->runAsSystemIfAvailable(
			objectService: $job['objectService'],
			operation: fn (): ?array => $this->patchObjectAsArray(
				objectService: $job['objectService'],
				register: $job['register'],
				schema: $job['schema'],
				id: $job['id'],
				changes: ['publicationCategory' => $job['category']],
			)
		);
	}//end patchCategory()

	/**
	 * The complete categories the shipped fragments give their decision types, by row id.
	 *
	 * @param PublicationCategory $categories Reads a row's category.
	 *
	 * @return array<string, array{code: string, label: string, uri: string}>
	 */
	private function shippedCategories(PublicationCategory $categories): array {
		$found = [];
		foreach ($this->fragmentFiles() as $file) {
			$fragment = json_decode((string)file_get_contents($file), true);
			$found = array_replace($found, $this->categoriesIn(fragment: $fragment, categories: $categories));
		}

		return $found;
	}//end shippedCategories()

	/**
	 * The shipped register fragment files: those of the directory given, else the app's own.
	 *
	 * @return array<int, string> The files; none when the directory cannot be read.
	 */
	private function fragmentFiles(): array {
		$dir = $this->fragmentDir;
		if ($dir === '') {
			$dir = dirname(__DIR__) . '/Settings/register.d';
		}

		$files = glob($dir . '/*.json');
		if ($files === false) {
			return [];
		}

		return $files;
	}//end fragmentFiles()

	/**
	 * The complete categories one shipped fragment gives its decision types, by row id.
	 *
	 * @param mixed               $fragment   The fragment as decoded.
	 * @param PublicationCategory $categories Reads a row's category.
	 *
	 * @return array<string, array{code: string, label: string, uri: string}>
	 */
	private function categoriesIn(mixed $fragment, PublicationCategory $categories): array {
		$found = [];
		foreach ((array)($fragment['components']['objects'] ?? []) as $row) {
			$pair = self::categoryOf(row: $row, categories: $categories);
			if ($pair !== null) {
				$found[$pair[0]] = $pair[1];
			}
		}

		return $found;
	}//end categoriesIn()

	/**
	 * The id and the complete category of a decision type row, or null when it is no decision type or has either missing.
	 *
	 * @param mixed               $row        The register object.
	 * @param PublicationCategory $categories Reads a row's category.
	 *
	 * @return array{0: string, 1: array{code: string, label: string, uri: string}}|null The id and the category.
	 */
	private static function categoryOf(mixed $row, PublicationCategory $categories): ?array {
		if (self::isDecisionType(row: $row) === false) {
			return null;
		}

		$id = (string)($row['id'] ?? '');
		$category = $categories->fromRow(row: $row);
		if ($id === '' || $category === null) {
			return null;
		}

		return [$id, $category];
	}//end categoryOf()

	/**
	 * Whether a register object is a decision type.
	 *
	 * @param mixed $row The register object.
	 *
	 * @return bool True for a decision type.
	 */
	private static function isDecisionType(mixed $row): bool {
		return is_array($row) === true && ($row['@self']['schema'] ?? '') === 'decisionType';
	}//end isDecisionType()
}//end class
