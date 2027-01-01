<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener\Registrar;

use OCA\Dossiq\Listener\Registrar\PrioritisedSubscription;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The schema tokens a prioritised subscription is narrowed to: per named
 * schema its slug plus its configured id, the case schema by default, and
 * unfiltered (null) when the caller asks for it.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Listener\Registrar
 */
#[CoversClass(\OCA\Dossiq\Listener\Registrar\PrioritisedSubscription::class)]
class PrioritisedSubscriptionSchemasTest extends TestCase {
	/**
	 * A subscription whose app config answers from the given settings.
	 *
	 * @param array<string,string> $settings Setting key => value.
	 *
	 * @return PrioritisedSubscription
	 */
	private function subscription(array $settings, ?int &$reads = null): PrioritisedSubscription {
		$reads = 0;
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($settings, &$reads): string {
				$reads++;
				return $settings[$key] ?? $default;
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($config);

		return new PrioritisedSubscription(container: $container);
	}//end subscription()

	public function testTheCaseSchemaIsTheDefaultNarrowing(): void {
		$subscription = $this->subscription(['case_schema' => '42']);

		$this->assertSame(['case', '42'], $subscription->schemaTokens(schemas: PrioritisedSubscription::CASE));
	}//end testTheCaseSchemaIsTheDefaultNarrowing()

	public function testEveryNamedSchemaGivesItsSlugAndConfiguredId(): void {
		$subscription = $this->subscription(['case_type_schema' => '7', 'role_schema' => '9']);

		$this->assertSame(
			['caseType', '7', 'role', '9'],
			$subscription->schemaTokens(schemas: ['case_type_schema' => 'caseType', 'role_schema' => 'role'])
		);
	}//end testEveryNamedSchemaGivesItsSlugAndConfiguredId()

	public function testAnUnsetOrNonNumericSettingLeavesTheSlugOnly(): void {
		$subscription = $this->subscription(['bid_schema' => 'bid']);

		$this->assertSame(['bid', 'role'], $subscription->schemaTokens(schemas: ['bid_schema' => 'bid', 'role_schema' => 'role']));
	}//end testAnUnsetOrNonNumericSettingLeavesTheSlugOnly()

	public function testNullSubscribesUnfiltered(): void {
		$this->assertNull($this->subscription([])->schemaTokens(schemas: null));
	}//end testNullSubscribesUnfiltered()

	public function testEachSettingIsReadOncePerSubscription(): void {
		$reads = 0;
		$subscription = $this->subscription(['case_schema' => '42'], $reads);
		$subscription->schemaTokens(schemas: PrioritisedSubscription::CASE);
		$subscription->schemaTokens(schemas: PrioritisedSubscription::CASE);

		$this->assertSame(1, $reads);
	}//end testEachSettingIsReadOncePerSubscription()

	public function testWithoutAContainerOnlySlugsRemain(): void {
		$this->assertSame(['case'], (new PrioritisedSubscription())->schemaTokens(schemas: PrioritisedSubscription::CASE));
	}//end testWithoutAContainerOnlySlugsRemain()
}//end class
