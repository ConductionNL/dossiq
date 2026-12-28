<?php

/**
 * CaseTypeValidityGuard unit tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\CaseTypeValidityGuard;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Dossiq\Listener\CaseTypeValidityGuard::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\PreSaveCheck::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SchemaMembership::class)]
class CaseTypeValidityGuardTest extends TestCase {

	private const SCHEMA = 'case-schema-id';

	private const ROUTE = '/apps/openregister/api/objects/dossiq/case';

	/**
	 * The case types by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private const TYPES = [
		'ct-expired' => ['title' => 'Bouwvergunning 2024', 'validUntil' => '2000-12-31'],
		'ct-future' => ['title' => 'Bouwvergunning 2099', 'validFrom' => '2099-01-01T00:00:00+00:00'],
		'ct-open' => ['title' => 'Melding'],
		'ct-window' => ['title' => 'Kap', 'validFrom' => '2000-01-01', 'validUntil' => '2099-12-31'],
		'ct-multilingual' => ['title' => [7, 'nl' => 'Kapvergunning', 'en' => 'Felling permit'], 'validUntil' => '2001-02-03'],
	];

	/**
	 * The guard on a request of the given server API, method and path.
	 *
	 * @param string               $sapi   The server API.
	 * @param string               $method The HTTP method.
	 * @param string               $path   The path.
	 * @param LoggerInterface|null $logger The logger, or a mock that accepts anything.
	 *
	 * @return CaseTypeValidityGuard
	 */
	private function guard(
		string $sapi = 'apache2handler',
		string $method = 'POST',
		string $path = self::ROUTE,
		?LoggerInterface $logger = null,
	): CaseTypeValidityGuard {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => match ($key) {
			'case_schema' => self::SCHEMA,
			default => '',
		});
		$resolver = $this->createMock(originalClassName: CaseTypeResolverInterface::class);
		$resolver->method('effectiveCaseType')->willReturnCallback(static function (string $id): array {
			if ($id === 'ct-unreadable') {
				throw new \RuntimeException('case type store down');
			}

			return (self::TYPES[$id] ?? []);
		});
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getMethod')->willReturn($method);
		$request->method('getPathInfo')->willReturn($path);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		return new CaseTypeValidityGuard(
			settingsService: $settings,
			resolver: $resolver,
			request: $request,
			l10n: $l10n,
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class)),
			sapi: $sapi,
		);
	}//end guard()

	/**
	 * A new case of the given type.
	 *
	 * @param string $type The case type id.
	 *
	 * @return ObjectCreatingEvent
	 */
	private function creating(string $type): ObjectCreatingEvent {
		$entity = new ObjectEntity();
		$entity->setObject(['caseType' => $type]);
		$entity->setSchema(self::SCHEMA);

		return new ObjectCreatingEvent($entity);
	}//end creating()

	/**
	 * An expired type and a type not yet valid are refused with the spec's sentence and a code (CT-03b/03c).
	 *
	 * @return void
	 */
	public function testAnExpiredOrFutureTypeIsRefused(): void {
		$expired = $this->creating(type: 'ct-expired');
		$this->guard()->handle($expired);
		$this->assertSame(expected: "Case type 'Bouwvergunning 2024' expired on 2000-12-31", actual: $expired->getErrors()['message']);
		$this->assertSame(expected: [CaseTypeValidityGuard::EXPIRED], actual: $expired->getErrors()['codes']);
		$this->assertTrue(condition: $expired->isPropagationStopped(), message: 'the refusal stops the save');

		$future = $this->creating(type: 'ct-future');
		$this->guard()->handle($future);
		$this->assertSame(expected: "Case type 'Bouwvergunning 2099' is valid from 2099-01-01", actual: $future->getErrors()['message']);
		$this->assertSame(expected: [CaseTypeValidityGuard::NOT_YET_VALID], actual: $future->getErrors()['codes']);
	}//end testAnExpiredOrFutureTypeIsRefused()

	/**
	 * A type without dates, or inside its window, passes.
	 *
	 * @return void
	 */
	public function testATypeInsideItsWindowPasses(): void {
		foreach (['ct-open', 'ct-window'] as $type) {
			$event = $this->creating(type: $type);
			$this->guard()->handle($event);
			$this->assertSame(expected: [], actual: $event->getErrors(), message: $type);
			$this->assertFalse(condition: $event->isPropagationStopped(), message: $type);
		}
	}//end testATypeInsideItsWindowPasses()

	/**
	 * The command line, another route, another method and an update all pass: imports and seeds create historic cases.
	 *
	 * @return void
	 */
	public function testOnlyAWebPostToTheObjectsRouteIsChecked(): void {
		$guards = [
			$this->guard(sapi: 'cli'),
			$this->guard(path: '/apps/openregister/api/objects/dossiq/case/import'),
			$this->guard(path: '/apps/dossiq/api/zgw/zaken/v1/zaken'),
			$this->guard(method: 'PUT'),
		];
		foreach ($guards as $guard) {
			$event = $this->creating(type: 'ct-expired');
			$guard->handle($event);
			$this->assertSame(expected: [], actual: $event->getErrors());
		}

		$entity = new ObjectEntity();
		$entity->setObject(['caseType' => 'ct-expired']);
		$entity->setSchema(self::SCHEMA);
		$updating = new ObjectUpdatingEvent($entity);
		$this->guard()->handle($updating);
		$this->assertSame(expected: [], actual: $updating->getErrors());
	}//end testOnlyAWebPostToTheObjectsRouteIsChecked()

	/**
	 * A title stored as a language map is named by its first text.
	 *
	 * @return void
	 */
	public function testAMultilingualTitleIsNamedByItsFirstText(): void {
		$event = $this->creating(type: 'ct-multilingual');
		$this->guard()->handle($event);
		$this->assertSame(expected: "Case type 'Kapvergunning' expired on 2001-02-03", actual: $event->getErrors()['message']);
	}//end testAMultilingualTitleIsNamedByItsFirstText()

	/**
	 * A case without a case type, and an object outside the case schema, are not checked.
	 *
	 * @return void
	 */
	public function testACaseWithoutATypeOrAnotherSchemaIsNotChecked(): void {
		$untyped = $this->creating(type: '  ');
		$this->guard()->handle($untyped);
		$this->assertSame(expected: [], actual: $untyped->getErrors());

		$entity = new ObjectEntity();
		$entity->setObject(['caseType' => 'ct-expired']);
		$entity->setSchema('task-schema-id');
		$other = new ObjectCreatingEvent($entity);
		$this->guard()->handle($other);
		$this->assertSame(expected: [], actual: $other->getErrors());
		$this->assertFalse(condition: $other->isPropagationStopped());
	}//end testACaseWithoutATypeOrAnotherSchemaIsNotChecked()

	/**
	 * A case type that cannot be read is logged and the create passes: its reference check answers it.
	 *
	 * @return void
	 */
	public function testAnUnreadableTypeIsLoggedAndPasses(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			'Dossiq: case type validity not checked, the case type could not be read',
			['caseType' => 'ct-unreadable', 'exception' => 'case type store down']
		);
		$event = $this->creating(type: 'ct-unreadable');

		$this->guard(logger: $logger)->handle($event);

		$this->assertSame(expected: [], actual: $event->getErrors());
		$this->assertFalse(condition: $event->isPropagationStopped());
	}//end testAnUnreadableTypeIsLoggedAndPasses()
}//end class
