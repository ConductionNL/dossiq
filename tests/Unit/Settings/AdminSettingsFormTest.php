<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Settings
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\CaseDefinition\PackageAdminTabs;
use OCA\Dossiq\Service\Queue\QueueUrgencySettings;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Settings\AdminSettings;
use OCA\Dossiq\Service\TenantConfigurationService;
use OCA\Dossiq\Settings\AdminTabState;
use OCA\Dossiq\Settings\AdminSettingsReads;
use OCP\App\IAppManager;
use OCP\AppFramework\Services\IInitialState;
use OCP\ServerVersion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The admin form seeds every tab's initial state from what is stored, with the
 * tab's own defaults for what is not, and registers as a delegated setting.
 *
 *
 * @spec openspec/specs/admin-settings/spec.md
 */
#[CoversClass(\OCA\Dossiq\Settings\AdminSettings::class)]
#[CoversClass(\OCA\Dossiq\Settings\AdminTabState::class)]
#[UsesClass(\OCA\Dossiq\Settings\AdminSettingsReads::class)]
#[UsesClass(\OCA\Dossiq\Prerequisites::class)]
#[UsesClass(\OCA\Dossiq\Settings\DependencyApps::class)]
#[UsesClass(\OCA\Dossiq\Support\FleetAppId::class)]
#[UsesClass(\OCA\Dossiq\Service\Queue\QueueUrgencySettings::class)]
#[UsesClass(\OCA\Dossiq\Service\Queue\UrgencyProfile::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\MenuStructure::class)]
#[UsesClass(\OCA\Dossiq\Service\Access\RoleActs::class)]
class AdminSettingsFormTest extends TestCase {

	/**
	 * The initial state the form provided, by key.
	 *
	 * @var array<string, mixed>
	 */
	private array $provided = [];

	/**
	 * Render the form over these stored config values.
	 *
	 * @param array<string, string>   $stored The stored values, by key.
	 * @param AdminSettingsReads|null $reads  The page's settings reads.
	 *
	 * @return \OCP\AppFramework\Http\TemplateResponse
	 */
	private function render(array $stored, ?AdminSettingsReads $reads=null): \OCP\AppFramework\Http\TemplateResponse {
		$initialState = $this->createMock(IInitialState::class);
		$initialState->method('provideInitialState')->willReturnCallback(
			function (string $key, mixed $data): void {
				$this->provided[$key] = $data;
			}
		);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppVersion')->with('dossiq')->willReturn('1.4.2');

		$settingsService = $this->createMock(SettingsService::class);
		$settingsService->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ($stored[$key] ?? $default)
		);

		return $this->form(appManager: $appManager, initialState: $initialState, settingsService: $settingsService, reads: $reads)->getForm();
	}//end render()

	/**
	 * The form over these collaborators.
	 *
	 * @param IAppManager     $appManager      The app manager.
	 * @param IInitialState   $initialState    The initial state.
	 * @param SettingsService $settingsService The settings.
	 * @param AdminSettingsReads|null $reads   The page's settings reads.
	 *
	 * @return AdminSettings
	 */
	private function form(
		IAppManager $appManager,
		IInitialState $initialState,
		SettingsService $settingsService,
		?AdminSettingsReads $reads=null
	): AdminSettings {
		$serverVersion = (new \ReflectionClass(ServerVersion::class))->newInstanceWithoutConstructor();
		\Closure::bind(
			function (): void {
				$this->version = [34, 0, 0];
			},
			$serverVersion,
			ServerVersion::class
		)();

		return new AdminSettings(
			appManager: $appManager,
			initialState: $initialState,
			serverVersion: $serverVersion,
			tabState: new AdminTabState(
				settingsService: $settingsService,
				queueUrgency: new QueueUrgencySettings(settings: $settingsService),
				packageTabs: $this->packageTabs(),
			),
			reads: $reads,
		);
	}//end form()

	/**
	 * The installed package tabs the form reads: one package with a tab.
	 *
	 * @return PackageAdminTabs
	 */
	private function packageTabs(): PackageAdminTabs {
		$tabs = $this->createMock(PackageAdminTabs::class);
		$tabs->method('installed')->willReturn(
			[['id' => 'vth', 'version' => '1.4.0', 'title' => 'VTH', 'lists' => ['caseTypes' => [['id' => 'ct-1', 'title' => 'Sloopmelding', 'status' => '']]]]]
		);

		return $tabs;
	}//end packageTabs()

	/**
	 * The form renders the admin template and provides every tab's state.
	 *
	 * @return void
	 */
	public function testTheFormRendersTheAdminTemplateWithEveryState(): void {
		$response = $this->render(stored: []);

		self::assertSame('settings/admin', $response->getTemplateName());
		self::assertSame('dossiq', $response->getApp());
		self::assertSame('1.4.2', $this->provided['version']);
		foreach (['prerequisites', 'ownerApps', 'dependencyApps', 'publicationSettings', 'consultationSettings', 'mandaatSettings', 'queueUrgencySettings', 'menu_structure', 'packageAdminTabs', 'roleActs', 'allowedTimezones'] as $key) {
			self::assertArrayHasKey($key, $this->provided, $key);
		}

		self::assertSame(TenantConfigurationService::ALLOWED_TIMEZONES, $this->provided['allowedTimezones']);

		self::assertSame(['export-ai-audit-log'], array_column($this->provided['roleActs'], 'acts', 'group')['auditors']);
		self::assertSame(['vth'], array_column($this->provided['packageAdminTabs'], 'id'));
		self::assertSame('VTH', $this->provided['packageAdminTabs'][0]['title']);

		self::assertSame(
			['Openregister', 'Integriq', 'Filinq', 'Pipelinq', 'Portaliq', 'Humaniq'],
			array_column($this->provided['dependencyApps'], 'name')
		);
	}//end testTheFormRendersTheAdminTemplateWithEveryState()

	/**
	 * The form hands the page the answers of its settings reads, so the page
	 * seeds its sections instead of sending them (admin-settings-tabs 2.3);
	 * without the reads it provides none.
	 *
	 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
	 *
	 * @return void
	 */
	public function testTheFormProvidesTheAnswersOfThePagesSettingsReads(): void {
		$answers = ['/apps/dossiq/api/settings' => ['config' => ['register' => 'dossiq']]];
		$reads   = $this->createMock(originalClassName: AdminSettingsReads::class);
		$reads->method('answers')->willReturn($answers);

		$this->render(stored: [], reads: $reads);
		self::assertSame(expected: $answers, actual: $this->provided['settingsReads']);

		$this->provided = [];
		$this->render(stored: []);
		self::assertArrayNotHasKey(key: 'settingsReads', array: $this->provided);
	}//end testTheFormProvidesTheAnswersOfThePagesSettingsReads()

	/**
	 * A fresh instance gets the tabs' own defaults.
	 *
	 * @return void
	 */
	public function testAFreshInstanceGetsTheDefaults(): void {
		$this->render(stored: []);

		self::assertSame(['template' => '', 'dateRule' => ''], $this->provided['publicationSettings']);
		self::assertSame(
			['defaultDeadlineDays' => 28, 'warningOffsetDays' => 5, 'externalResponseUrl' => '', 'bottleneckThreshold' => 0.2, 'writable' => true],
			$this->provided['consultationSettings']
		);
		self::assertSame(
			['decideskConnection' => 'decidesk-default', 'defaultExtensionDays' => 14, 'autoFinalizeApproved' => false, 'writable' => true],
			$this->provided['mandaatSettings']
		);
	}//end testAFreshInstanceGetsTheDefaults()

	/**
	 * Stored values are read and typed for the tabs.
	 *
	 * @return void
	 */
	public function testStoredValuesAreReadAndTyped(): void {
		$this->render(
			stored: [
				'publication_template' => 'tpl-1',
				'publication_date_rule' => 'decision+14',
				'consultation_default_deadline_days' => '42',
				'consultation_warning_offset_days' => '3',
				'consultation_external_response_url' => 'https://advies.test/antwoord',
				'consultation_bottleneck_threshold' => '0.35',
				'mandaat_decidesk_connection' => 'decidesk-raad',
				'mandaat_default_extension_days' => '21',
				'mandaat_auto_finalize_approved' => '1',
			]
		);

		self::assertSame(['template' => 'tpl-1', 'dateRule' => 'decision+14'], $this->provided['publicationSettings']);
		self::assertSame(
			['defaultDeadlineDays' => 42, 'warningOffsetDays' => 3, 'externalResponseUrl' => 'https://advies.test/antwoord', 'bottleneckThreshold' => 0.35, 'writable' => true],
			$this->provided['consultationSettings']
		);
		self::assertSame(
			['decideskConnection' => 'decidesk-raad', 'defaultExtensionDays' => 21, 'autoFinalizeApproved' => true, 'writable' => true],
			$this->provided['mandaatSettings']
		);
	}//end testStoredValuesAreReadAndTyped()

	/**
	 * Auto-finalising is on only for the stored value 1.
	 *
	 * @return void
	 */
	public function testAutoFinaliseIsOnOnlyForOne(): void {
		$this->render(stored: ['mandaat_auto_finalize_approved' => 'true']);

		self::assertFalse($this->provided['mandaatSettings']['autoFinalizeApproved']);
	}//end testAutoFinaliseIsOnOnlyForOne()

	/**
	 * The form registers in the dossiq section, first, delegating the Mail
	 * tab's shared mailbox keys.
	 *
	 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-admin-page-is-one-delegated-settings-panel
	 *
	 * @return void
	 */
	public function testTheDelegatedSettingRegistration(): void {
		$form = $this->form(
			appManager: $this->createMock(IAppManager::class),
			initialState: $this->createMock(IInitialState::class),
			settingsService: $this->createMock(SettingsService::class),
		);

		self::assertSame('dossiq', $form->getSection());
		self::assertSame(10, $form->getPriority());
		self::assertNull($form->getName());
		$keys = $form->getAuthorizedAppConfig()['dossiq'] ?? [];
		self::assertContains(needle: 'email_mail_account_id', haystack: $keys);
		self::assertContains(needle: 'email_imap_folder', haystack: $keys);
		self::assertSame(expected: ['dossiq'], actual: array_keys(array: $form->getAuthorizedAppConfig()));
	}//end testTheDelegatedSettingRegistration()

	/**
	 * info.xml registers the admin page as the one admin panel: the empty
	 * EmailSettings panel is gone.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-admin-page-is-one-delegated-settings-panel
	 */
	public function testInfoXmlRegistersOneAdminPanel(): void {
		$xml = simplexml_load_file(filename: dirname(path: __DIR__, levels: 3).'/appinfo/info.xml');
		self::assertNotFalse(condition: $xml);

		$panels = array_map(callback: 'strval', array: iterator_to_array(iterator: $xml->settings->admin, preserve_keys: false));
		self::assertSame(expected: ['OCA\\Dossiq\\Settings\\AdminSettings'], actual: $panels);
		self::assertFalse(condition: class_exists(class: 'OCA\\Dossiq\\Settings\\EmailSettings'));
	}//end testInfoXmlRegistersOneAdminPanel()
}//end class
