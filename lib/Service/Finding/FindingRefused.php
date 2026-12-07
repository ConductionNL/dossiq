<?php

/**
 * Dossiq: a finding act the person may not take.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Finding
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/complaint-reply-letter/specs/complaint-reply-letter/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Finding;

use RuntimeException;

/**
 * Thrown when the person does not hold the role the act asks for; the
 * controller answers 403 with its message.
 *
 * @spec openspec/changes/complaint-reply-letter/specs/complaint-reply-letter/spec.md
 */
class FindingRefused extends RuntimeException {
}//end class
