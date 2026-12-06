<?php

/**
 * Declares the case `handle` verb in OpenRegister's permission catalogue.
 *
 * OpenRegister refuses to save an authorization block that names a verb no
 * app declares (PermissionCatalogue::assertGrantable). The case schema names
 * `handle` (lib/Settings/register.d/99-case-handle-and-posture.json), so
 * without this declaration the schema import keeps the old block and the
 * handling-team projection cannot write at all.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-05-case-access-declared-not-guarded/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;

/**
 * Answers OpenRegister's verb declaration round with `handle`.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-12-05-case-access-declared-not-guarded/tasks.md
 */
class CaseHandleVerbListener implements IEventListener {

	/**
	 * OpenRegister's declaration event, named so dossiq loads without OpenRegister.
	 *
	 * @var string
	 */
	public const EVENT = 'OCA\\OpenRegister\\Event\\PermissionsDeclaringEvent';

	/**
	 * OpenRegister's verb declaration, named so dossiq loads without OpenRegister.
	 *
	 * @var string
	 */
	public const VERB = 'OCA\\OpenRegister\\Event\\PermissionVerb';

	/**
	 * Declare `handle`, decided by the case schema's own rules.
	 *
	 * `rulesDecide` tells OpenRegister the block answers the verb, as it answers
	 * `update`; a declared verb without it is the app's to vote on, and dossiq
	 * holds no rule of its own. An OpenRegister without the flag gets no
	 * declaration rather than one that refuses everybody.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-case-access-declared-not-guarded/tasks.md
	 */
	#[Override]
	public function handle(Event $event): void {
		if (is_a($event, self::EVENT) === false
			|| method_exists($event, 'addVerb') === false
			|| class_exists(self::VERB) === false
			|| property_exists(self::VERB, 'rulesDecide') === false
		) {
			return;
		}

		$verb = self::VERB;
		$event->addVerb(
			declaration: new $verb(
				verb: CaseAccessQuestionInterface::HANDLE,
				app: AppIdentity::APP_ID,
				description: 'Act on a case as its handler: the gestures of the case page.',
				rulesDecide: true,
			)
		);
	}//end handle()
}//end class
