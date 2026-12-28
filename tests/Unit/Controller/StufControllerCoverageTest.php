<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Tests for the StUF admin REST surface.
 *
 * Covers the outbound vrijBericht send (its required fields, an unknown
 * endpoint, integriq's answer and both failure codes) and the audit-log query
 * (its clamped limit and the optional filters it passes on), and the StUF
 * card message the endpoint list records, translated with its parameters.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Controller
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\StufController;
use OCA\Dossiq\Kernel\Contracts\IntegrationStatusServiceInterface;
use OCA\Dossiq\Kernel\Contracts\StufIntegriqBridgeInterface;
use OCA\Dossiq\Kernel\Contracts\StufRegisterAccessInterface;
use OCA\Dossiq\Service\Stuf\StufException;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The StUF admin endpoints.
 */
#[CoversClass(\OCA\Dossiq\Controller\StufController::class)]
class StufControllerCoverageTest extends TestCase {

	/**
	 * The request parameters the request double answers with.
	 *
	 * @var array<string, mixed>
	 */
	private array $params = [];

	/**
	 * The request double.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest $request;

	/**
	 * The register double.
	 *
	 * @var StufRegisterAccessInterface&MockObject
	 */
	private StufRegisterAccessInterface $register;

	/**
	 * The integriq bridge double.
	 *
	 * @var StufIntegriqBridgeInterface&MockObject
	 */
	private StufIntegriqBridgeInterface $bridge;

	/**
	 * The integration status double.
	 *
	 * @var IntegrationStatusServiceInterface&MockObject
	 */
	private IntegrationStatusServiceInterface $integrationStatus;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->params = [];
		$this->request = $this->createMock(originalClassName: IRequest::class);
		$this->request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default = null): mixed => $this->params[$key] ?? $default
		);
		$this->register = $this->createMock(originalClassName: StufRegisterAccessInterface::class);
		$this->bridge = $this->createMock(originalClassName: StufIntegriqBridgeInterface::class);
		$this->integrationStatus = $this->createMock(originalClassName: IntegrationStatusServiceInterface::class);
	}//end setUp()

	/**
	 * An endpoint without an integriq source puts the card on error, naming it in a translated message.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-a-probe-or-a-save-updates-the-card-req-admin-020
	 */
	public function testEndpointListRecordsATranslatedErrorNamingTheUnlinkedEndpoints(): void {
		$this->endpointRows(
			rows: [
				['id' => 'e1', 'name' => 'Key2Zaken', 'integriqSource' => 'src-1'],
				['id' => 'e2', 'name' => 'Mozard', 'integriqSource' => ''],
				['id' => 'e3', 'name' => 'Decos JOIN'],
			]
		);
		$this->integrationStatus->expects(self::once())->method('record')->with(
			'stuf',
			'error',
			'[nl] No integriq source on Mozard, Decos JOIN'
		);

		$response = $this->controller(l10n: $this->translatingL10n())->endpoints();

		self::assertSame(expected: 3, actual: $response->getData()['total']);
	}//end testEndpointListRecordsATranslatedErrorNamingTheUnlinkedEndpoints()

	/**
	 * When every endpoint names an integriq source the card is configured, naming the first one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-a-probe-or-a-save-updates-the-card-req-admin-020
	 */
	public function testEndpointListRecordsATranslatedConfiguredMessage(): void {
		$this->endpointRows(rows: [['id' => 'e1', 'name' => 'Zaakmagazijn Drechtsteden', 'integriqSource' => 'src-1']]);
		$this->integrationStatus->expects(self::once())->method('record')->with(
			'stuf',
			'configured',
			'[nl] Set up: endpoint Zaakmagazijn Drechtsteden names an integriq source.'
		);

		$this->controller(l10n: $this->translatingL10n())->endpoints();
	}//end testEndpointListRecordsATranslatedConfiguredMessage()

	/**
	 * Without endpoints the card is unconfigured with the translated "Not checked yet".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-a-probe-or-a-save-updates-the-card-req-admin-020
	 */
	public function testEmptyEndpointListRecordsATranslatedNotCheckedYet(): void {
		$this->register->method('findAll')->willReturn([]);
		$this->integrationStatus->expects(self::once())->method('record')->with(
			'stuf',
			'unconfigured',
			'[nl] Not checked yet'
		);

		$this->controller(l10n: $this->translatingL10n())->endpoints();
	}//end testEmptyEndpointListRecordsATranslatedNotCheckedYet()

	/**
	 * Let the register answer the endpoint schema with these rows and every other schema with none.
	 *
	 * @param list<array<string, mixed>> $rows The endpoint rows.
	 *
	 * @return void
	 */
	private function endpointRows(array $rows): void {
		$this->register->method('findAll')->willReturnCallback(
			static function (string $schema) use ($rows): array {
				if ($schema === StufRegisterAccessInterface::SCHEMA_ENDPOINT) {
					return $rows;
				}

				return [];
			}
		);
	}//end endpointRows()

	/**
	 * An IL10N double that marks its output and fills the parameters, as Nextcloud's t() does.
	 *
	 * @return IL10N&MockObject The double.
	 */
	private function translatingL10n(): IL10N {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => '[nl] ' . vsprintf($text, $parameters)
		);
		return $l10n;
	}//end translatingL10n()

	/**
	 * Without endpointId or berichtNaam the send is a 400 and nothing is looked up or sent.
	 *
	 * @return void
	 */
	public function testOutboundWithoutTheRequiredFieldsIsA400(): void {
		$this->params = ['endpointId' => 'ep-1'];
		$this->register->expects(self::never())->method('findById');
		$this->bridge->expects(self::never())->method('vrijBericht');

		$response = $this->controller()->outbound();

		self::assertSame(expected: 400, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'endpointId and berichtNaam are required'], actual: $response->getData());
	}//end testOutboundWithoutTheRequiredFieldsIsA400()

	/**
	 * An unknown endpoint is a 404 and nothing is sent.
	 *
	 * @return void
	 */
	public function testOutboundToAnUnknownEndpointIsA404(): void {
		$this->params = ['endpointId' => 'ep-9', 'berichtNaam' => 'ping'];
		$this->register->expects(self::once())->method('findById')->with('stufEndpoint', 'ep-9')->willReturn(null);
		$this->bridge->expects(self::never())->method('vrijBericht');

		$response = $this->controller()->outbound();

		self::assertSame(expected: 404, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'Endpoint not found'], actual: $response->getData());
	}//end testOutboundToAnUnknownEndpointIsA404()

	/**
	 * A known endpoint sends the message through integriq and answers with integriq's result.
	 *
	 * @return void
	 */
	public function testOutboundSendsThroughIntegriq(): void {
		$endpoint = ['id' => 'ep-1', 'integriqSource' => 'src-1'];
		$this->params = ['endpointId' => 'ep-1', 'berichtNaam' => 'ping', 'payload' => ['a' => 'b']];
		$this->register->method('findById')->willReturn($endpoint);
		$this->bridge->expects(self::once())->method('vrijBericht')
			->with($endpoint, 'ping', ['a' => 'b'])
			->willReturn(['status' => 'sent', 'messageId' => 'm-1']);

		$response = $this->controller()->outbound();

		self::assertSame(expected: 200, actual: $response->getStatus());
		self::assertSame(expected: ['status' => 'sent', 'messageId' => 'm-1'], actual: $response->getData());
	}//end testOutboundSendsThroughIntegriq()

	/**
	 * Integriq refusing the message is a 400 with STUF_VALIDATION.
	 *
	 * @return void
	 */
	public function testOutboundRefusedByIntegriqIsA400(): void {
		$this->params = ['endpointId' => 'ep-1', 'berichtNaam' => 'ping'];
		$this->register->method('findById')->willReturn(['id' => 'ep-1']);
		$this->bridge->method('vrijBericht')->willThrowException(new StufException(message: 'No integriq source', code: 0));

		$response = $this->controller()->outbound();

		self::assertSame(expected: 400, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'No integriq source', 'errorCode' => 'STUF_VALIDATION'], actual: $response->getData());
	}//end testOutboundRefusedByIntegriqIsA400()

	/**
	 * Integriq not answering is a 503 with INTEGRIQ_UNAVAILABLE.
	 *
	 * @return void
	 */
	public function testOutboundWithIntegriqAwayIsA503(): void {
		$this->params = ['endpointId' => 'ep-1', 'berichtNaam' => 'ping'];
		$this->register->method('findById')->willReturn(['id' => 'ep-1']);
		$this->bridge->method('vrijBericht')->willThrowException(new StufException(message: 'Integriq is unavailable', code: 503));

		$response = $this->controller()->outbound();

		self::assertSame(expected: 503, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'Integriq is unavailable', 'errorCode' => 'INTEGRIQ_UNAVAILABLE'], actual: $response->getData());
	}//end testOutboundWithIntegriqAwayIsA503()

	/**
	 * The audit log passes only the non-empty filters on and clamps the limit to 500.
	 *
	 * @return void
	 */
	public function testMessagesPassesTheFiltersAndClampsTheLimit(): void {
		$this->params = ['limit' => '9999', 'endpointId' => 'ep-1', 'messageKind' => '', 'status' => 'failed'];
		$rows = [['id' => 'm-1'], ['id' => 'm-2']];
		$this->register->expects(self::once())->method('findAll')
			->with('stufMessage', ['endpointId' => 'ep-1', 'status' => 'failed'], 500)
			->willReturn($rows);

		$response = $this->controller()->messages();

		self::assertSame(expected: 200, actual: $response->getStatus());
		self::assertSame(expected: ['items' => $rows, 'total' => 2, 'limit' => 500], actual: $response->getData());
	}//end testMessagesPassesTheFiltersAndClampsTheLimit()

	/**
	 * Without parameters the audit log reads 50 rows unfiltered; a limit below one becomes one.
	 *
	 * @return void
	 */
	public function testMessagesDefaultsAndLowerBound(): void {
		$seen = [];
		$this->register->method('findAll')->willReturnCallback(
			static function (string $schema, array $filters, int $limit) use (&$seen): array {
				$seen[] = [$schema, $filters, $limit];
				return [];
			}
		);

		$first = $this->controller()->messages();
		$this->params = ['limit' => '-3'];
		$second = $this->controller()->messages();

		self::assertSame(expected: [['stufMessage', [], 50], ['stufMessage', [], 1]], actual: $seen);
		self::assertSame(expected: ['items' => [], 'total' => 0, 'limit' => 50], actual: $first->getData());
		self::assertSame(expected: ['items' => [], 'total' => 0, 'limit' => 1], actual: $second->getData());
	}//end testMessagesDefaultsAndLowerBound()

	/**
	 * An IL10N double that returns the source string.
	 *
	 * @return IL10N&MockObject
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);
		return $l10n;
	}//end l10n()

	/**
	 * The controller over the doubles.
	 *
	 * @param IL10N|null $l10n The l10n double, or the pass-through one.
	 *
	 * @return StufController The controller.
	 */
	private function controller(?IL10N $l10n = null): StufController {
		return new StufController(
			request: $this->request,
			register: $this->register,
			bridge: $this->bridge,
			l10n: $l10n ?? $this->l10n(),
			integrationStatus: $this->integrationStatus,
		);
	}//end controller()
}//end class
