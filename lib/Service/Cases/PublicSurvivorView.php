<?php

/**
 * Dossiq public survivor view.
 *
 * A share mints an OpenRegister access link rather than a case token, and the
 * merged case's public link SHALL show the survivor's status whichever of the
 * two the applicant holds (REQ-CM-38). This is what the public survivor
 * endpoint shows: the survivor as the public group may read it for a case
 * token, which access links it follows, and the survivor as the anonymous
 * holder of such a link may see it.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Cases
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
 * @spec openspec/specs/case-management/spec.md#requirement-the-old-number-still-finds-the-case-req-cm-38
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Cases;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Support\SerialisedResult;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The survivor of a merged case, as the holder of its public link may see it.
 *
 * @spec openspec/specs/case-management/spec.md#requirement-the-old-number-still-finds-the-case-req-cm-38
 */
class PublicSurvivorView {

	/**
	 * OpenRegister's access-link service.
	 *
	 * @var string
	 */
	private const SERVICE_CLASS = 'OCA\\OpenRegister\\Service\\Sharing\\AccessLinkService';

	/**
	 * OpenRegister's reader of what an anonymous link holder may see of an object.
	 *
	 * @var string
	 */
	private const READER_CLASS = 'OCA\\OpenRegister\\Files\\Service\\Sharing\\AccessLinkReader';

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Reaches OpenRegister and the case store.
	 * @param LoggerInterface          $logger          Says why a survivor could not be read.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The live access link to a case that may be followed, or null.
	 *
	 * Only a live link to an object is followed, and only one without a
	 * password: the survivor endpoint takes no password, so a protected link
	 * keeps answering only through OpenRegister's own link endpoint. A link
	 * that does not resolve is not logged: every case token is tried here too.
	 *
	 * @param string $anchor The link's anchor, as the page holds it.
	 *
	 * @return object|null The link, or null.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-the-old-number-still-finds-the-case-req-cm-38
	 */
	public function linkTo(string $anchor): ?object {
		$links = $this->settingsService->getOpenRegisterClass(class: self::SERVICE_CLASS);
		if ($links === null || method_exists($links, 'resolve') === false) {
			return null;
		}

		$link = $this->attempt(read: static fn () => $links->resolve($anchor), what: null);

		if ($this->isFollowable(link: $link) === false) {
			return null;
		}

		return $link;
	}//end linkTo()

	/**
	 * Whether a resolved link is a password-free link to an object.
	 *
	 * @param mixed $link What the anchor resolved to.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-the-old-number-still-finds-the-case-req-cm-38
	 */
	private function isFollowable(mixed $link): bool {
		foreach (['getSubjectType', 'getSubjectId', 'hasPassword'] as $method) {
			if (is_object($link) === false || method_exists($link, $method) === false) {
				return false;
			}
		}

		return $link->getSubjectType() === 'object'
			&& $link->hasPassword() === false
			&& (string)$link->getSubjectId() !== '';
	}//end isFollowable()

	/**
	 * The survivor as the link's holder may see it, through OpenRegister's own link reader.
	 *
	 * A link holder is nobody, and the case schema is not readable by the
	 * public group, so an RBAC render answers nothing for them. OpenRegister
	 * serves the merged case itself to the same holder through its link
	 * reader, which drops every property an anonymous reader may not see; the
	 * survivor goes through the same reader, found as a system read only to be
	 * handed to it.
	 *
	 * @param object $link   The access link the holder opened.
	 * @param string $caseId The survivor.
	 *
	 * @return array<string, mixed>|null The projected survivor, or null.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-the-old-number-still-finds-the-case-req-cm-38
	 */
	public function survivorSeenThrough(object $link, string $caseId): ?array {
		$reader = $this->settingsService->getOpenRegisterClass(class: self::READER_CLASS);
		$store = $this->caseStore();
		if ($reader === null || method_exists($reader, 'read') === false || $store === null) {
			return null;
		}

		$read = $this->attempt(
			read: function () use ($reader, $link, $store, $caseId): array {
				$entity = $this->find(store: $store, caseId: $caseId, asSystem: true);
				return [$entity, $reader->read($link, $entity)];
			},
			what: 'a surviving case could not be read through its link'
		);
		if ($read === null) {
			return null;
		}

		[$entity, $body] = $read;
		if ($entity === null || is_array($body) === false || is_array($body['subject'] ?? null) === false) {
			return null;
		}

		return $body['subject'];
	}//end survivorSeenThrough()

	/**
	 * The survivor as the public group may read it, for the holder of a case token.
	 *
	 * Rendered through the same RBAC-respecting read OpenRegister uses: only
	 * the fields the public group may read, no session, no admin bypass.
	 *
	 * @param string $caseId The survivor.
	 *
	 * @return array<string, mixed>|null The rendered survivor, or null.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-the-old-number-still-finds-the-case-req-cm-38
	 */
	public function survivorSeenPublicly(string $caseId): ?array {
		$store = $this->caseStore();
		if ($store === null) {
			return null;
		}

		// RBAC-denied, not found, or any read failure: one answer.
		$rendered = $this->attempt(
			read: function () use ($store, $caseId): mixed {
				$entity = $this->find(store: $store, caseId: $caseId, asSystem: false);
				if ($entity === null) {
					return null;
				}

				return $store[0]->renderEntity(entity: $entity, _rbac: true, _multitenancy: true);
			},
			what: 'a surviving case could not be read publicly'
		);
		if ($rendered === null) {
			return null;
		}

		return (new SerialisedResult())->rowOf(value: $rendered);
	}//end survivorSeenPublicly()

	/**
	 * Run one read; a read that throws answers null, the same as a miss.
	 *
	 * The link, the survivor through its link and the survivor as the public
	 * group sees it are all read misses to their caller: a token that does not
	 * resolve, a case gone or one the reader may not see. A token that does not
	 * resolve is not logged (every case token is tried here), so `what` is null
	 * for it.
	 *
	 * @param callable    $read The read.
	 * @param string|null $what What failed, for the debug log; null logs nothing.
	 *
	 * @return mixed What the read answered, or null.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-the-old-number-still-finds-the-case-req-cm-38
	 */
	private function attempt(callable $read, ?string $what): mixed {
		try {
			return $read();
		} catch (Throwable $e) {
			if ($what !== null) {
				$this->logger->debug('Dossiq: ' . $what . ': ' . $e->getMessage());
			}

			return null;
		}
	}//end attempt()

	/**
	 * The object service, register and case schema, or null when one is missing.
	 *
	 * @return array{0: object, 1: string, 2: string}|null
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-the-old-number-still-finds-the-case-req-cm-38
	 */
	private function caseStore(): ?array {
		$objectService = $this->settingsService->getObjectService();
		$register = (string)$this->settingsService->getConfigValue('register');
		$schema = (string)$this->settingsService->getConfigValue('case_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return null;
		}

		return [$objectService, $register, $schema];
	}//end caseStore()

	/**
	 * Find a case, as the caller or as the system.
	 *
	 * @param array{0: object, 1: string, 2: string} $store    The object service, register and case schema.
	 * @param string                                 $caseId   The case.
	 * @param bool                                   $asSystem Whether to read past RBAC and organisation.
	 *
	 * @return mixed The entity, or null.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-the-old-number-still-finds-the-case-req-cm-38
	 */
	private function find(array $store, string $caseId, bool $asSystem): mixed {
		[$objectService, $register, $schema] = $store;
		$options = new ObjectFindOptions(register: $register, schema: $schema);
		if ($asSystem === true) {
			return $objectService->find(id: $caseId, options: $options, _rbac: false, _multitenancy: false);
		}

		return $objectService->find(id: $caseId, options: $options);
	}//end find()
}//end class
