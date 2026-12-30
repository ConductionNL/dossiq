<?php

/**
 * The proxy-change package only uses values the register accepts: installing it
 * on a Nextcloud refused three of them (a datetime property type, a status role
 * and a colour) while the other tests passed.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec exclude package data integrity; no requirement covers the demo package
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Allowed property types, status roles and colours, as the register lists them.
 */
class ProxyChangePackageValuesTest extends TestCase {

	private const PROPERTY_TYPES = [
		'string', 'number', 'integer', 'boolean', 'array', 'object', 'null', 'file', 'geo', 'color', 'recurrence',
		'NcFile', 'NcMail', 'NcContact', 'NcNote', 'NcTodo', 'NcCalendarEvent', 'NcTalk', 'NcDeck', 'date', 'url',
		'email', 'enum', 'json',
	];

	private const STATUS_ROLES = ['intake', 'pending-info', 'in-progress', 'review', 'closed', 'stranded'];

	private const COLOURS = [
		'blue', 'blue-light', 'green', 'green-light', 'orange', 'orange-light', 'red', 'red-light', 'purple',
		'purple-light', 'teal', 'teal-light', 'grey', 'grey-light',
	];

	/**
	 * The package's case type file.
	 *
	 * @return array<string, mixed>
	 */
	private function package(): array {
		return json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/packages/proxy-change/case-type.json'), true, 512, JSON_THROW_ON_ERROR);
	}//end package()

	/**
	 * Every field has a property type the register knows.
	 *
	 * @return void
	 */
	public function testEveryFieldHasAPropertyTypeTheRegisterKnows(): void {
		foreach ($this->package()['propertyDefinitions'] as $field) {
			$this->assertContains($field['propertyType'], self::PROPERTY_TYPES, $field['name']);
		}
	}//end testEveryFieldHasAPropertyTypeTheRegisterKnows()

	/**
	 * Every status has a role and a colour the register knows, and only the last one is final.
	 *
	 * @return void
	 */
	public function testEveryStatusHasARoleAndColourTheRegisterKnows(): void {
		$statuses = $this->package()['statusTypes'];
		foreach ($statuses as $status) {
			$this->assertContains($status['role'], self::STATUS_ROLES, $status['name']['nl']);
			$this->assertContains($status['colour'], self::COLOURS, $status['name']['nl']);
		}

		$this->assertSame(['Afgerond'], array_column(array_column(array_filter($statuses, static fn (array $s): bool => $s['isFinal']), 'name'), 'nl'));
	}//end testEveryStatusHasARoleAndColourTheRegisterKnows()
}//end class
