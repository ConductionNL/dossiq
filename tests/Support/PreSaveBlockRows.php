<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Support;

use OCA\Dossiq\Listener\Registrar\PreSaveBlock;

/**
 * Registration rows as a registrar leaves them now that the priority-0
 * pre-save listeners are subscribed at boot as one block (PreSaveBlock).
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Support
 */
final class PreSaveBlockRows {
	/**
	 * The rows ([event, listener, priority?]) the register phase still
	 * registers: every row but a priority-0 one the block holds.
	 *
	 * @param array<int,array<int,mixed>> $rows The rows a registrar used to register.
	 *
	 * @return array<int,array<int,mixed>>
	 */
	public static function outside(array $rows): array {
		return array_values(
			array_filter(
				$rows,
				static fn (array $row): bool => (int)($row[2] ?? 0) !== 0 || PreSaveBlock::holds(event: (string)$row[0], listener: (string)$row[1]) === false
			)
		);
	}//end outside()

	/**
	 * The listeners named for one event: the registrar's, then the block's.
	 *
	 * @param array<string,array<int,string>> $registered Listener classes by event, as registered.
	 * @param string                          $event      Event class name.
	 *
	 * @return array<int,string>
	 */
	public static function withBlock(array $registered, string $event): array {
		$listeners = ($registered[$event] ?? []);
		foreach (PreSaveBlock::ENTRIES as [$listener, $events]) {
			if (in_array($event, $events, true) === true) {
				$listeners[] = $listener;
			}
		}

		return $listeners;
	}//end withBlock()
}//end class
