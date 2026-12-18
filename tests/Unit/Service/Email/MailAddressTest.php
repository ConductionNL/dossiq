<?php
/**
 * The bare address in a header value.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Email
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Email;

use OCA\Dossiq\Service\Email\MailAddress;
use PHPUnit\Framework\TestCase;

/**
 * Reads `Name <a@b>` and a plain address alike, lower-cased.
 */
class MailAddressTest extends TestCase {

	/**
	 * The bracketed part wins over the display name, even one with a comma in it.
	 *
	 * @return void
	 */
	public function testTheBracketedPartIsTheAddress(): void {
		$this->assertSame(expected: 'jan@example.com', actual: (new MailAddress())->bare(value: '"Jan, de Vries" <Jan@Example.COM>'));
	}//end testTheBracketedPartIsTheAddress()

	/**
	 * A plain address is trimmed and lower-cased; an empty value stays empty.
	 *
	 * @return void
	 */
	public function testAPlainAddressIsTrimmedAndLowerCased(): void {
		$this->assertSame(expected: 'jan@example.com', actual: (new MailAddress())->bare(value: '  JAN@example.com '));
		$this->assertSame(expected: '', actual: (new MailAddress())->bare(value: ''));
	}//end testAPlainAddressIsTrimmedAndLowerCased()
}//end class
