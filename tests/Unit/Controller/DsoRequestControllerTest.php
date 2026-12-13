<?php

/**
 * DsoRequestController Unit Tests
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dso-omgevingsloket/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\DsoRequestController;
use OCA\Dossiq\Kernel\Contracts\DsoObjectRepositoryInterface;
use OCA\Dossiq\Service\Intake\IntakeSourceRecords;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\AppFramework\Http;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The case page reads the DSO request behind a case it may read, and nothing else.
 *
 * @spec openspec/specs/dso-omgevingsloket/spec.md
 */
class DsoRequestControllerTest extends TestCase {

	/**
	 * A controller over a fixed case and a fixed set of intake records.
	 *
	 * @param array<string, mixed>|null $case     The case the repository answers, null when unreadable.
	 * @param array<string, mixed>      $records  The intake records by id.
	 * @param bool                      $loggedIn Whether a user is logged in.
	 *
	 * @return DsoRequestController
	 */
	private function controller(?array $case, array $records = [], bool $loggedIn = true): DsoRequestController {
		$repository = $this->createMock(originalClassName: DsoObjectRepositoryInterface::class);
		$repository->method('findZaak')->willReturn($case);

		$objectService = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objectService->method('find')->willReturnCallback(
			function (int|string $id, mixed ...$rest) use ($records): ?ObjectEntityInterface {
				if (isset($records[$id]) === false) {
					return null;
				}

				$entity = $this->createMock(originalClassName: ObjectEntityInterface::class);
				$entity->method('jsonSerialize')->willReturn($records[$id]);
				return $entity;
			}
		);
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('verzoek');

		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($loggedIn === true ? $this->createMock(originalClassName: IUser::class) : null);

		return new DsoRequestController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			repository: $repository,
			records: new IntakeSourceRecords(
				objectService: $objectService,
				appConfig: $appConfig,
				logger: $this->createMock(originalClassName: LoggerInterface::class)
			),
			userSession: $session
		);
	}//end controller()

	/**
	 * A DSO case answers its request's summary with the reference.
	 *
	 * @return void
	 */
	public function testShowAnswersTheSummary(): void {
		$response = $this->controller(
			case: ['id' => 'case-1', 'permitApplicationRef' => 'req-1'],
			records: ['req-1' => ['identificatie' => 'OLO-1', 'activiteiten' => [['naam' => 'Bouwen', 'regelkwalificatie' => 'vergunningplicht']]]]
		)->show(caseId: 'case-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		$data = $response->getData();
		self::assertSame('req-1', $data['reference']);
		self::assertSame('OLO-1', $data['identifier']);
		self::assertSame('vergunningplicht', $data['activities'][0]['ruleQualification']);
	}//end testShowAnswersTheSummary()

	/**
	 * Unreadable cases, cases from elsewhere and missing requests answer 404; no user answers 401.
	 *
	 * @return void
	 */
	public function testRefusals(): void {
		self::assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(case: ['permitApplicationRef' => 'req-1'], loggedIn: false)->show(caseId: 'c')->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller(case: null)->show(caseId: 'c')->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller(case: ['permitApplicationRef' => ''])->show(caseId: 'c')->getStatus());

		$missing = $this->controller(case: ['permitApplicationRef' => 'gone'])->show(caseId: 'c');
		self::assertSame(Http::STATUS_NOT_FOUND, $missing->getStatus());
		self::assertSame('gone', $missing->getData()['reference']);
	}//end testRefusals()
}//end class
