<?php

/**
 * Dossiq portal task of a request.
 *
 * The task a stored request raises in the resident's portal (decision 169):
 * raised when the request is written, remembered on the request, and closed
 * when the request leaves `open`. Without a portal it does nothing.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Support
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
 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-an-aanvullingsverzoek-is-a-task-in-the-residents-portal-req-avr-06
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Support;

use Closure;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\ResidentQuestionTaskInterface;
use Psr\Log\LoggerInterface;

/**
 * Raises, remembers and closes the portal task of a stored request.
 *
 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-an-aanvullingsverzoek-is-a-task-in-the-residents-portal-req-avr-06
 */
final class PortalTaskOfRequest {

	/**
	 * Constructor.
	 *
	 * @param ResidentQuestionTaskInterface|null $portalTask The resident's portal tasks, or null when there is no portal.
	 * @param LoggerInterface                    $logger     Structured logger.
	 * @param string                             $source     Who raised the task, on the task and on its close.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly ?ResidentQuestionTaskInterface $portalTask,
		private readonly LoggerInterface $logger,
		private readonly string $source,
	) {
	}//end __construct()

	/**
	 * Raise the resident's portal task for a request just written, and remember it on the request.
	 *
	 * A task that cannot be raised, or remembered, leaves the request as it
	 * is: the letter went out and the term is suspended, and the question still
	 * shows under "Vragen aan u".
	 *
	 * @param array<string, mixed> $written  The stored request.
	 * @param string               $actor    The handler who asked.
	 * @param Closure              $remember Writes changes onto the request: fn (array $changes, string $id): array.
	 *
	 * @return array<string, mixed> The request, with `portalTask` when one was raised and remembered.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function raise(array $written, string $actor, Closure $remember): array {
		if ($this->portalTask === null) {
			return $written;
		}

		$id = $this->requestId(written: $written);
		$task = $this->portalTask->raise(question: $this->question(written: $written, id: $id), actor: $actor);
		if ($task === null || $id === '') {
			return $written;
		}

		try {
			$remember(['portalTask' => $task], $id);
		} catch (RefusedException $e) {
			$this->logger->warning(
				'Dossiq: the portal task was raised, but the request could not remember it',
				['app' => AppIdentity::APP_ID, 'request' => $id, 'task' => $task, 'error' => $e->getMessage()]
			);
			return $written;
		}

		return array_merge($written, ['portalTask' => $task]);
	}//end raise()

	/**
	 * Close the request's portal task when a write moves the request out of `open`.
	 *
	 * @param array<string, mixed> $changes The changes written.
	 * @param array<string, mixed> $patched The stored request after the write.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function closeIfLeftOpen(array $changes, array $patched): void {
		if (array_key_exists('state', $changes) === false || $changes['state'] === 'open') {
			return;
		}

		$this->portalTask?->close(
			taskUuid: (string)($patched['portalTask'] ?? ''),
			reason: sprintf('The aanvullingsverzoek is %s in dossiq.', (string)$changes['state']),
			source: $this->source
		);
	}//end closeIfLeftOpen()

	/**
	 * The trimmed id of a stored request, '' when it has none.
	 *
	 * @param array<string, mixed> $written The stored request.
	 *
	 * @return string The id.
	 */
	private function requestId(array $written): string {
		return trim((string)($written['id'] ?? ($written['uuid'] ?? '')));
	}//end requestId()

	/**
	 * The question the resident's portal task asks: what is missing, on which case, by when.
	 *
	 * @param array<string, mixed> $written The stored request.
	 * @param string               $id      Its id.
	 *
	 * @return array<string, mixed> The question.
	 */
	private function question(array $written, string $id): array {
		$items = array_map(
			static fn (mixed $row): string => (string)(((array)$row)['item'] ?? (((array)$row)[0] ?? '')),
			(array)($written['missingItems'] ?? [])
		);

		return [
			'id' => $id,
			'case' => (string)($written['case'] ?? ''),
			'portalSubject' => (string)($written['portalSubject'] ?? ''),
			'title' => 'Vul uw aanvraag aan',
			'items' => $items,
			'due' => (string)($written['hersteltermijn'] ?? ''),
			'source' => $this->source,
		];
	}//end question()
}//end class
