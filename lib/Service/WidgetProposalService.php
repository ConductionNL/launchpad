<?php

/**
 * WidgetProposalService
 *
 * Proposes one widget for a need the user describes in their own words, the
 * assistant line at the top of Add widget (REQ-WDG-045). The proposal comes
 * from the server's text-to-text task processing (the Nextcloud Assistant
 * providers) and is always one of the cards the picker offered: an answer
 * that names no offered card is no proposal. Nothing is stored.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/widgets/spec.md#requirement-the-assistant-line-req-wdg-045
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\AppInfo\Application;
use OCP\TaskProcessing\IManager;
use OCP\TaskProcessing\Task;
use OCP\TaskProcessing\TaskTypes\TextToText;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Asks the text-to-text assistant which offered widget fits a described need.
 *
 * @spec openspec/specs/widgets/spec.md#requirement-the-assistant-line-req-wdg-045
 */
class WidgetProposalService {

	/**
	 * The longest need that is sent on; the rest is cut off.
	 */
	public const MAX_NEED_LENGTH = 500;

	/**
	 * The most cards one proposal chooses from.
	 */
	public const MAX_CARDS = 120;

	/**
	 * The longest card key, name or description that is sent on.
	 */
	public const MAX_FIELD_LENGTH = 160;

	/**
	 * The longest reason that is passed back to the picker.
	 */
	public const MAX_REASON_LENGTH = 240;

	/**
	 * Constructor.
	 *
	 * @param IManager        $taskProcessing The server's task processing.
	 * @param LoggerInterface $logger         Logs a failing assistant.
	 */
	public function __construct(
		private readonly IManager $taskProcessing,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether a text-to-text provider is available for the user.
	 *
	 * @param string $userId The signed-in user.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/widgets/spec.md#requirement-the-assistant-line-req-wdg-045
	 */
	public function isAvailable(string $userId): bool {
		try {
			$typeIds = $this->taskProcessing->getAvailableTaskTypeIds(showDisabled: false, userId: $userId);
		} catch (Throwable $exception) {
			$this->logger->warning(
				message: 'Launchpad: the task processing types could not be read',
				context: ['exception' => $exception]
			);
			return false;
		}

		return in_array(needle: TextToText::ID, haystack: $typeIds, strict: true);
	}//end isAvailable()

	/**
	 * Propose one of the offered cards for a described need.
	 *
	 * @param string            $userId The signed-in user.
	 * @param string            $need   What the user needs, in their own words.
	 * @param array<int, mixed> $cards  The cards the picker offers: `[{key, name, description}]`.
	 *
	 * @return array{key: string, name: string, reason: string}|null The proposal, or null for none.
	 *
	 * @spec openspec/specs/widgets/spec.md#requirement-the-assistant-line-req-wdg-045
	 */
	public function propose(string $userId, string $need, array $cards): ?array {
		$need   = $this->clip(text: $need, length: self::MAX_NEED_LENGTH);
		$offers = $this->cleanCards(cards: $cards);
		if ($need === '' || $offers === []) {
			return null;
		}

		$output = $this->runAssistant(userId: $userId, need: $need, offers: $offers);
		if ($output === null) {
			return null;
		}

		return $this->parse(answer: $output, offers: $offers);
	}//end propose()

	/**
	 * Run the text task and return the assistant's answer, or null when it failed.
	 *
	 * @param string                                                                $userId The user asking.
	 * @param string                                                                $need   The clipped need.
	 * @param array<string, array{key: string, name: string, description: string}> $offers The cleaned cards.
	 *
	 * @return string|null The raw answer, null for no usable answer.
	 *
	 * @spec openspec/specs/widgets/spec.md#requirement-the-assistant-line-req-wdg-045
	 */
	private function runAssistant(string $userId, string $need, array $offers): ?string {
		$task = new Task(
			taskTypeId: TextToText::ID,
			input: ['input' => $this->prompt(need: $need, offers: $offers)],
			appId: Application::APP_ID,
			userId: $userId,
			customId: 'widget-proposal'
		);

		try {
			$done = $this->taskProcessing->runTask(task: $task);
		} catch (Throwable $exception) {
			$this->logger->warning(
				message: 'Launchpad: the assistant could not propose a widget',
				context: ['exception' => $exception]
			);
			return null;
		}

		if ($done->getStatus() !== Task::STATUS_SUCCESSFUL) {
			return null;
		}

		$output = ($done->getOutput() ?? [])['output'] ?? '';
		if (is_string(value: $output) === false) {
			return null;
		}

		return $output;
	}//end runAssistant()

	/**
	 * Keep the well-formed cards, each field clipped, at most MAX_CARDS, one per key.
	 *
	 * @param array<int, mixed> $cards The cards as the picker sent them.
	 *
	 * @return array<string, array{key: string, name: string, description: string}> Keyed by card key.
	 *
	 * @spec openspec/specs/widgets/spec.md#requirement-the-assistant-line-req-wdg-045
	 */
	public function cleanCards(array $cards): array {
		$offers = [];
		foreach ($cards as $card) {
			if (is_array(value: $card) === false || is_string(value: $card['key'] ?? null) === false) {
				continue;
			}

			$key = $this->clip(text: $card['key'], length: self::MAX_FIELD_LENGTH);
			if ($key === '' || isset($offers[$key]) === true) {
				continue;
			}

			$offers[$key] = [
				'key'         => $key,
				'name'        => $this->clip(text: $this->text(values: $card, field: 'name'), length: self::MAX_FIELD_LENGTH),
				'description' => $this->clip(text: $this->text(values: $card, field: 'description'), length: self::MAX_FIELD_LENGTH),
			];
			if (count(value: $offers) >= self::MAX_CARDS) {
				break;
			}
		}//end foreach

		return $offers;
	}//end cleanCards()

	/**
	 * The instruction the assistant answers.
	 *
	 * @param string                                                         $need   The need.
	 * @param array<string, array{key: string, name: string, description: string}> $offers The cards.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/widgets/spec.md#requirement-the-assistant-line-req-wdg-045
	 */
	public function prompt(string $need, array $offers): string {
		$lines = [];
		foreach ($offers as $offer) {
			$lines[] = '- '.$offer['key'].' | '.$offer['name'].' | '.$offer['description'];
		}

		return 'A user is adding one widget to a dashboard. These are the widgets they may add, one per line as "key | name | what it does":'."\n"
			.implode(separator: "\n", array: $lines)."\n\n"
			.'The user describes what they need, between the markers:'."\n"
			.'<<<'."\n".$need."\n".'>>>'."\n\n"
			.'Choose the one widget from the list that fits best. Answer with JSON only, in the language of the user: '
			.'{"key": "<the key from the list>", "reason": "<one short sentence why>"}. '
			.'If no widget fits, answer {"key": null, "reason": ""}.';
	}//end prompt()

	/**
	 * Read the assistant's answer; only a key from the offered cards counts.
	 *
	 * @param string                                                         $answer The assistant's text.
	 * @param array<string, array{key: string, name: string, description: string}> $offers The cards.
	 *
	 * @return array{key: string, name: string, reason: string}|null
	 *
	 * @spec openspec/specs/widgets/spec.md#requirement-the-assistant-line-req-wdg-045
	 */
	public function parse(string $answer, array $offers): ?array {
		$matches = [];
		if (preg_match(pattern: '/\{.*\}/s', subject: $answer, matches: $matches) !== 1) {
			return null;
		}

		$decoded = json_decode(json: $matches[0], associative: true);
		if (is_array(value: $decoded) === false) {
			return null;
		}

		$key = trim(string: $this->text(values: $decoded, field: 'key'));
		if (isset($offers[$key]) === false) {
			return null;
		}

		$reason = $this->text(values: $decoded, field: 'reason');

		return [
			'key'    => $key,
			'name'   => $offers[$key]['name'],
			'reason' => $this->clip(text: strip_tags(string: $reason), length: self::MAX_REASON_LENGTH),
		];
	}//end parse()

	/**
	 * A field of a decoded value when it is a string, else ''.
	 *
	 * @param array<mixed> $values The decoded value.
	 * @param string       $field  The field.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/widgets/spec.md#requirement-the-assistant-line-req-wdg-045
	 */
	private function text(array $values, string $field): string {
		$value = $values[$field] ?? '';
		if (is_string(value: $value) === false) {
			return '';
		}

		return $value;
	}//end text()

	/**
	 * Trim a text and cut it to a length.
	 *
	 * @param string  $text   The text.
	 * @param integer $length The longest result.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/widgets/spec.md#requirement-the-assistant-line-req-wdg-045
	 */
	private function clip(string $text, int $length): string {
		return trim(string: mb_substr(string: trim(string: $text), start: 0, length: $length));
	}//end clip()
}//end class
