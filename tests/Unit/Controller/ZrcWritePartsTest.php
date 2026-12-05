<?php

/**
 * ZrcWriteParts Tests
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
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Controller\Support\ZrcCaseParts;
use OCA\Dossiq\Controller\Support\ZrcWriteParts;
use OCA\Dossiq\Kernel\Contracts\CaseRelationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentJoinHomingInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZrcStatusEffectsInterface;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use Psr\Log\LoggerInterface;

/**
 * The scope check the create checks and the delete route share, and the forbidden answer behind it
 * (method-decomposition 8zc1).
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZrcWritePartsTest extends TestCase {

	use StubsObjectStoreBridge;

	use StubsZgwServiceParts;

	/**
	 * A consumer holding the ZRC scope passes; one without it gets the 403 permission_denied answer.
	 *
	 * @return void
	 */
	public function testAMissingScopeIsAnsweredForbidden(): void {
		$request = $this->createMock(originalClassName: IRequest::class);
		$zgw     = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$this->authOf($zgw)->expects($this->exactly(count: 2))->method('hasScope')
			->with($request, 'zrc', 'zaken.verwijderen')
			->willReturnOnConsecutiveCalls(true, false);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$parts = new ZrcWriteParts(
			caseParts: new ZrcCaseParts(
				zgwService: $zgw,
				request: $request,
				l10n: $l10n,
				caseRelationService: $this->createMock(originalClassName: CaseRelationServiceInterface::class),
				mappings: $this->createMock(originalClassName: ZgwMappingServiceInterface::class),
				logger: $this->createMock(originalClassName: LoggerInterface::class),
				openRegister: $this->bridgeOf($zgw)
			),
			statusEffects: $this->createMock(originalClassName: ZrcStatusEffectsInterface::class),
			joinHoming: $this->createMock(originalClassName: DocumentJoinHomingInterface::class)
		);

		$this->assertNull(actual: $parts->scopeDenial(scope: 'zaken.verwijderen'));

		$denied = $parts->scopeDenial(scope: 'zaken.verwijderen');
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $denied?->getStatus());
		$this->assertSame(
			expected: ['detail' => 'You do not have the correct permissions for this action.', 'code' => 'permission_denied'],
			actual: $denied?->getData()
		);
	}//end testAMissingScopeIsAnsweredForbidden()
}//end class
