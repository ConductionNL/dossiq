<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\MailCreateDialogListener;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * Dossiq offers its New case dialog on Mail's page, for a signed-in user, and nowhere else.
 *
 * @covers \OCA\Dossiq\Listener\MailCreateDialogListener
 */
class MailCreateDialogListenerTest extends TestCase {

	/**
	 * A page render of an app, signed in or not.
	 *
	 * @param string $app      The app that renders.
	 * @param bool   $loggedIn Whether someone is signed in.
	 *
	 * @return BeforeTemplateRenderedEvent
	 */
	private function render(string $app, bool $loggedIn): BeforeTemplateRenderedEvent {
		return new BeforeTemplateRenderedEvent(loggedIn: $loggedIn, response: new TemplateResponse(appName: $app, templateName: 'main'));
	}//end render()

	/**
	 * Only Mail's page for a signed-in user gets the script.
	 *
	 * @return void
	 */
	public function testOnlyMailsPageForASignedInUser(): void {
		$listener = new MailCreateDialogListener();

		$this->assertTrue(condition: $listener->rendersMailForASignedInUser(event: $this->render(app: 'mail', loggedIn: true)));
		$this->assertFalse(condition: $listener->rendersMailForASignedInUser(event: $this->render(app: 'mail', loggedIn: false)));
		$this->assertFalse(condition: $listener->rendersMailForASignedInUser(event: $this->render(app: 'dossiq', loggedIn: true)));
		$this->assertFalse(condition: $listener->rendersMailForASignedInUser(event: new Event()));
	}//end testOnlyMailsPageForASignedInUser()

	/**
	 * Without the server's script pipeline the listener does nothing, and does not fail.
	 *
	 * @return void
	 */
	public function testItAddsNothingOutsideTheServer(): void {
		(new MailCreateDialogListener())->handle(event: $this->render(app: 'mail', loggedIn: true));
		$this->addToAssertionCount(count: 1);
	}//end testItAddsNothingOutsideTheServer()
	/**
	 * Mail's page carries the case section's title in the reader's language, and no other page does.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/dashboard-widgets-translations-on-demand/specs/dashboard-widgets-on-demand/spec.md
	 */
	public function testMailsPageCarriesTheTranslatedCaseTitle(): void {
		$state = $this->createMock(originalClassName: IInitialState::class);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static function (string $text): string {
				if ($text === 'Case') {
					return 'Zaak';
				}

				return $text;
			}
		);
		$state->expects($this->once())->method('provideInitialState')->with('mailCaseTitle', 'Zaak');

		$listener = new MailCreateDialogListener(initialState: $state, l10n: $l10n);
		$listener->handle(event: $this->render(app: 'mail', loggedIn: true));
		$listener->handle(event: $this->render(app: 'dossiq', loggedIn: true));
		$listener->handle(event: $this->render(app: 'mail', loggedIn: false));
	}//end testMailsPageCarriesTheTranslatedCaseTitle()

	/**
	 * The script's file name keeps core from adding dossiq's catalogue, and is the file webpack writes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/dashboard-widgets-translations-on-demand/specs/dashboard-widgets-on-demand/spec.md
	 */
	public function testTheScriptIsAddedWithoutTheCatalogue(): void {
		$php = (string)file_get_contents(dirname(__DIR__, 3).'/lib/Listener/MailCreateDialogListener.php');
		$this->assertStringContainsString(needle: "APP_ID.'-mail-create-dialog-l10nOnDemand'", haystack: $php);
		$this->assertStringNotContainsString(needle: 'addTranslations', haystack: $php);
		$this->assertStringContainsString(
			needle: "filename: appId + '-mail-create-dialog-l10nOnDemand.js'",
			haystack: (string)file_get_contents(dirname(__DIR__, 3).'/webpack.config.js')
		);
	}//end testTheScriptIsAddedWithoutTheCatalogue()
}//end class
