<?php

/**
 * A request with the headers and server values a test names.
 *
 * PHPUnit's mock of `IRequest` cannot carry the `server` values: they are a
 * read-only property Nextcloud's request answers through `__get()`, which the
 * interface only declares as `@property-read`. Code that must read the
 * connection's own `REMOTE_ADDR` (not the forwarded client
 * `getRemoteAddress()` answers behind a trusted proxy) reads it there, so the
 * tests need a request that really holds it.
 *
 * Every other method answers an empty or neutral value.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Support;

use OCP\IRequest;

/**
 * A request holding named headers and server values.
 */
class ConnectionRequest implements IRequest {

	/**
	 * Constructor.
	 *
	 * @param array<string, string> $headers The headers, by name.
	 * @param array<string, mixed>  $server  The server values, as `$_SERVER` holds them.
	 */
	public function __construct(
		private readonly array $headers = [],
		public readonly array $server = [],
	) {
	}//end __construct()

	/**
	 * A header, '' when absent.
	 *
	 * @param string $name The header name.
	 *
	 * @return string
	 */
	public function getHeader(string $name): string {
		return ($this->headers[$name] ?? '');
	}//end getHeader()

	/**
	 * No parameters.
	 *
	 * @param string $key     The key.
	 * @param mixed  $default The default.
	 *
	 * @return mixed
	 */
	public function getParam(string $key, $default = null) {
		return $default;
	}//end getParam()

	/**
	 * No parameters.
	 *
	 * @return array<string, mixed>
	 */
	public function getParams(): array {
		return [];
	}//end getParams()

	/**
	 * Always GET.
	 *
	 * @return string
	 */
	public function getMethod(): string {
		return 'GET';
	}//end getMethod()

	/**
	 * No uploads.
	 *
	 * @param string $key The key.
	 *
	 * @return null
	 */
	public function getUploadedFile(string $key) {
		return null;
	}//end getUploadedFile()

	/**
	 * No environment.
	 *
	 * @param string $key The key.
	 *
	 * @return null
	 */
	public function getEnv(string $key) {
		return null;
	}//end getEnv()

	/**
	 * No cookies.
	 *
	 * @param string $key The key.
	 *
	 * @return null
	 */
	public function getCookie(string $key) {
		return null;
	}//end getCookie()

	/**
	 * No CSRF token.
	 *
	 * @return bool
	 */
	public function passesCSRFCheck(): bool {
		return false;
	}//end passesCSRFCheck()

	/**
	 * No strict cookie.
	 *
	 * @return bool
	 */
	public function passesStrictCookieCheck(): bool {
		return false;
	}//end passesStrictCookieCheck()

	/**
	 * No lax cookie.
	 *
	 * @return bool
	 */
	public function passesLaxCookieCheck(): bool {
		return false;
	}//end passesLaxCookieCheck()

	/**
	 * A fixed id.
	 *
	 * @return string
	 */
	public function getId(): string {
		return 'connection-request';
	}//end getId()

	/**
	 * The connection's own address; no proxy is resolved here.
	 *
	 * @return string
	 */
	public function getRemoteAddress(): string {
		return (string)($this->server['REMOTE_ADDR'] ?? '');
	}//end getRemoteAddress()

	/**
	 * Always https.
	 *
	 * @return string
	 */
	public function getServerProtocol(): string {
		return 'https';
	}//end getServerProtocol()

	/**
	 * Always HTTP/1.1.
	 *
	 * @return string
	 */
	public function getHttpProtocol(): string {
		return 'HTTP/1.1';
	}//end getHttpProtocol()

	/**
	 * The root.
	 *
	 * @return string
	 */
	public function getRequestUri(): string {
		return '/';
	}//end getRequestUri()

	/**
	 * The root.
	 *
	 * @return string
	 */
	public function getRawPathInfo(): string {
		return '/';
	}//end getRawPathInfo()

	/**
	 * The root.
	 *
	 * @return string
	 */
	public function getPathInfo() {
		return '/';
	}//end getPathInfo()

	/**
	 * The front controller.
	 *
	 * @return string
	 */
	public function getScriptName(): string {
		return '/index.php';
	}//end getScriptName()

	/**
	 * No user agent matches.
	 *
	 * @param array<int, string> $agent The patterns.
	 *
	 * @return bool
	 */
	public function isUserAgent(array $agent): bool {
		return false;
	}//end isUserAgent()

	/**
	 * A fixed host.
	 *
	 * @return string
	 */
	public function getInsecureServerHost(): string {
		return 'localhost';
	}//end getInsecureServerHost()

	/**
	 * A fixed host.
	 *
	 * @return string
	 */
	public function getServerHost(): string {
		return 'localhost';
	}//end getServerHost()

	/**
	 * Nothing to decode.
	 *
	 * @return void
	 */
	public function throwDecodingExceptionIfAny(): void {
	}//end throwDecodingExceptionIfAny()

	/**
	 * No format.
	 *
	 * @return string|null
	 */
	public function getFormat(): ?string {
		return null;
	}//end getFormat()
}//end class
