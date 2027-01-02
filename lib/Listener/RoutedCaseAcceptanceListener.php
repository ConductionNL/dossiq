<?php

/**
 * Dossiq routed-case acceptance listener.
 *
 * A case routed to someone is accepted by that person's first status move or
 * first edit of it (decision 164): there is no accept button. On a case save
 * by the signed-in user the case was routed to, while its routing is not yet
 * accepted and the save changed something other than the routing itself,
 * this stamps `routing.acceptedAt` and cancels the take-back window. A save by
 * anybody else, or a save that only moved the routing (the router's own
 * write), accepts nothing.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-10-10-routing-by-weight-position-and-area/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TakeBackWindowInterface;
use OCA\Dossiq\Listener\Support\SavedObjectPayload;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Stamps the acceptance of a routed case and cancels its take-back window.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/role-based-step-routing/spec.md#requirement-work-not-taken-up-returns-to-the-pool-req-rtp-03
 */
class RoutedCaseAcceptanceListener implements IEventListener {
	use SavedObjectPayload;
	use SearchesObjects;

	/**
	 * Fields whose change is not an edit by the assignee: the routing itself,
	 * the record's own bookkeeping, and what OpenRegister stamps on every save.
	 *
	 * @var string[]
	 */
	private const NOT_AN_EDIT = [
		'@self',
		'id',
		'uuid',
		'assignee',
		'routing',
		'routingTakeBacks',
		'areaFallbackUsed',
		'updated',
		'modified',
		'version',
	];

	/**
	 * Build the listener.
	 *
	 * @param SettingsServiceInterface $settingsService Names the case schema and holds the object service.
	 * @param TakeBackWindowInterface  $window          Cancels the take-back timer.
	 * @param IUserSession    $userSession     Who saved.
	 * @param ITimeFactory    $time            Now.
	 * @param LoggerInterface $logger          Logs a failed stamp.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly TakeBackWindowInterface $window,
		private readonly IUserSession $userSession,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle one saved object.
	 *
	 * @param Event $event An ObjectUpdatedEvent.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-10-routing-by-weight-position-and-area/tasks.md
	 */
	#[Override]
	public function handle(Event $event): void {
		try {
			$target = $this->acceptable(event: $event);
			if ($target !== null) {
				$this->accept(saved: $target['saved'], routing: $target['routing']);
			}
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq routing: the acceptance of a routed case could not be stamped: '.$e->getMessage());
		}
	}//end handle()

	/**
	 * The saved case and its routing record when this save is the routed person's acceptance, else null.
	 *
	 * @param Event $event The object-updated event.
	 *
	 * @return array{saved: array<string, mixed>, routing: array<string, mixed>}|null The case and its routing record.
	 */
	private function acceptable(Event $event): ?array {
		$saved = $this->savedObject(event: $event);
		if ($saved === null || $this->inSchema(object: $saved, configured: (string) $this->settingsService->getConfigValue('case_schema')) === false) {
			return null;
		}

		return $this->acceptedRouting(saved: $saved, event: $event);
	}//end acceptable()

	/**
	 * The saved case and its routing record when the routed person accepts with this save, else null.
	 *
	 * @param array<string, mixed> $saved The saved case.
	 * @param Event                $event The object-updated event.
	 *
	 * @return array{saved: array<string, mixed>, routing: array<string, mixed>}|null The case and its routing record.
	 */
	private function acceptedRouting(array $saved, Event $event): ?array {
		$routing = $saved['routing'] ?? null;
		if (is_array($routing) === false || $this->accepts(saved: $saved, before: $this->previousObject(event: $event)) === false) {
			return null;
		}

		return ['saved' => $saved, 'routing' => $routing];
	}//end acceptedRouting()

	/**
	 * Whether this save is the routed person's first status move or edit.
	 *
	 * @param array<string, mixed>      $saved  The saved case, with its routing record as `routing`.
	 * @param array<string, mixed>|null $before The case before the save.
	 *
	 * @return bool
	 */
	private function accepts(array $saved, ?array $before): bool {
		$routing  = $saved['routing'];
		$routedTo = (string) ($routing['routedTo'] ?? '');
		if ($before === null || $this->awaitsAcceptance(routing: $routing) === false) {
			return false;
		}

		if ($this->isSavedBy(routedTo: $routedTo, saved: $saved) === false) {
			return false;
		}

		$fields = array_diff(array_unique([...array_keys($saved), ...array_keys($before)]), self::NOT_AN_EDIT);

		return $this->unchanged(before: $before, after: $saved, fields: array_values($fields)) === false;
	}//end accepts()

	/**
	 * Whether the case is routed to someone and not yet accepted.
	 *
	 * @param array<string, mixed> $routing The routing record.
	 *
	 * @return bool
	 */
	private function awaitsAcceptance(array $routing): bool {
		if ((string) ($routing['routedTo'] ?? '') === '') {
			return false;
		}

		return trim((string) ($routing['acceptedAt'] ?? '')) === '';
	}//end awaitsAcceptance()

	/**
	 * Whether the signed-in user is the routed person and the case is assigned to them.
	 *
	 * @param string               $routedTo The routed person.
	 * @param array<string, mixed> $saved    The saved case.
	 *
	 * @return bool
	 */
	private function isSavedBy(string $routedTo, array $saved): bool {
		$user = $this->userSession->getUser();
		if ($user === null || $user->getUID() !== $routedTo) {
			return false;
		}

		return (string) ($saved['assignee'] ?? '') === $routedTo;
	}//end isSavedBy()

	/**
	 * Stamp the acceptance and cancel the window.
	 *
	 * @param array<string, mixed> $saved   The saved case.
	 * @param array<string, mixed> $routing Its routing record.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/role-based-step-routing/spec.md#requirement-work-not-taken-up-returns-to-the-pool-req-rtp-03
	 */
	private function accept(array $saved, array $routing): void {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return;
		}

		$routing['acceptedAt'] = $this->time->getDateTime()->format(DATE_ATOM);
		// `routing` is readOnly on the case schema: the routing record is the
		// server's account, so OpenRegister refused this stamp from the
		// person whose edit accepted the case and the window was never
		// cancelled. The stamp alone is written as the system.
		$this->runAsSystemIfAvailable(
			objectService: $objectService,
			operation: fn () => $this->patchObjectAsArray(
				objectService: $objectService,
				register: (string) $this->settingsService->getConfigValue('register'),
				schema: (string) $this->settingsService->getConfigValue('case_schema'),
				id: (string) $saved['id'],
				changes: ['routing' => $routing],
			),
		);

		$this->window->cancel(caseId: (string) $saved['id'], reason: 'Accepted by the person it was routed to');
	}//end accept()
}//end class
