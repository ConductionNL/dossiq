<?php

/**
 * Tests for ZgwRequestParts: the body, path uuid and base url of a ZGW request.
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

use OCA\Dossiq\Service\Zgw\ZgwRequestParts;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Serves `php://input` from a string.
 */
final class ZgwRequestPartsInput {

	/**
	 * What php://input holds.
	 *
	 * @var string
	 */
	public static string $input = '';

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
 * JSON first with the route keys merged back, the parameters otherwise, read
 * once; a field replaced only once read; the path uuid; the base url.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwRequestParts::class)]
final class ZgwRequestPartsTest extends TestCase {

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
		ZgwRequestPartsInput::$input = $input;
		stream_wrapper_unregister('php');
		stream_wrapper_register('php', ZgwRequestPartsInput::class);
		try {
			return $read();
		} finally {
			stream_wrapper_restore('php');
		}
	}//end served()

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
	 * The JSON body keeps its own fields; of the parameters only the route keys come back, over the body's.
	 *
	 * @return void
	 */
	public function testTheJsonBodyTakesOnlyTheRouteKeysFromTheParameters(): void {
		$parts   = new ZgwRequestParts();
		$request = $this->request(params: ['uuid' => 'route', 'resource' => 'zaken', 'rollen' => []]);

		$body = $this->served(input: '{"uuid":"body","rollen":["r-1"]}', read: fn () => $parts->body(request: $request));

		$this->assertSame(expected: ['uuid' => 'route', 'rollen' => ['r-1'], 'resource' => 'zaken'], actual: $body);
	}//end testTheJsonBodyTakesOnlyTheRouteKeysFromTheParameters()

	/**
	 * Without JSON the parameters are the body, and the first answer is kept.
	 *
	 * @return void
	 */
	public function testWithoutJsonTheParametersAreTheBodyAndAreKept(): void {
		$parts = new ZgwRequestParts();

		$first  = $this->served(input: 'titel=x', read: fn () => $parts->body(request: $this->request(params: ['titel' => 'x'])));
		$second = $this->served(input: '{"titel":"y"}', read: fn () => $parts->body(request: $this->request(params: ['titel' => 'z'])));

		$this->assertSame(expected: ['titel' => 'x'], actual: $first);
		$this->assertSame(expected: ['titel' => 'x'], actual: $second);
	}//end testWithoutJsonTheParametersAreTheBodyAndAreKept()

	/**
	 * A field is replaced in a body that was read, and ignored before.
	 *
	 * @return void
	 */
	public function testAFieldIsReplacedOnceTheBodyIsRead(): void {
		$parts = new ZgwRequestParts();

		$parts->replaceField(key: 'a', value: 9);
		$first = $this->served(input: '{"a":1}', read: fn () => $parts->body(request: $this->request(params: [])));
		$parts->replaceField(key: 'a', value: 9);

		$this->assertSame(expected: ['a' => 1], actual: $first);
		$this->assertSame(expected: ['a' => 9], actual: $parts->body(request: $this->request(params: [])));
	}//end testAFieldIsReplacedOnceTheBodyIsRead()

	/**
	 * The path's first uuid, else the injected one; and the base url of the resource.
	 *
	 * @return void
	 */
	public function testThePathUuidAndTheBaseUrl(): void {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getRequestUri')->willReturn('/api/zgw/zaken/v1/rollen/0f0e0d0c-1111-2222-3333-444455556666');
		$request->method('getServerProtocol')->willReturn('http');
		$request->method('getServerHost')->willReturn('localhost:8080');
		$parts = new ZgwRequestParts();

		$this->assertSame(expected: '0f0e0d0c-1111-2222-3333-444455556666', actual: $parts->pathUuid(request: $request, uuid: 'injected'));
		$this->assertSame(
			expected: 'http://localhost:8080/index.php/apps/dossiq/api/zgw/zaken/v1/rollen',
			actual: $parts->baseUrl(request: $request, zgwApi: 'zaken', resource: 'rollen')
		);
	}//end testThePathUuidAndTheBaseUrl()

	/**
	 * A path without a uuid answers the injected one.
	 *
	 * @return void
	 */
	public function testAPathWithoutAUuidAnswersTheInjectedOne(): void {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getRequestUri')->willReturn('/api/zgw/zaken/v1/rollen');

		$this->assertSame(expected: 'injected', actual: (new ZgwRequestParts())->pathUuid(request: $request, uuid: 'injected'));
	}//end testAPathWithoutAUuidAnswersTheInjectedOne()

	/**
	 * An empty php://input is no JSON body: the parameters are the body.
	 *
	 * @return void
	 */
	public function testAnEmptyInputLeavesTheParametersAsTheBody(): void {
		$parts = new ZgwRequestParts();

		$body = $this->served(input: '', read: fn () => $parts->body(request: $this->request(params: ['uuid' => 'route', 'titel' => 'x'])));

		$this->assertSame(expected: ['uuid' => 'route', 'titel' => 'x'], actual: $body);
	}//end testAnEmptyInputLeavesTheParametersAsTheBody()
}//end class
