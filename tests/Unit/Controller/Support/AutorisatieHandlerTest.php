<?php

/**
 * The autorisatie handler verifies the AC caller, checks scope and body, and creates applicaties.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Controller\Support
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\ApplicatieDirectory;
use OCA\Dossiq\Controller\Support\ApplicatieRepresentation;
use OCA\Dossiq\Controller\Support\ApplicatieRules;
use OCA\Dossiq\Controller\Support\AutorisatieHandler;
use OCA\Dossiq\Controller\Support\AutorisatieScopeFields;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;

/**
 * Tests for AutorisatieHandler.
 */
#[CoversClass(AutorisatieHandler::class)]
#[UsesClass(ApplicatieDirectory::class)]
#[UsesClass(ApplicatieRepresentation::class)]
#[UsesClass(ApplicatieRules::class)]
#[UsesClass(AutorisatieScopeFields::class)]
final class AutorisatieHandlerTest extends TestCase {

	use StubsZgwServiceParts;
	/**
	 * The scopes the caller holds.
	 *
	 * @var array<int, string>
	 */
	private array $heldScopes = [];

	/**
	 * The JWT refusal, or null when the token verifies.
	 *
	 * @var JSONResponse|null
	 */
	private ?JSONResponse $authError = null;

	/**
	 * The fake consumer mapper.
	 *
	 * @var object
	 */
	private object $mapper;

	/**
	 * A fresh mapper that records what it creates.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->mapper = new class {
			/**
			 * Every createFromArray argument.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $created = [];

			/**
			 * No consumers are stored.
			 *
			 * @return array<int, object>
			 */
			public function findAll(): array {
				return [];
			}

			/**
			 * Record a create and answer with a stand-in entity.
			 *
			 * @param array<string, mixed> $object The consumer data.
			 *
			 * @return object
			 */
			public function createFromArray(array $object): object {
				$this->created[] = $object;
				return (object) ['created' => $object];
			}
		};
	}//end setUp()

	/**
	 * The handler under test, for a caller whose token names client_id caller-app.
	 *
	 * @return AutorisatieHandler
	 */
	private function handler(): AutorisatieHandler {
		$payload = rtrim(strtr(base64_encode((string) json_encode(['client_id' => 'caller-app'])), '+/', '-_'), '=');
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getHeader')->willReturn('Bearer aaa.' . $payload . '.ccc');

		$zgw = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$this->authOf($zgw)->method('refusal')->willReturnCallback(fn () => $this->authError);
		$this->authOf($zgw)->method('hasScope')->willReturnCallback(
			fn ($req, string $component, string $scope): bool => in_array($scope, $this->heldScopes, true)
		);
		$this->authOf($zgw)->method('consumers')->willReturn($this->mapper);

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);

		return new AutorisatieHandler(zgwService: $zgw, l10n: $l10n, request: $request);
	}//end handler()

	/**
	 * A token that verifies passes client verification.
	 *
	 * @return void
	 */
	public function testVerifyClientPassesAVerifiedToken(): void {
		self::assertNull(actual: $this->handler()->verifyClient());
	}//end testVerifyClientPassesAVerifiedToken()

	/**
	 * A token that does not verify is refused with the JWT refusal itself.
	 *
	 * @return void
	 */
	public function testVerifyClientAnswersTheJwtRefusal(): void {
		$this->authError = new JSONResponse(data: ['detail' => 'bad token'], statusCode: 403);

		self::assertSame(expected: $this->authError, actual: $this->handler()->verifyClient());
	}//end testVerifyClientAnswersTheJwtRefusal()

	/**
	 * The JWT refusal comes before the scope check.
	 *
	 * @return void
	 */
	public function testRequireScopeRefusesAnUnverifiedTokenFirst(): void {
		$this->authError = new JSONResponse(data: ['detail' => 'bad token'], statusCode: 403);
		$this->heldScopes = ['ac.aanmaken'];

		self::assertSame(
			expected: $this->authError,
			actual: $this->handler()->requireScope(scope: 'ac.aanmaken', title: 'Nee')
		);
	}//end testRequireScopeRefusesAnUnverifiedTokenFirst()

	/**
	 * A caller holding the scope may proceed.
	 *
	 * @return void
	 */
	public function testRequireScopePassesACallerHoldingTheScope(): void {
		$this->heldScopes = ['ac.aanmaken'];

		self::assertNull(actual: $this->handler()->requireScope(scope: 'ac.aanmaken', title: 'Nee'));
	}//end testRequireScopePassesACallerHoldingTheScope()

	/**
	 * A caller without the scope gets a 403 naming its client_id and the scope.
	 *
	 * @return void
	 */
	public function testRequireScopeRefusesACallerWithoutTheScope(): void {
		$refusal = $this->handler()->requireScope(scope: 'ac.verwijderen', title: 'Geen toestemming');

		self::assertNotNull(actual: $refusal);
		self::assertSame(expected: 403, actual: $refusal->getStatus());
		$data = $refusal->getData();
		self::assertSame(expected: 'permission_denied', actual: $data['code']);
		self::assertSame(expected: 'Geen toestemming', actual: $data['title']);
		self::assertSame(expected: 'Consumer caller-app heeft scope ac.verwijderen niet.', actual: $data['detail']);
	}//end testRequireScopeRefusesACallerWithoutTheScope()

	/**
	 * HeeftAlleAutorisaties=true from a non-superuser is refused with 403.
	 *
	 * @return void
	 */
	public function testRefuseBodyRefusesSuperuserEscalation(): void {
		$refusal = $this->handler()->refuseBody(body: ['heeftAlleAutorisaties' => true, 'clientIds' => ['x']]);

		self::assertNotNull(actual: $refusal);
		self::assertSame(expected: 403, actual: $refusal->getStatus());
		self::assertSame(expected: 'heeftAlleAutorisaties', actual: $refusal->getData()['invalidParams'][0]['name']);
	}//end testRefuseBodyRefusesSuperuserEscalation()

	/**
	 * A superuser caller passes the escalation check and the rules accept a consistent body.
	 *
	 * @return void
	 */
	public function testRefuseBodyAcceptsASuperuserGrantingEverything(): void {
		$this->heldScopes = ['ac.superuser'];

		self::assertNull(
			actual: $this->handler()->refuseBody(body: ['heeftAlleAutorisaties' => true, 'clientIds' => ['new-app'], 'autorisaties' => []])
		);
	}//end testRefuseBodyAcceptsASuperuserGrantingEverything()

	/**
	 * A body the AC rules reject (ac-002: neither everything nor any autorisatie) is refused with 400.
	 *
	 * @return void
	 */
	public function testRefuseBodyRunsTheAcRules(): void {
		$refusal = $this->handler()->refuseBody(body: ['clientIds' => ['new-app'], 'heeftAlleAutorisaties' => false, 'autorisaties' => []]);

		self::assertNotNull(actual: $refusal);
		self::assertSame(expected: 400, actual: $refusal->getStatus());
	}//end testRefuseBodyRunsTheAcRules()

	/**
	 * Creation stores the body as consumer data through the mapper.
	 *
	 * @return void
	 */
	public function testCreateAutorisatieStoresTheConsumer(): void {
		$body = ['clientIds' => ['new-app'], 'label' => 'New app', 'heeftAlleAutorisaties' => true];

		$created = $this->handler()->createAutorisatie(body: $body);

		self::assertCount(expectedCount: 1, haystack: $this->mapper->created);
		self::assertSame(
			expected: (new ApplicatieRepresentation())->toConsumer(body: $body),
			actual: $this->mapper->created[0]
		);
		self::assertSame(expected: $this->mapper->created[0], actual: $created->created);
	}//end testCreateAutorisatieStoresTheConsumer()
}//end class
