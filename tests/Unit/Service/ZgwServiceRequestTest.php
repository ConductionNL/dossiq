<?php

/**
 * Characterisation of what ZgwService reads from a ZGW request: the body,
 * the uuid in the path and the base url of the resource.
 *
 * @category  Tests
 * @package   OCA\Dossiq\Tests\Unit\Service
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

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Zgw\ZgwCallerAuth;
use OCA\Dossiq\Service\Zgw\ZgwFieldMapping;
use OCA\Dossiq\Service\Zgw\ZgwResourceOperationsFactory;
use OCA\Dossiq\Service\Zgw\ZgwNotifications;
use OCA\Dossiq\Service\Zgw\ZgwRequestParts;
use OCA\Dossiq\Service\ZgwBusinessRulesService;
use OCA\Dossiq\Service\ZgwMappingService;
use OCA\Dossiq\Service\ZgwPaginationHelper;
use OCA\Dossiq\Service\ZgwService;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Serves `php://input` from a string; every other php:// stream is refused.
 */
final class ZgwRequestInputStream {

	/**
	 * What php://input holds.
	 *
	 * @var string
	 */
	public static string $input = '';

	/**
	 * How often php://input was opened.
	 *
	 * @var int
	 */
	public static int $opened = 0;

	/**
	 * The stream context, set by PHP.
	 *
	 * @var resource|null
	 */
	public $context;

	/**
	 * How much has been read.
	 *
	 * @var int
	 */
	private int $offset = 0;

	/**
	 * Open the stream.
	 *
	 * @param string $path The url.
	 *
	 * @return bool Whether it is php://input.
	 */
	public function stream_open(string $path): bool {
		$this->offset = 0;
		self::$opened++;
		return $path === 'php://input';
	}

	/**
	 * Read from it.
	 *
	 * @param int $count How much.
	 *
	 * @return string The bytes.
	 */
	public function stream_read(int $count): string {
		$chunk = substr(self::$input, $this->offset, $count);
		$this->offset += strlen($chunk);
		return $chunk;
	}

	/**
	 * Whether it is all read.
	 *
	 * @return bool At the end.
	 */
	public function stream_eof(): bool {
		return $this->offset >= strlen(self::$input);
	}

	/**
	 * Its stat.
	 *
	 * @return array<int|string, int> Nothing worth knowing.
	 */
	public function stream_stat(): array {
		return [];
	}
}//end class

/**
 * The body read once per request (JSON first, route keys merged back, the
 * parameters when the input is not JSON), a field of it replaced, the uuid
 * taken from the path over the injected one, and the resource's base url.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwRequestParts::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwFieldMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceOperationsFactory::class)]
#[CoversClass(\OCA\Dossiq\Service\ZgwService::class)]
final class ZgwServiceRequestTest extends TestCase {

	/**
	 * Run a read with php://input served from the stub, and put the real php:// streams back before anything is asserted
	 * (PHPUnit's failure diff opens php://memory, which the stub refuses).
	 *
	 * @param string   $input What php://input holds.
	 * @param callable $read  The read.
	 *
	 * @return mixed What the read answers.
	 */
	private function served(string $input, callable $read): mixed {
		ZgwRequestInputStream::$input = $input;
		stream_wrapper_unregister('php');
		stream_wrapper_register('php', ZgwRequestInputStream::class);
		try {
			return $read();
		} finally {
			stream_wrapper_restore('php');
		}
	}//end served()

	/**
	 * A ZGW service over mocks.
	 *
	 * @return ZgwService
	 */
	private function service(): ZgwService {
		return new ZgwService(
			zgwMappingService: $this->createMock(originalClassName: ZgwMappingService::class),
			notifications: $this->createMock(originalClassName: ZgwNotifications::class),
			operations: new ZgwResourceOperationsFactory(pagination: $this->createMock(originalClassName: ZgwPaginationHelper::class), rules: $this->createMock(originalClassName: ZgwBusinessRulesService::class), logger: new NullLogger()),
			callerAuth: $this->createMock(originalClassName: ZgwCallerAuth::class),
			logger: new NullLogger(),
			fieldMapping: new ZgwFieldMapping(mappingService: null),
		);
	}//end service()

	/**
	 * A request answering the given parameters.
	 *
	 * @param array<string, mixed> $params What getParams() answers.
	 *
	 * @return IRequest
	 */
	private function request(array $params): IRequest {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParams')->willReturn(value: $params);
		return $request;
	}//end request()

	/**
	 * A JSON body is decoded as sent, its array values kept, and only the four route keys come back from the parameters.
	 *
	 * @return void
	 */
	public function testAJsonBodyKeepsItsArraysAndTakesTheRouteKeysFromTheParameters(): void {
		$service = $this->service();
		$request = $this->request(
			params: [
				'_route' => 'zgw.index',
				'zgwApi' => 'zaken',
				'resource' => 'zaken',
				'uuid' => 'route-uuid',
				'omschrijving' => 'flattened',
				'other' => 'x',
			]
		);

		$body = $this->served(
			input: json_encode(value: ['omschrijving' => 'Melding', 'uuid' => 'body-uuid', 'statustypen' => ['st-1']]),
			read: fn () => $service->requestParts()->body(request: $request)
		);

		$this->assertSame(
			expected: [
				'omschrijving' => 'Melding',
				'uuid' => 'route-uuid',
				'statustypen' => ['st-1'],
				'_route' => 'zgw.index',
				'zgwApi' => 'zaken',
				'resource' => 'zaken',
			],
			actual: $body
		);
	}//end testAJsonBodyKeepsItsArraysAndTakesTheRouteKeysFromTheParameters()

	/**
	 * The body is read once per service: the second read answers the first, without opening the input again.
	 *
	 * @return void
	 */
	public function testTheBodyIsReadOnce(): void {
		ZgwRequestInputStream::$opened = 0;
		$service = $this->service();

		$first  = $this->served(input: '{"a":1}', read: fn () => $service->requestParts()->body(request: $this->request(params: [])));
		$second = $this->served(input: '{"a":2}', read: fn () => $service->requestParts()->body(request: $this->request(params: ['ignored' => true])));

		$this->assertSame(expected: ['a' => 1], actual: $first);
		$this->assertSame(expected: $first, actual: $second);
		$this->assertSame(expected: 1, actual: ZgwRequestInputStream::$opened);
	}//end testTheBodyIsReadOnce()

	/**
	 * Input that is not JSON (or none) falls back to the request parameters, and that answer is kept too.
	 *
	 * @return void
	 */
	public function testInputThatIsNotJsonFallsBackToTheParameters(): void {
		$service = $this->service();

		$first  = $this->served(input: '{broken', read: fn () => $service->requestParts()->body(request: $this->request(params: ['titel' => 'Formulier'])));
		$second = $this->served(input: '{"titel":"json"}', read: fn () => $service->requestParts()->body(request: $this->request(params: ['titel' => 'Anders'])));
		$empty  = $this->served(input: '', read: fn () => $this->service()->requestParts()->body(request: $this->request(params: ['leeg' => true])));

		$this->assertSame(expected: ['titel' => 'Formulier'], actual: $first);
		$this->assertSame(expected: ['titel' => 'Formulier'], actual: $second);
		$this->assertSame(expected: ['leeg' => true], actual: $empty);
	}//end testInputThatIsNotJsonFallsBackToTheParameters()

	/**
	 * A field replaced in a body already read is what the next read answers; before any read it changes nothing.
	 *
	 * @return void
	 */
	public function testAFieldIsReplacedOnlyInABodyAlreadyRead(): void {
		$service = $this->service();

		$service->requestParts()->replaceField(key: 'informatieobjecttype', value: 'iot-uuid');
		$first = $this->served(input: '{"informatieobjecttype":"Besluit"}', read: fn () => $service->requestParts()->body(request: $this->request(params: [])));

		$service->requestParts()->replaceField(key: 'informatieobjecttype', value: 'iot-uuid');
		$service->requestParts()->replaceField(key: 'nieuw', value: ['x']);
		$second = $service->requestParts()->body(request: $this->request(params: []));

		$this->assertSame(expected: ['informatieobjecttype' => 'Besluit'], actual: $first);
		$this->assertSame(expected: ['informatieobjecttype' => 'iot-uuid', 'nieuw' => ['x']], actual: $second);
	}//end testAFieldIsReplacedOnlyInABodyAlreadyRead()

	/**
	 * The first uuid in the path wins over the injected one, in any case; without one the injected one stays.
	 *
	 * @return void
	 */
	public function testThePathUuidWinsOverTheInjectedOne(): void {
		$path    = $this->createMock(originalClassName: IRequest::class);
		$path->method('getRequestUri')->willReturn(
			value: '/index.php/apps/dossiq/api/zgw/zaken/v1/zaken/AAAAAAAA-1111-2222-3333-444444444444/audittrail/bbbbbbbb-1111-2222-3333-444444444444'
		);
		$none = $this->createMock(originalClassName: IRequest::class);
		$none->method('getRequestUri')->willReturn('/index.php/apps/dossiq/api/zgw/zaken/v1/zaken');

		// The answer moved off ZgwService to the request parts its callers take (zgw-service-split-by-concern 1).
		$parts = new ZgwRequestParts();
		$this->assertSame(expected: 'AAAAAAAA-1111-2222-3333-444444444444', actual: $parts->pathUuid(request: $path, uuid: 'injected'));
		$this->assertSame(expected: 'injected', actual: $parts->pathUuid(request: $none, uuid: 'injected'));
	}//end testThePathUuidWinsOverTheInjectedOne()

	/**
	 * The base url is the request's scheme and host, the app's ZGW route, the API with v1 and the resource.
	 *
	 * @return void
	 */
	public function testTheBaseUrlNamesTheApiAndTheResource(): void {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getServerHost')->willReturn('dossiq.example');
		$request->method('getServerProtocol')->willReturn('https');

		$this->assertSame(
			expected: 'https://dossiq.example/index.php/apps/dossiq/api/zgw/catalogi/v1/zaaktypen',
			actual: $this->service()->requestParts()->baseUrl(request: $request, zgwApi: 'catalogi', resource: 'zaaktypen')
		);
	}//end testTheBaseUrlNamesTheApiAndTheResource()
}//end class
