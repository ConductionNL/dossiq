<?php

/**
 * The mandate escalation notices are declared rules on the escalation schema.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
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
 * @spec openspec/specs/mandaat-matrix/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads the mandate matrix fragment's escalation notices.
 *
 * @spec openspec/specs/mandaat-matrix/spec.md
 */
class MandateEscalationNoticesDeclaredTest extends TestCase {

	/**
	 * The escalation schema of the mandate matrix fragment.
	 *
	 * @return array<string, mixed>
	 */
	private function escalation(): array {
		$path = dirname(__DIR__, 3).'/lib/Settings/register.d/61-mandaat-matrix.json';
		$data = json_decode((string)file_get_contents($path), true);

		return $data['components']['schemas']['mandateEscalation'];
	}//end escalation()

	/**
	 * An escalation tells the employee who raised it whether the mandate holder approved or
	 * rejected it, each as a declared notification rule; a rejection carries its reason.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-approval-and-rejection
	 */
	public function testTheEscalationNoticesAreDeclared(): void {
		$escalation = $this->escalation();
		$rules      = $escalation['x-openregister-notifications'];

		self::assertSame(['mandateEscalationApproved', 'mandateEscalationRejected'], array_keys($rules));

		foreach (['mandateEscalationApproved' => 'approved', 'mandateEscalationRejected' => 'rejected'] as $key => $status) {
			self::assertSame(
				['type' => 'updated', 'condition' => ['field' => 'status', 'operator' => 'equals', 'value' => $status, 'from' => 'open']],
				$rules[$key]['trigger']
			);
			self::assertSame([['kind' => 'field', 'field' => 'initiatorId']], $rules[$key]['recipients']);
			self::assertContains($status, $escalation['properties']['status']['enum'], 'the condition names a status the schema has');
		}

		self::assertStringContainsString('{{rejectedReason}}', $rules['mandateEscalationRejected']['message']['nl']);
		self::assertStringContainsString('{{rejectedReason}}', $rules['mandateEscalationRejected']['message']['en']);

		self::assertArrayHasKey('previousTargetUserId', $escalation['properties']);

		foreach ($rules as $rule) {
			self::assertSame(['nc-notification'], $rule['channels']);
			self::assertSame(['nl', 'en'], array_keys($rule['subject']));
			self::assertSame(['nl', 'en'], array_keys($rule['message']));
		}
	}//end testTheEscalationNoticesAreDeclared()
}//end class
