<?php

/**
 * The admin tab state hands the settings page its initial state, with defaults for what is not configured.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Kernel\Contracts\PackageAdminTabsInterface;
use OCA\Dossiq\Kernel\Contracts\QueueUrgencySettingsInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Queue\UrgencyProfile;
use OCA\Dossiq\Service\TenantConfigurationService;
use OCA\Dossiq\Settings\AdminTabState;
use OCP\AppFramework\Services\IInitialState;
use PHPUnit\Framework\TestCase;

class AdminTabStateTest extends TestCase {

	/**
	 * @param array<string, string> $config
	 *
	 * @return array<string, mixed>
	 */
	private function provided(array $config): array {
		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key, string $default = ''): string => ($config[$key] ?? $default));
		$urgency = $this->createMock(QueueUrgencySettingsInterface::class);
		$urgency->method('profile')->willReturn(new UrgencyProfile());
		$tabs = $this->createMock(PackageAdminTabsInterface::class);
		$tabs->method('installed')->willReturn([['id' => 'wmo']]);
		$state = [];
		$initial = $this->createMock(IInitialState::class);
		$initial->method('provideInitialState')->willReturnCallback(static function (string $key, mixed $value) use (&$state): void {
			$state[$key] = $value;
		});

		(new AdminTabState($settings, $urgency, $tabs))->provide($initial);

		return $state;
	}

	public function testUnconfiguredSettingsFallBackToTheirDefaults(): void {
		$state = $this->provided([]);

		$this->assertSame(['template' => '', 'dateRule' => ''], $state['publicationSettings']);
		$this->assertSame(
			['defaultDeadlineDays' => 28, 'warningOffsetDays' => 5, 'externalResponseUrl' => '', 'bottleneckThreshold' => 0.2, 'writable' => true],
			$state['consultationSettings']
		);
		$this->assertSame(
			['decideskConnection' => 'decidesk-default', 'defaultExtensionDays' => 14, 'autoFinalizeApproved' => false, 'writable' => true],
			$state['mandaatSettings']
		);
	}

	public function testConfiguredValuesAreCastToTheirTypes(): void {
		$state = $this->provided([
			'consultation_default_deadline_days' => '42',
			'consultation_bottleneck_threshold' => '0.5',
			'mandaat_auto_finalize_approved' => '1',
			'publication_template' => 'tpl-1',
		]);

		$this->assertSame(42, $state['consultationSettings']['defaultDeadlineDays']);
		$this->assertSame(0.5, $state['consultationSettings']['bottleneckThreshold']);
		$this->assertTrue($state['mandaatSettings']['autoFinalizeApproved']);
		$this->assertSame('tpl-1', $state['publicationSettings']['template']);
	}

	public function testTheFixedListsAndPackageTabsAreProvided(): void {
		$state = $this->provided([]);

		$this->assertSame(TenantConfigurationService::ALLOWED_TIMEZONES, $state['allowedTimezones']);
		$this->assertSame([['id' => 'wmo']], $state['packageAdminTabs']);
		$this->assertSame((new UrgencyProfile())->toArray(), $state['queueUrgencySettings']);
	}
}
