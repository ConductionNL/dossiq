<?php

/**
 * Nextcloud Forms AbstractFormEvent test stub.
 *
 * Mirrors the Forms app's contract verbatim (constructor parameter names AND
 * order, and every public method) so dossiq's FormSubmittedListener
 * registration can be exercised without the Forms app installed. The real
 * class ships in nextcloud/forms (`lib/Events/AbstractFormEvent.php`), read at `main`
 * 7f20296 on 2026-12-15; this stub is loaded by tests/bootstrap.php only when
 * the real class is absent. OCA\Forms\Db\Form and Submission are named in
 * signatures only and are not stubbed: nothing here constructs them.
 *
 * @category Tests
 * @package  OCA\Forms\Events
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Forms\Events;

use OCA\Forms\Db\Form;
use OCP\EventDispatcher\Event;

/**
 * The base of every Forms event: it carries the form.
 */
abstract class AbstractFormEvent extends Event {
	/**
	 * Constructor.
	 *
	 * @param Form $form The form the event is about.
	 */
	public function __construct(
		protected Form $form,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * The form the event is about.
	 *
	 * @return Form The form.
	 */
	public function getForm(): Form {
		return $this->form;
	}//end getForm()

	/**
	 * The payload a webhook receives.
	 *
	 * @return array<string, mixed> The form as read().
	 */
	public function getWebhookSerializable(): array {
		return $this->form->read();
	}//end getWebhookSerializable()
}//end class
