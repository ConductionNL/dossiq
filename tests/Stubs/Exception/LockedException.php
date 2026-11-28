<?php

/**
 * Test stub for OCA\OpenRegister\Exception\LockedException.
 *
 * Mirrors the real exception: what OpenRegister throws when an object it
 * holds locked is locked again or changed. It extends Exception as the real
 * one does, so a catch clause in a test means what it means in the app.
 * Self-skips when the real class is present.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Exception;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use Throwable;

if (class_exists('\\OCA\\OpenRegister\\Exception\\LockedException', false) === false) {
    /**
     * Thrown when an object is locked and cannot be locked again or modified.
     */
    class LockedException extends Exception {

        /**
         * The HTTP status a controller maps this exception to.
         *
         * @var int
         */
        public const HTTP_STATUS = 423;

        /**
         * Who holds the lock.
         *
         * @var string|null
         */
        private ?string $lockedBy = null;

        /**
         * The flow run that holds the lock.
         *
         * @var string|null
         */
        private ?string $lockedByRun = null;

        /**
         * How the lock holder is described.
         *
         * @var string|null
         */
        private ?string $holder = null;

        /**
         * The refusal for an action on a locked object.
         *
         * @param ObjectEntity $object The locked object.
         * @param string       $action The refused action.
         *
         * @return self
         */
        public static function forObject(ObjectEntity $object, string $action = 'update'): self {
            $exception = new self(message: 'Cannot ' . $action . ' object: Object is locked.');
            $exception->lockedBy = $object->getLockedBy();
            return $exception;
        }

        /**
         * Who holds the lock.
         *
         * @return string|null
         */
        public function getLockedBy(): ?string {
            return $this->lockedBy;
        }

        /**
         * The flow run that holds the lock.
         *
         * @return string|null
         */
        public function getLockedByRun(): ?string {
            return $this->lockedByRun;
        }

        /**
         * How the lock holder is described.
         *
         * @return string|null
         */
        public function getHolder(): ?string {
            return $this->holder;
        }

        /**
         * Constructor.
         *
         * @param string         $message  What went wrong.
         * @param int            $code     The legacy error code.
         * @param Throwable|null $previous The cause.
         */
        public function __construct(
            string $message = 'Object is locked and cannot be modified',
            int $code = 423,
            ?Throwable $previous = null,
        ) {
            parent::__construct(message: $message, code: $code, previous: $previous);
        }
    }
}
