<?php

/**
 * The bespoke email list, link and SMTP-test routes stay out of appinfo/routes.php.
 *
 * Mail listing, linking and sending belong to the mail leaf; dossiq routes only
 * its own template and settings endpoints (case-email-integration).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-email-integration/spec.md#scenario-no-bespoke-email-sendlink-endpoints-are-registered
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * @coversNothing Structural assertions over a source file, not behaviour.
 */
class CaseEmailRoutesStayInTheLeafTest extends TestCase {

	/**
	 * The urls of every route in appinfo/routes.php, with their verb.
	 *
	 * @return array<int, array{url: string, verb: string, name: string}> The routes.
	 */
	private function routes(): array {
		$source = (string)file_get_contents(filename: __DIR__ . '/../../../appinfo/routes.php');
		preg_match_all(
			pattern: "/'name'\s*=>\s*'([^']+)'\s*,\s*'url'\s*=>\s*'([^']+)'\s*,\s*'verb'\s*=>\s*'([^']+)'/",
			subject: $source,
			matches: $found,
			flags: PREG_SET_ORDER
		);
		self::assertGreaterThan(expected: 100, actual: count($found), message: 'The sweep found almost no routes.');

		return array_map(
			static fn (array $match): array => ['name' => $match[1], 'url' => $match[2], 'verb' => $match[3]],
			$found
		);
	}//end routes()

	/**
	 * No route lists, links, discards or tests mail on behalf of the leaf.
	 *
	 * @return void
	 */
	public function testNoBespokeEmailListLinkOrSmtpTestRouteIsRegistered(): void {
		$bespoke = [];
		foreach ($this->routes() as $route) {
			$url = $route['url'];
			$isCaseEmails = preg_match(pattern: '#^/api/cases/\{caseId\}/emails(/|$)#', subject: $url) === 1;
			$isUnlinked = str_contains(haystack: $url, needle: '/api/emails/unlinked');
			$isLinkOrDiscard = preg_match(pattern: '#^/api/emails/.*/(link|discard)$#', subject: $url) === 1;
			$isSmtpTest = str_contains(haystack: $url, needle: 'test-smtp');
			if ($isCaseEmails === true || $isUnlinked === true || $isLinkOrDiscard === true || $isSmtpTest === true) {
				$bespoke[] = $route['verb'] . ' ' . $url;
			}
		}

		self::assertSame(expected: [], actual: $bespoke, message: 'Mail listing, linking and testing belong to the mail leaf.');
	}//end testNoBespokeEmailListLinkOrSmtpTestRouteIsRegistered()

	/**
	 * The template list route is there and is handled by the template controller.
	 *
	 * @return void
	 */
	public function testTheTemplateListRouteResolvesToTheTemplateController(): void {
		$names = [];
		foreach ($this->routes() as $route) {
			if ($route['verb'] === 'GET' && $route['url'] === '/api/casetypes/{caseTypeId}/email-templates') {
				$names[] = $route['name'];
			}
		}

		self::assertSame(expected: ['emailTemplate#listTemplates'], actual: $names);
	}//end testTheTemplateListRouteResolvesToTheTemplateController()
}//end class
