<?php

/**
 * Structural guard: the old notice router that could report a send it never made stays gone.
 *
 * BerichtenboxRoutingService::routeToBerichtenbox() picked a channel name and
 * answered a messageId and sentOn without any transport taking the notice. The
 * requester notices now go through RequesterNoticeSender, which only reports a
 * send a transport confirmed. This test fails when the class, or a method of
 * that name, comes back under lib/.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Architecture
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
 *
 * @spec openspec/specs/burger-notifications/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Scans lib/ for the retired notice router.
 *
 * @spec openspec/specs/burger-notifications/spec.md
 */
class OldNoticeRouterIsGoneTest extends TestCase {

	/**
	 * The library root under test.
	 *
	 * @var string
	 */
	private const LIB_DIR = __DIR__.'/../../../lib';

	/**
	 * The router class no longer exists, and no file declares it or its routing method.
	 *
	 * Mentions in docblocks that explain what replaced it are allowed; a class
	 * declaration or a method definition is not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#scenario-the-old-router-cannot-fake-a-send
	 */
	public function testTheOldRouterNoLongerExists(): void {
		self::assertFalse(condition: class_exists(class: 'OCA\\Dossiq\\Service\\BerichtenboxRoutingService'));
		self::assertFalse(condition: class_exists(class: 'OCA\\Dossiq\\Service\\Berichtenbox\\BerichtenboxRoutingService'));

		$offenders = [];
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::LIB_DIR));
		foreach ($files as $file) {
			if ($file->isFile() === false || $file->getExtension() !== 'php') {
				continue;
			}

			$source = (string)file_get_contents($file->getPathname());
			if (preg_match('/\bclass\s+BerichtenboxRoutingService\b/', $source) === 1
				|| preg_match('/function\s+routeToBerichtenbox\s*\(/', $source) === 1
			) {
				$offenders[] = $file->getPathname();
			}
		}

		self::assertSame(
			expected: [],
			actual: $offenders,
			message: 'The old router answered a messageId and sentOn without a transport; send through RequesterNoticeSender instead.'
		);
	}//end testTheOldRouterNoLongerExists()
}//end class
