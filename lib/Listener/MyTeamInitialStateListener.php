<?php

/**
 * Dossiq: hand the page the reader's teams GET /api/me/team last answered, so `@myTeam` resolves without a request.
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
 * @spec openspec/specs/my-team/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Listener\Support\ProvidesOnOwnPage;
use OCA\Dossiq\Service\Team\CarriedTeams;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use Override;

/**
 * Provides the `me_team` initial state when dossiq's own page renders.
 *
 * The answer GET /api/me/team last gave this reader. The lists that open on
 * `@myTeam` start their first read with the page instead of after that
 * request. The page never reads the organisation roles itself: that is an
 * OpenRegister search, and the page must not wait on it while it renders.
 * When no answer is kept nothing is provided, and
 * `src/services/myTeamSource.js` asks the endpoint, which keeps its answer
 * for the next page.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/page-renders-without-openregister-reads/specs/my-team/spec.md#requirement-the-page-carries-the-teams-without-reading-openregister
 */
class MyTeamInitialStateListener implements IEventListener {

	use ProvidesOnOwnPage;

	/**
	 * The initial state key.
	 *
	 * @var string
	 */
	public const STATE_KEY = 'me_team';

	/**
	 * Constructor.
	 *
	 * @param IInitialState $initialState The initial state.
	 * @param CarriedTeams  $carried      The answer GET /api/me/team last gave.
	 * @param IUserSession  $userSession  The user session.
	 */
	public function __construct(
		private readonly IInitialState $initialState,
		private readonly CarriedTeams $carried,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Provide the state on dossiq's own pages.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/page-renders-without-openregister-reads/specs/my-team/spec.md#requirement-the-page-carries-the-teams-without-reading-openregister
	 */
	#[Override]
	public function handle(Event $event): void {
		$this->provideOnOwnPage(
			event: $event,
			provide: function (): void {
				$user = $this->userSession->getUser();
				if ($user === null) {
					return;
				}

				$state = $this->carried->recalled(userId: $user->getUID());
				if ($state !== null) {
					$this->initialState->provideInitialState(self::STATE_KEY, $state);
				}
			}
		);
	}//end handle()
}//end class
