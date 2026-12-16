<?php

/**
 * Nextcloud Forms FormSubmittedEvent test stub.
 *
 * Mirrors the Forms app's contract verbatim (constructor parameter names AND
 * order, and every public method) so dossiq's FormSubmittedListener
 * registration can be exercised without the Forms app installed. The real
 * class ships in nextcloud/forms (`lib/Events/FormSubmittedEvent.php`), read at `main`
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
use OCA\Forms\Db\Submission;

/**
 * A submission was stored for a form.
 *
 * NOTE: the real class has no getSubmission(); the submission is reachable
 * only through getWebhookSerializable()['submission'] (Submission::read():
 * id, formId, userId, timestamp, no answers).
 */
class FormSubmittedEvent extends AbstractFormEvent {
	/**
	 * Constructor.
	 *
	 * @param Form       $form       The form submitted to.
	 * @param Submission $submission The stored submission.
	 */
	public function __construct(
		Form $form,
		private readonly Submission $submission,
	) {
		parent::__construct($form);
	}//end __construct()

	/**
	 * The payload a webhook receives.
	 *
	 * @return array<string, mixed> The form and the submission, each as read().
	 */
	#[\Override]
	public function getWebhookSerializable(): array {
		return [
			'form' => $this->form->read(),
			'submission' => $this->submission->read(),
		];
	}//end getWebhookSerializable()
}//end class
