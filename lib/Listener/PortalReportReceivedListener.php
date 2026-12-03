<?php

/**
 * A report filed without an account on a portal opens its case.
 *
 * Portaliq stores a report as an OpenRegister object in its `portalReport`
 * schema and raises nothing of its own, so dossiq hears the object being
 * created. The report names the case type that governs it; when that case
 * type declares `portalReportDeclaration`, a case is opened that holds the
 * report reference only ({@see PortalReportCase}).
 *
 * Nothing here throws into the portal's request: a report the case could not
 * be opened for is logged, and the report itself stands.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Listener\Support\SavedObjectPayload;
use OCA\Dossiq\Service\Intake\PortalReportCase;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Opens the case for a report the portal just stored.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
 */
class PortalReportReceivedListener implements IEventListener {

	use SavedObjectPayload;

	/**
	 * The schema slug portaliq stores a report under.
	 *
	 * @var string
	 */
	public const REPORT_SCHEMA = 'portalReport';

	/**
	 * Constructor.
	 *
	 * @param PortalReportCase                  $reportCase   Opens the case.
	 * @param ObjectSchemaSlugResolverInterface $slugResolver Resolves a saved object's schema slug.
	 * @param LoggerInterface                   $logger       Where a failure is told.
	 */
	public function __construct(
		private readonly PortalReportCase $reportCase,
		private readonly ObjectSchemaSlugResolverInterface $slugResolver,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Open the case when the created object is a report.
	 *
	 * @param Event $event An ObjectCreatedEvent.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
	 */
	#[Override]
	public function handle(Event $event): void {
		$report = $this->savedObject(event: $event);
		if ($report === null || $this->slugResolver->resolveFromPayload(payload: $report) !== self::REPORT_SCHEMA) {
			return;
		}

		try {
			$this->reportCase->open(report: $report);
		} catch (Throwable $e) {
			$this->logger->error(
				'PortalReportReceivedListener: the case for a report could not be opened',
				['report' => (string)($report['id'] ?? ''), 'error' => $e->getMessage()]
			);
		}
	}//end handle()
}//end class
