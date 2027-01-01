<?php

/**
 * Mail Parties Report Controller Test
 *
 * The parties report refuses through its caller: off switch, no case access,
 * no user. Switches run for real over a stored-config double.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/woo-review-reports/spec.md#requirement-the-collection-reported-by-sender-recipient-and-domain-req-wrr-004
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\MailPartiesReportController;
use OCA\Dossiq\Service\Access\CaseAccessQuestion;
use OCA\Dossiq\Kernel\Contracts\MailPartiesReportInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\Dossiq\Disclosure\DisclosureReportSwitches;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureReportSwitches::class)]
#[CoversClass(\OCA\Dossiq\Controller\MailPartiesReportController::class)]
class MailPartiesReportControllerTest extends TestCase {

	/**
	 * The stored app config.
	 *
	 * @var array<string, string>
	 */
	private array $stored = [];

	/**
	 * The cases the signed-in user may read.
	 *
	 * @var list<string>
	 */
	private array $readableCases = ['case-x'];

	private MailPartiesReportInterface&MockObject $report;

	protected function setUp(): void {
		$this->report = $this->createMock(MailPartiesReportInterface::class);
	}//end setUp()

	/**
	 * The controller as a user, with request parameters.
	 *
	 * @param string|null           $uid    The signed-in user, or null.
	 * @param array<string, string> $params The request parameters.
	 *
	 * @return MailPartiesReportController The controller.
	 */
	private function controller(?string $uid, array $params = []): MailPartiesReportController {
		$stored = $this->stored;
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($stored[$key] ?? $default)
		);

		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);
		$readable = $this->readableCases;
		$guard = $this->createMock(CaseAccessQuestion::class);
		$guard->method('allowsRead')->willReturnCallback(
			static fn (string $caseId, IUser $user): bool => in_array($caseId, $readable, true)
		);

		return new MailPartiesReportController(
			request: $request,
			switches: new DisclosureReportSwitches(appConfig: $appConfig, groupManager: $this->createMock(IGroupManager::class)),
			accessGuard: $guard,
			partiesReport: $this->report,
			userSession: $session,
			l10n: $l10n,
		);
	}//end controller()

	/**
	 * REQ-WRR-001: while the parties switch is off the report answers 403 and reads nothing.
	 *
	 * @return void
	 */
	public function testPartiesOffAnswers403(): void {
		$this->report->expects(self::never())->method('forCase');

		$response = $this->controller(uid: 'handler')->show(id: 'case-x');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertSame('woo-report-off', $response->getData()['error']);
	}//end testPartiesOffAnswers403()

	/**
	 * REQ-WRR-004: a caller who cannot read the case is refused; no user is unauthorised.
	 *
	 * @return void
	 */
	public function testPartiesRefusesWithoutCaseAccess(): void {
		$this->stored[DisclosureReportSwitches::PARTIES] = 'true';
		$this->readableCases = [];
		$this->report->expects(self::never())->method('forCase');

		$response = $this->controller(uid: 'handler')->show(id: 'case-x');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertSame('case-not-readable', $response->getData()['error']);
		self::assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(uid: null)->show(id: 'case-x')->getStatus());
	}//end testPartiesRefusesWithoutCaseAccess()

	/**
	 * REQ-WRR-007: switched on and readable, the report answers the engine's figures, and the engine's file for an export format.
	 *
	 * @return void
	 */
	public function testPartiesAnswersTheEngineFiguresAndItsExport(): void {
		$this->stored[DisclosureReportSwitches::PARTIES] = 'true';
		$report = ['mails' => 1, 'unreadable' => 0, 'senders' => [['address' => 'a@b.nl', 'count' => 1]], 'recipients' => [], 'domains' => []];
		$this->report->method('forCase')->with('case-x')->willReturn($report);
		$this->report->method('export')->with('case-x', 'xlsx')->willReturn(['mime' => 'application/xlsx', 'filename' => 'mail-parties.xlsx', 'bytes' => 'PK-bytes']);

		$json = $this->controller(uid: 'handler')->show(id: 'case-x');
		self::assertSame(Http::STATUS_OK, $json->getStatus());
		self::assertSame(['case' => 'case-x'] + $report, $json->getData());

		$file = $this->controller(uid: 'handler', params: ['format' => 'xlsx'])->show(id: 'case-x');
		self::assertInstanceOf(DataDownloadResponse::class, $file);
		self::assertSame('PK-bytes', $file->render());
		self::assertStringContainsString('mail-parties.xlsx', $file->getHeaders()['Content-Disposition']);
	}//end testPartiesAnswersTheEngineFiguresAndItsExport()

	/**
	 * A format the engine does not offer is refused with 400.
	 *
	 * @return void
	 */
	public function testAnUnofferedFormatAnswers400(): void {
		$this->stored[DisclosureReportSwitches::PARTIES] = 'true';
		$this->report->expects(self::never())->method('export');

		$response = $this->controller(uid: 'handler', params: ['format' => 'docx'])->show(id: 'case-x');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame('format-not-offered', $response->getData()['error']);
	}//end testAnUnofferedFormatAnswers400()

	/**
	 * The engine refusing the caller's read answers 403; an engine failure answers a JSON 500.
	 *
	 * @return void
	 */
	public function testAnEngineRefusalOrFailureAnswersJson(): void {
		$this->stored[DisclosureReportSwitches::PARTIES] = 'true';
		$this->report->method('forCase')->willReturnOnConsecutiveCalls(
			self::throwException(new NotAuthorizedException('no read')),
			self::throwException(new RuntimeException('The mail-parties report template is not installed.'))
		);

		$refused = $this->controller(uid: 'handler')->show(id: 'case-x');
		self::assertSame(Http::STATUS_FORBIDDEN, $refused->getStatus());
		self::assertSame('not-readable', $refused->getData()['error']);

		$failed = $this->controller(uid: 'handler')->show(id: 'case-x');
		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $failed->getStatus());
		self::assertSame('report-failed', $failed->getData()['error']);
	}//end testAnEngineRefusalOrFailureAnswersJson()

	/**
	 * The CSV is a plain link on the page, which carries no CSRF token.
	 *
	 * @return void
	 */
	public function testTheCsvLinkNeedsNoCsrfToken(): void {
		$attributes = (new \ReflectionMethod(MailPartiesReportController::class, 'show'))->getAttributes(NoCSRFRequired::class);
		self::assertCount(expectedCount: 1, haystack: $attributes, message: 'a download link answers 412 when show() asks for a CSRF token');
	}//end testTheCsvLinkNeedsNoCsrfToken()
}//end class
