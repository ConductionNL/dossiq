<?php

/**
 * Dossiq ForwardActs
 *
 * Forwards a message to another address or moves it to another mailbox, each recorded on the log entry.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\BounceActionInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeLogInterface;
use OCA\Dossiq\Kernel\Contracts\MoveActionInterface;
use OCA\Dossiq\Service\Email\MailAddress;
use OCA\Dossiq\Service\Email\MailMove;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The forward and move acts on one intake log entry.
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
class ForwardActs {

	/**
	 * Constructor.
	 *
	 * @param IntakeEntries         $entries The log entries, the caller and the message of an entry.
	 * @param BounceActionInterface $bounce  The forwarding act.
	 * @param MoveActionInterface   $move    The mailbox act.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly IntakeEntries $entries,
		private readonly BounceActionInterface $bounce,
		private readonly MoveActionInterface $move,
	) {
	}//end __construct()

	/**
	 * Send the entry's message on, and answer whether it was sent.
	 *
	 * @param array<string, mixed>                                $entry   The workable entry.
	 * @param array{entryId: string, address: string, reason: string} $forward The entry, the address it goes to and why.
	 *
	 * @return JSONResponse Whether it was sent.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function bounceEntry(array $entry, array $forward): JSONResponse {
		$result = $this->bounce->bounce(
			message: $this->entries->messageOf(entry: $entry),
			forward: [
				'toAddress' => $forward['address'],
				'reason'    => $forward['reason'],
				'actorId'   => $this->entries->callerId(),
				'results'   => $this->entries->resultsOf(entry: $entry),
			]
		);
		return $this->bounced(result: $result, forward: $forward);
	}//end bounceEntry()

	/**
	 * Log a sent bounce on its entry and answer it, or answer that it failed.
	 *
	 * @param array<string, mixed>                                $result  What the bounce answered.
	 * @param array{entryId: string, address: string, reason: string} $forward The entry, the address it went to and why.
	 *
	 * @return JSONResponse Whether it was sent.
	 */
	private function bounced(array $result, array $forward): JSONResponse {
		if ($result['sent'] === false) {
			return new JSONResponse(['message' => 'bounce_failed'], Http::STATUS_BAD_REQUEST);
		}

		$this->entries->amend(
			entryId: $forward['entryId'],
			changes: [
				'outcome' => IntakeLogInterface::OUTCOME_FORWARDED,
				'forwardedTo' => (new MailAddress())->bare(value: $forward['address']),
				'forwardedBy' => $this->entries->callerId(),
				'forwardedReason' => $forward['reason'],
			]
		);

		return new JSONResponse(['sent' => true, 'entryId' => $result['entryId']]);
	}//end bounced()

	/**
	 * File the entry's message in the target folder, and answer whether the mail server confirmed it.
	 *
	 * @param array<string, mixed>                               $entry  The workable entry.
	 * @param array{entryId: string, target: string, note: string} $filing The entry, the folder it goes to and why.
	 *
	 * @return JSONResponse Whether the mail server confirmed it.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function moveEntry(array $entry, array $filing): JSONResponse {
		$result = $this->move->move(
			message: $this->entries->messageOf(entry: $entry),
			move: new MailMove(
				target: $filing['target'],
				note: $filing['note'],
				actorId: $this->entries->callerId(),
				results: $this->entries->resultsOf(entry: $entry)
			)
		);
		return $this->moved(result: $result, filed: ['entryId' => $filing['entryId'], 'target' => $filing['target']]);
	}//end moveEntry()

	/**
	 * Log a confirmed move on its entry and answer it, or answer that it failed.
	 *
	 * @param array<string, mixed>                   $result What the move answered.
	 * @param array{entryId: string, target: string} $filed  The entry, and the folder it went to.
	 *
	 * @return JSONResponse Whether the mail server confirmed it.
	 */
	private function moved(array $result, array $filed): JSONResponse {
		if ($result['moved'] === false) {
			return new JSONResponse(['message' => 'move_failed'], Http::STATUS_BAD_REQUEST);
		}

		$this->entries->amend(
			entryId: $filed['entryId'],
			changes: [
				'outcome' => IntakeLogInterface::OUTCOME_MOVED,
				'movedTo' => $filed['target'],
				'movedBy' => $this->entries->callerId(),
			]
		);

		return new JSONResponse(['moved' => true, 'entryId' => $result['entryId']]);
	}//end moved()
}//end class
