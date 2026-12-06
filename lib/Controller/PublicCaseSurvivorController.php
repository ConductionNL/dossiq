<?php

/**
 * Dossiq Public Case Survivor Controller.
 *
 *  - GET /api/public/case-tokens/{token}/survivor
 *
 * The one thing a "track your case" link cannot do on its own once the case
 * behind it has been merged away. OpenRegister's public token endpoint answers
 * with the object the token names, which after a merge is a case nobody works
 * on any more. The applicant holding that link is owed the status of the case
 * their request actually became part of.
 *
 * So this endpoint takes the same token, follows `mergedInto` to the end of
 * the chain, and renders the survivor through the same RBAC-respecting read
 * OpenRegister uses: only the fields the public group may read, no session, no
 * admin bypass. A token that is unknown, revoked, expired or names a case that
 * was never merged gets the same uniform 404, so the endpoint tells a caller
 * nothing they did not already hold the token for.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\Contracts\CaseMergeServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Support\SerialisedResult;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The surviving case behind a merged case's public link.
 *
 * @spec openspec/specs/case-management/spec.md#requirement-the-old-number-still-finds-the-case-req-cm-38
 */
class PublicCaseSurvivorController extends Controller {
	/**
	 * OpenRegister's public token reader.
	 */
	private const TOKEN_SERVICE_CLASS = 'OCA\\OpenRegister\\Service\\CaseTokenService';

	/**
	 * OpenRegister's access-link service: a share now mints one of these.
	 *
	 * @var string
	 */
	private const ACCESS_LINK_SERVICE_CLASS = 'OCA\\OpenRegister\\Service\\Sharing\\AccessLinkService';

	/**
	 * Constructor.
	 *
	 * @param string           $appName         The app name.
	 * @param IRequest         $request         The HTTP request.
	 * @param CaseMergeServiceInterface $mergeService    Follows `mergedInto` to its end.
	 * @param SettingsServiceInterface  $settingsService Register ids and OpenRegister's services.
	 * @param LoggerInterface  $logger          Logger.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly CaseMergeServiceInterface $mergeService,
		private readonly SettingsServiceInterface $settingsService,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The surviving case behind this token, when the case it names was merged.
	 *
	 * The ceiling is the control that matters here. The only thing an
	 * anonymous caller brings is the token, so without a cap the token space
	 * is enumerable at whatever rate the network allows. Ten a minute per
	 * address leaves a real "track your case" link comfortable and makes
	 * guessing pointless. Brute-force protection is deliberately NOT used:
	 * this endpoint answers the same uniform 404 to a VALID token naming an
	 * unmerged case, so throttling on 404 would punish legitimate callers
	 * for a correct answer.
	 *
	 * @param string $token The public "track your case" token.
	 *
	 * @return JSONResponse The survivor's public projection, or a uniform 404.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-the-old-number-still-finds-the-case-req-cm-38
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 10, period: 60)]
	public function survivor(string $token): JSONResponse {
		$resolved = $this->resolveToken(token: $token);
		$objectId = (string)($resolved['object']['id'] ?? '');
		if ($objectId === '') {
			$objectId = $this->accessLinkCase(anchor: $token);
		}

		if ($objectId === '') {
			return $this->notFound();
		}

		$survivorId = $this->mergeService->resolveSurvivor(caseId: $objectId);
		if ($survivorId === '' || $survivorId === $objectId) {
			// Not a merged case. There is nothing here the public token
			// endpoint did not already answer.
			return $this->notFound();
		}

		$rendered = $this->renderPublicly(caseId: $survivorId);
		if ($rendered === null) {
			return $this->notFound();
		}

		return new JSONResponse(
			[
				'token' => $token,
				'mergedFrom' => $objectId,
				'object' => $rendered,
			]
		);
	}//end survivor()

	/**
	 * Resolve the token through OpenRegister, or answer nothing.
	 *
	 * @param string $token The token.
	 *
	 * @return array<string, mixed> The resolved payload, empty when it did not resolve.
	 */
	private function resolveToken(string $token): array {
		$tokens = $this->settingsService->getOpenRegisterClass(class: self::TOKEN_SERVICE_CLASS);
		if ($tokens === null || method_exists($tokens, 'resolve') === false) {
			return [];
		}

		try {
			$resolved = $tokens->resolve($token);
		} catch (Throwable $e) {
			$this->logger->debug('Dossiq: a public token did not resolve: ' . $e->getMessage());
			return [];
		}

		if (is_array($resolved) === false) {
			return [];
		}

		return $resolved;
	}//end resolveToken()

	/**
	 * The case a live access link names, or '' when it names none this endpoint may follow.
	 *
	 * A share mints an OpenRegister access link rather than a case token, and
	 * the merged case's public link SHALL show the survivor's status whichever
	 * of the two the applicant holds (REQ-CM-38). Only a live link to an object
	 * is followed, and only one without a password: this endpoint takes no
	 * password, so a protected link keeps answering only through OpenRegister's
	 * own link endpoint. A link that does not resolve is not logged: every case
	 * token is tried here too.
	 *
	 * @param string $anchor The link's anchor, as the page holds it.
	 *
	 * @return string The case id, or ''.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-the-old-number-still-finds-the-case-req-cm-38
	 */
	private function accessLinkCase(string $anchor): string {
		$links = $this->settingsService->getOpenRegisterClass(class: self::ACCESS_LINK_SERVICE_CLASS);
		if ($links === null || method_exists($links, 'resolve') === false) {
			return '';
		}

		try {
			$link = $links->resolve($anchor);
		} catch (Throwable) {
			return '';
		}

		if (is_object($link) === false
			|| method_exists($link, 'getSubjectType') === false
			|| method_exists($link, 'getSubjectId') === false
			|| method_exists($link, 'hasPassword') === false
		) {
			return '';
		}

		if ($link->getSubjectType() !== 'object' || $link->hasPassword() === true) {
			return '';
		}

		return (string)$link->getSubjectId();
	}//end accessLinkCase()

	/**
	 * Render one case the way the public token endpoint renders one: RBAC
	 * enforced, no session, no admin bypass, nothing extended.
	 *
	 * @param string $caseId The surviving case.
	 *
	 * @return array<string, mixed>|null The projection, or null when it may not be read.
	 */
	private function renderPublicly(string $caseId): ?array {
		$store = $this->publicCaseStore();
		if ($store === null) {
			return null;
		}

		try {
			return $this->findRenderedCase(store: $store, caseId: $caseId);
		} catch (Throwable $e) {
			// RBAC-denied, not found, or any read failure: one answer.
			$this->logger->debug('Dossiq: a surviving case could not be read publicly: ' . $e->getMessage());
			return null;
		}
	}//end renderPublicly()

	/**
	 * The object service, register and case schema to read a case from, or null when one is not configured.
	 *
	 * @return array{0: object, 1: string, 2: string}|null
	 */
	private function publicCaseStore(): ?array {
		$objectService = $this->settingsService->getObjectService();
		$register = (string)$this->settingsService->getConfigValue('register');
		$schema = (string)$this->settingsService->getConfigValue('case_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return null;
		}

		return [$objectService, $register, $schema];
	}//end publicCaseStore()

	/**
	 * Find a case under RBAC and multitenancy and render it, or null when it is not there.
	 *
	 * @param array{0: object, 1: string, 2: string} $store The object service, register and case schema.
	 * @param string $caseId The case id.
	 *
	 * @return array|null The rendered case.
	 *
	 * @throws Throwable When the read is denied or fails.
	 */
	private function findRenderedCase(array $store, string $caseId): ?array {
		[$objectService, $register, $schema] = $store;

		$entity = $objectService->find(
			id: $caseId,
			options: new ObjectFindOptions(register: $register, schema: $schema)
		);

		if ($entity === null) {
			return null;
		}

		$rendered = $objectService->renderEntity(
			entity: $entity,
			_rbac: true,
			_multitenancy: true
		);

		return $this->asArrayOrNull(value: $rendered);
	}//end findRenderedCase()

	/**
	 * A rendered entity as an array, or null when it is any other shape.
	 *
	 * @param mixed $value What `renderEntity()` answered.
	 *
	 * @return array<string, mixed>|null The array, or null.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function asArrayOrNull(mixed $value): ?array {
		return (new SerialisedResult())->rowOf(value: $value);
	}//end asArrayOrNull()

	/**
	 * The one answer every failure gets.
	 *
	 * @return JSONResponse The uniform 404.
	 */
	private function notFound(): JSONResponse {
		return new JSONResponse(['message' => 'Not Found'], Http::STATUS_NOT_FOUND);
	}//end notFound()
}//end class
