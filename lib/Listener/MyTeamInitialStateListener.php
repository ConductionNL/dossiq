<?php

/**
 * Dossiq: hand the page the reader's teams, so `@myTeam` resolves without a request.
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

use OCA\Dossiq\Kernel\Contracts\PrimaryTeamServiceInterface;
use OCA\Dossiq\Listener\Support\ProvidesOnOwnPage;
use OCA\Dossiq\Service\Team\TeamQueueGroupIds;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use Override;
use Throwable;

/**
 * Provides the `me_team` initial state when dossiq's own page renders.
 *
 * The same answer as GET /api/me/team. The lists that open on `@myTeam` (and
 * every list whose default filters wait for the team) start their first read
 * with the page instead of after that request in the boot burst. When the
 * organisation roles cannot be read nothing is provided, and
 * `src/services/myTeamSource.js` asks the endpoint as before.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/my-team/spec.md#requirement-the-team-queue-opens-on-the-readers-team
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
	 * @param IInitialState               $initialState The initial state.
	 * @param PrimaryTeamServiceInterface $teams        Reads the teams from the organisation roles.
	 * @param IUserSession                $userSession  The user session.
	 */
	public function __construct(
		private readonly IInitialState $initialState,
		private readonly PrimaryTeamServiceInterface $teams,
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
	 * @spec openspec/specs/my-team/spec.md#requirement-the-team-queue-opens-on-the-readers-team
	 */
	#[Override]
	public function handle(Event $event): void {
		$this->provideOnOwnPage(
			event: $event,
			provide: function (): void {
				$state = $this->teamState();
				if ($state !== null) {
					$this->initialState->provideInitialState(self::STATE_KEY, $state);
				}
			}
		);
	}//end handle()

	/**
	 * The reader's teams in the shape of GET /api/me/team, or null when there is
	 * no reader or the organisation roles cannot be read.
	 *
	 * @return array{groupId: string|null, name: string|null, groupIds: array<int, string>, names: array<int, string>}|null
	 *
	 * @spec openspec/specs/my-team/spec.md#requirement-the-current-users-primary-team-is-read-from-the-organisation-roles
	 */
	private function teamState(): ?array {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		try {
			$teams = $this->teams->teamsOf(user: $user);
		} catch (Throwable) {
			return null;
		}

		$primary = ($teams[0] ?? null);
		return [
			'groupId'  => $primary['groupId'] ?? null,
			'name'     => $primary['name'] ?? null,
			// The same group list as MyTeamController::show(), sub-team groups included.
			'groupIds' => (new TeamQueueGroupIds())->groupIdsOf(teams: $teams),
			'names'    => array_column($teams, 'name'),
		];
	}//end teamState()
}//end class
