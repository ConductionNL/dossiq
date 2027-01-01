<?php

/**
 * Contract of the mail parties report
 *
 * The public surface of the mail parties report that other components call, so they
 * depend on this contract instead of the implementation (MailPartiesEngineReport).
 *
 * @category  Kernel
 * @package   OCA\Dossiq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Kernel\Contracts;

/**
 * Contract of the mail parties report.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface MailPartiesReportInterface {

	/**
	 * The formats the report can be exported in, as the engine writes them.
	 */
	public const EXPORT_FORMATS = ['csv', 'xlsx', 'ods', 'html', 'pdf'];

	/**
	 * The counts for one case.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array{
	 *     mails: int,
	 *     unreadable: int,
	 *     senders: list<array{address: string, count: int}>,
	 *     recipients: list<array{address: string, count: int}>,
	 *     domains: list<array{domain: string, count: int}>
	 * } Each list sorted by count, highest first, then by name.
	 *
	 * @spec openspec/specs/woo-review-reports/spec.md#requirement-the-collection-reported-by-sender-recipient-and-domain-req-wrr-004
	 */
	public function forCase(string $caseId): array;

	/**
	 * The report of one case as a file written by the report engine.
	 *
	 * @param string $caseId The case uuid.
	 * @param string $format One of csv, xlsx, ods, html, pdf.
	 *
	 * @return array{mime: string, filename: string, bytes: string}
	 *
	 * @throws \InvalidArgumentException When the format is not offered.
	 *
	 * @spec openspec/specs/woo-review-reports/spec.md#requirement-the-mail-parties-screen-and-exports-read-the-engine-req-wrr-007
	 */
	public function export(string $caseId, string $format): array;
}//end interface
