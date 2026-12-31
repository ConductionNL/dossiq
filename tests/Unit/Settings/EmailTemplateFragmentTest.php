<?php

/**
 * Email Template Register Fragment + Settings Unit Tests
 *
 * Verifies that the register.d/35-email-templates.json fragment appends its
 * three Dutch seed objects onto the dossiq monolith via the ADR-037
 * deep-merge loader, that the emailTemplate schema is the only new email
 * schema (no emailMessage/emailThread), and that AdminSettings scopes the
 * shared-mailbox config keys for delegated admins without leaking the
 * sensitive password key.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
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

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\AppInfo\Application;
use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use OCA\Dossiq\Settings\AdminSettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Integration-style unit tests for the case-email-integration seeds + settings.
 *
 *
 *
 * @spec openspec/changes/case-email-integration/tasks.md#T03
 * @spec openspec/changes/case-email-integration/tasks.md#T10
 */
#[CoversClass(\OCA\Dossiq\Service\SettingsService::class)]
#[CoversClass(\OCA\Dossiq\Settings\AdminSettings::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\RegisterFragmentMerger::class)]
class EmailTemplateFragmentTest extends TestCase {

	/**
	 * The three Dutch default template seed slugs.
	 *
	 * @var array<int, string>
	 */
	private const SEED_SLUGS = [
		'email-template-ontvangstbevestiging',
		'email-template-informatieverzoek',
		'email-template-besluit',
	];

	/**
	 * @var array<string, mixed>
	 */
	private array $merged;

	/**
	 * Load the monolith and merge the real register.d fragments.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$base = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/dossiq_register.json'),
			true
		);

		[$merged] = (new RegisterFragmentMerger())->merge(
			base: $base,
			fragmentDir: __DIR__ . '/../../../lib/Settings/register.d'
		);

		$this->merged = $merged;
	}//end setUp()

	/**
	 * The three Dutch default template seeds are appended to components.objects.
	 *
	 * @return void
	 */
	public function testSeedObjectsAppended(): void {
		$slugs = array_map(
			static function (array $object): string {
				return (string)($object['@self']['slug'] ?? '');
			},
			$this->merged['components']['objects']
		);

		foreach (self::SEED_SLUGS as $slug) {
			$this->assertContains($slug, $slugs, $slug . ' seed must be appended');
		}
	}//end testSeedObjectsAppended()

	/**
	 * Each seed targets the emailTemplate schema in the dossiq register, has
	 * a Dutch name, version 1, and is active.
	 *
	 * @return void
	 */
	public function testSeedObjectsAreWellFormed(): void {
		$names = [];
		foreach ($this->merged['components']['objects'] as $object) {
			$self = ($object['@self'] ?? []);
			if (($self['schema'] ?? '') !== 'emailTemplate') {
				continue;
			}

			$this->assertSame('dossiq', $self['register'] ?? null);
			$this->assertSame(1, $object['version'] ?? null);
			$this->assertTrue($object['isActive'] ?? false);
			$this->assertNotEmpty($object['subject'] ?? '');
			$this->assertNotEmpty($object['body'] ?? '');
			$names[] = (string)($object['name'] ?? '');
		}

		$this->assertContains('Ontvangstbevestiging', $names);
		$this->assertContains('Informatieverzoek', $names);
		$this->assertContains('Besluit', $names);
	}//end testSeedObjectsAreWellFormed()

	/**
	 * Each seed says what kind of mail it is. Without a category a template is a
	 * case update, which the opt-out may stop, so the shipped decision template
	 * would not reach an opted-out applicant, or anyone at all while integriq is
	 * absent (the opt-out check fails closed).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md#requirement-a-message-template-goes-out-on-its-moment
	 */
	public function testSeedObjectsDeclareTheirMessageCategory(): void {
		$expected = [
			'email-template-ontvangstbevestiging' => 'statutory',
			'email-template-informatieverzoek' => 'statutory',
			'email-template-besluit' => 'besluit',
		];
		$found = [];
		foreach ($this->merged['components']['objects'] as $object) {
			$slug = (string)($object['@self']['slug'] ?? '');
			if (isset($expected[$slug]) === true) {
				$found[$slug] = ($object['messageCategory'] ?? null);
			}
		}

		$this->assertSame(expected: $expected, actual: $found);
	}//end testSeedObjectsDeclareTheirMessageCategory()

	/**
	 * emailTemplate is the only new email schema — no parallel message store.
	 *
	 * @return void
	 */
	public function testNoParallelEmailSchemaInvented(): void {
		$schemas = $this->merged['components']['schemas'];
		$this->assertArrayHasKey('emailTemplate', $schemas);
		$this->assertArrayNotHasKey('emailMessage', $schemas);
		$this->assertArrayNotHasKey('emailThread', $schemas);
	}//end testNoParallelEmailSchemaInvented()

	/**
	 * The admin page delegates the intake config keys and no credential at all
	 * (the separate EmailSettings panel was folded into AdminSettings,
	 * openspec/changes/archive/2026-12-04-admin-settings-tabs).
	 *
	 * 🔴 THE ASSERTION GOT STRONGER, NOT WEAKER. It used to say the password
	 * was not DELEGATED, which left it stored and merely un-delegated. Nextcloud
	 * Mail holds the account now, so there is no host, no username and no
	 * password to delegate or to store, and all three are asserted absent.
	 *
	 * @return void
	 */
	public function testDelegatedSettingsScopeKeysCarryNoCredential(): void {
		$settings = (new \ReflectionClass(objectOrClass: AdminSettings::class))->newInstanceWithoutConstructor();

		$this->assertSame('dossiq', $settings->getSection());

		$authorized = $settings->getAuthorizedAppConfig();
		$this->assertArrayHasKey(Application::APP_ID, $authorized);

		$keys = $authorized[Application::APP_ID];
		$this->assertContains('email_mail_account_id', $keys);
		$this->assertContains('email_imap_folder', $keys);
		$this->assertContains('email_transport', $keys);
		$this->assertContains('email_poll_interval', $keys);
		$this->assertNotContains('email_imap_password', $keys, 'no mailbox password is stored any more');
		$this->assertNotContains('email_imap_username', $keys, 'no mailbox username is stored any more');
		$this->assertNotContains('email_imap_host', $keys, 'Nextcloud Mail holds the connection');
	}//end testDelegatedSettingsScopeKeysCarryNoCredential()
}//end class
