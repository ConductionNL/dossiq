<?php

/**
 * The two callers of the outbound-URL guard
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Outbound
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Outbound;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The ZGW fetch, from the caller's side.
 *
 * A guard with a full suite and no call site protects nothing. These tests
 * drive the two callers and look at the request they make: none when the guard
 * refuses, and one that carries the guard's options when it does not.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Service\ZgwRulesBase::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwRuleLookups::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwRuleResults::class)]
#[UsesClass(\OCA\Dossiq\Service\Outbound\OutboundUrlGuard::class)]
#[UsesClass(\OCA\Dossiq\Service\Outbound\HostResolver::class)]
#[UsesClass(\OCA\Dossiq\Service\FieldValidator::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwReferenceResolver::class)]
class OutboundCallersTest extends TestCase {
	use OutboundFakes;

	private const NAMES = [
		'selectielijst.example.com' => ['93.184.216.34'],
		'subscriber.example.com' => ['93.184.216.34'],
		'rebind.example.com' => ['93.184.216.34', '169.254.169.254'],
	];

	/**
	 * An approved fetch makes one request, to the pinned address, without redirects.
	 *
	 * @return void
	 */
	public function testAnApprovedFetchConnectsWithTheGuardsOptions(): void {
		$url = 'https://selectielijst.example.com/api/v1/procestypen/1';

		$this->assertSame(['nummer' => 1], $this->zgwFetch(url: $url, guard: $this->guard(names: self::NAMES), body: '{"nummer": 1}'));
		$this->assertSame(
			[
				[
					'url' => $url,
					'options' => [
						'timeout' => 10,
						'allow_redirects' => false,
						'verify' => true,
						'curl' => [CURLOPT_RESOLVE => ['selectielijst.example.com:443:93.184.216.34']],
					],
				],
			],
			$this->sent->getArrayCopy()
		);
	}//end testAnApprovedFetchConnectsWithTheGuardsOptions()

	/**
	 * A refused fetch answers null and makes no request.
	 *
	 * Plain http is the row that changed: the ZGW copy accepted it as a scheme.
	 *
	 * @return void
	 */
	public function testARefusedFetchMakesNoRequest(): void {
		$guard = $this->guard(names: self::NAMES);

		foreach (['http://selectielijst.example.com/x', 'https://rebind.example.com/x', 'https://unknown.example.com/x'] as $url) {
			$this->assertNull($this->zgwFetch(url: $url, guard: $guard), $url);
			$this->assertCount(0, $this->sent, $url);
		}
	}//end testARefusedFetchMakesNoRequest()

	/**
	 * A fetch that answers with something other than a JSON object or list is null.
	 *
	 * @return void
	 */
	public function testAFetchedBodyThatIsNoJsonArrayIsNull(): void {
		$url = 'https://selectielijst.example.com/x';

		$this->assertNull($this->zgwFetch(url: $url, guard: $this->guard(names: self::NAMES), body: ''));
		$this->assertNull($this->zgwFetch(url: $url, guard: $this->guard(names: self::NAMES), body: '"text"'));
		$this->assertCount(1, $this->sent);
	}//end testAFetchedBodyThatIsNoJsonArrayIsNull()
}//end class
