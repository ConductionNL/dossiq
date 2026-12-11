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

namespace OCA\Dossiq\Repair;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Repair\Support\RepairSchema;
use OCA\Dossiq\Repair\Support\RunsOnce;
use OCA\Dossiq\Repair\Support\RunsUnderSystemIdentity;
use OCA\Dossiq\Service\People\RoleHolderUid;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Give every existing role row the Nextcloud uid it binds, once.
 *
 * The case's read rule admits the person a role row on the case names through
 * the row's `holderUid` (case-role-binding-grants-read). New and changed rows
 * get it from RoleHolderUidStampListener; rows saved before the field existed
 * carry none, so the person they bind would not read the case. This step
 * writes `holderUid` on every row whose participant is a Nextcloud user and
 * that lacks it, and leaves every other row alone. It runs once per version
 * behind a persisted key (ADR-106), as the system.
 *
 * @spec openspec/changes/archive/2026-12-07-case-role-binding-grants-read/tasks.md
 */
class BackfillRoleHolderUid implements IRepairStep {
	use RunsUnderSystemIdentity;
	use RunsOnce;

	public const DONE_KEY = 'role_holder_uid_backfilled';

	public const DONE_VERSION = '1';

	private const TARGET_SCHEMA_KEY = 'role_schema';

	private const UNAVAILABLE_NOTE = 'Dossiq role holders: OpenRegister or the role schema is unavailable; nothing filled.';

	private const PAGE_SIZE = 200;

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Finds OpenRegister and the role schema.
	 * @param RoleHolderUid            $holderUid       Reads the uid behind a participant.
	 * @param IAppConfig               $appConfig       Holds the done key.
	 * @param LoggerInterface          $logger          Records a row that could not be written.
	 *
	 * @spec openspec/changes/archive/2026-12-07-case-role-binding-grants-read/tasks.md
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly RoleHolderUid $holderUid,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/archive/2026-12-07-case-role-binding-grants-read/tasks.md
	 */
	#[Override]
	public function getName(): string {
		return 'Give every Dossiq role row the Nextcloud user it binds';
	}//end getName()

	/**
	 * Fill the rows, once.
	 *
	 * @param IOutput $output Where the count is reported.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-case-role-binding-grants-read/tasks.md
	 */
	#[Override]
	public function run(IOutput $output): void {
		$this->onceOnSchema(output: $output, work: fn (RepairSchema $target) => $this->report(target: $target, output: $output));
	}//end run()

	/**
	 * Walk the role rows and write the missing uids.
	 *
	 * @param RepairSchema $target The role schema.
	 * @param IOutput      $output Where the count is reported.
	 *
	 * @return void
	 */
	private function report(RepairSchema $target, IOutput $output): void {
		$filled = 0;
		foreach ($target->rows(pageSize: self::PAGE_SIZE) as $row) {
			$rowId = $target->idOf(row: $row);
			if ($rowId === '' || trim((string)($row[RoleHolderUid::FIELD] ?? '')) !== '') {
				continue;
			}

			$uid = $this->holderUid->forParticipant(participant: (string)($row['participant'] ?? ''));
			if ($uid === null) {
				continue;
			}

			try {
				$target->patch(id: $rowId, changes: [RoleHolderUid::FIELD => $uid]);
				$filled++;
			} catch (Throwable $e) {
				$this->logger->warning(
					'Dossiq role holders: role row ' . $rowId . ' could not be given its user: ' . $e->getMessage(),
					['app' => AppIdentity::APP_ID],
				);
			}
		}//end foreach

		$this->appConfig->setValueString(AppIdentity::APP_ID, self::DONE_KEY, self::DONE_VERSION);
		$output->info('Dossiq role holders: ' . $filled . ' role row(s) now name the user they bind.');
	}//end report()
}//end class
