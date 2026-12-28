<?php

/**
 * Own test for ZrcCreate, the create path of the ZRC API after its refusals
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

use OCA\Dossiq\Controller\Support\ZrcCreate;
use OCA\Dossiq\Controller\Support\ZrcCreateChecks;
use OCA\Dossiq\Controller\Support\ZrcCreateEffects;
use OCA\Dossiq\Controller\Support\ZrcJoinAnswer;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use Psr\Log\LoggerInterface;

/**
 * The rules, the save, the side effects and the answer of a create.
 *
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\ZrcCreate::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcCreateStore::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcJoinAnswer::class)]
#[UsesClass(\OCA\Dossiq\Controller\ZrcCreateRun::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwFieldMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwInboundMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwOutboundMapping::class)]
final class ZrcCreateTest extends TestCase {

	use StubsObjectStoreBridge;

	use StubsZgwServiceParts;

	/**
	 * The resource mapping every create here uses.
	 *
	 * @var array<string, string>
	 */
	private const MAPPING = ['sourceRegister' => '4', 'sourceSchema' => '8'];

	/**
	 * The shared ZGW service.
	 *
	 * @var ZgwServiceInterface&MockObject
	 */
	private ZgwServiceInterface&MockObject $zgw;

	/**
	 * The business rules and before-save checks.
	 *
	 * @var ZrcCreateChecks&MockObject
	 */
	private ZrcCreateChecks&MockObject $checks;

	/**
	 * The side effects of a saved create.
	 *
	 * @var ZrcCreateEffects&MockObject
	 */
	private ZrcCreateEffects&MockObject $effects;

	/**
	 * What the store was asked to save.
	 *
	 * @var array<int, array>
	 */
	private array $saved = [];

	/**
	 * The body the request carries.
	 *
	 * @var array<string, mixed>
	 */
	private array $body = ['omschrijving' => 'sent'];

	/**
	 * Fresh collaborators per test: the body maps in and out unchanged, the store answers `o-1`.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->saved = [];
		$saved       = &$this->saved;
		$store       = new class ($saved) {
			/**
			 * Constructor.
			 *
			 * @param array $saved Where the saves are recorded.
			 */
			public function __construct(private array &$saved) {
			}

			/**
			 * Record a save and answer it with an id.
			 *
			 * @param array             $object  The object.
			 * @param ObjectSaveOptions $options The options.
			 *
			 * @return array
			 */
			public function saveObject(array $object, ObjectSaveOptions $options): array {
				$this->saved[] = $object;
				return $object + ['id' => 'o-1'];
			}
		};

		$this->zgw = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$this->partsOf($this->zgw)->method('body')->willReturnCallback(fn (): array => $this->body);
		$this->bridgeOf($this->zgw)->method('objectService')->willReturn($store);
		$this->mappingOf($this->zgw)->method('inbound')->willReturnArgument(0);
		$this->mappingOf($this->zgw)->method('outbound')->willReturnArgument(0);
		$this->partsOf($this->zgw)->method('baseUrl')->willReturn('https://h/zaken');
		$this->checks  = $this->createMock(originalClassName: ZrcCreateChecks::class);
		$this->effects = $this->createMock(originalClassName: ZrcCreateEffects::class);
	}//end setUp()

	/**
	 * A body the rules refuse is answered as a validation error, and nothing is saved.
	 *
	 * @return void
	 */
	public function testARefusedBodyIsNotSaved(): void {
		$rules = ['valid' => false, 'status' => 400, 'errors' => ['x']];
		$this->checks->method('rulesResult')->with('rollen', ['omschrijving' => 'sent'], self::MAPPING)->willReturn($rules);
		$this->answersOf($this->zgw)->method('validationError')->with($rules)->willReturn(['code' => 'invalid']);
		$this->notificationsOf($this->zgw)->expects($this->never())->method('publish');

		$answer = $this->create()->run(resource: 'rollen', mappingConfig: self::MAPPING);

		$this->assertSame(expected: 400, actual: $answer->getStatus());
		$this->assertSame(expected: ['code' => 'invalid'], actual: $answer->getData());
		$this->assertSame(expected: [], actual: $this->saved);
	}//end testARefusedBodyIsNotSaved()

	/**
	 * A before-save refusal is the answer and nothing is saved; an after-save refusal is the answer after the save.
	 *
	 * @return void
	 */
	public function testASideEffectRefusalIsTheAnswer(): void {
		$this->acceptRules();
		$before = new JSONResponse(data: ['code' => 'before'], statusCode: 400);
		$after  = new JSONResponse(data: ['code' => 'after'], statusCode: 400);
		$this->checks->method('saveRefusal')->willReturnOnConsecutiveCalls($before, null);
		$this->effects->method('afterSave')->willReturn($after);
		$this->notificationsOf($this->zgw)->expects($this->never())->method('publish');

		$this->assertSame(expected: $before, actual: $this->create()->run(resource: 'zaken', mappingConfig: self::MAPPING));
		$this->assertSame(expected: [], actual: $this->saved);
		$this->assertSame(expected: $after, actual: $this->create()->run(resource: 'zaken', mappingConfig: self::MAPPING));
		$this->assertSame(expected: [['omschrijving' => 'enriched']], actual: $this->saved);
	}//end testASideEffectRefusalIsTheAnswer()

	/**
	 * A saved zaak is announced and answered 201 with its related zaken.
	 *
	 * @return void
	 */
	public function testASavedZaakIsAnnouncedAndAnsweredWithItsRelatedCases(): void {
		$this->acceptRules();
		$this->effects->expects($this->once())->method('afterSave')->with($this->anything(), 'o-1', ['omschrijving' => 'enriched', 'id' => 'o-1']);
		$this->effects->method('relatedOf')->willReturn(['r']);
		$this->effects->expects($this->never())->method('linkJoin');
		$this->notificationsOf($this->zgw)->expects($this->once())->method('publish')->with('zaken', 'zaken', 'https://h/zaken/o-1', 'create');

		$answer = $this->create()->run(resource: 'zaken', mappingConfig: self::MAPPING);

		$this->assertSame(expected: 201, actual: $answer->getStatus());
		$this->assertSame(expected: ['r'], actual: $answer->getData()['relevanteAndereZaken']);
	}//end testASavedZaakIsAnnouncedAndAnsweredWithItsRelatedCases()

	/**
	 * A saved join answers its relation and is linked to the zaak and informatieobject it was sent.
	 *
	 * @return void
	 */
	public function testASavedJoinIsEnrichedAndLinked(): void {
		$this->body = ['informatieobject' => 'https://h/io/1'];
		$this->acceptRules();
		$this->checks->method('joinCaseUrl')->willReturn('https://h/zaken/z-1');
		$this->effects->expects($this->once())->method('linkJoin')->with('https://h/zaken/z-1', 'https://h/io/1');
		$this->effects->expects($this->never())->method('relatedOf');

		$answer = $this->create()->run(resource: 'zaakinformatieobjecten', mappingConfig: self::MAPPING);

		$this->assertSame(expected: 201, actual: $answer->getStatus());
		$this->assertSame(expected: ZrcJoinAnswer::RELATION_DISPLAY, actual: $answer->getData()['aardRelatieWeergave']);
	}//end testASavedJoinIsEnrichedAndLinked()

	/**
	 * The rules accept the body and enrich it.
	 *
	 * @return void
	 */
	private function acceptRules(): void {
		$this->checks->method('rulesResult')->willReturn(['valid' => true, 'enrichedBody' => ['omschrijving' => 'enriched']]);
	}//end acceptRules()

	/**
	 * The create path over this test's collaborators.
	 *
	 * @return ZrcCreate
	 */
	private function create(): ZrcCreate {
		return new ZrcCreate(
			zgwService: $this->zgw,
			request: $this->createMock(originalClassName: IRequest::class),
			checks: $this->checks,
			effects: $this->effects,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			openRegister: $this->bridgeOf($this->zgw)
		);
	}//end create()
}//end class
