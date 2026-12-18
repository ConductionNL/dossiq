<?php

/**
 * FloorAskingRegister: the in-memory register that also answers OpenRegister's validate call.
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Support;

/**
 * A LifecycleRegister with `validateObject()`: it records each sample and answers
 * with the refusals it was given, plus a `classification-floor` refusal for the
 * one level it treats as below every floor (`openbaar`).
 */
class FloorAskingRegister extends LifecycleRegister {

	/**
	 * Every validate call: the sample, the register and the schema.
	 *
	 * @var array<int, array{0: array<string, mixed>, 1: string|int, 2: string|int}>
	 */
	public array $asked = [];

	/**
	 * Constructor.
	 *
	 * @param array<int, array{property: string|null, message: string, rule: string}> $refusals Refusals every call answers with.
	 */
	public function __construct(
		private readonly array $refusals = [],
	) {
	}//end __construct()

	/**
	 * Validate a sample without saving it, as OpenRegister's ObjectService does.
	 *
	 * @param array<string, mixed> $object   The sample.
	 * @param string|int           $register The register.
	 * @param string|int           $schema   The schema.
	 * @param string|null          $id       The object the sample updates.
	 *
	 * @return object The verdict: its `errors`.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $id is part of the validate contract.
	 */
	public function validateObject(array $object, string|int $register, string|int $schema, ?string $id = null): object {
		$this->asked[] = [$object, $register, $schema];
		$errors = $this->refusals;
		if (($object['vertrouwelijkheidaanduiding'] ?? '') === 'openbaar') {
			$errors[] = [
				'property' => 'vertrouwelijkheidaanduiding',
				'message' => 'Classification "openbaar" is below the floor for this object',
				'rule' => 'classification-floor',
			];
		}

		return (object)['errors' => $errors];
	}//end validateObject()
}//end class
