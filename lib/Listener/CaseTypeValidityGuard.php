<?php

/**
 * Refuses a case created over the API with a case type outside its validity window.
 *
 * ONLY THE INTERACTIVE ROUTE. The New case dialog and an API client both post
 * one case to OpenRegister's objects route, and that is where a person picks
 * the case type, so that is where an expired or not yet valid type is refused
 * (CT-03b/03c). Imports, ZGW migrations and demo seeds create historic cases
 * of long-expired types on purpose; they run from the command line, a
 * background job or a bulk import, never as a single web POST to that route,
 * so they pass. A blanket refusal on every create was considered and decided
 * against (ovf-a5 DECISION, 10 Dec 2026).
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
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
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\PreSaveCheck;
use OCA\Dossiq\Listener\Support\SchemaMembership;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IL10N;
use OCP\IRequest;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Refuses an interactive case create whose case type has expired or is not yet valid.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/case-types/spec.md
 */
class CaseTypeValidityGuard implements IEventListener {

	public const EXPIRED = 'caseType.expired';

	public const NOT_YET_VALID = 'caseType.notYetValid';

	/**
	 * The one route a person creates a single object on: POST /apps/openregister/api/objects/{register}/{schema}.
	 *
	 * @var string
	 */
	private const CREATE_ROUTE = '#^/apps/openregister/api/objects/[^/]+/[^/]+/?$#';

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface  $settingsService Reads which schema is the case schema.
	 * @param CaseTypeResolverInterface $resolver        Reads the case type, inheritance included.
	 * @param IRequest                  $request         The request the create came in on.
	 * @param IL10N                     $l10n            Translates the refusal.
	 * @param LoggerInterface           $logger          Logs an unreadable case type.
	 * @param string                    $sapi            The server API, so a test can stand in for the web.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly CaseTypeResolverInterface $resolver,
		private readonly IRequest $request,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
		private readonly string $sapi = PHP_SAPI,
	) {
	}//end __construct()

	/**
	 * Inspect a case create.
	 *
	 * @param Event $event The event
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent === false || $this->isInteractive() === false) {
			return;
		}

		(new PreSaveCheck(logger: $this->logger))->inspect(event: $event, inspect: $this->inspect(...));
	}//end handle()

	/**
	 * Whether this create is one case posted over the web to the objects route.
	 *
	 * @return bool True for the New case dialog and an API client.
	 */
	private function isInteractive(): bool {
		if ($this->sapi === 'cli' || strtoupper($this->request->getMethod()) !== 'POST') {
			return false;
		}

		return preg_match(self::CREATE_ROUTE, (string)$this->request->getPathInfo()) === 1;
	}//end isInteractive()

	/**
	 * Refuse the case when its case type is outside its validity window today.
	 *
	 * @param ObjectCreatingEvent $event  The event.
	 * @param ObjectEntity        $entity The case being created.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function inspect(ObjectCreatingEvent $event, ObjectEntity $entity): void {
		$payload = (new PreSaveCheck(logger: $this->logger))->read(entity: $entity, check: 'case type validity');
		$isCase  = (new SchemaMembership())->belongsTo(
			object: ($payload ?? []),
			expected: (string)$this->settingsService->getConfigValue('case_schema')
		);
		$caseTypeId = trim((string)(($payload ?? [])['caseType'] ?? ''));
		if ($payload === null || $isCase === false || $caseTypeId === '') {
			return;
		}

		try {
			$caseType = $this->resolver->effectiveCaseType(caseTypeId: $caseTypeId);
		} catch (Throwable $e) {
			// The case type's own reference check answers an unknown type.
			$this->logger->info(
				'Dossiq: case type validity not checked, the case type could not be read',
				['caseType' => $caseTypeId, 'exception' => $e->getMessage()]
			);
			return;
		}

		$refusal = $this->refusal(caseType: $caseType, today: date('Y-m-d'));
		if ($refusal !== null) {
			$event->setErrors($refusal);
			// OpenRegister refuses the save only when propagation stops; errors alone are ignored.
			$event->stopPropagation();
		}
	}//end inspect()

	/**
	 * The refusal for a case type outside its window, or null when it is valid today.
	 *
	 * @param array<string, mixed> $caseType The case type.
	 * @param string               $today    Today as `Y-m-d`.
	 *
	 * @return array<string, mixed>|null The errors, or null.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	public function refusal(array $caseType, string $today): ?array {
		$title = self::titleOf(value: ($caseType['title'] ?? ''));
		$until = substr(trim((string)($caseType['validUntil'] ?? '')), 0, 10);
		if ($until !== '' && $until < $today) {
			return [
				'message' => $this->l10n->t('Case type \'%1$s\' expired on %2$s', [$title, $until]),
				'codes' => [self::EXPIRED],
			];
		}

		$from = substr(trim((string)($caseType['validFrom'] ?? '')), 0, 10);
		if ($from !== '' && $from > $today) {
			return [
				'message' => $this->l10n->t('Case type \'%1$s\' is valid from %2$s', [$title, $from]),
				'codes' => [self::NOT_YET_VALID],
			];
		}

		return null;
	}//end refusal()

	/**
	 * A title as text: the string, or the first text of a language map.
	 *
	 * @param mixed $value The title as stored.
	 *
	 * @return string The title.
	 */
	private static function titleOf(mixed $value): string {
		if (is_array($value) === true) {
			$value = (array_values(array_filter($value, 'is_string'))[0] ?? '');
		}

		return trim((string)$value);
	}//end titleOf()
}//end class
