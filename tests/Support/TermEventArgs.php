<?php

/**
 * Reads TermService::recordEvent()'s event array back as the old positional argument list.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Support;

use PHPUnit\Framework\Constraint\Callback;

/**
 * recordEvent() took ten arguments and now takes one event array. The mocks
 * that recorded or matched the ten arguments read them through this, with the
 * same defaults the old signature had, so what they assert does not change.
 */
final class TermEventArgs {
	/**
	 * The event as the old argument list, defaults filled in.
	 *
	 * @param array<string, mixed> $event The event recordEvent() received.
	 *
	 * @return array<int, mixed> termInstanceId, type, basis, rationale, daysImpact, moment, documentLink, actor, items, notice.
	 */
	public static function list(array $event): array {
		return [
			$event['termInstanceId'],
			$event['type'],
			($event['basis'] ?? ''),
			($event['rationale'] ?? ''),
			($event['daysImpact'] ?? null),
			($event['moment'] ?? null),
			($event['documentLink'] ?? ''),
			($event['actor'] ?? 'system'),
			($event['items'] ?? []),
			($event['notice'] ?? []),
		];
	}//end list()

	/**
	 * A matcher for an event whose first arguments are exactly these.
	 *
	 * @param mixed ...$expected The leading arguments, in the old order.
	 *
	 * @return Callback<array<string, mixed>> The constraint for `->with()`.
	 */
	public static function starting(mixed ...$expected): Callback {
		return new Callback(
			static fn (array $event): bool => array_slice(self::list(event: $event), 0, count($expected)) === $expected
		);
	}//end starting()
}//end class
