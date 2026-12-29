<?php

/**
 * Every deadline, accruing-amount and payout route declares its auth posture.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Reads the deadline block of `appinfo/routes.php` and checks each routed
 * controller method for an explicit Nextcloud auth annotation, and the three
 * case-scoped controllers for the 400 and 403 answers the spec names.
 *
 * @spec openspec/specs/bezwaar-rest-api/spec.md#requirement-termijn-and-dwangsom-rest-api-req-term-api-001
 */
final class DeadlineRoutesDeclareAuthPostureTest extends TestCase {

	/**
	 * The routed controller methods of the deadline block, as [controller file, method].
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	private static function routedMethods(): array {
		$root = dirname(__DIR__, 3);
		$text = (string)file_get_contents($root . '/appinfo/routes.php');
		$from = strpos($text, 'Deadlines, accruing amounts and payouts');
		$to   = strpos($text, 'ZGW DRC Case Dossier');
		self::assertNotFalse(condition: $from, message: 'the deadline block of routes.php is missing');
		self::assertNotFalse(condition: $to, message: 'the dossier block that ends the deadline block is missing');

		$block = substr($text, (int)$from, ((int)$to - (int)$from));
		preg_match_all("/'name' => '([A-Za-z_]+)#([A-Za-z]+)'/", $block, $matches, PREG_SET_ORDER);
		$found = [];
		foreach ($matches as $match) {
			$found[] = [($root . '/lib/Controller/' . ucfirst($match[1]) . 'Controller.php'), $match[2]];
		}

		return $found;
	}//end routedMethods()

	/**
	 * Each routed method carries NoAdminRequired, PublicPage, NoCSRFRequired or AuthorizedAdminSetting.
	 *
	 * @return void
	 */
	public function testEveryRoutedMethodDeclaresItsAuthPosture(): void {
		$methods = self::routedMethods();
		self::assertGreaterThan(expected: 30, actual: count($methods));

		$missing = [];
		foreach ($methods as [$file, $method]) {
			$source = (string)file_get_contents($file);
			$at     = strpos($source, 'function ' . $method . '(');
			if ($at === false) {
				$missing[] = basename($file) . '::' . $method . ' (not found)';
				continue;
			}

			$head = substr($source, max(0, ($at - 1200)), min(1200, $at));
			$head = substr($head, ((int)strrpos($head, '/**')));
			if (preg_match('/NoAdminRequired|PublicPage|NoCSRFRequired|AuthorizedAdminSetting/', $head) !== 1) {
				$missing[] = basename($file) . '::' . $method;
			}
		}

		self::assertSame(expected: [], actual: $missing);
	}//end testEveryRoutedMethodDeclaresItsAuthPosture()

	/**
	 * The case-scoped controllers refuse with 403 and answer bad input with 400.
	 *
	 * @return void
	 */
	public function testCaseScopedControllersAnswerForbiddenAndBadRequest(): void {
		foreach (['TermijnController', 'AccrualNoticeController', 'AccruingAmountController'] as $controller) {
			$source = (string)file_get_contents(dirname(__DIR__, 3) . '/lib/Controller/' . $controller . '.php');
			self::assertStringContainsString(needle: 'STATUS_FORBIDDEN', haystack: $source, message: $controller . ' never answers 403');
			self::assertStringContainsString(needle: 'STATUS_BAD_REQUEST', haystack: $source, message: $controller . ' never answers 400');
		}
	}//end testCaseScopedControllersAnswerForbiddenAndBadRequest()
}//end class
