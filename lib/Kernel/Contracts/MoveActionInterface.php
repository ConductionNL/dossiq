<?php

/**
 * Contract of MoveAction
 *
 * The public surface of MoveAction that other components call, so they depend
 * on this contract instead of the implementation.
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

use OCA\Dossiq\Service\Email\InboundMessage;
use OCA\Dossiq\Service\Email\MailMove;

/**
 * Contract of MoveAction.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface MoveActionInterface {

	/**
	 * File one message in another folder of the same account.
	 *
	 * @param InboundMessage $message The message.
	 * @param MailMove       $move    The folder it goes to, why, who moved it and the four authentication results.
	 *
	 * @return array{moved: bool, entryId: string} What happened, and the log entry.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function move(InboundMessage $message, MailMove $move): array;
}//end interface
