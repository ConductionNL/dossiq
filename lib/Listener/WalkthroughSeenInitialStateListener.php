<?php

/**
 * Dossiq onboarding: tell the frontend whether the welcome tour is behind the user.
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
 * @spec openspec/specs/first-load-onboarding/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\WalkthroughCompletionInterface;
use OCA\Dossiq\Listener\Support\ProvidesOnOwnPage;
use OCA\Dossiq\Service\Onboarding\CarriedUserPreferences;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;

/**
 * Provides the `walkthrough_seen` initial state when dossiq's own page renders.
 *
 * With it, lazily, `walkthrough_preferences` (`{seen, progress}`): nextcloud-vue's
 * CnAppRoot reads that before it asks `GET /api/preferences/{key}` for the two
 * walkthrough preferences, so those two requests leave every page's boot
 * burst (filinq#2644, learniq#3047).
 *
 * And, lazily, `user_preferences` (CarriedUserPreferences): the library
 * answers its other preference reads from it (the menu's saved views, a
 * list's columns and manual order, a page's chosen view), so those requests
 * leave the burst too. Provided here rather than by a listener of its own,
 * which would repeat this one line for line.
 *
 * The frontend (src/App.vue) reads it to hold the support note back until the welcome tour
 * is finished or skipped, so a new user meets the tour first (N-7). A
 * listener rather than a line in the page controller, for the reason
 * DisclosureReportsInitialStateListener gives: that controller sits on the coupling
 * ceiling.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/first-load-onboarding/spec.md
 */
class WalkthroughSeenInitialStateListener implements IEventListener {

	use ProvidesOnOwnPage;

	/**
	 * Constructor.
	 *
	 * @param IInitialState         $initialState The initial state of the page.
	 * @param WalkthroughCompletionInterface $completion   Whether the caller has seen the tour.
 * @param CarriedUserPreferences|null   $carriedPreferences The reader's stored preferences, as the library reads them.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IInitialState $initialState,
		private readonly WalkthroughCompletionInterface $completion,
		private readonly ?CarriedUserPreferences $carriedPreferences=null,
	) {
	}//end __construct()

	/**
	 * Provide the answer on dossiq's own logged-in page only.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/first-load-onboarding/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		$this->provideOnOwnPage(
			event: $event,
			provide: function (): void {
				$this->initialState->provideInitialState(WalkthroughCompletionInterface::STATE_KEY, $this->completion->seen());
				$this->initialState->provideLazyInitialState(
					WalkthroughCompletionInterface::PREFERENCES_STATE_KEY,
					fn (): ?array => $this->completion->preferences()
				);
				if ($this->carriedPreferences !== null) {
					$this->initialState->provideLazyInitialState(
						CarriedUserPreferences::STATE_KEY,
						fn (): ?array => $this->carriedPreferences->carried()
					);
				}
			}
		);
	}//end handle()
}//end class
