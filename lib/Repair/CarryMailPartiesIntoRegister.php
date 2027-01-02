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
 * once per version behind a persisted key (ADR-106), as the system. A join
 * whose write fails leaves the key unset, so the next upgrade or repair run
 * carries the rest.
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
		$target = $this->dueTarget(output: $output);
		if ($target === null) {
			return;
		}

		// The parties are written as the system: a repair runs with no user, and OpenRegister refuses an anonymous write.
		$this->withSystemIdentity(
			objectService: $target->objectService,
			work: fn () => $this->carry(target: $target, output: $output)
		);
	}//end run()

	/**
	 * The join schema to walk, or null when the step has run or cannot run yet.
	 *
	 * @param IOutput $output The upgrade output, told why nothing runs.
	 *
	 * @return RepairSchema|null The join schema.
	 */
	private function dueTarget(IOutput $output): ?RepairSchema {
		if ($this->settingsService->getConfigValue(MailPartyRecords::SCHEMA_KEY) === '') {
			$output->info('Dossiq mail parties: the mailParty schema is not configured yet; nothing carried.');
			return null;
		}

		if ($this->appConfig->getValueString(AppIdentity::APP_ID, self::DONE_KEY, '') === self::DONE_VERSION) {
			return null;
		}

		$target = (new RepairSchemas(settingsService: $this->settingsService))->configured(schemaKey: self::TARGET_SCHEMA_KEY);
		if ($target === null) {
			$output->info(self::UNAVAILABLE_NOTE);
		}

		return $target;
	}//end dueTarget()

	/**
	 * Walk the joins, write the parties of each mail and say what happened.
	 *
	 * @param RepairSchema $target The join schema.
	 * @param IOutput      $output The upgrade output.
	 *
	 * @return void
	 */
	private function carry(RepairSchema $target, IOutput $output): void {
		$counts = $this->walk(target: $target);
		if ($counts['failed'] > 0) {
			$output->info(
				'Dossiq mail parties: the parties of ' . $counts['mails'] . ' mail(s) are in the register and ' . $counts['failed']
				. ' could not be carried; the step runs again on the next upgrade or repair.'
			);
			return;
		}

		$this->appConfig->setValueString(AppIdentity::APP_ID, self::DONE_KEY, self::DONE_VERSION);
		$output->info('Dossiq mail parties: the parties of ' . $counts['mails'] . ' mail(s) are now in the register.');
	}//end carry()

	/**
	 * Carry every join, counting the mails written and the joins that failed.
	 *
	 * @param RepairSchema $target The join schema.
	 *
	 * @return array{mails: int, failed: int}
	 */
	private function walk(RepairSchema $target): array {
		$counts = ['mails' => 0, 'failed' => 0];
		foreach ($target->rows(pageSize: self::PAGE_SIZE) as $join) {
			$carried = $this->carryJoin(join: $join);
			if ($carried === null) {
				$counts['failed']++;
				continue;
			}

			$counts['mails'] += $carried;
		}

		return $counts;
	}//end walk()

	/**
	 * Write the parties of the mail behind one case-document join.
	 *
	 * @param array<string, mixed> $join The join row.
	 *
	 * @return int|null 1 when parties were written, 0 when there was nothing to write, null when the write failed.
	 */
	private function carryJoin(array $join): ?int {
		$document = [trim((string)($join['case'] ?? '')), trim((string)($join['informatieobject'] ?? ''))];
		if (in_array('', $document, true) === true) {
			return 0;
		}

		try {
			return $this->carryMail(document: $document);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq mail parties: document ' . $document[1] . ' could not be carried: ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID],
			);
			return null;
		}
	}//end carryJoin()

	/**
	 * Write the parties of one document's mail, when it is a mail.
	 *
	 * @param array{0: string, 1: string} $document The case uuid and the document record uuid.
	 *
	 * @return int 1 when parties were written, else 0.
	 */
	private function carryMail(array $document): int {
		$mail = $this->provenance->mailOf(caseId: $document[0], documentId: $document[1]);
		if (($mail['known'] ?? false) !== true) {
			return 0;
		}

		return (int)($this->mailParties->recordOrThrow(document: $document, mail: $mail) > 0);
	}//end carryMail()
}//end class
