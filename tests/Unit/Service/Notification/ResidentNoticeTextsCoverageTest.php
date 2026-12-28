<?php

/**
 * ResidentNoticeTexts preview fallback tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Notification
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
 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Notification;

use InvalidArgumentException;
use OCA\Dossiq\Service\Notification\ResidentNoticeTexts;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\NoticeTemplates;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A preview without a case number shows the example number; an unknown notice is refused.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Notification\ResidentNoticeTexts::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\NoticeTemplates::class)]
class ResidentNoticeTextsCoverageTest extends TestCase {

	/**
	 * The texts over an unconfigured register.
	 *
	 * @return ResidentNoticeTexts
	 */
	private function texts(): ResidentNoticeTexts {
		return new ResidentNoticeTexts(
			settings: $this->createMock(originalClassName: SettingsService::class),
			templates: new NoticeTemplates()
		);
	}//end texts()

	/**
	 * A blank case number previews as the example number.
	 *
	 * @return void
	 */
	public function testABlankCaseNumberPreviewsTheExample(): void {
		$preview = $this->texts()->preview(key: 'ontvangstbevestiging', subject: 'Zaak {reference}', body: '{status}', caseNumber: '   ');

		$this->assertSame(expected: ['subject' => 'Zaak 2026-0110', 'body' => 'In behandeling'], actual: $preview);
	}//end testABlankCaseNumberPreviewsTheExample()

	/**
	 * A notice the card does not list is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownNoticeIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Unknown notice: nope');

		$this->texts()->preview(key: 'nope', subject: '', body: '', caseNumber: '');
	}//end testAnUnknownNoticeIsRefused()
}//end class
