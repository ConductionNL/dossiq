<?php

/**
 * Own test for ZrcCreateChecks, the checks a ZRC create passes before its save
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Controller\Support\ZrcCreateChecks;
use OCA\Dossiq\Kernel\Contracts\DocumentJoinHomingInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwBusinessRulesServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZrcStatusEffectsInterface;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\Dossiq\Tests\Unit\Support\ZgwWriteCheckArguments;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Service\Zgw\ZgwParentStateResolver;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;

/**
 * The rules run on an open and a closed zaak, the status and join refusals, and the join's case.
 *
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\ZrcCreateChecks::class)]
#[UsesClass(\OCA\Dossiq\Service\ZgwWriteCheck::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwParentStateResolver::class)]
final class ZrcCreateChecksTest extends TestCase {
	use StubsZgwServiceParts;
	use StubsObjectStoreBridge;


	/**
	 * The ZGW service.
	 *
	 * @var ZgwServiceInterface&MockObject
	 */
	private ZgwServiceInterface $zgw;

	/**
	 * What a new status does to its zaak.
	 *
	 * @var ZrcStatusEffectsInterface&MockObject
	 */
	private ZrcStatusEffectsInterface $status;

	/**
	 * The join's folder check.
	 *
	 * @var DocumentJoinHomingInterface&MockObject
	 */
	private DocumentJoinHomingInterface $homing;

	/**
	 * The denied response the controller hands in.
	 *
	 * @var JSONResponse
	 */
	private JSONResponse $denied;

	/**
	 * The scopes the consumer holds, by name; absent means held.
	 *
	 * @var array<string, bool>
	 */
	private array $scopes = [];

	/**
	 * The scopes asked, in order.
	 *
	 * @var list<string>
	 */
	private array $asked = [];

	/**
	 * Set up the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->zgw = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$this->status = $this->createMock(originalClassName: ZrcStatusEffectsInterface::class);
		$this->homing = $this->createMock(originalClassName: DocumentJoinHomingInterface::class);
		$this->denied = new JSONResponse(data: ['code' => 'permission_denied'], statusCode: 403);
	}//end setUp()

	/**
	 * An open zaak runs the rules without asking for the forced scope; a closed one passes what the consumer holds.
	 *
	 * @return void
	 */
	public function testTheRulesKnowWhetherTheZaakIsClosed(): void {
		$rules = $this->createMock(originalClassName: ZgwBusinessRulesServiceInterface::class);
		$seen = [];
		$rules->method('validate')->willReturnCallback(ZgwWriteCheckArguments::spread(callback:
			static function (...$args) use (&$seen): array {
				$seen[] = [$args[8], $args[9]];
				return ['valid' => true];
			}
		));
		$this->resourcesOf($this->zgw)->method('rules')->willReturn($rules);
		$parentState = $this->createMock(originalClassName: ZgwParentStateResolver::class);
		$parentState->method('resolveZaakClosedFromBody')->willReturnOnConsecutiveCalls(false, true);
		$this->scopes['zaken.geforceerd-bijwerken'] = false;

		$checks = $this->checks(parentState: $parentState);
		$this->assertSame(expected: ['valid' => true], actual: $checks->rulesResult(resource: 'statussen', body: [], mappingConfig: []));
		$checks->rulesResult(resource: 'statussen', body: [], mappingConfig: []);

		$this->assertSame(expected: [[false, true], [true, false]], actual: $seen);
		$this->assertSame(expected: ['zaken.geforceerd-bijwerken'], actual: $this->asked);
	}//end testTheRulesKnowWhetherTheZaakIsClosed()

	/**
	 * A reopen without zaken.heropenen is denied; an eindstatus over documents without usage rights is a 400.
	 *
	 * @return void
	 */
	public function testAStatusIsRefusedForAReopenOrMissingUsageRights(): void {
		$this->status->method('isReopenAttempt')->willReturnOnConsecutiveCalls(true, false);
		$this->status->method('unsetUsageRightsRefusal')->willReturn(['detail' => 'usage rights']);
		$this->scopes['zaken.heropenen'] = false;

		$checks = $this->checks();
		$this->assertSame(
			expected: $this->denied,
			actual: $checks->saveRefusal(resource: 'statussen', originalBody: ['a' => 1], body: [])
		);

		$usage = $checks->saveRefusal(resource: 'statussen', originalBody: ['a' => 1], body: []);
		$this->assertSame(expected: 400, actual: $usage->getStatus());
		$this->assertSame(expected: ['detail' => 'usage rights'], actual: $usage->getData());
		$this->assertSame(expected: ['zaken.heropenen'], actual: $this->asked);
	}//end testAStatusIsRefusedForAReopenOrMissingUsageRights()

	/**
	 * A join to a case without a folder is a 422 naming why; other resources pass.
	 *
	 * @return void
	 */
	public function testAJoinNeedsACaseWithAFolder(): void {
		$this->homing->expects($this->once())->method('refusal')->with('https://x/zaken/1')->willReturn('no folder');

		$checks = $this->checks();
		$this->assertNull(actual: $checks->saveRefusal(resource: 'rollen', originalBody: [], body: []));

		$join = $checks->saveRefusal(resource: 'zaakinformatieobjecten', originalBody: ['zaak' => 'https://x/zaken/1'], body: []);
		$this->assertSame(expected: 422, actual: $join->getStatus());
		$this->assertSame(expected: ['detail' => 'no folder'], actual: $join->getData());
	}//end testAJoinNeedsACaseWithAFolder()

	/**
	 * The join's case is read from the body as sent first, in either spelling, then from the body after the rules.
	 *
	 * @return void
	 */
	public function testTheJoinCaseComesFromTheBodyAsSentFirst(): void {
		$checks = $this->checks();

		$this->assertSame(expected: 'a', actual: $checks->joinCaseUrl(originalBody: ['zaak' => 'a', 'case' => 'b'], body: ['zaak' => 'c']));
		$this->assertSame(expected: 'b', actual: $checks->joinCaseUrl(originalBody: ['case' => 'b'], body: ['zaak' => 'c']));
		$this->assertSame(expected: 'd', actual: $checks->joinCaseUrl(originalBody: [], body: ['case' => 'd']));
		$this->assertSame(expected: '', actual: $checks->joinCaseUrl(originalBody: [], body: []));
	}//end testTheJoinCaseComesFromTheBodyAsSentFirst()

	/**
	 * The checks over the test's collaborators.
	 *
	 * @param ZgwParentStateResolver|null $parentState The parent state answers; the real resolver when null.
	 *
	 * @return ZrcCreateChecks
	 */
	private function checks(?ZgwParentStateResolver $parentState=null): ZrcCreateChecks {
		return new ZrcCreateChecks(
			zgwService: $this->zgw,
			statusEffects: $this->status,
			joinHoming: $this->homing,
			scopeDenial: function (string $scope): ?JSONResponse {
				$this->asked[] = $scope;
				if (($this->scopes[$scope] ?? true) === false) {
					return $this->denied;
				}

				return null;
			},
			parentState: $parentState ?? new ZgwParentStateResolver(zgwMappingService: $this->createMock(originalClassName: ZgwMappingServiceInterface::class), logger: $this->createMock(originalClassName: LoggerInterface::class)),
			openRegister: $this->bridgeOf($this->zgw)
		);
	}//end checks()
}//end class
