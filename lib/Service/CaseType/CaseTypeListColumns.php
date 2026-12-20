<?php

/**
 * Which fields a case type's case list shows as columns.
 *
 * The case list of one case type reads its columns from the case type's
 * `x-index.columns` (columns-follow-the-case-type). An administrator ticks a
 * field of the case type into that list from the Fields table (dossiq#6402),
 * which this writes. A case type without columns of its own shows the Cases
 * page's shared columns; the first ticked field starts from those, so ticking
 * one field does not leave a list with that field alone.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseType
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-types/spec.md#requirement-the-velden-table-shows-inherited-fields-and-where-each-comes-from
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseType;

use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Adds a field to, or takes it off, a case type's case list columns.
 */
class CaseTypeListColumns {
	/**
	 * The columns a case type's list starts from when it has none of its own:
	 * the Cases page's shared columns, less the case type (one type is picked).
	 *
	 * @var list<string>
	 */
	public const SHARED_COLUMNS = ['identifier', 'title', 'status', 'assignee', 'deadline'];

	/**
	 * Constructor.
	 *
	 * @param CaseTypeStore   $store           The app's one case type reader.
	 * @param SettingsService $settingsService Bridge to OpenRegister and the configured schemas.
	 * @param LoggerInterface $logger          The logger.
	 */
	public function __construct(
		private readonly CaseTypeStore $store,
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The columns after showing or hiding one field, without writing them.
	 *
	 * @param array<int, mixed> $columns The case type's `x-index.columns` now.
	 * @param string            $name    The field's name.
	 * @param boolean           $shown   Whether the list shows it.
	 *
	 * @return list<mixed> The new columns.
	 */
	public static function withField(array $columns, string $name, bool $shown): array {
		$columns = array_values($columns);
		if ($columns === []) {
			$columns = self::SHARED_COLUMNS;
		}

		$kept = array_values(
			array_filter(
				$columns,
				static fn (mixed $column): bool => self::keyOf(column: $column) !== $name
			)
		);
		if ($shown === true) {
			$kept[] = $name;
		}

		return $kept;
	}//end withField()

	/**
	 * Show or hide one field of the case type in its case list, and answer
	 * the case type as saved.
	 *
	 * @param string  $caseTypeId The case type.
	 * @param string  $name       The field's name.
	 * @param boolean $shown      Whether the list shows it.
	 *
	 * @return array<string, mixed>|null The case type, or null when it could not be read or written.
	 */
	public function setShown(string $caseTypeId, string $name, bool $shown): ?array {
		$caseType = $this->store->readCaseType(caseTypeId: $caseTypeId);
		if ($caseType === [] || trim($name) === '') {
			return null;
		}

		$caseType = self::withColumn(caseType: $caseType, name: $name, shown: $shown);
		if ($this->save(caseType: $caseType, caseTypeId: $caseTypeId) === false) {
			return null;
		}

		$saved = $this->store->readCaseType(caseTypeId: $caseTypeId);
		if ($saved === []) {
			return $caseType;
		}

		return $saved;
	}//end setShown()

	/**
	 * The case type with one field shown or hidden in its list columns.
	 *
	 * @param array<string, mixed> $caseType The case type.
	 * @param string               $name     The field's name.
	 * @param boolean              $shown    Whether the list shows it.
	 *
	 * @return array<string, mixed> The changed case type.
	 */
	private static function withColumn(array $caseType, string $name, bool $shown): array {
		$index = [];
		if (is_array($caseType['x-index'] ?? null) === true) {
			$index = $caseType['x-index'];
		}

		$now = [];
		if (is_array($index['columns'] ?? null) === true) {
			$now = $index['columns'];
		}

		$index['columns'] = self::withField(columns: $now, name: $name, shown: $shown);
		$caseType['x-index'] = $index;

		return $caseType;
	}//end withColumn()

	/**
	 * Save the case type; false when the register is not configured or the save fails.
	 *
	 * @param array<string, mixed> $caseType   The case type.
	 * @param string               $caseTypeId The case type's id, for the log.
	 *
	 * @return boolean Whether it was saved.
	 */
	private function save(array $caseType, string $caseTypeId): bool {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue(key: 'register');
		$schema = $this->settingsService->getConfigValue(key: 'case_type_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return false;
		}

		try {
			$objectService->saveObject(
				object: $caseType,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'Case type list columns: save failed',
				['exception' => $e->getMessage(), 'caseType' => $caseTypeId]
			);
			return false;
		}

		return true;
	}//end save()

	/**
	 * The key of one column entry: a bare name or a `{key}` object.
	 *
	 * @param mixed $column The entry.
	 *
	 * @return string The key, or the empty string.
	 */
	private static function keyOf(mixed $column): string {
		if (is_string($column) === true) {
			return $column;
		}

		if (is_array($column) === true && is_string($column['key'] ?? null) === true) {
			return $column['key'];
		}

		return '';
	}//end keyOf()
}//end class
