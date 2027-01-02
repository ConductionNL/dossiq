<?php

/**
 * The notice a caller hands to RequesterNoticeSender.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Notification;

use OCA\Dossiq\Service\Notification\RequesterNotice;
use PHPUnit\Framework\TestCase;

/**
 * Template, rendered text and moment are required; the options default to none.
 *
 * @covers \OCA\Dossiq\Service\Notification\RequesterNotice
 */
final class RequesterNoticeTest extends TestCase {

	/**
	 * Without options the notice carries an empty options array.
	 *
	 * @return void
	 */
	public function testTheOptionsDefaultToNone(): void {
		$notice = new RequesterNotice(template: 'ontvangstbevestiging', rendered: ['subject' => 'S', 'body' => 'B'], moment: 'acknowledgement');

		self::assertSame(expected: 'ontvangstbevestiging', actual: $notice->template);
		self::assertSame(expected: ['subject' => 'S', 'body' => 'B'], actual: $notice->rendered);
		self::assertSame(expected: 'acknowledgement', actual: $notice->moment);
		self::assertSame(expected: [], actual: $notice->options);
	}//end testTheOptionsDefaultToNone()

	/**
	 * The options given are carried as given.
	 *
	 * @return void
	 */
	public function testTheOptionsAreCarried(): void {
		$options = ['instanceId' => 'case-1', 'dedupeKey' => 'archived:case-1', 'channels' => ['email']];
		$notice  = new RequesterNotice(template: 't', rendered: ['subject' => 'S', 'body' => 'B'], moment: 'stage', options: $options);

		self::assertSame(expected: $options, actual: $notice->options);
	}//end testTheOptionsAreCarried()
}//end class
