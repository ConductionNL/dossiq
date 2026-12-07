<?php

/**
 * Dossiq Portal Case Appointments (case-appointments-for-the-resident)
 *
 * The appointments a resident has on their own case: the calendar events
 * linked to the case that the organisation marked for them, in the words it
 * wrote for them (OpenRegister's public link words). An event without public
 * words stays internal and never reaches the portal.
 *
 * A read that fails costs the resident the appointment and not the page, the
 * same decision {@see PortalCaseSteps} makes.
 *
 * @category Portal
 * @package  OCA\Dossiq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/case-appointments-for-the-resident/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Portal;

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads one case's public appointments through OpenRegister.
 *
 * @spec openspec/changes/case-appointments-for-the-resident/specs/portal-contribution/spec.md#requirement-a-case-hands-the-portal-the-appointments-marked-for-the-resident
 */
class PortalCaseAppointments {

	/**
	 * OpenRegister's reader of an object's public linked events, reached by
	 * name so an OpenRegister without it costs the appointments, not the app.
	 */
	public const READER = 'OCA\OpenRegister\Service\Calendar\PublicLinkedEvents';

	/**
	 * The most appointments one case hands over.
	 */
	private const MAX = 10;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Where OpenRegister's reader is resolved.
	 * @param LoggerInterface    $logger    Logs a read that failed.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The case's public appointments, earliest first: `{title, location, start, end}`.
	 *
	 * Portaliq asks only after it proved the case is the resident's.
	 *
	 * @param string $caseId The case the resident opened.
	 *
	 * @return array<int, array{title: string, location: string, start: string, end: string}>
	 *
	 * @spec openspec/changes/case-appointments-for-the-resident/specs/portal-contribution/spec.md#requirement-a-case-hands-the-portal-the-appointments-marked-for-the-resident
	 */
	public function forCase(string $caseId): array {
		if (trim($caseId) === '' || $this->container->has(self::READER) === false) {
			return [];
		}

		try {
			$events = (array)$this->container->get(self::READER)->forObject(objectUuid: $caseId);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: the public appointments of a case could not be read',
				['case' => $caseId, 'error' => $e->getMessage()]
			);
			return [];
		}

		$out = [];
		foreach ($events as $event) {
			$one = $this->appointment(event: $event);
			if ($one !== null) {
				$out[] = $one;
			}
		}

		return array_slice($out, 0, self::MAX);
	}//end forCase()

	/**
	 * One event in the portal's shape, or null without a title or start.
	 *
	 * @param mixed $event The event OpenRegister answered.
	 *
	 * @return array{title: string, location: string, start: string, end: string}|null
	 */
	private function appointment(mixed $event): ?array {
		if (is_array($event) === false) {
			return null;
		}

		$title = trim((string)($event['title'] ?? ''));
		$start = trim((string)($event['start'] ?? ''));
		if ($title === '' || $start === '') {
			return null;
		}

		return [
			'title' => $title,
			'location' => trim((string)($event['location'] ?? '')),
			'start' => $start,
			'end' => trim((string)($event['end'] ?? '')),
		];
	}//end appointment()
}//end class
