<?php

/**
 * Dossiq on Mail's page: offer dossiq's own New case dialog to OpenRegister's Mail panel.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/friendly-case-create-form/spec.md#requirement-req-fcf-011-the-same-new-case-dialog-from-a-mail
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Service\Support\PageAssets;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IL10N;
use Override;

/**
 * Loads the small script that offers dossiq's New case dialog on Mail's page.
 *
 * OpenRegister's Mail panel opens an app's own create dialog for a schema when
 * the app offers one (window.OCA.OpenRegister.mailCreateDialogs). The script
 * only registers; the dialog's code loads when the person presses
 * "+ New case from this mail", and with it dossiq's translations, so the
 * dialog reads in the person's language. The page carries only the case
 * section's title, translated here: dossiq's whole catalogue (1.4 MB in
 * Dutch) stays off every Mail page.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/friendly-case-create-form/spec.md#requirement-req-fcf-011-the-same-new-case-dialog-from-a-mail
 */
class MailCreateDialogListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param IInitialState|null $initialState Carries the case section's title to the page.
	 * @param IL10N|null         $l10n         dossiq's translations, for that title.
	 *
	 * @spec openspec/changes/dashboard-widgets-translations-on-demand/specs/dashboard-widgets-on-demand/spec.md
	 */
	public function __construct(
		private readonly ?IInitialState $initialState=null,
		private readonly ?IL10N $l10n=null,
	) {
	}//end __construct()

	/**
	 * Add the script to Mail's logged-in page.
	 *
	 * Guarded on the server's script pipeline: `Util::addScript` (through `PageAssets`) reaches into
	 * `OC\AppScriptDependency`, which a unit test process does not autoload.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/friendly-case-create-form/spec.md#requirement-req-fcf-011-the-same-new-case-dialog-from-a-mail
	 * @spec openspec/changes/dashboard-widgets-translations-on-demand/specs/dashboard-widgets-on-demand/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($this->rendersMailForASignedInUser(event: $event) === false) {
			return;
		}

		// The panel titles the case section with it before anything loads the catalogue.
		$this->initialState?->provideInitialState(key: 'mailCaseTitle', data: $this->l10n?->t('Case') ?? 'Case');
		if (class_exists('OC\\AppScriptDependency') === false) {
			return;
		}

		// The "l10n" in the file name keeps core from adding dossiq's catalogue
		// (Util::addScript skips a file named so); the dialog loads it when it opens.
		$assets = new PageAssets();
		$assets->addScript(application: AppIdentity::APP_ID, file: AppIdentity::APP_ID.'-mail-create-dialog-l10nOnDemand');
	}//end handle()

	/**
	 * Whether the event renders Mail's page for a signed-in user.
	 *
	 * @param Event $event The event.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/friendly-case-create-form/spec.md#requirement-req-fcf-011-the-same-new-case-dialog-from-a-mail
	 */
	public function rendersMailForASignedInUser(Event $event): bool {
		return $event instanceof BeforeTemplateRenderedEvent
			&& $event->isLoggedIn() === true
			&& $event->getResponse()->getApp() === 'mail';
	}//end rendersMailForASignedInUser()
}//end class
