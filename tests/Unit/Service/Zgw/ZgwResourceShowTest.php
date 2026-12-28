<?php

/**
 * Tests for ZgwResourceShow: one object of a ZGW resource.
 *
 * @category  Tests
 * @package   OCA\Dossiq\Tests\Unit\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\ZgwService;
use OCA\Dossiq\Service\Zgw\DecidiqBesluitRecords;
use OCA\Dossiq\Service\Zgw\ResourceRoute;
use OCA\Dossiq\Service\Zgw\ZgwResourceShow;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;

/**
 * decidiq first, the mapped schema second, and the ZGW service's answers when nothing is found.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceRoute::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwFieldMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwOutboundMapping::class)]
#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwResourceShow::class)]
final class ZgwResourceShowTest extends TestCase {

	use StubsZgwServiceParts;

	/**
	 * The ids the local store was asked for.
	 *
	 * @var string[]
	 */
	private array $found = [];

	/**
	 * The reader over a local store holding only 'local', and a ZGW service whose answers are markers.
	 *
	 * @return ZgwResourceShow
	 */
	private function reader(): ZgwResourceShow {
		$found = &$this->found;
		$store = new class($found) {
			/**
			 * @param array $found The recorded ids.
			 */
			public function __construct(private array &$found) {
			}

			/**
			 * @param string $id      The id.
			 * @param mixed  $options The find options.
			 *
			 * @return array|null The row.
			 */
			public function find(string $id, mixed $options = null): ?array {
				$this->found[] = $id;
				return match ($id) {
					'local' => ['id' => 'local'],
					default => null,
				};
			}
		};

		$zgw = $this->createMock(originalClassName: ZgwService::class);
		$this->partsOf($zgw)->method('baseUrl')->willReturn('https://host.example/besluiten');
		$this->mappingOf($zgw)->method('outboundEntity')->willReturn((object)['name' => 'out']);
		$this->mappingOf($zgw)->method('outbound')->willReturnCallback(
			static fn (array $objectData): array => ['url' => $objectData['id']]
		);
		$this->answersOf($zgw)->method('notFound')->willReturn(new JSONResponse(data: ['detail' => 'Not found'], statusCode: 404));

		return new ZgwResourceShow(zgw: $zgw, objectService: $store, logger: new NullLogger());
	}//end reader()

	/**
	 * A route on one besluit.
	 *
	 * @param string $uuid The besluit.
	 *
	 * @return ResourceRoute
	 */
	private function route(string $uuid): ResourceRoute {
		$request = $this->createMock(originalClassName: IRequest::class);

		return new ResourceRoute(request: $request, api: 'besluiten', resource: 'besluiten', uuid: $uuid);
	}//end route()

	/**
	 * decidiq's records holding 'decidiq' only.
	 *
	 * @return DecidiqBesluitRecords
	 */
	private function records(): DecidiqBesluitRecords {
		$records = $this->createMock(originalClassName: DecidiqBesluitRecords::class);
		$records->method('find')->willReturnCallback(
			static fn (string $uuid): ?array => match ($uuid) {
				'decidiq' => ['id' => 'decidiq'],
				default => null,
			}
		);

		return $records;
	}//end records()

	/**
	 * A besluit decidiq holds is shown from decidiq and the local store is never read.
	 *
	 * @return void
	 */
	public function testDecidiqIsReadFirst(): void {
		$config   = ['sourceRegister' => '5', 'sourceSchema' => '50'];
		$response = $this->reader()->show(route: $this->route(uuid: 'decidiq'), mappingConfig: $config, records: $this->records());

		self::assertSame(expected: ['url' => 'decidiq'], actual: $response->getData());
		self::assertSame(expected: [], actual: $this->found);
	}//end testDecidiqIsReadFirst()

	/**
	 * What decidiq lacks is read from the mapped schema; what neither holds is the service's 404.
	 *
	 * @return void
	 */
	public function testTheMappedSchemaIsReadSecondAndNothingIsA404(): void {
		$reader = $this->reader();
		$config = ['sourceRegister' => '5', 'sourceSchema' => '50'];

		$local = $reader->show(route: $this->route(uuid: 'local'), mappingConfig: $config, records: $this->records());
		$gone  = $reader->show(route: $this->route(uuid: 'gone'), mappingConfig: $config, records: null);

		self::assertSame(expected: ['url' => 'local'], actual: $local->getData());
		self::assertSame(expected: 404, actual: $gone->getStatus());
		self::assertSame(expected: ['local', 'gone'], actual: $this->found);
	}//end testTheMappedSchemaIsReadSecondAndNothingIsA404()
}//end class
