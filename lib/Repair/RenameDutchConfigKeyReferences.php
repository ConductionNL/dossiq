<?php

/**
 * Dossiq Rename Dutch Config Key References Repair Step
 *
 * The schema config keys of seven schemas were renamed to English
 * (`beroep_schema` became `appeal_schema`, and so on) together with the schema
 * slugs in RenameDutchSchemaSlugs. A package applied before that rename stored
 * settings that name a schema by its config key: the bezwaar-beroep package's
 * `link_marker_rules` and `link_cascades` carry `beroep_schema`. Those stored
 * names no longer resolve, so this step rewrites them to the current key, and
 * only then removes the old keys, which nothing reads any more.
 *
 * ORDER MATTERS. The old keys are removed after the stored settings are
 * rewritten, never before, so a failed rewrite leaves both in place for the
 * next run.
 *
 * NO ROLLBACK. Unlike CarryRenamedSettingKeys, this step deletes the old keys.
 * Nothing in this version reads them, but a rollback to a version that does is
 * not supported.
 *
 * SAFE TO RUN TWICE. A value that names no old key is not written, and an old
 * key that is gone is not removed again, so a second run changes nothing.
 *
 * IT NEVER THROWS. A repair step that throws aborts the upgrade. A setting that
 * does not decode as JSON is left as it is and logged.
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary
 *  migration, as for RenameDutchSchemaSlugs.
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

use OCA\Dossiq\Kernel\AppIdentity;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Rewrites stored references to renamed schema config keys, then drops the old keys.
 *
 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary migration.
 */
class RenameDutchConfigKeyReferences implements IRepairStep {

	/**
	 * Old schema config key => current key, following RenameDutchSchemaSlugs::SLUG_MAP.
	 *
	 * @var array<string, string>
	 */
	public const RENAMED_KEYS = [
		'handhavingsactie_schema'       => 'enforcement_action_schema',
		'beroep_schema'                 => 'appeal_schema',
		'advies_aanvraag_schema'        => 'advice_request_record_schema',
		'bezwaar_decision_schema'       => 'objection_decision_schema',
		'bezwaaradviescommissie_schema' => 'objection_advisory_committee_schema',
		'inspectie_checklist_schema'    => 'inspection_checklist_form_schema',
		'inspectie_rapport_schema'      => 'inspection_report_schema',
	];

	/**
	 * Stored settings that name schemas by their config key, as JSON.
	 *
	 * @var array<int, string>
	 */
	public const REFERENCING_SETTINGS = ['link_marker_rules', 'link_cascades'];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig      $appConfig App config.
	 * @param LoggerInterface $logger    Logger.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The step's name, as `occ upgrade` prints it.
	 *
	 * @return string
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary migration.
	 */
	#[Override]
	public function getName(): string {
		return 'Point stored settings at the renamed schema config keys';
	}//end getName()

	/**
	 * Rewrite the stored references, then remove the old keys.
	 *
	 * @param IOutput $output Upgrade output.
	 *
	 * @return void
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary migration.
	 */
	#[Override]
	public function run(IOutput $output): void {
		$rewritten = 0;
		foreach (self::REFERENCING_SETTINGS as $setting) {
			$result = $this->rewriteSetting(setting: $setting);
			if ($result === null) {
				// Keep the old keys: the setting could not be rewritten this run.
				return;
			}

			$rewritten += (int) $result;
		}

		$removed = $this->removeOldKeys();
		if (($rewritten + $removed) > 0) {
			$output->info('Rewrote ' . $rewritten . ' stored setting(s) and removed ' . $removed . ' old schema key(s).');
		}
	}//end run()

	/**
	 * Rewrite one stored setting.
	 *
	 * @param string $setting The setting key.
	 *
	 * @return bool|null Whether it was rewritten, or null when it could not be read or written.
	 */
	private function rewriteSetting(string $setting): ?bool {
		try {
			return $this->storeRewritten(setting: $setting);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: could not rewrite the schema references in {setting}',
				['setting' => $setting, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end rewriteSetting()

	/**
	 * Read one stored setting, rename its old keys and store it when that changed it.
	 *
	 * @param string $setting The setting key.
	 *
	 * @return bool|null Whether it was rewritten, or null when it is not JSON.
	 */
	private function storeRewritten(string $setting): ?bool {
		if ($this->appConfig->hasKey(AppIdentity::APP_ID, $setting) === false) {
			return false;
		}

		$stored  = $this->appConfig->getValueString(AppIdentity::APP_ID, $setting, '');
		$current = $this->rewrittenValue(setting: $setting, stored: $stored);
		if ($current === null) {
			return null;
		}

		if ($current === $stored) {
			return false;
		}

		$this->appConfig->setValueString(AppIdentity::APP_ID, $setting, $current);
		return true;
	}//end storeRewritten()

	/**
	 * A stored setting with its old keys renamed, the same string when nothing changes, or null when it is not JSON.
	 *
	 * @param string $setting The setting key, for the log.
	 * @param string $stored  The stored value.
	 *
	 * @return string|null The value to store.
	 */
	private function rewrittenValue(string $setting, string $stored): ?string {
		if (trim($stored) === '') {
			// Stored but empty: nothing names an old key, so nothing holds the old keys back.
			return $stored;
		}

		$decoded = json_decode($stored, true);
		if (is_array($decoded) === false) {
			$this->logger->warning('Dossiq: stored setting {setting} is not JSON; its schema references were not rewritten', ['setting' => $setting]);
			return null;
		}

		$current = $this->renamed(value: $decoded);
		if ($current === $decoded) {
			return $stored;
		}

		return (string) json_encode($current, (JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
	}//end rewrittenValue()

	/**
	 * A decoded value with every string that is exactly an old key replaced by its current key.
	 *
	 * @param mixed $value A decoded JSON value.
	 *
	 * @return mixed The value with the current keys.
	 */
	private function renamed(mixed $value): mixed {
		if (is_string($value) === true) {
			return (self::RENAMED_KEYS[$value] ?? $value);
		}

		if (is_array($value) === false) {
			return $value;
		}

		foreach ($value as $key => $item) {
			$value[$key] = $this->renamed(value: $item);
		}

		return $value;
	}//end renamed()

	/**
	 * Remove every old key that is still stored, first copying its value onto a new key that is missing.
	 *
	 * @return int The number removed.
	 */
	private function removeOldKeys(): int {
		$removed = 0;
		foreach (self::RENAMED_KEYS as $old => $new) {
			try {
				$removed += (int) $this->retireOldKey(old: $old, new: $new);
			} catch (Throwable $e) {
				$this->logger->warning('Dossiq: could not remove the old schema key {key}', ['key' => $old, 'error' => $e->getMessage()]);
			}
		}

		return $removed;
	}//end removeOldKeys()

	/**
	 * Remove one old key, first copying its value onto the new key when that is missing.
	 *
	 * @param string $old The old key.
	 * @param string $new The current key.
	 *
	 * @return bool Whether the old key was stored and is now removed.
	 */
	private function retireOldKey(string $old, string $new): bool {
		if ($this->appConfig->hasKey(AppIdentity::APP_ID, $old) === false) {
			return false;
		}

		// An install that only has the old key keeps its schema id under the new one.
		if ($this->appConfig->hasKey(AppIdentity::APP_ID, $new) === false) {
			$this->appConfig->setValueString(AppIdentity::APP_ID, $new, $this->appConfig->getValueString(AppIdentity::APP_ID, $old, ''));
		}

		$this->appConfig->deleteKey(AppIdentity::APP_ID, $old);
		return true;
	}//end retireOldKey()
}//end class
