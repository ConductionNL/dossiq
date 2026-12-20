<?php

/**
 * Reads OpenRegister's deletion marker, and the window it states.
 *
 * Split out of {@see CaseRecycleService} because it is a different job. That
 * class talks to OpenRegister and answers dossiq's questions about deleted
 * cases; this one knows the SHAPE of a soft-deleted row: where the marker
 * lives, which keys a window is spelled with, and what a row deleted before
 * openregister#3724 carries instead.
 *
 * Every read here is duck-typed. dossiq runs on instances where OpenRegister
 * is absent, and on instances where it is present but older than the window,
 * so nothing may assume a method exists or a key is filled.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Recycle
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Recycle;

use DateTimeImmutable;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\DayCount;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The published recovery window of one soft-deleted row.
 *
 * @spec openspec/specs/case-management/spec.md
 */
class DeletionWindowReader {

	/**
	 * OpenRegister's window service, which is the single definition of one.
	 *
	 * @var string
	 */
	public const WINDOW_SERVICE = 'OCA\\OpenRegister\\Service\\Deletion\\DeletionWindowService';

	/**
	 * The retention OpenRegister falls back to when nothing states one.
	 *
	 * Mirrors `DeletionWindowService::DEFAULT_RETENTION_DAYS`. It applies to a
	 * row deleted before that service shipped, which carries a `purgeDate` and
	 * no `destroyableFrom`.
	 *
	 * @var int
	 */
	public const DEFAULT_RETENTION_DAYS = 30;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Bridge to OpenRegister.
	 * @param LoggerInterface $logger Structured logger.
	 * @param DayCount $days Counts the days between two moments.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly DayCount $days = new DayCount(),
	) {
	}//end __construct()

	/**
	 * The published window of one deleted entity.
	 *
	 * OpenRegister is asked first, because it owns the definition and knows
	 * which rule set the retention. The marker is the fallback.
	 *
	 * @param object $entity OpenRegister's object entity.
	 *
	 * @return array<string, mixed>|null The window, or null when the row carries none.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function windowFor(object $entity): ?array {
		$service = $this->settingsService->getOpenRegisterClass(class: self::WINDOW_SERVICE);
		$window = null;
		if ($service !== null) {
			$window = $this->statedWindow(service: $service, entity: $entity);
		}

		if ($window !== null) {
			return $window;
		}

		return $this->fromMarker(entity: $entity);
	}//end windowFor()

	/**
	 * The window OpenRegister's service states for the entity, or null when it states none or fails (logged).
	 *
	 * @param object $service The OpenRegister window service.
	 * @param object $entity  The object entity.
	 *
	 * @return array<string, mixed>|null
	 */
	private function statedWindow(object $service, object $entity): array|null {
		if (method_exists($service, 'windowFor') === false) {
			return null;
		}

		try {
			return $this->asArray(stated: $service->windowFor(object: $entity, schema: null));
		} catch (Throwable $e) {
			// Logged, not answered: the caller falls back to the marker.
			$this->logger->info(
				'Dossiq: OpenRegister could not state the window, reading the marker instead',
				['error' => $e->getMessage()]
			);
		}

		return null;
	}//end statedWindow()

	/**
	 * The stated window as an array, or null when the service stated none.
	 *
	 * @param mixed $stated The service's answer.
	 *
	 * @return array<string, mixed>|null
	 */
	private function asArray(mixed $stated): array|null {
		if (is_object($stated) === true && method_exists($stated, 'toArray') === true) {
			return $stated->toArray();
		}

		return null;
	}//end asArray()

	/**
	 * The window read straight off the deletion marker.
	 *
	 * @param object $entity OpenRegister's object entity.
	 *
	 * @return array<string, mixed>|null The window, or null.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function fromMarker(object $entity): ?array {
		$marker = $this->marker(entity: $entity);
		$ends = $this->endsOn(marker: $marker);
		if ($ends === null) {
			return null;
		}

		return $this->windowOf(marker: $marker, ends: $ends);
	}//end fromMarker()

	/**
	 * The day the marker says the entity may be destroyed, or null when it says none readable.
	 *
	 * An unreadable date is logged; a missing one is not.
	 *
	 * Parsed with `date_create_immutable_from_format()`, the function form of
	 * `DateTimeImmutable::createFromFormat()` with the same answers (false for
	 * a value the format does not read, where the constructor throws), so the
	 * class is not reached statically.
	 *
	 * @param array<string, mixed> $marker The deletion marker.
	 *
	 * @return DateTimeImmutable|null Midnight of that day.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function endsOn(array $marker): ?DateTimeImmutable {
		$endsOn = trim((string)($marker['destroyableFrom'] ?? ($marker['purgeDate'] ?? '')));
		if ($endsOn === '') {
			return null;
		}

		$ends = date_create_immutable_from_format('!Y-m-d', substr($endsOn, 0, 10));
		if ($ends === false) {
			$this->logger->warning('Dossiq: a deletion marker carries no readable destroyable-from date', ['value' => $endsOn]);

			return null;
		}

		return $ends;
	}//end endsOn()

	/**
	 * The window of a marker whose end is known.
	 *
	 * @param array<string, mixed> $marker The deletion marker.
	 * @param DateTimeImmutable    $ends   Midnight of the day it may be destroyed.
	 *
	 * @return array<string, mixed> The window.
	 */
	private function windowOf(array $marker, DateTimeImmutable $ends): array {
		$today = new DateTimeImmutable('today');
		$remaining = 0;
		if ($ends > $today) {
			$remaining = $this->days->between(from: $today, to: $ends);
		}

		return [
			'deletedAt' => $this->deletedAt(marker: $marker),
			'destroyableFrom' => $ends->format(DATE_ATOM),
			'daysRemaining' => $remaining,
			'retentionDays' => self::retentionOf(marker: $marker),
			'retentionSource' => 'default',
			'lapsed' => ($remaining === 0),
		];
	}//end windowOf()

	/**
	 * The marker's retention in days, or the default when it carries no positive number.
	 *
	 * @param array<string, mixed> $marker The deletion marker.
	 *
	 * @return int The retention.
	 */
	private static function retentionOf(array $marker): int {
		$retention = ($marker['retentionPeriod'] ?? null);
		if (is_numeric($retention) === false || (int)$retention < 1) {
			return self::DEFAULT_RETENTION_DAYS;
		}

		return (int)$retention;
	}//end retentionOf()

	/**
	 * The deletion marker of an entity.
	 *
	 * @param object $entity OpenRegister's object entity.
	 *
	 * @return array<string, mixed> The marker, or an empty array.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function marker(object $entity): array {
		// ObjectEntity serves getDeleted() through Entity::__call: method_exists() is false for it.
		if (is_callable([$entity, 'getDeleted']) === false) {
			return [];
		}

		$marker = $entity->getDeleted();
		if (is_array($marker) === false) {
			return [];
		}

		return $marker;
	}//end marker()

	/**
	 * The payload of an entity.
	 *
	 * @param object $entity OpenRegister's object entity.
	 *
	 * @return array<string, mixed> The payload.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function payload(object $entity): array {
		if (method_exists($entity, 'getObject') === false) {
			return [];
		}

		$payload = $entity->getObject();
		if (is_array($payload) === false) {
			return [];
		}

		return $payload;
	}//end payload()

	/**
	 * Whether the entity is in the recycle state.
	 *
	 * @param object $entity OpenRegister's object entity.
	 *
	 * @return bool True when soft-deleted.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function isSoftDeleted(object $entity): bool {
		if (method_exists($entity, 'isSoftDeleted') === true) {
			return ($entity->isSoftDeleted() === true);
		}

		return ($this->marker(entity: $entity) !== []);
	}//end isSoftDeleted()

	/**
	 * When the row was deleted, whichever key carries it.
	 *
	 * `deletedAt` is what openregister#3724 writes; `deleted` is what the
	 * older entity path wrote, and rows from before that change still carry
	 * only the second one.
	 *
	 * @param array<string, mixed> $marker The deletion marker.
	 *
	 * @return string The timestamp, or an empty string.
	 */
	private function deletedAt(array $marker): string {
		return trim((string)($marker['deletedAt'] ?? ($marker['deleted'] ?? '')));
	}//end deletedAt()
}//end class
