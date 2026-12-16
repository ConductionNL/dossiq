<?php

/**
 * Integriq OpenWorkQueryEvent test stub.
 *
 * Mirrors integriq's directory-sync contract (`lib/Event/OpenWorkQueryEvent.php`,
 * change directory-and-group-sync) so OpenWorkQueryListener can be unit-tested
 * without the integriq app installed. Loaded by tests/bootstrap.php only when
 * the real class is absent.
 *
 * @category Tests
 * @package  OCA\Integriq\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Integriq\Event;

use OCP\EventDispatcher\Event;

/**
 * Asks every app how much open work a removed account still holds.
 */
class OpenWorkQueryEvent extends Event {

	/**
	 * Open-work counts by consumer id.
	 *
	 * @var array<string, int>
	 */
	private array $answers = [];

	/**
	 * Constructor.
	 *
	 * @param string $userId The account that left.
	 */
	public function __construct(
		private readonly string $userId,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * The account that left.
	 *
	 * @return string
	 */
	public function getUserId(): string {
		return $this->userId;
	}//end getUserId()

	/**
	 * Record one consumer's count.
	 *
	 * @param string  $consumerId The answering app.
	 * @param integer $count      How much open work it holds.
	 *
	 * @return void
	 */
	public function answer(string $consumerId, int $count): void {
		$this->answers[$consumerId] = $count;
	}//end answer()

	/**
	 * Every answer so far.
	 *
	 * @return array<string, int>
	 */
	public function getAnswers(): array {
		return $this->answers;
	}//end getAnswers()
}//end class
