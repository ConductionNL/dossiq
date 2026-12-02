<?php

/**
 * Dossiq case type portal joint filing listener.
 *
 * REQ-PORTAL-033: a case type MUST NOT be saved with a `portalJointFiling`
 * when no role type of generic role `co_initiator` would seat the
 * co-applicant: neither the case type's own nor the instance-wide one. The
 * portal would then offer a start point whose co-applicant is never seated,
 * so the case never shows under their "Gedeelde zaken".
 *
 * A case type is written straight to OpenRegister's object API by the case
 * type page, so this guards the store itself, on OpenRegister's pre-persist,
 * stoppable events, the way {@see CaseTypePortalWithdrawalListener} does. A
 * stopped event reaches the client as a 422 carrying the sentence.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/a-resident-starts-a-joint-case/specs/portal-contribution/spec.md#requirement-a-case-type-declares-a-joint-filing-only-with-a-co-applicant-role-type-req-portal-033
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\PreSaveCheck;
use OCA\Dossiq\Service\Intake\JointFilingCaseTypes;
use OCA\Dossiq\Service\People\CoApplicantSeat;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * Refuse a case type save that declares a joint filing nobody could be seated for.
 *
 * 🔴 A NEW CASE TYPE IS NOT JUDGED. A case type created in the same import
 * as its role types has none stored when its own create event fires, and
 * refusing it then would make an example set that declares a joint filing
 * unimportable. Such a save passes, and the next edit is judged.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/a-resident-starts-a-joint-case/specs/portal-contribution/spec.md#requirement-a-case-type-declares-a-joint-filing-only-with-a-co-applicant-role-type-req-portal-033
 */
class CaseTypePortalJointFilingListener implements IEventListener {

	/**
	 * The error code a refused save carries back to the client.
	 *
	 * @var string
	 */
	public const ERROR_CODE = 'caseType.portalJointFilingWithoutCoApplicantRole';

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Schema slug bridge.
	 * @param CoApplicantSeat          $seat            Answers the role type a co-applicant would be seated on.
	 * @param IL10N                    $l10n            Translation service.
	 * @param LoggerInterface          $logger          Structured logger.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly CoApplicantSeat $seat,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Inspect a pre-persist case type save.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/a-resident-starts-a-joint-case/specs/portal-contribution/spec.md#requirement-a-case-type-declares-a-joint-filing-only-with-a-co-applicant-role-type-req-portal-033
	 */
	public function handle(Event $event): void {
		(new PreSaveCheck(logger: $this->logger))->inspect(event: $event, inspect: $this->inspect(...));
	}//end handle()

	/**
	 * Refuse an update that declares a joint filing on a case type without a co-applicant role type.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The stoppable event.
	 * @param ObjectEntity                            $entity The entity being written.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/a-resident-starts-a-joint-case/specs/portal-contribution/spec.md#requirement-a-case-type-declares-a-joint-filing-only-with-a-co-applicant-role-type-req-portal-033
	 */
	private function inspect(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $entity): void {
		$self = (string)($entity->getUuid() ?? '');
		if ($event instanceof ObjectUpdatingEvent === false || $self === '') {
			return;
		}

		$payload = $this->caseTypePayload(entity: $entity);
		if ($payload === null || is_array($payload[JointFilingCaseTypes::KEY] ?? null) === false) {
			return;
		}

		if ($this->seat->roleTypeOf(caseTypeId: $self) !== '') {
			return;
		}

		$event->setErrors(
			[
				'message' => $this->l10n->t(
					'A joint filing needs a role type with generic role co_initiator, such as Mede-aanvrager, to seat the co-applicant. Add that role type, or remove the joint filing.'
				),
				// An array, like the withdrawal check's: the shared form dialog
				// joins every STRING value of `errors` into the message a person
				// reads, and a string code would be printed after it.
				'codes' => [self::ERROR_CODE],
			]
		);
		$event->stopPropagation();
		$this->logger->info(
			'Dossiq: refused a case type save whose joint filing has no co-applicant role type',
			['caseType' => $self]
		);
	}//end inspect()

	/**
	 * The payload of a case type save, or null for anything else.
	 *
	 * @param ObjectEntity $entity The object being saved.
	 *
	 * @return array<string, mixed>|null
	 */
	private function caseTypePayload(ObjectEntity $entity): ?array {
		$payload = (new PreSaveCheck(logger: $this->logger))->read(entity: $entity, check: 'portal joint filing check');
		if ($payload === null || (new CaseTypeSchema(settingsService: $this->settingsService))->contains(object: $payload) === false) {
			return null;
		}

		return $payload;
	}//end caseTypePayload()
}//end class
