<?php

/**
 * WooCollectionController coverage tests
 *
 * The guards and refusals of the corpus endpoints over doubled services: no
 * user, a source that cannot be searched, OpenRegister away, and the sentence
 * every refusal reason answers with.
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
 * @spec openspec/specs/woo-case-type/spec.md#requirement-the-selecting-query-is-saved-and-can-be-re-run-req-wrc-004
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\WooCollectionController;
use OCA\Dossiq\Disclosure\DisclosureCorpusRefused;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureCollectionInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureCollectionQueriesInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureSearchPlansInterface;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Coverage tests for WooCollectionController.
 */
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureCorpusRefused::class)]
#[CoversClass(\OCA\Dossiq\Controller\WooCollectionController::class)]
class WooCollectionControllerCoverageTest extends TestCase {

	/**
	 * @var DisclosureSearchPlansInterface&MockObject
	 */
	private DisclosureSearchPlansInterface $plans;

	/**
	 * @var DisclosureCollectionInterface&MockObject
	 */
	private DisclosureCollectionInterface $collection;

	/**
	 * @var DisclosureCollectionQueriesInterface&MockObject
	 */
	private DisclosureCollectionQueriesInterface $queries;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->plans = $this->createMock(originalClassName: DisclosureSearchPlansInterface::class);
		$this->collection = $this->createMock(originalClassName: DisclosureCollectionInterface::class);
		$this->queries = $this->createMock(originalClassName: DisclosureCollectionQueriesInterface::class);
	}//end setUp()

	/**
	 * A controller with a permitted user, or none.
	 *
	 * @param bool $loggedIn Whether a user is logged in.
	 *
	 * @return WooCollectionController
	 */
	private function controller(bool $loggedIn = true): WooCollectionController {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($loggedIn === true ? $user : null);

		$guard = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$guard->method('allowsRead')->willReturn(true);
		$guard->method('allowsHandle')->willReturn(true);

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new WooCollectionController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			plans: $this->plans,
			collection: $this->collection,
			queries: $this->queries,
			accessGuard: $guard,
			userSession: $session,
			l10n: $l10n,
		);
	}//end controller()

	/**
	 * Without a user nothing is read and the answer is 401.
	 *
	 * @return void
	 */
	public function testWithoutAUserIs401(): void {
		$this->collection->expects($this->never())->method('report');

		$response = $this->controller(loggedIn: false)->report(id: 'case-1');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'not_authenticated'], actual: $response->getData());
	}//end testWithoutAUserIs401()

	/**
	 * A re-run whose source refuses is 503 with the refusal code.
	 *
	 * @return void
	 */
	public function testARerunTheSourceRefusesIs503(): void {
		$this->queries->expects($this->once())
			->method('rerun')
			->with('case-1', 'q-1', 'anna')
			->willReturn(['refusal' => 'source_offline', 'rows' => []]);

		$response = $this->controller()->rerun(id: 'case-1', queryId: 'q-1');

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		$this->assertSame(
			expected: ['error' => 'source_offline', 'message' => 'This source cannot be searched now.'],
			actual: $response->getData()
		);
	}//end testARerunTheSourceRefusesIs503()

	/**
	 * A re-run that answers returns its rows.
	 *
	 * @return void
	 */
	public function testARerunReturnsItsRows(): void {
		$this->queries->method('rerun')->willReturn(['refusal' => '', 'rows' => [['id' => 'd1']]]);

		$response = $this->controller()->rerun(id: 'case-1', queryId: 'q-1');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['rows' => [['id' => 'd1']]], actual: $response->getData());
	}//end testARerunReturnsItsRows()

	/**
	 * OpenRegister away is 503 unavailable.
	 *
	 * @return void
	 */
	public function testOpenRegisterAwayIs503(): void {
		$this->collection->method('report')->willThrowException(new RuntimeException('no OpenRegister'));

		$response = $this->controller()->report(id: 'case-1');

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		$this->assertSame(
			expected: ['error' => 'unavailable', 'message' => 'OpenRegister is not available.'],
			actual: $response->getData()
		);
	}//end testOpenRegisterAwayIs503()

	/**
	 * Every refusal reason answers its own sentence, with the refusal's status.
	 *
	 * @param string $reason   The refusal reason.
	 * @param string $sentence The sentence it answers.
	 *
	 * @return void
	 */
	#[DataProvider('refusals')]
	public function testARefusalAnswersItsSentence(string $reason, string $sentence): void {
		$this->collection->method('report')->willThrowException(new DisclosureCorpusRefused(reason: $reason, status: 422));

		$response = $this->controller()->report(id: 'case-1');

		$this->assertSame(expected: 422, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => $reason, 'message' => $sentence], actual: $response->getData());
	}//end testARefusalAnswersItsSentence()

	/**
	 * The refusal reasons and their sentences.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function refusals(): array {
		return [
			'custodians' => ['plan_incomplete_custodians', 'Name at least one person or function whose files are searched.'],
			'systems' => ['plan_incomplete_systems', 'Pick at least one system to search.'],
			'period' => ['plan_incomplete_period', 'Give the period to search, with the start before the end.'],
			'terms' => ['plan_incomplete_terms', 'Enter what to search for.'],
			'assessed' => ['document_assessed', 'This document is already assessed, so it cannot be set aside.'],
			'excluded' => ['document_excluded', 'This document is already set aside.'],
			'not on case' => ['document_not_on_case', 'This document is not on the case.'],
			'unknown reason' => ['unknown_reason', 'Pick why the document is set aside.'],
			'template' => ['template_not_found', 'This template is gone, or you may not use it. Pick another one or fill in the plan yourself.'],
			'query' => ['query_not_found', 'This search is not stored on this case.'],
			'source' => ['unknown_source', 'This source is not known.'],
			'anything else' => ['something_new', 'This could not be done.'],
		];
	}//end refusals()
}//end class
