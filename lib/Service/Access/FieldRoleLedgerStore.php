<?php

/**
 * Where the record of each case type's projected field role rules is kept.
 *
 * {@see CaseFieldRoleProjector} needs to know what every case type projected
 * last time, or it cannot take a rule off again. That record used to live in
 * the case schema's `configuration.x-dossiq-field-roles`. OpenRegister's
 * `ConfigurationValidator` keeps only the configuration keys it knows and
 * drops every other one without a word, so the record was never stored: a
 * publish wrote the grant, the ledger vanished on the same save, and a later
 * withdrawal (a rule removed, a case type deleted) found nothing to withdraw.
 * The grant then stayed on the shared case schema and refused every write of
 * that field on every case, administrators included (live-dossiq-1, 7 Dec
 * 2026: `confidentiality` 403 after field-rules.spec.ts).
 *
 * 🔴 THE RECORD LIVES IN DOSSIQ'S OWN APP CONFIG. Nothing in OpenRegister
 * filters it, and a register import cannot wipe it.
 *
 * 🔴 NO RECORD MEANS "REBUILD", NOT "EMPTY". An instance that ran the old code
 * carries grants nobody recorded. Reading the missing record as an empty one
 * would leave those grants on the schema for ever, so the first projection
 * after this change rebuilds the record from every published case type and
 * clears every case property grant the register JSON does not declare and no
 * case type declares any more.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Access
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
 *
 * @spec openspec/specs/security-hardening/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Access;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Service\CaseTypeStore;
use OCP\IAppConfig;

/**
 * Reads, writes and rebuilds the field role ledger.
 *
 * @spec openspec/specs/security-hardening/spec.md
 */
class FieldRoleLedgerStore {

	/**
	 * The app config key holding the ledger, as JSON keyed by case type uuid.
	 */
	public const CONFIG_KEY = 'field_role_ledger';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig               $appConfig   Dossiq's app config, where the ledger is kept.
	 * @param CaseTypeStore            $store       Reads every case type for a rebuild.
	 * @param FieldRoleRuleDeclaration $declaration Turns one case type's rules into OpenRegister's shape.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly CaseTypeStore $store,
		private readonly FieldRoleRuleDeclaration $declaration,
	) {
	}//end __construct()

	/**
	 * The ledger on record, or null when none was ever recorded.
	 *
	 * @return array<string, array<string, mixed>>|null The ledger.
	 *
	 * @spec openspec/specs/security-hardening/spec.md
	 */
	public function recorded(): ?array {
		$raw = $this->appConfig->getValueString(app: AppIdentity::APP_ID, key: self::CONFIG_KEY, default: '');
		if ($raw === '') {
			return null;
		}

		$decoded = json_decode($raw, true);
		if (is_array($decoded) === false) {
			// An unreadable record is rebuilt, never read as "nothing projected":
			// that reading would leave every grant it named on the schema.
			return null;
		}

		return $decoded;
	}//end recorded()

	/**
	 * Record the ledger.
	 *
	 * An empty ledger is recorded as `{}`, so the next projection knows the
	 * record exists and does not rebuild it again.
	 *
	 * @param array<string, array<string, mixed>> $ledger The ledger.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/security-hardening/spec.md
	 */
	public function record(array $ledger): void {
		$this->appConfig->setValueString(
			app: AppIdentity::APP_ID,
			key: self::CONFIG_KEY,
			value: (string)json_encode((object)$ledger)
		);
	}//end record()

	/**
	 * The ledger every published case type implies, read from the case types themselves.
	 *
	 * @return array<string, array<string, mixed>> The ledger.
	 *
	 * @spec openspec/specs/security-hardening/spec.md
	 */
	public function rebuilt(): array {
		$ledger = [];
		foreach ($this->store->everyCaseType(scope: ['_rbac' => false, '_multitenancy' => false]) as $row) {
			// Only a publish projects, so a draft's rules are not on the schema.
			if (($row['isDraft'] ?? false) === true) {
				continue;
			}

			$id = $this->store->rowId(row: $row);
			$own = $this->declaration->propertyAuthorization(caseType: $row);
			if ($id !== '' && $own !== []) {
				$ledger[$id] = $own;
			}
		}

		return $ledger;
	}//end rebuilt()

	/**
	 * The grants on the properties that neither the register nor the ledger declares.
	 *
	 * Answered in the ledger's own shape, under one key, so the ledger
	 * arithmetic treats them as a projection that was withdrawn.
	 *
	 * @param array<string, mixed> $properties The case schema's properties.
	 * @param array<string, mixed> $base       The register JSON's own grants, by field.
	 *
	 * @return array<string, array<string, mixed>> The unrecorded grants, or [] when there are none.
	 *
	 * @spec openspec/specs/security-hardening/spec.md
	 */
	public function unrecorded(array $properties, array $base): array {
		$fields = [];
		foreach ($properties as $field => $definition) {
			if (is_array($definition) === false || array_key_exists((string)$field, $base) === true) {
				continue;
			}

			$block = ($definition[FieldRoleLedger::AUTHORIZATION_KEY] ?? null);
			if (is_array($block) === true && $block !== []) {
				$fields[(string)$field] = $block;
			}
		}

		if ($fields === []) {
			return [];
		}

		return ['unrecorded' => $fields];
	}//end unrecorded()
}//end class
