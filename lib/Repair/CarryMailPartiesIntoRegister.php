<?php

/**
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseDocumentProvenanceInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Repair\Support\RepairSchema;
use OCA\Dossiq\Repair\Support\RepairSchemas;
use OCA\Dossiq\Repair\Support\RunsUnderSystemIdentity;
use OCA\Dossiq\Service\CaseDocuments\MailPartyRecords;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Write the parties of every mail already collected on a case into the register, once.
 *
 * Mail collected before the mailParty schema existed keeps its headers only in
 * the provenance of its document. This step walks every case-document join,
 * reads the mail headers the provenance holds and writes the parties through
 * MailPartyRecords, which copies addresses, domains and the date and nothing
 * else. A mail whose parties are already stored is skipped, and the step runs
 * once per version behind a persisted key (ADR-106), as the system.
 *
 * @spec openspec/changes/mail-parties-in-register/specs/woo-review-reports/spec.md#requirement-the-parties-of-collected-mail-are-register-objects-req-wrr-005
 */
class CarryMailPartiesIntoRegister implements IRepairStep {
	use RunsUnderSystemIdentity;

	/**
	 * App config key that records the step has run.
	 */
	public const DONE_KEY = 'mail_parties_carried';

	/**
	 * The version the key holds once the step has run.
	 */
	public const DONE_VERSION = '1';

	/**
	 * The case-document join schema the step walks.
	 */
	private const TARGET_SCHEMA_KEY = 'dossier_zaakinformatieobject_schema';

	/**
	 * What the step says when it cannot reach the joins.
	 */
	private const UNAVAILABLE_NOTE = 'Dossiq mail parties: OpenRegister or the case-document schema is unavailable; nothing carried.';

	/**
	 * Joins read per page.
	 */
	private const PAGE_SIZE = 200;

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface        $settingsService OpenRegister access and the configured schemas.
	 * @param IAppConfig                      $appConfig       Holds the run-once key.
	 * @param LoggerInterface                 $logger          Where a join that fails is reported.
	 * @param CaseDocumentProvenanceInterface $provenance      Reads the mail headers a document's provenance holds.
	 * @param MailPartyRecords                $mailParties     Writes the parties to the register.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly CaseDocumentProvenanceInterface $provenance,
		private readonly MailPartyRecords $mailParties,
	) {
	}//end __construct()

	/**
	 * The step's name in the upgrade output.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/mail-parties-in-register/specs/woo-review-reports/spec.md#requirement-the-parties-of-collected-mail-are-register-objects-req-wrr-005
	 */
	#[Override]
	public function getName(): string {
		return 'Write the parties of collected mail into the Dossiq register';
	}//end getName()

	/**
	 * Carry the parties of every collected mail, once.
	 *
	 * @param IOutput $output The upgrade output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/mail-parties-in-register/specs/woo-review-reports/spec.md#requirement-the-parties-of-collected-mail-are-register-objects-req-wrr-005
	 */
	#[Override]
	public function run(IOutput $output): void {
		if ($this->settingsService->getConfigValue(MailPartyRecords::SCHEMA_KEY) === '') {
			$output->info('Dossiq mail parties: the mailParty schema is not configured yet; nothing carried.');
			return;
		}

		if ($this->appConfig->getValueString(AppIdentity::APP_ID, self::DONE_KEY, '') === self::DONE_VERSION) {
			return;
		}

		$target = (new RepairSchemas(settingsService: $this->settingsService))->configured(schemaKey: self::TARGET_SCHEMA_KEY);
		if ($target === null) {
			$output->info(self::UNAVAILABLE_NOTE);
			return;
		}

		// The parties are written as the system: a repair runs with no user, and OpenRegister refuses an anonymous write.
		$this->withSystemIdentity(
			objectService: $target->objectService,
			work: function () use ($target, $output): void {
				$this->carry(target: $target, output: $output);
			}
		);
	}//end run()

	/**
	 * Walk the joins and write the parties of each mail.
	 *
	 * @param RepairSchema $target The join schema.
	 * @param IOutput      $output The upgrade output.
	 *
	 * @return void
	 */
	private function carry(RepairSchema $target, IOutput $output): void {
		$mails = 0;
		foreach ($target->rows(pageSize: self::PAGE_SIZE) as $join) {
			$caseId = trim((string)($join['case'] ?? ''));
			$documentId = trim((string)($join['informatieobject'] ?? ''));
			if ($caseId === '' || $documentId === '') {
				continue;
			}

			try {
				$mail = $this->provenance->mailOf(caseId: $caseId, documentId: $documentId);
				if (($mail['known'] ?? false) === true && $this->mailParties->record(caseId: $caseId, documentId: $documentId, mail: $mail) > 0) {
					$mails++;
				}
			} catch (Throwable $e) {
				$this->logger->warning(
					'Dossiq mail parties: document ' . $documentId . ' could not be carried: ' . $e->getMessage(),
					['app' => AppIdentity::APP_ID],
				);
			}
		}//end foreach

		$this->appConfig->setValueString(AppIdentity::APP_ID, self::DONE_KEY, self::DONE_VERSION);
		$output->info('Dossiq mail parties: the parties of ' . $mails . ' mail(s) are now in the register.');
	}//end carry()
}//end class
