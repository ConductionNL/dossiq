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

		$link = self::resolved(links: $links, anchor: $anchor);
		if ($this->isFollowable(link: $link) === false) {
			return null;
		}

		return $link;
	}//end linkTo()

	/**
	 * What the link service resolves an anchor to, null when it does not resolve.
	 *
	 * @param object $links  OpenRegister's link service.
	 * @param string $anchor The link's anchor.
	 *
	 * @return mixed The link as resolved, null when resolving threw.
	 */
	private static function resolved(object $links, string $anchor): mixed {
		try {
			return $links->resolve($anchor);
		} catch (Throwable) {
			return null;
		}
	}//end resolved()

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
		if ($this->isShareLink(link: $link) === false) {
			return false;
		}

		return $link->getSubjectType() === 'object'
			&& $link->hasPassword() === false
			&& (string)$link->getSubjectId() !== '';
	}//end isFollowable()

	/**
	 * Whether a link is an object that answers every share-link question asked of it.
	 *
	 * @param mixed $link The link.
	 *
	 * @return bool True when it does.
	 */
	private function isShareLink(mixed $link): bool {
		foreach (['getSubjectType', 'getSubjectId', 'hasPassword'] as $method) {
			if (is_object($link) === false || method_exists($link, $method) === false) {
				return false;
			}
		}

		return true;
	}//end isShareLink()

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
		$read = $this->readThrough(link: $link, caseId: $caseId);
		if ($read === null) {
			return null;
		}

		return self::subjectOf(entity: $read['entity'], body: $read['body']);
	}//end survivorSeenThrough()

	/**
	 * The case and what the link reader answered for it, null when either cannot be read.
	 *
	 * @param object $link   The access link the holder opened.
	 * @param string $caseId The case to read.
	 *
	 * @return array{entity: mixed, body: mixed}|null The case and the reader's answer, or null.
	 */
	private function readThrough(object $link, string $caseId): ?array {
		$reader = $this->linkReader();
		$store  = $this->caseStore();
		if ($reader === null || $store === null) {
			return null;
		}

		try {
			$entity = $this->find(store: $store, caseId: $caseId, asSystem: true);
			$body   = $reader->read($link, $entity);
		} catch (Throwable $e) {
			$this->logger->debug('Dossiq: a case could not be read through its link: ' . $e->getMessage());
			return null;
		}

		return ['entity' => $entity, 'body' => $body];
	}//end readThrough()

	/**
	 * A case as its access link answers it: the case, the link's label and the timeline.
	 *
	 * Read through the same link reader as the survivor, so the public sees exactly
	 * the fields the link grants and nothing a session would add.
	 *
	 * @param object $link   The access link the holder opened.
	 * @param string $caseId The case the link names, or its survivor.
	 *
	 * @return array{object: array<string, mixed>, label: string, timeline: mixed}|null The answer, or null.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-the-public-status-page-opens-without-a-session-req-cm-84
	 */
	public function statusSeenThrough(object $link, string $caseId): ?array {
		$read    = $this->readThrough(link: $link, caseId: $caseId);
		$subject = self::subjectOf(entity: ($read['entity'] ?? null), body: ($read['body'] ?? null));
		if ($subject === null) {
			return null;
		}

		return self::statusOf(subject: $subject, body: $read['body']);
	}//end statusSeenThrough()

	/**
	 * The status answer from the projected case and the link reader's answer.
	 *
	 * @param array<string, mixed> $subject The projected case.
	 * @param mixed                $body    What the link reader answered.
	 *
	 * @return array{object: array<string, mixed>, label: string, timeline: mixed} The answer.
	 */
	private static function statusOf(array $subject, mixed $body): array {
		return [
			'object'   => $subject,
			'label'    => (string)($body['link']['label'] ?? ''),
			'timeline' => ($body['timeline'] ?? null),
		];
	}//end statusOf()

	/**
	 * OpenRegister's link reader, null when it is absent or cannot read.
	 *
	 * @return object|null The reader.
	 */
	private function linkReader(): ?object {
		$reader = $this->settingsService->getOpenRegisterClass(class: self::READER_CLASS);
		if ($reader === null || method_exists($reader, 'read') === false) {
			return null;
		}

		return $reader;
	}//end linkReader()

	/**
	 * The subject of the link reader's answer, null when the case or the subject is missing.
	 *
	 * @param mixed $entity The case as found, null when none.
	 * @param mixed $body   What the link reader answered.
	 *
	 * @return array<string, mixed>|null The projected subject, or null.
	 */
	private static function subjectOf(mixed $entity, mixed $body): ?array {
		if ($entity === null || is_array($body) === false || is_array($body['subject'] ?? null) === false) {
			return null;
		}

		return $body['subject'];
	}//end subjectOf()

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

		try {
			$entity = $this->find(store: $store, caseId: $caseId, asSystem: false);
			if ($entity === null) {
				return null;
			}

			$rendered = $store[0]->renderEntity(entity: $entity, _rbac: true, _multitenancy: true);
		} catch (Throwable $e) {
			// RBAC-denied, not found, or any read failure: one answer.
			$this->logger->debug('Dossiq: a surviving case could not be read publicly: ' . $e->getMessage());
			return null;
		}

		return (new SerialisedResult())->rowOf(value: $rendered);
	}//end survivorSeenPublicly()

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
