<?php

/**
 * The supplier portal's e-mail notifications are declared the way OpenRegister reads them.
 *
 * Dossiq contributes its supplier surface to Portaliq and sends no mail of its
 * own: each supplier schema declares an `x-openregister-notifications` rule on
 * the `email` channel whose recipient is `{kind: email, field:
 * supplierRef.contactEmail}`. OpenRegister follows `supplierRef` to the
 * supplier and mails its contact address (REQ-ERO-007). Nothing checks this
 * register file against OpenRegister's validator until it is imported on a
 * live instance, so these tests pin the parts the validator refuses on and
 * the parts it would accept while never sending a mail: an address path whose
 * reference has no `$ref`, a supplier without the address property, a rule
 * the portal contribution names but the register does not declare.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-30-portal-contribution/tasks.md#T3
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Portal\PortalContributionProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SupplierPortalNotificationsTest extends TestCase {
	/**
	 * The address path every supplier rule mails.
	 */
	private const ADDRESS_PATH = 'supplierRef.contactEmail';

	/**
	 * The register's schemas, keyed by slug.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $schemas;

	protected function setUp(): void {
		$path = __DIR__ . '/../../../lib/Settings/dossiq_register.json';
		$register = json_decode((string)file_get_contents($path), true);
		$this->assertIsArray($register, 'The register file must be valid JSON.');
		$this->schemas = $register['components']['schemas'];
	}//end setUp()

	/**
	 * Each supplier schema and the rule it declares.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}> Schema slug, rule name, trigger type.
	 */
	public static function supplierRules(): array {
		return [
			'new message to the supplier' => ['supplierMessage', 'supplierMessageReceived', 'created'],
			'tender outcome' => ['supplierTender', 'tenderPublished', 'updated'],
			'contract expiring' => ['supplierContract', 'contractExpiring', 'scheduled'],
			'invoice due' => ['caseSupplierInvoice', 'invoiceDue', 'scheduled'],
		];
	}//end supplierRules()

	/**
	 * Every supplier rule mails the supplier's contact address, in both languages.
	 *
	 * @param string $slug    The schema slug.
	 * @param string $name    The rule name.
	 * @param string $trigger The trigger type.
	 *
	 * @return void
	 */
	#[DataProvider('supplierRules')]
	public function testTheRuleMailsTheSupplierContactAddress(string $slug, string $name, string $trigger): void {
		$rule = ($this->schemas[$slug]['x-openregister-notifications'][$name] ?? null);
		$this->assertIsArray($rule, "$slug must declare the $name notification.");

		$this->assertSame($trigger, $rule['trigger']['type']);
		$this->assertTrue($rule['enabled']);
		$this->assertContains('email', $rule['channels'], 'An email recipient needs the email channel.');
		$this->assertSame([['kind' => 'email', 'field' => self::ADDRESS_PATH]], $rule['recipients']);

		foreach (['subject', 'message'] as $text) {
			foreach (['nl', 'en'] as $locale) {
				$this->assertNotSame('', trim((string)($rule[$text][$locale] ?? '')), "$name needs a $locale $text.");
			}
		}
	}//end testTheRuleMailsTheSupplierContactAddress()

	/**
	 * The address path's reference names the supplier schema, so OpenRegister can check the hop.
	 *
	 * A reference property without `$ref` is refused at save
	 * (`notification-recipient-email-reference-has-no-ref`), and one aimed at
	 * another schema would read no address.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @return void
	 */
	#[DataProvider('supplierRules')]
	public function testTheAddressPathFollowsAReferenceToTheSupplier(string $slug): void {
		[$reference] = explode('.', self::ADDRESS_PATH);
		$property = ($this->schemas[$slug]['properties'][$reference] ?? null);

		$this->assertIsArray($property, "$slug must declare $reference.");
		$this->assertSame('supplier', $property['$ref']);
		$this->assertContains($reference, $this->schemas[$slug]['required'], 'A message without a supplier mails nobody.');
	}//end testTheAddressPathFollowsAReferenceToTheSupplier()

	/**
	 * The supplier carries the address the rules read.
	 *
	 * @return void
	 */
	public function testTheSupplierDeclaresItsContactAddress(): void {
		[, $field] = explode('.', self::ADDRESS_PATH);
		$property = ($this->schemas['supplier']['properties'][$field] ?? null);

		$this->assertIsArray($property, 'The supplier must declare the address the notifications mail.');
		$this->assertSame('string', $property['type']);
		$this->assertSame('email', $property['format']);
	}//end testTheSupplierDeclaresItsContactAddress()

	/**
	 * Only messages the municipality sends are mailed; the supplier's own messages are not echoed back.
	 *
	 * @return void
	 */
	public function testOnlyOutboundMessagesAreMailed(): void {
		$filter = $this->schemas['supplierMessage']['x-openregister-notifications']['supplierMessageReceived']['trigger']['filter'];

		$this->assertSame(['field' => 'direction', 'operator' => 'equals', 'value' => 'outbound'], $filter);
		$this->assertContains('outbound', $this->schemas['supplierMessage']['properties']['direction']['enum']);
	}//end testOnlyOutboundMessagesAreMailed()

	/**
	 * A paid or rejected invoice gets no due-date reminder.
	 *
	 * @return void
	 */
	public function testAnInvoiceThatNeedsNoPaymentIsNotRemindedOf(): void {
		$filter = $this->schemas['caseSupplierInvoice']['x-openregister-notifications']['invoiceDue']['trigger']['filter'];
		$statuses = $this->schemas['caseSupplierInvoice']['properties']['status']['enum'];

		$this->assertSame('notIn', $filter['status']['operator']);
		foreach ($filter['status']['values'] as $status) {
			$this->assertContains($status, $statuses, "$status is not an invoice status.");
		}

		$this->assertSame(['paid', 'rejected'], $filter['status']['values']);
		$this->assertSame(['operator' => 'withinNext', 'value' => 'P7D'], $filter['dueDate']);
	}//end testAnInvoiceThatNeedsNoPaymentIsNotRemindedOf()

	/**
	 * A contract is announced in the 90 days before its end date.
	 *
	 * @return void
	 */
	public function testAContractIsAnnouncedNinetyDaysBeforeItEnds(): void {
		$trigger = $this->schemas['supplierContract']['x-openregister-notifications']['contractExpiring']['trigger'];

		$this->assertSame(['endDate' => ['operator' => 'withinNext', 'value' => 'P90D']], $trigger['filter']);
		$this->assertGreaterThanOrEqual(60, $trigger['intervalSec']);
	}//end testAContractIsAnnouncedNinetyDaysBeforeItEnds()

	/**
	 * Every notification the portal contribution names is declared in the register.
	 *
	 * @return void
	 */
	public function testEveryNotificationThePortalNamesIsDeclared(): void {
		$declared = [];
		foreach ($this->schemas as $schema) {
			if (is_array($schema) === true) {
				$declared = array_merge($declared, array_keys($schema['x-openregister-notifications'] ?? []));
			}
		}

		$named = (new PortalContributionProvider())->getContribution(['audience' => 'supplier'])['notifications'];
		$this->assertNotEmpty($named);
		foreach ($named as $name) {
			$this->assertContains($name, $declared, "The portal names $name but no schema declares it.");
		}
	}//end testEveryNotificationThePortalNamesIsDeclared()
}//end class
