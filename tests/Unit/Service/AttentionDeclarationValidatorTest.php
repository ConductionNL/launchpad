<?php

/**
 * AttentionDeclarationValidator test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Service\AttentionDeclarationValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * An app's attention.json is read strictly: a declaration that cannot be
 * counted or linked is refused with the reason, never half-accepted.
 *
 * @spec openspec/specs/attention-feed/spec.md#req-att-001
 */
#[CoversClass(AttentionDeclarationValidator::class)]
class AttentionDeclarationValidatorTest extends TestCase {

	/**
	 * One valid declared item, with the given fields replaced.
	 *
	 * @param array<string, mixed> $override Fields to replace.
	 *
	 * @return array<string, mixed> The item.
	 */
	private function item(array $override = []): array {
		return array_replace(
			[
				'id'       => 'overdue-cases',
				'title'    => 'Overdue cases',
				'reason'   => 'Cases past their deadline',
				'severity' => 'warning',
				'source'   => ['register' => 'cases', 'schema' => 'case', 'filter' => ['status' => 'open']],
				'op'       => 'gte',
				'value'    => 1,
				'action'   => ['label' => 'Open cases', 'path' => '/cases'],
			],
			$override
		);
	}//end item()

	/**
	 * The JSON text of a declaration holding the given items.
	 *
	 * @param list<mixed> $items The items.
	 *
	 * @return string The JSON.
	 */
	private function declaration(array $items): string {
		return json_encode(['version' => 1, 'items' => $items], JSON_THROW_ON_ERROR);
	}//end declaration()

	/**
	 * A valid item comes back normalised, its link under the app's own path.
	 *
	 * @return void
	 */
	public function testValidItemIsNormalised(): void {
		$out = (new AttentionDeclarationValidator())->check(appId: 'dossiq', raw: $this->declaration([$this->item()]));

		self::assertSame(
			[
				[
					'id'       => 'overdue-cases',
					'title'    => 'Overdue cases',
					'reason'   => 'Cases past their deadline',
					'severity' => 'warning',
					'source'   => ['register' => 'cases', 'schema' => 'case', 'filter' => ['status' => 'open']],
					'op'       => 'gte',
					'value'    => 1,
					'action'   => ['label' => 'Open cases', 'path' => '/apps/dossiq/cases'],
				],
			],
			$out
		);
	}//end testValidItemIsNormalised()

	/**
	 * Severity, operator and value default to info, gt and 0, and a flat list filter is allowed.
	 *
	 * @return void
	 */
	public function testDefaultsAndListFilter(): void {
		$item = $this->item(['source' => ['register' => 'cases', 'schema' => 'case', 'filter' => ['status' => ['open', 'new'], 'deadline[lt]' => 'now']]]);
		unset($item['severity'], $item['op'], $item['value']);

		$out = (new AttentionDeclarationValidator())->check(appId: 'dossiq', raw: $this->declaration([$item]))[0];

		self::assertSame('info', $out['severity']);
		self::assertSame('gt', $out['op']);
		self::assertSame(0, $out['value']);
		self::assertSame(['status' => ['open', 'new'], 'deadline[lt]' => 'now'], $out['source']['filter']);
	}//end testDefaultsAndListFilter()

	/**
	 * An empty declaration is valid and declares nothing.
	 *
	 * @return void
	 */
	public function testNoItemsIsValid(): void {
		self::assertSame([], (new AttentionDeclarationValidator())->check(appId: 'dossiq', raw: $this->declaration([])));
	}//end testNoItemsIsValid()

	/**
	 * Every malformed declaration is refused with a message naming the problem.
	 *
	 * @param string $raw      The attention.json text.
	 * @param string $expected A part of the refusal's message.
	 *
	 * @return void
	 */
	#[DataProvider('refusals')]
	public function testRefusals(string $raw, string $expected): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($expected);

		(new AttentionDeclarationValidator())->check(appId: 'dossiq', raw: $raw);
	}//end testRefusals()

	/**
	 * The refusals: a declaration and the words its message must hold.
	 *
	 * @return array<string, array{string, string}> Cases.
	 */
	public static function refusals(): array {
		$base = [
			'id'       => 'a',
			'title'    => 'T',
			'reason'   => 'R',
			'source'   => ['register' => 'r', 'schema' => 's'],
			'action'   => ['label' => 'L', 'path' => '/x'],
		];
		$with = static fn (array $change): string => json_encode(
			['version' => 1, 'items' => [array_replace_recursive($base, $change)]],
			JSON_THROW_ON_ERROR
		);

		$many = array_fill(0, AttentionDeclarationValidator::MAX_ITEMS + 1, null);
		foreach (array_keys($many) as $i) {
			$many[$i] = array_replace($base, ['id' => 'item-' . (string)$i]);
		}

		return [
			'not json'          => ['{nope', 'not valid JSON'],
			'wrong version'     => ['{"version":2,"items":[]}', '"version": 1'],
			'items not a list'  => ['{"version":1,"items":{"a":1}}', '"items" must be a list'],
			'too many items'    => [json_encode(['version' => 1, 'items' => $many], JSON_THROW_ON_ERROR), 'at most 10 items, found 11'],
			'item not object'   => ['{"version":1,"items":["x"]}', 'item 0 must be an object'],
			'bad id'            => [$with(['id' => 'Bad_Id']), '"id" must be lower-case'],
			'duplicate id'      => [json_encode(['version' => 1, 'items' => [$base, $base]], JSON_THROW_ON_ERROR), 'item "a" is declared twice'],
			'empty title'       => [$with(['title' => ' ']), '"title" must be a text'],
			'no action label'   => [$with(['action' => ['label' => null]]), '"action.label" must be a text'],
			'bad severity'      => [$with(['severity' => 'fatal']), 'error, warning or info'],
			'bad operator'      => [$with(['op' => 'like']), '"op" must be gt'],
			'value not number'  => [$with(['value' => '5']), '"value" must be a number'],
			'bad register slug' => [$with(['source' => ['register' => 'a b']]), '"source.register" must be a slug'],
			'filter is a list'  => [$with(['source' => ['filter' => ['a']]]), '"source.filter" must be an object'],
			'nested operator'   => [$with(['source' => ['filter' => ['deadline' => ['lt' => 'now']]]]), 'Write an operator in the key'],
			'empty list value'  => [$with(['source' => ['filter' => ['status' => []]]]), 'filter "status" must be a text'],
			'path escapes'      => [$with(['action' => ['path' => '/../admin']]), '"action.path" must be a path inside the app'],
			'path is a url'     => [$with(['action' => ['path' => 'https://evil.example']]), '"action.path" must be a path inside the app'],
		];
	}//end refusals()
}//end class
