<?php

/**
 * Dossiq interim report history.
 *
 * Puts the two steps of an interim report, recorded and assessed, on the
 * history of the case the grant belongs to. The report names its execution,
 * the execution its application and the application the case, so the case is
 * three references up; this class walks them.
 *
 * An interim report is a document of the grant (board DqSubsidie lists it
 * under the case's reports and its evidence), so the entry is the declared
 * `document` kind, the board DqZaakHistorie chip "Documenten": `added` when it
 * is recorded, `reviewed` when it is assessed.
 *
 * IT NEVER THROWS. The report is already stored when this runs; a history line
 * that cannot be written must not turn that into a refusal. CaseTimeline logs
 * its own failures.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Subsidie
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#scenario-recording-and-assessing-an-interim-report
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Subsidie;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseTimelineInterface;
use OCA\Dossiq\Kernel\Contracts\TimelineKindsInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;

/**
 * Writes the recorded and assessed steps of an interim report on its case's history.
 *
 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#scenario-recording-and-assessing-an-interim-report
 */
class InterimReportHistory {

	use SearchesObjects;

	/**
	 * The schema slug of an interim report; it names the execution.
	 */
	private const INTERIM_REPORT_SCHEMA = 'interimReport';

	/**
	 * The schema slug of an execution; it names the application.
	 */
	private const EXECUTION_SCHEMA = 'subsidieUitvoering';

	/**
	 * The schema slug of an application; it names the case.
	 */
	private const APPLICATION_SCHEMA = 'subsidieAanvraag';

	/**
	 * Constructor.
	 *
	 * @param SettingsService       $settings Reaches OpenRegister's ObjectService.
	 * @param CaseTimelineInterface $timeline The one seam that writes a timeline entry.
	 */
	public function __construct(
		private readonly SettingsService $settings,
		private readonly CaseTimelineInterface $timeline,
	) {
	}//end __construct()

	/**
	 * Record on the case that an interim report was received.
	 *
	 * @param array<string, mixed> $report The stored report.
	 *
	 * @return string The entry uuid, or '' when nothing was written.
	 *
	 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#scenario-recording-and-assessing-an-interim-report
	 */
	public function recorded(array $report): string {
		return $this->write(report: $report, act: 'added', message: 'Interim report received');
	}//end recorded()

	/**
	 * Record on the case that an interim report was assessed, with the opinion when there is one.
	 *
	 * @param array<string, mixed> $report The stored report after the assessment.
	 *
	 * @return string The entry uuid, or '' when nothing was written.
	 *
	 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#scenario-recording-and-assessing-an-interim-report
	 */
	public function assessed(array $report): string {
		$message = 'Interim report assessed';
		$opinion = trim((string)($report['beoordelingsoordeel'] ?? ''));
		if ($opinion !== '') {
			$message .= ' as ' . $opinion;
		}

		return $this->write(report: $report, act: 'reviewed', message: $message);
	}//end assessed()

	/**
	 * Write one document entry for the report on its case.
	 *
	 * @param array<string, mixed> $report  The stored report.
	 * @param string               $act     The document act: added or reviewed.
	 * @param string               $message The sentence a handler reads.
	 *
	 * @return string The entry uuid, or '' when the case could not be reached.
	 */
	private function write(array $report, string $act, string $message): string {
		$caseId = $this->caseOf(report: $report);
		if ($caseId === '') {
			return '';
		}

		return $this->timeline->record(
			caseId: $caseId,
			kind: TimelineKindsInterface::DOCUMENT,
			message: $message,
			fields: [
				'act'        => $act,
				'documentId' => $this->idOf(row: $report),
				'title'      => $this->numberOf(report: $report),
			],
		);
	}//end write()

	/**
	 * The case of the report: report, execution, application, case.
	 *
	 * @param array<string, mixed> $report The stored report.
	 *
	 * @return string The case uuid, or '' when a step is missing.
	 *
	 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#scenario-recording-and-assessing-an-interim-report
	 */
	public function caseOf(array $report): string {
		$executionId = (string)($report['subsidieuitvoering'] ?? '');
		if ($executionId === '') {
			// An assessment answers with what it wrote; the report itself names the execution.
			$stored      = $this->read(schema: self::INTERIM_REPORT_SCHEMA, id: $this->idOf(row: $report));
			$executionId = (string)($stored['subsidieuitvoering'] ?? '');
		}

		$execution   = $this->read(schema: self::EXECUTION_SCHEMA, id: $executionId);
		$application = $this->read(schema: self::APPLICATION_SCHEMA, id: (string)($execution['subsidieaanvraag'] ?? ''));

		return (string)($application['case'] ?? '');
	}//end caseOf()

	/**
	 * Read one object of the register, or nothing.
	 *
	 * @param string $schema The schema slug.
	 * @param string $id     The object uuid.
	 *
	 * @return array<string, mixed> The object, or [] when it is not there.
	 */
	private function read(string $schema, string $id): array {
		$objectService = $this->settings->getObjectService();
		if ($objectService === null || $id === '') {
			return [];
		}

		// An unknown id is a miss (findObjectAsArray answers null); any other
		// failure of the store is not hidden here.
		return ($this->findObjectAsArray(objectService: $objectService, register: AppIdentity::REGISTER_SLUG, schema: $schema, id: $id) ?? []);
	}//end read()

	/**
	 * The report's number, or its id when it has none.
	 *
	 * @param array<string, mixed> $report The stored report.
	 *
	 * @return string The number.
	 */
	private function numberOf(array $report): string {
		$number = trim((string)($report['rapportagenummer'] ?? ''));
		if ($number === '') {
			return $this->idOf(row: $report);
		}

		return $number;
	}//end numberOf()

	/**
	 * The id of a stored object.
	 *
	 * @param array<string, mixed> $row The object.
	 *
	 * @return string The id.
	 */
	private function idOf(array $row): string {
		return (string)($row['id'] ?? ($row['@self']['id'] ?? ''));
	}//end idOf()
}//end class
