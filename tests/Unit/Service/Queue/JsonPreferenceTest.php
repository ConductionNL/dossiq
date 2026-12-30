<?php

/**
 * A stored JSON preference decodes to an array, and anything else to an empty one.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Queue
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Queue;

use OCA\Dossiq\Service\Queue\JsonPreference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Queue\JsonPreference::class)]
class JsonPreferenceTest extends TestCase {
	/**
	 * JSON objects and lists decode; blanks, scalars and broken JSON give [].
	 *
	 * @return void
	 */
	public function testDecode(): void {
		$reader = new JsonPreference();
		$this->assertSame(expected: ['sort' => 'deadline', 'hidden' => ['mentions']], actual: $reader->decode('{"sort":"deadline","hidden":["mentions"]}'));
		$this->assertSame(expected: ['a', 'b'], actual: (new JsonPreference())->decode('["a","b"]'));
		$this->assertSame(expected: [], actual: (new JsonPreference())->decode('   '));
		$this->assertSame(expected: [], actual: (new JsonPreference())->decode('"deadline"'));
		$this->assertSame(expected: [], actual: (new JsonPreference())->decode('42'));
		$this->assertSame(expected: [], actual: (new JsonPreference())->decode('{broken'));
	}//end testDecode()
}//end class
