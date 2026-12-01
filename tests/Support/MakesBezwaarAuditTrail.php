<?php

/**
 * Builds the real ObjectionAuditTrail over one shared in-memory store.
 *
 * The bezwaar services save through SettingsService's ObjectService, and the
 * audit writer resolves OpenRegister's ObjectService and AuditTrailMapper from
 * the container. Here both read the same InMemoryRegister, so an entry can
 * only be written for a record that was really saved, and a deleted record
 * really is gone. Only the OpenRegister seams are doubled.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/bezwaar-awb-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Support;

use OCA\Dossiq\Service\InternalWriteMarker;
use OCA\Dossiq\Service\AdviceDelegationService;
use OCA\Dossiq\Service\Objection\AdvisoryCommitteeService;
use OCA\Dossiq\Service\Objection\ObjectionAuditTrail;
use OCA\Dossiq\Service\Objection\PanelIndependenceChecker;
use OCA\Dossiq\Service\Objection\HearingMinutesRecorder;
use OCA\Dossiq\Service\Objection\HearingSchedulePlanner;
use OCA\Dossiq\Service\Objection\HearingService;
use OCA\Dossiq\Service\Support\OwningCaseResolver;
use OCA\Dossiq\Service\Governance\GovernanceBodyReader;
use OCA\Dossiq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

trait MakesBezwaarAuditTrail {
	/**
	 * The shared object store.
	 *
	 * @var RefusableRegister
	 */
	private RefusableRegister $store;

	/**
	 * The audit rows written.
	 *
	 * @var RecordingAuditTrailMapper
	 */
	private RecordingAuditTrailMapper $trail;

	/**
	 * Every error logged by the audit writer, message and context.
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $auditErrors = [];

	/**
	 * The independence verdict the doubled check answers, when a test sets one.
	 *
	 * @var array{ok: bool, member: ?string, reason: ?string}|null
	 */
	private ?array $independenceVerdict = null;

	/**
	 * The one in-process write marker the service and the guard share, as the app's shared instance does.
	 *
	 * @var InternalWriteMarker
	 */
	private InternalWriteMarker $internalWrites;

	/**
	 * Start an empty store and trail.
	 *
	 * @return void
	 */
	private function startBezwaarStore(): void {
		$this->store = new RefusableRegister();
		$this->trail = new RecordingAuditTrailMapper();
		$this->auditErrors = [];
		$this->internalWrites = new InternalWriteMarker();
	}//end startBezwaarStore()

	/**
	 * The real audit writer.
	 *
	 * @param string|null $uid          The signed-in uid, or null for no session.
	 * @param bool        $openRegister Whether OpenRegister is installed.
	 *
	 * @return ObjectionAuditTrail The writer.
	 */
	private function bezwaarAuditTrail(?string $uid = 'handler-1', bool $openRegister = true): ObjectionAuditTrail {
		$users = $this->createMock(IUserSession::class);
		if ($uid === null) {
			$users->method('getUser')->willReturn(null);
		} else {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$users->method('getUser')->willReturn($user);
		}

		$installed = [];
		if ($openRegister === true) {
			$installed = ['openregister'];
		}

		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn($installed);

		$objects = new EntityAnsweringRegister(register: $this->store);
		$trail = $this->trail;
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($objects, $trail): object {
				return match ($id) {
					'OCA\\OpenRegister\\Service\\ObjectService' => $objects,
					'OCA\\OpenRegister\\Db\\AuditTrailMapper' => $trail,
					default => throw new RuntimeException('unknown service '.$id),
				};
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('error')->willReturnCallback(
			function (string|\Stringable $message, array $context = []): void {
				$this->auditErrors[] = [(string) $message, $context];
			}
		);

		return new ObjectionAuditTrail(userSession: $users, appManager: $apps, container: $container, logger: $logger);
	}//end bezwaarAuditTrail()

	/**
	 * A SettingsService over the shared store, with the bezwaar schemas configured.
	 *
	 * @return SettingsService The settings.
	 */
	private function bezwaarSettings(): SettingsService {
		$config = [
			'register' => 'dossiq',
			'hearing_session_schema' => 'hearingSession',
			'bezwaar_schema' => 'objectionProceeding',
			'bac_advice_request_schema' => 'bacAdviceRequest',
			'bezwaaradviescommissie_schema' => 'bezwaaradviescommissie',
			'bac_default_committee' => 'committee-1',
		];

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, mixed ...$rest): string => (string) ($config[$key] ?? '')
		);

		return $settings;
	}//end bezwaarSettings()

	/**
	 * The real HearingService over the shared store and the given audit writer.
	 *
	 * @param ObjectionAuditTrail       $trail      The audit writer.
	 * @param OwningCaseResolver|null $owningCase Resolves a session's case, or null for a double that resolves none.
	 *
	 * @return HearingService The service.
	 */
	private function realHearingService(ObjectionAuditTrail $trail, ?OwningCaseResolver $owningCase = null): HearingService {
		$logger = $this->createMock(LoggerInterface::class);

		return new HearingService(
			settingsService: $this->bezwaarSettings(),
			logger: $logger,
			auditTrail: $trail,
			planner: new HearingSchedulePlanner(),
			minutes: new HearingMinutesRecorder(auditTrail: $trail),
			owningCase: $owningCase ?? $this->createMock(OwningCaseResolver::class),
		);
	}//end realHearingService()

	/**
	 * The real AdvisoryCommitteeService over the shared store and the given audit writer.
	 *
	 * The decidesk delegation and the independence check are not what these
	 * tests are about, so they are doubled: the decision is raised as `dec-1`,
	 * and the panel is independent unless a conflict or `independenceVerdict` is given.
	 *
	 * @param ObjectionAuditTrail $trail    The audit writer.
	 * @param string|null       $conflict The conflicting panel member, or null for an independent panel.
	 * @param GovernanceBodyReader|null $governanceBodies Reads the committee back from decidiq, when given.
	 *
	 * @return AdvisoryCommitteeService The service.
	 */
	private function realAdvisoryService(
		ObjectionAuditTrail $trail,
		?string $conflict = null,
		?GovernanceBodyReader $governanceBodies = null
	): AdvisoryCommitteeService {
		$delegation = $this->createMock(AdviceDelegationService::class);
		$delegation->method('raiseAdviceDecision')->willReturn('dec-1');

		$independence = $this->createMock(PanelIndependenceChecker::class);
		$verdict = ['ok' => false, 'member' => $conflict, 'reason' => 'Lid was eerder betrokken bij het besluit'];
		if ($conflict === null) {
			$verdict = ['ok' => true, 'member' => null, 'reason' => ''];
		}

		$independence->method('check')->willReturn($this->independenceVerdict ?? $verdict);

		return new AdvisoryCommitteeService(
			settingsService: $this->bezwaarSettings(),
			logger: $this->createMock(LoggerInterface::class),
			adviceDelegation: $delegation,
			auditTrail: $trail,
			independence: $independence,
			governanceBodies: $governanceBodies,
			internalWrites: $this->internalWrites,
		);
	}//end realAdvisoryService()

	/**
	 * The context of the one row with this action on this record.
	 *
	 * @param string $uuid   The record.
	 * @param string $action The action.
	 *
	 * @return array<string, mixed> The context.
	 */
	private function rowContext(string $uuid, string $action): array {
		$matches = array_values(array_filter(
			$this->trail->rows,
			static fn (array $row): bool => $row['object'] === $uuid && $row['action'] === $action
		));
		$this->assertCount(1, $matches, 'expected exactly one '.$action.' row on '.$uuid);

		return $matches[0]['context'];
	}//end rowContext()
}//end trait
