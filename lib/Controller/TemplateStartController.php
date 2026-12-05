<?php

/**
 * Starting from something somebody prepared earlier.
 *
 *  - GET  /api/case-templates                        the case templates on offer
 *  - POST /api/case-templates/{templateId}/start     start a case from one
 *  - GET  /api/content-templates/{kind}              the templates of one kind
 *  - GET  /api/content-templates/apply/{templateId}  the fields one presets
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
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
 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\AnswersRegisterUnavailable;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseAccessGuardInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTemplateServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ContentTemplateServiceInterface;
use OCA\Dossiq\Service\Conversation\CaseRecordStore;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The handler's side of the template library.
 *
 * Unlike {@see StarterContentController} these are handler actions, not admin
 * settings: picking a task template is something the person doing the work
 * does. Each one carries a per-object guard in the body, because
 * `#[NoAdminRequired]` on its own means any authenticated user, and a template
 * is scoped to case types a given handler may not be near.
 *
 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
 */
class TemplateStartController extends Controller {
	use AnswersRegisterUnavailable;

	/**
	 * Constructor.
	 *
	 * @param IRequest               $request  The HTTP request.
	 * @param CaseTemplateServiceInterface    $cases    The case templates.
	 * @param ContentTemplateServiceInterface $content  The template library.
	 * @param CaseAccessGuardInterface        $guard    Who may write to a case.
	 * @param IUserSession           $session  Who is asking.
	 * @param LoggerInterface        $logger   Logger.
	 * @param CaseRecordStore|null   $caseRecords Reads a case for its case type.
	 */
	public function __construct(
		IRequest $request,
		private readonly CaseTemplateServiceInterface $cases,
		private readonly ContentTemplateServiceInterface $content,
		private readonly CaseAccessGuardInterface $guard,
		private readonly IUserSession $session,
		private readonly LoggerInterface $logger,
		private readonly ?CaseRecordStore $caseRecords=null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The case templates a handler may start from.
	 *
	 * @return JSONResponse The templates.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
	 */
	#[NoAdminRequired]
	public function caseTemplates(): JSONResponse {
		if ($this->session->getUser() === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$caseTypeId = (string)$this->request->getParam('caseType', '');

		try {
			$templates = $this->cases->templates(caseTypeId: $caseTypeId);
		} catch (Throwable $e) {
			$this->logger->error('Dossiq: could not list case templates: ' . $e->getMessage());

			return new JSONResponse(['error' => 'Could not read the templates'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		if ($templates === null) {
			return $this->registerUnavailable();
		}

		return new JSONResponse(['items' => $templates, 'total' => count($templates)]);
	}//end caseTemplates()

	/**
	 * Start a case from a template.
	 *
	 * @param string $templateId The template's id.
	 *
	 * @return JSONResponse The new case, or why it was refused.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
	 */
	#[NoAdminRequired]
	public function startFromTemplate(string $templateId): JSONResponse {
		$refusal = $this->accessRefusal(templateId: $templateId);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$result = $this->cases->startFrom(
				templateId: $templateId,
				overrides: $this->overrides(),
			);
		} catch (Throwable $e) {
			$this->logger->error('Dossiq: could not start from a template: ' . $e->getMessage());

			return new JSONResponse(['error' => 'Could not start the case'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse($result, $this->statusOf(result: $result));
	}//end startFromTemplate()

	/**
	 * The refusal for a caller who is not signed in or may not read the template, else null.
	 *
	 * The per-object guard, on the template itself. A template is a case
	 * row, so the right that governs reading it is the right that governs
	 * reading any case, and a handler who may not see the bezwaar
	 * templates may not start from one either.
	 *
	 * @param string $templateId The template (a case row).
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
	 */
	private function accessRefusal(string $templateId): ?JSONResponse {
		$user = $this->session->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->guard->hasCaseReadAccess(caseId: $templateId, user: $user) === false) {
			return new JSONResponse(['error' => 'Not allowed'], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end accessRefusal()

	/**
	 * The overrides the request carries, or none.
	 *
	 * @return array<mixed>
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
	 */
	private function overrides(): array {
		$overrides = $this->request->getParam('overrides', []);
		if (is_array($overrides) === false) {
			return [];
		}

		return $overrides;
	}//end overrides()

	/**
	 * The status of the answer: 201 for a started case, 404 for an unknown template, 409 for any other refusal.
	 *
	 * @param array<string, mixed> $result What starting from the template answered.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
	 */
	private function statusOf(array $result): int {
		if ($result['ok'] !== false) {
			return Http::STATUS_CREATED;
		}

		if ($result['reason'] === 'not_found') {
			return Http::STATUS_NOT_FOUND;
		}

		return Http::STATUS_CONFLICT;
	}//end statusOf()

	/**
	 * The templates of one kind, offered on one case type.
	 *
	 * @param string $kind The kind: document, mail, task, note, approval or result.
	 *
	 * @return JSONResponse The templates.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
	 */
	#[NoAdminRequired]
	public function contentTemplates(string $kind): JSONResponse {
		$user = $this->session->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$caseId = (string)$this->request->getParam('case', '');
		if ($caseId !== '' && $this->guard->hasCaseReadAccess(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(['error' => 'Not allowed'], Http::STATUS_FORBIDDEN);
		}

		return $this->offeredResponse(kind: $kind, caseId: $caseId);
	}//end contentTemplates()

	/**
	 * The content templates of a kind offered for the requested case type and search term.
	 *
	 * Without a `caseType` the case's own case type scopes the list, so a
	 * surface that knows only the case (a note, a task) still gets the
	 * templates of its case type.
	 *
	 * @param string $kind   The template kind.
	 * @param string $caseId The case the handler works on, '' for none.
	 *
	 * @return JSONResponse
	 */
	private function offeredResponse(string $kind, string $caseId=''): JSONResponse {
		$caseTypeId = (string)$this->request->getParam('caseType', '');
		if ($caseTypeId === '' && $caseId !== '') {
			$caseTypeId = $this->caseTypeIdOf(caseId: $caseId);
		}
		$search = (string)$this->request->getParam('search', '');

		try {
			$templates = $this->content->offered(kind: $kind, caseTypeId: $caseTypeId, search: $search);
		} catch (Throwable $e) {
			$this->logger->error('Dossiq: could not list content templates: ' . $e->getMessage());

			return new JSONResponse(['error' => 'Could not read the templates'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		if ($templates === null) {
			return new JSONResponse(['error' => 'The register is not available'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return new JSONResponse(['items' => $templates, 'total' => count($templates)]);
	}//end offeredResponse()

	/**
	 * The case type of a case, '' when the case cannot be read.
	 *
	 * @param string $caseId The case.
	 *
	 * @return string The case type's id.
	 */
	private function caseTypeIdOf(string $caseId): string {
		if ($this->caseRecords === null) {
			return '';
		}

		try {
			$case = $this->caseRecords->read(caseId: $caseId);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: could not read the case for its templates: ' . $e->getMessage());
			return '';
		}

		if ($case === null) {
			return '';
		}

		return $this->caseRecords->caseTypeIdOf(case: $case);
	}//end caseTypeIdOf()
}//end class
