<?php

/**
 * Dossiq case type identifier listener.
 *
 * Gives a new case type that arrives without an identifier one made from its
 * title, unique among the case types the register holds (case-types CT-01a:
 * "a unique identifier MUST be auto-generated"). The New case type form leaves
 * the identifier optional; before this a type created there had none, and the
 * catalogue, the version chain and the portal all key on it.
 *
 * Only a create is completed: an update keeps what it carries, and a create
 * that names its own identifier (an import, a new version of a chain) is left
 * alone.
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
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\PreSaveCheck;
use OCA\Dossiq\Listener\Support\SchemaMembership;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\Support\LanguageMapText;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Completes a new case type's identifier from its title.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/case-types/spec.md
 */
class CaseTypeIdentifierListener implements IEventListener {

	/**
	 * The longest identifier made from a title, before a number is added.
	 *
	 * @var int
	 */
	public const MAX_LENGTH = 60;

	/**
	 * How many numbered variants are tried before a random suffix is used.
	 *
	 * @var int
	 */
	private const MAX_TRIES = 20;

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Which schema is the case type's.
	 * @param CaseTypeStore            $store           Which identifiers are taken.
	 * @param LoggerInterface          $logger          Notes a lookup that failed.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly CaseTypeStore $store,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Complete the identifier of a case type being created.
	 *
	 * @param Event $event The save.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent === false) {
			return;
		}

		(new PreSaveCheck(logger: $this->logger))->inspect(event: $event, inspect: $this->complete(...));
	}//end handle()

	/**
	 * Put an identifier on the new case type when it has none.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The save.
	 * @param ObjectEntity                            $entity The case type.
	 *
	 * @return void
	 */
	private function complete(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $entity): void {
		$payload = (new PreSaveCheck(logger: $this->logger))->read(entity: $entity, check: 'case type identifier');
		$expected = (string)$this->settingsService->getConfigValue('case_type_schema');
		if ($payload === null || (new SchemaMembership())->belongsTo(object: $payload, expected: $expected) === false) {
			return;
		}

		$modified = $event->getModifiedData();
		$caseType = array_merge($payload, $modified);
		if (trim((string)($caseType['identifier'] ?? '')) !== '') {
			return;
		}

		$base = $this->slugOf(title: (new LanguageMapText())->textOf(value: ($caseType['title'] ?? null)));
		$event->setModifiedData(array_merge($modified, ['identifier' => $this->freeIdentifier(base: $base)]));
	}//end complete()

	/**
	 * A title as an identifier: lower case, ASCII, words joined by hyphens.
	 *
	 * @param string $title The case type's title.
	 *
	 * @return string The slug, or 'case-type' when the title gives none.
	 *
	 * @spec openspec/specs/case-types/spec.md#requirement-req-ct-01-case-type-crud
	 */
	public function slugOf(string $title): string {
		$ascii = $title;
		if (function_exists('iconv') === true) {
			$converted = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $title);
			if ($converted !== false) {
				$ascii = $converted;
			}
		}

		$slug = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-');
		$slug = rtrim(substr($slug, 0, self::MAX_LENGTH), '-');
		if ($slug === '') {
			return 'case-type';
		}

		return $slug;
	}//end slugOf()

	/**
	 * The first of base, base-2, base-3, ... no case type carries yet.
	 *
	 * When the taken identifiers cannot be read, the base gets a random
	 * suffix, so a save never waits on the lookup and never takes an
	 * identifier it could not check.
	 *
	 * @param string $base The slug made from the title.
	 *
	 * @return string The identifier.
	 */
	private function freeIdentifier(string $base): string {
		try {
			for ($try = 1; $try <= self::MAX_TRIES; $try++) {
				$candidate = $base;
				if ($try > 1) {
					$candidate = $base.'-'.$try;
				}

				if ($this->isTaken(identifier: $candidate) === false) {
					return $candidate;
				}
			}
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: the case type identifiers could not be read, a random suffix was used',
				['exception' => $e->getMessage()]
			);
		}

		return $base.'-'.substr(bin2hex(random_bytes(4)), 0, 8);
	}//end freeIdentifier()

	/**
	 * Whether a case type carries the identifier, compared on the row.
	 *
	 * @param string $identifier The identifier.
	 *
	 * @return bool True when one does.
	 */
	private function isTaken(string $identifier): bool {
		foreach ($this->store->versionsWithIdentifier(identifier: $identifier) as $row) {
			if (is_array($row) === true && trim((string)($row['identifier'] ?? '')) === $identifier) {
				return true;
			}
		}

		return false;
	}//end isTaken()
}//end class
