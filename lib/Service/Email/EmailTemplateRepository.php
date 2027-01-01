<?php

/**
 * Dossiq email template repository.
 *
 * Owns every OpenRegister read/write the emailTemplate registry needs: the
 * active-template query for a caseType, single-template load, template
 * persistence, and the case load that prefill renders against. Split out of
 * EmailTemplateService so that service keeps only the template *domain* rules
 * — version bumping, seeding, placeholder resolution — while the knowledge of
 * which register/schema pair holds which record, and how OpenRegister's
 * entity-or-array return shape collapses into a plain array, lives here.
 *
 * A missing or unconfigured register/schema is not an error on the read path:
 * it degrades to null / an empty list exactly as the pre-split service did.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Email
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
 * @spec openspec/changes/archive/2026-06-13-case-email-integration/tasks.md#T04
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Email;

use OCA\Dossiq\Kernel\Contracts\EmailTemplateRepositoryInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\ConfiguredSchemaRows;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use RuntimeException;
use Override;

/**
 * OpenRegister persistence for emailTemplate records and their cases.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-06-13-case-email-integration/tasks.md#T04
 */
class EmailTemplateRepository implements EmailTemplateRepositoryInterface {

	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Shared OR/settings resolver.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
	) {
	}//end __construct()

	/**
	 * List the active templates for a caseType.
	 *
	 * @param string $caseTypeId CaseType id/slug.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-06-13-case-email-integration/tasks.md#T04
	 */
	public function findActiveByCaseType(string $caseTypeId): array {
		$rows = (new ConfiguredSchemaRows(settingsService: $this->settingsService))->search(
			schemaKey: 'email_template_schema',
			filters: [
				'caseType' => $caseTypeId,
				'_limit' => 100,
			],
		);

		return array_values(
			array_filter(
				$rows,
				static fn (array $row): bool => ($row['isActive'] ?? true) === true
			)
		);
	}//end findActiveByCaseType()

	/**
	 * Persist (insert OR update) a template payload via OpenRegister.
	 *
	 * @param array<string, mixed> $payload Template fields.
	 *
	 * @return array<string, mixed> The saved object, or the payload when OR
	 *                              returns an unusable shape.
	 *
	 * @throws RuntimeException When OpenRegister is unavailable or the
	 *                          emailTemplate schema is not configured.
	 *
	 * @spec openspec/changes/archive/2026-06-13-case-email-integration/tasks.md#T04
	 */
	#[Override]
	public function saveTemplate(array $payload): array {
		[$objectService, $register, $schema] = $this->templateTarget();
		$saved = $objectService->saveObject(
			object: $payload,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
		);

		$saved = $this->toArrayOrNull(value: $saved);
		if ($saved === null) {
			return $payload;
		}

		return $saved;
	}//end saveTemplate()

	/**
	 * Where templates are stored: the object service, the register and the template schema.
	 *
	 * @return array{0: object, 1: string, 2: string} The target.
	 *
	 * @throws RuntimeException When the object service is unavailable or the schema is not configured.
	 */
	private function templateTarget(): array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			throw new RuntimeException('ObjectService unavailable');
		}

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('email_template_schema');
		if (empty($register) === true || empty($schema) === true) {
			throw new RuntimeException('emailTemplate schema is not configured');
		}

		return [$objectService, $register, $schema];
	}//end templateTarget()

	/**
	 * Load a template by id/slug.
	 *
	 * @param string $templateId Template id.
	 *
	 * @return array<string, mixed>|null Null when unconfigured, unavailable or unknown.
	 *
	 * @spec openspec/changes/archive/2026-06-13-case-email-integration/tasks.md#T04
	 */
	public function findTemplate(string $templateId): ?array {
		return $this->findIn(configKey: 'email_template_schema', id: $templateId);
	}//end findTemplate()

	/**
	 * Load a case, with the derived `_isFinal` flag merged in.
	 *
	 * @param string $caseId Case UUID.
	 *
	 * @return array<string, mixed>|null Null when unconfigured, unavailable or unknown.
	 *
	 * @spec openspec/changes/archive/2026-06-13-case-email-integration/tasks.md#T04
	 */
	public function findCase(string $caseId): ?array {
		$case = $this->findIn(configKey: 'case_schema', id: $caseId);
		if ($case === null) {
			return null;
		}

		$case['_isFinal'] = (empty($case['endDate']) === false);

		return $case;
	}//end findCase()

	/**
	 * Fetch one object from the register schema behind the given config key.
	 *
	 * @param string $configKey The settings key naming the schema.
	 * @param string $id The object id/slug.
	 *
	 * @return array<string, mixed>|null
	 */
	private function findIn(string $configKey, string $id): ?array {
		$target = $this->configuredTarget(configKey: $configKey);
		if ($target === null) {
			return null;
		}

		[$objectService, $register, $schema] = $target;
		try {
			$obj = $objectService->find($id, new ObjectFindOptions(register: $register, schema: $schema));
		} catch (\Throwable) {
			return null;
		}

		return $this->toArrayOrNull(value: $obj);
	}//end findIn()

	/**
	 * The object service, the register and the schema behind a config key, or null when any is missing.
	 *
	 * @param string $configKey The settings key naming the schema.
	 *
	 * @return array{0: object, 1: string, 2: string}|null The target.
	 */
	private function configuredTarget(string $configKey): ?array {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue($configKey);
		if ($objectService === null || empty($register) === true || empty($schema) === true) {
			return null;
		}

		return [$objectService, $register, $schema];
	}//end configuredTarget()

	/**
	 * Collapse OpenRegister's entity-or-array return shape into a plain array.
	 *
	 * @param mixed $value The value returned by the ObjectService.
	 *
	 * @return array<string, mixed>|null Null when the value is neither an array
	 *                                   nor a JSON-serialisable entity.
	 */
	private function toArrayOrNull(mixed $value): ?array {
		if (is_object($value) === true && method_exists($value, 'jsonSerialize') === true) {
			$value = $value->jsonSerialize();
		}

		if (is_array($value) === true) {
			return $value;
		}

		return null;
	}//end toArrayOrNull()
}//end class
