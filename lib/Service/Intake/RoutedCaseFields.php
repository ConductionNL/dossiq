<?php

/**
 * The fields a routed channel message may fill on the case it opens.
 *
 * The write that opens the case runs elevated, so the case object is built
 * here from an allowlist rather than passed through (see {@see ChannelIntake}).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Intake
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/intake-from-a-channel/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Intake;

use OCA\Dossiq\Service\CommunicationChannel;

/**
 * Copies the accepted payload fields, the channel slug and the correspondent onto a case object.
 *
 * @spec openspec/specs/intake-from-a-channel/spec.md
 */
final class RoutedCaseFields {

	/**
	 * The fields a message may fill on the case it opens.
	 *
	 * Descriptive only. Everything that decides who may read the case, who
	 * holds it, or where it is in its lifecycle is dossiq's to set, because
	 * the write runs elevated and the values came in off a webhook.
	 *
	 * @var array<int, string>
	 */
	private const ACCEPTED_FIELDS = [
		'title',
		'description',
		'initiatorName',
		'initiatorSourceId',
		'communicationChannel',
	];

	/**
	 * Constructor.
	 *
	 * @param MessageFacts $facts Reads the correspondent off a message.
	 */
	public function __construct(
		private readonly MessageFacts $facts,
	) {
	}//end __construct()

	/**
	 * The case object with the message's accepted fields, channel slug and correspondent on it.
	 *
	 * @param array<string, mixed> $object  The case object built so far.
	 * @param array<string, mixed> $payload What the channel parsed out of the message.
	 * @param array<string, mixed> $message The routed message.
	 *
	 * @return array<string, mixed> The case object.
	 *
	 * @spec openspec/specs/intake-from-a-channel/spec.md
	 */
	public function onto(array $object, array $payload, array $message): array {
		$object = $this->withAcceptedFields(object: $object, payload: $payload);
		$object = $this->withChannelSlug(object: $object);

		return $this->withCorrespondent(object: $object, message: $message);
	}//end onto()

	/**
	 * The case object with the accepted payload fields copied onto it.
	 *
	 * @param array<string, mixed> $object  The case object.
	 * @param array<string, mixed> $payload What the channel parsed out of the message.
	 *
	 * @return array<string, mixed> The case object.
	 */
	private function withAcceptedFields(array $object, array $payload): array {
		foreach (self::ACCEPTED_FIELDS as $field) {
			$value = ($payload[$field] ?? null);
			if (is_scalar($value) === false) {
				continue;
			}

			$text = trim((string)$value);
			if ($text === '') {
				continue;
			}

			$object[$field] = $text;
		}

		return $object;
	}//end withAcceptedFields()

	/**
	 * The case object with its description and correspondent filled from the message.
	 *
	 * @param array<string, mixed> $object  The case object.
	 * @param array<string, mixed> $message The message as the channel delivered it.
	 *
	 * @return array<string, mixed> The case object.
	 */
	private function withCorrespondent(array $object, array $message): array {
		$description = trim((string)($message['text'] ?? ''));
		if (($object['description'] ?? '') === '' && $description !== '') {
			$object['description'] = $description;
		}

		// 🔴 THE CORRESPONDENT IS WRITTEN AS A FIELD, NOT LEFT IN THE PROSE.
		// Awb 4:3a owes whoever wrote in a confirmation of receipt, and
		// AcknowledgementService reads `initiatorSourceId`. A correspondent
		// living only inside the description is an address no code can reach,
		// which is the defect UnmatchedMailIntake wrote down for mail. NO
		// PERSON RECORD IS CREATED: a handle that wrote in once is not a
		// citizen record, and resolving one to a party dossiq holds is a
		// lookup this change does not do.
		$correspondent = $this->facts->correspondent(message: $message);
		if (($object['initiatorSourceId'] ?? '') === '' && $correspondent !== '') {
			$object['initiatorSourceId'] = $correspondent;
			$object['initiatorType'] = 'contact';
		}

		return $object;
	}//end withCorrespondent()

	/**
	 * The case object with its channel words turned into a slug, the words
	 * kept beside it (decision 171). An object without a channel is unchanged.
	 *
	 * @param array<string, mixed> $object The case object.
	 *
	 * @return array<string, mixed> The case object.
	 */
	private function withChannelSlug(array $object): array {
		$fields = array_filter(
			(new CommunicationChannel())->normalise(value: ($object['communicationChannel'] ?? null)),
			static fn ($value): bool => $value !== null
		);
		unset($object['communicationChannel']);

		return array_merge($object, $fields);
	}//end withChannelSlug()
}//end class
