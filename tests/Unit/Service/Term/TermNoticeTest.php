<?php

/**
 * A term notice addresses its recipient trimmed and in lower case.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use OCA\Dossiq\Service\Term\TermNotice;
use PHPUnit\Framework\TestCase;

class TermNoticeTest extends TestCase {

	public function testTheAddressIsTrimmedAndLowerCased(): void {
		$notice = new TermNotice('tpl', 'i1', "  Jan.De.Vries@Example.NL \n", 'Z-1', 'Subject', 'Body');

		$this->assertSame('jan.de.vries@example.nl', $notice->address());
		$this->assertSame('', $notice->dedupeKey);
		$this->assertSame([], $notice->case);
	}
}
