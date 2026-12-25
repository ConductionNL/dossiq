<?php

/**
 * Test stub for OCA\OpenRegister\Exception\TaskValidationException.
 *
 * OpenRegister throws it when a portal completion breaks the task's upload
 * constraints; dossiq answers it with a 422. Self-skips when the real class
 * is present.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Exception;

use InvalidArgumentException;

if (class_exists('\\OCA\\OpenRegister\\Exception\\TaskValidationException', false) === false) {
    /**
     * Thrown when a task completion breaks a constraint, such as its upload rules.
     */
    class TaskValidationException extends InvalidArgumentException {
    }
}
