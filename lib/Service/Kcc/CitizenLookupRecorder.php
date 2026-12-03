<?php

/**
 * Records every attempt to resolve a citizen identifier.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Kcc;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Dossiq\Service\Custody\DossierRegister;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * One `sociaalDomeinAuditLog` row per citizen lookup, refusals included.
 *
 * 🔴 THE REFUSALS ARE THE POINT, NOT THE SUCCESSES. A reveal answers an
 * inzageverzoek under AVG art. 15: who looked at me, when. A REFUSAL answers a
 * different and more urgent question: an account refused four hundred times in
 * an afternoon is not a handler who mistyped a BSN. Before this class, both
 * looked the same afterwards, which is to say like nothing at all: the schema
 * was declared in `register.d/50-sociaal-domein.json` and written by no code
 * anywhere in the app.
 *
 * 🔴 IT SWALLOWS, AND THAT IS DELIBERATE, WHICH IS WHY IT IS WRITTEN DOWN. A
 * recorder that threw would turn an OpenRegister outage into a contact-centre
 * outage. That is the fail-open shape every security review flags, and it is
 * right here for one reason: the act being recorded HAS ALREADY BEEN
 * AUTHORISED by `CitizenLookupGuard`. The record is evidence, not a gate.
 * Anywhere the record were itself the gate, it would have to fail closed, and
 * this class must not be reused there without that changing.
 *
 * The failure is logged at error level rather than dropped, so an instance
 * whose audit has silently stopped is visible in the Nextcloud log instead of
 * being discovered during the audit it exists for.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Kcc
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/security-hardening/spec.md#requirement-every-citizen-lookup-is-recorded-refusals-included-req-sec-cl-3
 */
class CitizenLookupRecorder {

	use SearchesObjects;

	/**
	 * The schema the rows are written to.
	 */
	public const SCHEMA = 'sociaalDomeinAuditLog';

	/**
	 * The result of a lookup that was answered.
	 */
	public const RESULT_ALLOWED = 'succes';

	/**
	 * The result of a lookup the guard refused. One of the schema's own enum
	 * values; a value the enum does not hold is refused by OpenRegister and
	 * this class swallows the refusal, so the row would vanish.
	 */
	public const RESULT_REFUSED = 'geweigerd-none-toegang';

	/**
	 * The register, read and refused the one shared way.
	 *
	 * @var DossierRegister
	 */
	private readonly DossierRegister $dossierRegister;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService OpenRegister access and the configured register.
	 * @param IRequest        $request         The request, for the caller's address.
	 * @param LoggerInterface $logger          Says when the audit itself failed.
	 *
	 * @return void
	 */
	public function __construct(
		SettingsService $settingsService,
		private readonly IRequest $request,
		private readonly LoggerInterface $logger,
	) {
		$this->dossierRegister = new DossierRegister(settingsService: $settingsService);
	}//end __construct()

	/**
	 * Record one lookup.
	 *
	 * @param string             $employeeId The account that looked.
	 * @param string             $subjectId  The citizen reference it looked with.
	 * @param bool               $allowed    Whether the guard permitted it.
	 * @param array<int, string> $fields     The sensitive fields answered, [] when none.
	 * @param string             $ground     Why the caller was allowed, or why not.
	 *
	 * @return bool True when the row was written. Never throws.
	 *
	 * @spec openspec/specs/security-hardening/spec.md#requirement-every-citizen-lookup-is-recorded-refusals-included-req-sec-cl-3
	 */
	public function record(string $employeeId, string $subjectId, bool $allowed, array $fields = [], string $ground = ''): bool {
		return $this->recorded(
			lookup: new CitizenLookup(employeeId: $employeeId, subjectId: $subjectId, allowed: $allowed, fields: $fields, ground: $ground)
		);
	}//end record()

	/**
	 * Write the lookup's row, answering false and logging when it could not be written.
	 *
	 * The row is written as a system operation. It is evidence the platform
	 * keeps about the caller, not a write the caller makes: a refused caller
	 * may create nothing in the register, and that refusal is exactly the
	 * lookup that has to be recorded.
	 *
	 * @param CitizenLookup $lookup Who looked, at whom, whether it was permitted, the fields answered and the ground.
	 *
	 * @return bool Whether the row was written.
	 *
	 * @spec openspec/specs/security-hardening/spec.md#requirement-every-citizen-lookup-is-recorded-refusals-included-req-sec-cl-3
	 */
	private function recorded(CitizenLookup $lookup): bool {
		try {
			[$objectService, $register] = $this->target();

			$row = $this->row(lookup: $lookup);
			$this->runAsSystemIfAvailable(
				objectService: $objectService,
				operation: fn (): ?array => $this->saveObjectAsArray(objectService: $objectService, register: $register, schema: self::SCHEMA, object: $row)
			);

			return true;
		} catch (Throwable $e) {
			// \Throwable, not \Exception: an OpenRegister refusal can surface as
			// a PHP Error, and an audit that cannot be written must not take the
			// contact centre down with it. See the class comment for why this
			// fail-open is the right one here and nowhere else.
			return $this->unrecorded(error: $e, lookup: $lookup);
		}
	}//end recorded()

	/**
	 * Log that a lookup could not be recorded.
	 *
	 * @param Throwable     $error  Why the row could not be written.
	 * @param CitizenLookup $lookup The lookup: the account that looked and whether the guard permitted it.
	 *
	 * @return bool Always false: the row was not written.
	 *
	 * @spec openspec/specs/security-hardening/spec.md#requirement-every-citizen-lookup-is-recorded-refusals-included-req-sec-cl-3
	 */
	private function unrecorded(Throwable $error, CitizenLookup $lookup): bool {
		$this->logger->error(
			'Dossiq: a citizen lookup could not be recorded. The lookup itself was not affected, '
			. 'and it is now unaccountable.',
			[
				'employee' => $lookup->employeeId,
				'allowed' => $lookup->allowed,
				'exception' => $error->getMessage(),
			]
		);

		return false;
	}//end unrecorded()

	/**
	 * The row one lookup writes.
	 *
	 * `caseId` is deliberately absent: a lookup is about a citizen and may
	 * answer no case at all, which is why the schema stopped requiring it at
	 * 1.1.0. `subjectId` is what an inzageverzoek searches on.
	 *
	 * @param CitizenLookup $lookup Who looked, at whom, whether it was permitted, the fields answered and the ground.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function row(CitizenLookup $lookup): array {
		$result = self::RESULT_REFUSED;
		if ($lookup->allowed === true) {
			$result = self::RESULT_ALLOWED;
		}

		return [
			'employeeId' => $lookup->employeeId,
			'subjectId' => $lookup->subjectId,
			'action' => 'read',
			'moment' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
			'ipAddress' => $this->request->getRemoteAddress(),
			'geraadpleegdeVelden' => array_values($lookup->fields),
			'authorisationGround' => $lookup->ground,
			'result' => $result,
		];
	}//end row()

	/**
	 * The object service and the register.
	 *
	 * @return array{0: object, 1: string} The two.
	 *
	 * @throws RuntimeException When OpenRegister or the register is absent.
	 */
	private function target(): array {
		return $this->dossierRegister->context();
	}//end target()
}//end class
