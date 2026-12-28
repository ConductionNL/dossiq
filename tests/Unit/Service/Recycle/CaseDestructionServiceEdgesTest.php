<?php

/**
 * CaseDestructionService edge-case unit tests
 *
 * The anonymous caller, failing admin and role checks, OpenRegister's scope
 * service and destruction recorder (answering and failing), a failing audit
 * fallback, a case type given as an object, an unreadable case type and an
 * entity without a payload.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Recycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Recycle;

use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\Recycle\CaseDestructionService;
use OCA\Dossiq\Service\Recycle\CaseRecycleService;
use OCA\Dossiq\Service\Recycle\RetentionClocks;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Edge cases of CaseDestructionService.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Recycle\CaseDestructionService::class)]
#[UsesClass(\OCA\Dossiq\Service\Recycle\CasePurge::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectAuditEvents::class)]
class CaseDestructionServiceEdgesTest extends TestCase {

	private const SCOPE_SERVICE = 'OCA\\OpenRegister\\Service\\Deletion\\DestructionScopeService';

	private const RECORDER = 'OCA\\OpenRegister\\Service\\Deletion\\DestructionRecorder';

	/**
	 * The recycle service mock.
	 *
	 * @var CaseRecycleService&MockObject
	 */
	private CaseRecycleService $recycle;

	/**
	 * The clocks mock.
	 *
	 * @var RetentionClocks&MockObject
	 */
	private RetentionClocks $clocks;

	/**
	 * The case-type resolver mock.
	 *
	 * @var CaseTypeResolver&MockObject
	 */
	private CaseTypeResolver $caseTypes;

	/**
	 * The settings mock.
	 *
	 * @var SettingsService&MockObject
	 */
	private SettingsService $settingsService;

	/**
	 * The session mock.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession $userSession;

	/**
	 * The group manager mock.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager $groupManager;

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The object service that records the purge.
	 *
	 * @var object
	 */
	private object $objectService;

	/**
	 * OpenRegister classes handed out by the settings service, by FQCN.
	 *
	 * @var array<string, object>
	 */
	private array $openRegisterClasses = [];

	/**
	 * Wire a deleted case of type ct-bezwaar with a lapsed window.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->recycle = $this->createMock(originalClassName: CaseRecycleService::class);
		$this->clocks = $this->createMock(originalClassName: RetentionClocks::class);
		$this->caseTypes = $this->createMock(originalClassName: CaseTypeResolver::class);
		$this->settingsService = $this->createMock(originalClassName: SettingsService::class);
		$this->userSession = $this->createMock(originalClassName: IUserSession::class);
		$this->groupManager = $this->createMock(originalClassName: IGroupManager::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);

		$this->recycle->method('window')->willReturn(['lapsed' => true]);
		$this->clocks->method('clocksFor')->willReturn(['disagree' => false]);

		$this->objectService = new class {

			/**
			 * The UUIDs permanently deleted.
			 *
			 * @var array<int, string>
			 */
			public array $purged = [];

			/**
			 * Record the purge.
			 *
			 * @param ObjectDeletion $deletion       The deletion.
			 * @param bool           $_rbac          Unused.
			 * @param bool           $_multitenancy  Unused.
			 * @param bool           $_retentionSweep Unused.
			 *
			 * @return bool Always true.
			 */
			public function deleteObject(ObjectDeletion $deletion, bool $_rbac = true, bool $_multitenancy = true, bool $_retentionSweep = false): bool {
				if (($deletion->permanent ?? false) === true) {
					$this->purged[] = $deletion->uuid;
				}

				return true;
			}
		};

		$this->settingsService->method('getObjectService')->willReturn($this->objectService);
		$this->settingsService->method('getOpenRegisterClass')->willReturnCallback(
			fn (string $class): ?object => ($this->openRegisterClasses[$class] ?? null)
		);
		$this->settingsService->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => match ($key) {
				'register' => 'dossiq',
				'case_schema' => 'case',
				default => $default,
			}
		);
	}//end setUp()

	/**
	 * Build the service under test.
	 *
	 * @return CaseDestructionService
	 */
	private function service(): CaseDestructionService {
		return new CaseDestructionService(
			recycle: $this->recycle,
			clocks: $this->clocks,
			caseTypes: $this->caseTypes,
			settingsService: $this->settingsService,
			userSession: $this->userSession,
			groupManager: $this->groupManager,
			logger: $this->logger
		);
	}//end service()

	/**
	 * A deleted case entity.
	 *
	 * @param mixed $caseType The case's caseType value.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function deletedCase(mixed $caseType = 'ct-bezwaar'): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('case-9');
		$entity->setObject(['caseType' => $caseType]);
		$this->recycle->method('findDeleted')->with(caseId: 'case-9')->willReturn($entity);

		return $entity;
	}//end deletedCase()

	/**
	 * A signed-in user.
	 *
	 * @return void
	 */
	private function signedIn(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('behandelaar');
		$user->method('getDisplayName')->willReturn('Behandelaar');
		$this->userSession->method('getUser')->willReturn($user);
	}//end signedIn()

	/**
	 * An anonymous caller may never destroy, and the groups are never asked.
	 *
	 * @return void
	 */
	public function testAnonymousCallerMayNotDestroy(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->groupManager->expects($this->never())->method('isAdmin');
		$this->groupManager->expects($this->never())->method('isInGroup');

		$this->assertFalse($this->service()->mayDestroy(case: ['caseType' => 'ct-bezwaar']));
	}//end testAnonymousCallerMayNotDestroy()

	/**
	 * A failing admin check is logged and falls through to the declared role.
	 *
	 * @return void
	 */
	public function testFailingAdminCheckFallsThroughToTheRole(): void {
		$this->signedIn();
		$this->groupManager->method('isAdmin')->willThrowException(new RuntimeException('ldap down'));
		$this->caseTypes->method('effectiveCaseType')->with(caseTypeId: 'ct-bezwaar')->willReturn(['destructionRole' => ' archivarissen ']);
		$this->groupManager->expects($this->once())->method('isInGroup')->with('behandelaar', 'archivarissen')->willReturn(true);
		$this->logger->expects($this->once())->method('warning')->with('Dossiq: the admin check failed on a destroy: ldap down');

		$this->assertTrue($this->service()->mayDestroy(case: ['caseType' => 'ct-bezwaar']));
	}//end testFailingAdminCheckFallsThroughToTheRole()

	/**
	 * A failing role check is logged and refuses.
	 *
	 * @return void
	 */
	public function testFailingRoleCheckRefuses(): void {
		$this->signedIn();
		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->caseTypes->method('effectiveCaseType')->willReturn(['destructionRole' => 'archivarissen']);
		$this->groupManager->method('isInGroup')->willThrowException(new RuntimeException('group backend gone'));
		$this->logger->expects($this->once())->method('warning')->with('Dossiq: the role check failed on a destroy: group backend gone');

		$this->assertFalse($this->service()->mayDestroy(case: ['caseType' => 'ct-bezwaar']));
	}//end testFailingRoleCheckRefuses()

	/**
	 * A case type given as an object is read by its id, or its @self id.
	 *
	 * @return void
	 */
	public function testCaseTypeObjectIsReadByItsId(): void {
		$this->caseTypes->expects($this->exactly(2))
			->method('effectiveCaseType')
			->willReturnCallback(
				static fn (string $caseTypeId): array => match ($caseTypeId) {
					'ct-a' => ['destructionRole' => 'role-a', 'recoveryWindowDays' => '14'],
					'ct-b' => ['destructionRole' => 'role-b', 'recoveryWindowDays' => 0],
				}
			);
		$service = $this->service();

		$this->assertSame('role-a', $service->declaredRole(case: ['caseType' => ['id' => 'ct-a']]));
		$this->assertNull($service->declaredWindowDays(case: ['caseType' => ['@self' => ['id' => 'ct-b']]]));
	}//end testCaseTypeObjectIsReadByItsId()

	/**
	 * An unreadable case type is logged with its id and declares no role.
	 *
	 * @return void
	 */
	public function testUnreadableCaseTypeIsLoggedAndDeclaresNothing(): void {
		$this->caseTypes->method('effectiveCaseType')->willThrowException(new RuntimeException('not found'));
		$this->logger->expects($this->once())
			->method('warning')
			->with(
				'Dossiq: the case type of a deleted case could not be read, so nothing may destroy it',
				['caseType' => 'ct-weg', 'error' => 'not found']
			);

		$this->assertSame('', $this->service()->declaredRole(case: ['caseType' => ' ct-weg ']));
	}//end testUnreadableCaseTypeIsLoggedAndDeclaresNothing()

	/**
	 * The preview hands OpenRegister's scope service the entity and answers its scope.
	 *
	 * @return void
	 */
	public function testPreviewAnswersOpenRegistersScope(): void {
		$this->signedIn();
		$this->groupManager->method('isAdmin')->willReturn(true);
		$this->caseTypes->method('effectiveCaseType')->willReturn(['destructionRole' => 'archivarissen']);
		$entity = $this->deletedCase();
		$scope = new class {

			/**
			 * The entities previewed.
			 *
			 * @var array<int, object>
			 */
			public array $previewed = [];

			/**
			 * Answer a fixed scope.
			 *
			 * @param object     $object The entity.
			 * @param mixed|null $schema The schema.
			 *
			 * @return array<string, mixed> The scope.
			 */
			public function preview(object $object, mixed $schema): array {
				$this->previewed[] = [$object, $schema];
				return ['counts' => ['document' => 3], 'destroyable' => true];
			}
		};
		$this->openRegisterClasses[self::SCOPE_SERVICE] = $scope;

		$preview = $this->service()->preview(caseId: 'case-9');

		$this->assertSame(['counts' => ['document' => 3], 'destroyable' => true], $preview['scope']);
		$this->assertSame('archivarissen', $preview['destroyingRole']);
		$this->assertSame([[$entity, null]], $scope->previewed);
		$this->assertSame([], $this->objectService->purged);
	}//end testPreviewAnswersOpenRegistersScope()

	/**
	 * A failing scope preview is logged and answers the empty scope.
	 *
	 * @return void
	 */
	public function testFailingScopePreviewAnswersEmptyScope(): void {
		$this->signedIn();
		$this->groupManager->method('isAdmin')->willReturn(true);
		$this->deletedCase();
		$this->openRegisterClasses[self::SCOPE_SERVICE] = new class {

			/**
			 * Always fail.
			 *
			 * @param object     $object The entity.
			 * @param mixed|null $schema The schema.
			 *
			 * @return array<string, mixed> Never.
			 */
			public function preview(object $object, mixed $schema): array {
				throw new RuntimeException('scope broken');
			}
		};
		$this->logger->expects($this->once())->method('warning')->with('Dossiq: could not preview the destruction scope: scope broken');

		$this->assertSame(
			['scope' => [], 'counts' => [], 'unknown' => [], 'destroyable' => true],
			$this->service()->preview(caseId: 'case-9')['scope']
		);
	}//end testFailingScopePreviewAnswersEmptyScope()

	/**
	 * An entity without a payload reads as a case with no case type.
	 *
	 * @return void
	 */
	public function testEntityWithoutPayloadHasNoCaseType(): void {
		$this->signedIn();
		$this->groupManager->method('isAdmin')->willReturn(true);
		$this->recycle->method('findDeleted')->willReturn(new \stdClass());
		$this->caseTypes->expects($this->never())->method('effectiveCaseType');
		$this->clocks = $this->createMock(originalClassName: RetentionClocks::class);
		$this->clocks->expects($this->once())->method('clocksFor')->with(case: [])->willReturn(['disagree' => false]);

		$this->assertSame('', $this->service()->preview(caseId: 'case-9')['destroyingRole']);
	}//end testEntityWithoutPayloadHasNoCaseType()

	/**
	 * The destruction runs through the scope service and answers OpenRegister's record.
	 *
	 * @return void
	 */
	public function testDestroyUsesScopeServiceAndOpenRegistersRecord(): void {
		$this->signedIn();
		$this->groupManager->method('isAdmin')->willReturn(true);
		$entity = $this->deletedCase();
		$this->openRegisterClasses[self::SCOPE_SERVICE] = new class {

			/**
			 * Answer what went.
			 *
			 * @param object     $object The entity.
			 * @param mixed|null $schema The schema.
			 *
			 * @return array<string, mixed> What went.
			 */
			public function destroy(object $object, mixed $schema): array {
				return ['destroyed' => [$object->getUuid()]];
			}
		};
		$recorder = new class {

			/**
			 * The calls received.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $calls = [];

			/**
			 * Record the act.
			 *
			 * @param object               $object  The entity.
			 * @param array<string, mixed> $scope   What went.
			 * @param string               $rule    The rule.
			 * @param array<string, mixed> $context The context.
			 *
			 * @return array<string, mixed> The record.
			 */
			public function record(object $object, array $scope, string $rule, array $context): array {
				$this->calls[] = ['object' => $object, 'scope' => $scope, 'rule' => $rule, 'context' => $context];
				return ['id' => 'or-record-1'];
			}
		};
		$this->openRegisterClasses[self::RECORDER] = $recorder;
		$audit = $this->createMock(originalClassName: AuditTrailMapper::class);
		$audit->expects($this->never())->method('recordObjectEvent');
		$this->openRegisterClasses[CaseRecycleService::AUDIT_MAPPER] = $audit;

		$result = $this->service()->destroy(caseId: 'case-9', waiveWindow: false);

		$this->assertSame(['destroyed' => ['case-9']], $result['scope']);
		$this->assertSame(['id' => 'or-record-1'], $result['destruction']);
		$this->assertCount(1, $recorder->calls);
		$this->assertSame($entity, $recorder->calls[0]['object']);
		$this->assertSame('case-type-destroying-role', $recorder->calls[0]['rule']);
		$this->assertSame('behandelaar', $recorder->calls[0]['context']['destroyedBy']);
		$this->assertSame(['case-9'], $this->objectService->purged);
	}//end testDestroyUsesScopeServiceAndOpenRegistersRecord()

	/**
	 * A failing recorder is logged, the fallback audit write fails too and is
	 * logged as an error, and the case still goes with the context as record.
	 *
	 * @return void
	 */
	public function testFailingRecorderAndFailingAuditAreLogged(): void {
		$this->signedIn();
		$this->groupManager->method('isAdmin')->willReturn(true);
		$this->deletedCase();
		$this->openRegisterClasses[self::RECORDER] = new class {

			/**
			 * Always fail.
			 *
			 * @param object               $object  The entity.
			 * @param array<string, mixed> $scope   What went.
			 * @param string               $rule    The rule.
			 * @param array<string, mixed> $context The context.
			 *
			 * @return array<string, mixed> Never.
			 */
			public function record(object $object, array $scope, string $rule, array $context): array {
				throw new RuntimeException('recorder down');
			}
		};
		$audit = $this->createMock(originalClassName: AuditTrailMapper::class);
		$audit->expects($this->once())->method('recordObjectEvent')->willThrowException(new RuntimeException('db locked'));
		$this->openRegisterClasses[CaseRecycleService::AUDIT_MAPPER] = $audit;
		$this->logger->expects($this->once())->method('warning')->with('Dossiq: OpenRegister could not record the destruction: recorder down');
		$this->logger->expects($this->once())->method('error')->with('Dossiq: could not record the destruction: db locked');

		$result = $this->service()->destroy(caseId: 'case-9', waiveWindow: true);

		$this->assertSame('behandelaar', $result['destruction']['destroyedBy']);
		$this->assertTrue($result['destruction']['windowWaived']);
		$this->assertSame(['case-9'], $this->objectService->purged);
	}//end testFailingRecorderAndFailingAuditAreLogged()
}//end class
