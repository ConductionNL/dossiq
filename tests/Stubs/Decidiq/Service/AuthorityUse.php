<?php

/**
 * Stub of decidiq's AuthorityUse value, the shape decidiq#2822 ships.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

if (class_exists(AuthorityUse::class, false) === false) {
	/**
	 * One use of an authority.
	 */
	final class AuthorityUse {

		/**
		 * Constructor.
		 */
		public function __construct(
			public readonly string $actor,
			public readonly string $act,
			public readonly string $subject,
			public readonly ?float $amount=null,
			public readonly string $subjectApp='',
			public readonly ?\DateTimeImmutable $moment=null,
		) {
		}
	}
}
