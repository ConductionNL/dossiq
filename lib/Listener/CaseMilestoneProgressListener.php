<?php

/**
 * Dossiq case milestone progress listener.
 *
 * Writes a case's milestone progress line onto the case whenever one of its
 * milestone records is created, changed or deleted, so a list of cases shows
 * the counter from the case itself, without a request per row (dossiq#5322).
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * @spec openspec/specs/milestone-tracking/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\MilestoneServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\SavedObjectPayload;
use OCA\Dossiq\Service\CaseFieldWriter;
use OCA\Dossiq\Service\Milestone\MilestoneProgressLine;
use OCA\OpenRegister\Service\ReadOnlyStamp;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Keeps `case.milestoneProgress` in step with the case's milestone records.
 *
 * @spec openspec/specs/milestone-tracking/spec.md
 *
 * @template-implements IEventListener<Event>
 */
class CaseMilestoneProgressListener implements IEventListener {
	use SavedObjectPayload;

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface  $settingsService The app settings.
	 * @param MilestoneServiceInterface $milestones      The milestone progress reader.
	 * @param CaseFieldWriter           $writer          The case field writer.
	 * @param LoggerInterface           $logger          The logger.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly MilestoneServiceInterface $milestones,
		private readonly CaseFieldWriter $writer,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Write the progress line of the case a milestone record belongs to.
	 *
	 * A failure is logged and swallowed: the line is a convenience for lists,
	 * and the milestone itself has already been saved.
	 *
	 * @param Event $event An object created, updated or deleted event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/milestone-tracking/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		try {
			$record     = $this->savedObject(event: $event);
			$configured = (string) $this->settingsService->getConfigValue('milestone_record_schema');
			if ($record === null || $this->inSchema(object: $record, configured: $configured) === false) {
				return;
			}

			$caseId = $this->caseIdOf(record: $record);
			if ($caseId === '') {
				return;
			}

			$this->writeLine(caseId: $caseId);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq milestone: the progress line could not be written: ' . $e->getMessage());
		}
	}//end handle()

	/**
	 * The case a milestone record points at.
	 *
	 * @param array<string, mixed> $record The milestone record.
	 *
	 * @return string The case id, or the empty string.
	 */
	private function caseIdOf(array $record): string {
		$caseRef = ($record['case'] ?? '');
		if (is_array($caseRef) === true) {
			$caseRef = ($caseRef['id'] ?? '');
		}

		return (string) $caseRef;
	}//end caseIdOf()

	/**
	 * Read the case's progress and write its line onto the case.
	 *
	 * @param string $caseId The case id.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReadOnlyStamp::run() is OpenRegister's request-wide scope frame; there is no instance to inject.
	 */
	private function writeLine(string $caseId): void {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('case_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return;
		}

		$line  = (new MilestoneProgressLine())->lineFor(progress: $this->milestones->getCaseProgressForCase(caseId: $caseId));
		$write = function () use ($objectService, $register, $schema, $caseId, $line): void {
			$this->writer->write(
				target: [
					'objectService' => $objectService,
					'register'      => $register,
					'schema'        => $schema,
					'case'          => ['id' => $caseId],
				],
				changes: ['milestoneProgress' => $line]
			);
		};

		// `case.milestoneProgress` is readOnly so no client can write it, and
		// this listener is its only author. OpenRegister refuses a readOnly
		// field in a plain write ("Cannot modify readOnly property"), so the
		// line was never stored and the Milestones column stayed blank. The
		// stamp lifts the readOnly check for this one field on this one case
		// only; RBAC and every other rule still apply.
		if (class_exists(ReadOnlyStamp::class) === false) {
			$write();
			return;
		}

		ReadOnlyStamp::run($caseId, ['milestoneProgress'], $write);
	}//end writeLine()
}//end class
