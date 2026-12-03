<?php

/**
 * The conversation with the resident on a case, as the handler reads it.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Kernel\Contracts\CaseAccessGuardInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Portal\CaseResidentThread;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * REQ-PORTAL-RT-01: a resident's portal reply is listed on the case's Contact tab.
 *
 * @covers \OCA\Dossiq\Portal\CaseResidentThread
 */
class CaseResidentThreadTest extends TestCase {

	/**
	 * A resident's reply is in the thread as an inbound web-form message.
	 *
	 * @return void
	 */
	public function testAResidentsReplyIsAnInboundWebFormMessage(): void {
		$entries = CaseResidentThread::messagesNotLogged(
			messages: [[
				'id' => 'm-1',
				'caseId' => 'case-1',
				'direction' => 'citizen_to_handler',
				'senderRef' => 'subject-resident',
				'senderName' => 'Jan de Vries',
				'subject' => 'Re: uw aanvraag',
				'content' => 'Hierbij de tekening.',
				'attachments' => ['doc-1', 'doc-2'],
				'sentAt' => '2026-11-29T10:00:00+00:00',
			]],
			moments: []
		);

		$this->assertCount(expectedCount: 1, haystack: $entries);
		$this->assertSame(expected: 'inbound', actual: $entries[0]['direction']);
		$this->assertSame(expected: 'webformulier', actual: $entries[0]['notificationChannel']);
		$this->assertSame(expected: '2026-11-29T10:00:00+00:00', actual: $entries[0]['startTime']);
		$this->assertSame(expected: 'Hierbij de tekening.', actual: $entries[0]['message']);
		$this->assertSame(expected: 'Re: uw aanvraag', actual: $entries[0]['subject']);
		$this->assertSame(expected: 2, actual: $entries[0]['attachmentCount']);
		$this->assertSame(expected: 'Jan de Vries', actual: $entries[0]['callerIdentification']);
		$this->assertSame(expected: '', actual: $entries[0]['kccEmployeeId']);
	}//end testAResidentsReplyIsAnInboundWebFormMessage()

	/**
	 * A handler message logged as a contact moment at its own send time is shown once.
	 *
	 * @return void
	 */
	public function testAHandlerMessageLoggedAsAContactMomentIsShownOnce(): void {
		$entries = CaseResidentThread::messagesNotLogged(
			messages: [[
				'id' => 'm-2',
				'direction' => 'handler_to_citizen',
				'senderRef' => 'behandelaar',
				'content' => 'Wij hebben uw aanvraag ontvangen.',
				'sentAt' => '2026-11-29T09:00:00.000Z',
			]],
			moments: [[
				'id' => 'cm-1',
				'direction' => 'outbound',
				'notificationChannel' => 'webformulier',
				'startTime' => '2026-11-29T09:00:00+00:00',
			]]
		);

		$this->assertSame(expected: [], actual: $entries);
	}//end testAHandlerMessageLoggedAsAContactMomentIsShownOnce()

	/**
	 * A handler message nobody logged is in the thread as ours, by its sender.
	 *
	 * @return void
	 */
	public function testAHandlerMessageNotLoggedIsOutboundByItsSender(): void {
		$entries = CaseResidentThread::messagesNotLogged(
			messages: [[
				'id' => 'm-3',
				'direction' => 'handler_to_citizen',
				'senderRef' => 'behandelaar',
				'content' => 'Graag nog een tekening.',
				'sentAt' => '2026-11-29T11:00:00Z',
			]],
			moments: [[
				'direction' => 'outbound',
				'notificationChannel' => 'phone',
				'startTime' => '2026-11-29T11:00:00Z',
			]]
		);

		$this->assertCount(expectedCount: 1, haystack: $entries);
		$this->assertSame(expected: 'outbound', actual: $entries[0]['direction']);
		$this->assertSame(expected: 'behandelaar', actual: $entries[0]['kccEmployeeId']);
	}//end testAHandlerMessageNotLoggedIsOutboundByItsSender()

	/**
	 * Nobody gets a thread for a case they may not read, and nothing is read for them.
	 *
	 * @return void
	 */
	public function testACallerWhoMayNotReadTheCaseGetsNoThread(): void {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->expects($this->never())->method(constraint: 'getObjectService');

		$guard = $this->createMock(originalClassName: CaseAccessGuardInterface::class);
		$guard->expects($this->any())->method(constraint: 'hasCaseReadAccess')->willReturn(value: false);

		$session = $this->createMock(originalClassName: IUserSession::class);
		$reader = $this->createMock(originalClassName: IUser::class);
		$session->expects($this->any())->method(constraint: 'getUser')->willReturnOnConsecutiveCalls(null, $reader);

		$thread = new CaseResidentThread(settingsService: $settings, caseAccessGuard: $guard, userSession: $session, logger: new NullLogger());

		$this->assertNull(actual: $thread->forReader(caseId: 'case-1'));
		$this->assertNull(actual: $thread->forReader(caseId: 'case-1'));
	}//end testACallerWhoMayNotReadTheCaseGetsNoThread()
}//end class
