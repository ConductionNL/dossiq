<?php

/**
 * Contract of BounceAction
 *
 * The public surface of BounceAction that other components call, so they depend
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

/**
 * Contract of BounceAction.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface BounceActionInterface {

	/**
	 * Send one message on to another address.
	 *
	 * @param InboundMessage                                                                                      $message The message.
	 * @param array{toAddress: string, reason: string, actorId?: string, results?: array<string, string>} $forward `toAddress` the body it goes to;
	 *                                                                                                            `reason` why, as the handler wrote it;
	 *                                                                                                            `actorId` the user id of whoever bounced it,
	 *                                                                                                            or '' for the pipeline; `results` the four
	 *                                                                                                            authentication results.
	 *
	 * @return array{sent: bool, entryId: string} What happened, and the log entry.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function bounce(InboundMessage $message, array $forward): array;
}//end interface
