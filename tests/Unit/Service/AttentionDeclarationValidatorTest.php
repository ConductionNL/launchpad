<?php

/**
 * AttentionDeclarationValidatorTest
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Service\AttentionDeclarationValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the attention declaration validator.
 *
 * @spec openspec/specs/attention-feed/spec.md#req-att-001
 */
class AttentionDeclarationValidatorTest extends TestCase {
	/**
	 * Build a valid item and apply overrides.
	 *
	 * @param array<string, mixed> $override Fields to replace.
	 *
	 * @return array<string, mixed>
	 */
	private function item(array $override=[]): array {
		return array_merge(
			[
				'id'     => 'overdue-cases',
				'title'  => 'Overdue cases',
				'reason' => 'Cases past their deadline',
				'source' => ['register' => 'cases', 'schema' => 'case', 'filter' => ['status' => 'open']],
				'action' => ['label' => 'Open cases', 'path' => '/cases'],
			],
			$override
		);
	}//end item()

	/**
	 * Encode a declaration.
	 *
	 * @param array<int, mixed> $items The items.
	 *
	 * @return string
	 */
	private function raw(array $items): string {
		return json_encode(['version' => 1, 'items' => $items]);
	}//end raw()

	public function testValidItemGetsDefaultsAndAppPath(): void {
		$result = (new AttentionDeclarationValidator())->check(appId: 'dossiq', raw: $this->raw([$this->item()]));

		$this->assertCount(1, $result);
		$this->assertSame('info', $result[0]['severity']);
		$this->assertSame('gt', $result[0]['op']);
		$this->assertSame(0, $result[0]['value']);
		$this->assertSame('/apps/dossiq/cases', $result[0]['action']['path']);
		$this->assertSame('Open cases', $result[0]['action']['label']);
		$this->assertSame(['status' => 'open'], $result[0]['source']['filter']);
	}//end testValidItemGetsDefaultsAndAppPath()

	public function testExplicitSeverityOperatorAndValueAreKept(): void {
		$item   = $this->item(['severity' => 'error', 'op' => 'lte', 'value' => 2.5]);
		$result = (new AttentionDeclarationValidator())->check(appId: 'a', raw: $this->raw([$item]));

		$this->assertSame('error', $result[0]['severity']);
		$this->assertSame('lte', $result[0]['op']);
		$this->assertSame(2.5, $result[0]['value']);
	}//end testExplicitSeverityOperatorAndValueAreKept()

	public function testMissingFilterDefaultsToEmpty(): void {
		$item = $this->item(['source' => ['register' => 'cases', 'schema' => 'case']]);
		$result = (new AttentionDeclarationValidator())->check(appId: 'a', raw: $this->raw([$item]));

		$this->assertSame([], $result[0]['source']['filter']);
	}//end testMissingFilterDefaultsToEmpty()

	public function testListFilterValueOfScalarsIsAccepted(): void {
		$item = $this->item(['source' => ['register' => 'r', 'schema' => 's', 'filter' => ['status' => ['open', 'new']]]]);
		$result = (new AttentionDeclarationValidator())->check(appId: 'a', raw: $this->raw([$item]));

		$this->assertSame(['open', 'new'], $result[0]['source']['filter']['status']);
	}//end testListFilterValueOfScalarsIsAccepted()

	public function testOperatorWrittenInTheFilterKeyIsAccepted(): void {
		$item = $this->item(['source' => ['register' => 'r', 'schema' => 's', 'filter' => ['deadline[lt]' => 'now']]]);
		$result = (new AttentionDeclarationValidator())->check(appId: 'a', raw: $this->raw([$item]));

		$this->assertSame(['deadline[lt]' => 'now'], $result[0]['source']['filter']);
	}//end testOperatorWrittenInTheFilterKeyIsAccepted()

	public function testRootPathIsAccepted(): void {
		$item = $this->item(['action' => ['label' => 'Home', 'path' => '/']]);
		$result = (new AttentionDeclarationValidator())->check(appId: 'a', raw: $this->raw([$item]));

		$this->assertSame('/apps/a/', $result[0]['action']['path']);
	}//end testRootPathIsAccepted()

	public function testEmptyItemListIsValid(): void {
		$this->assertSame([], (new AttentionDeclarationValidator())->check(appId: 'a', raw: $this->raw([])));
	}//end testEmptyItemListIsValid()

	/**
	 * Declarations that are refused at file level.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function fileProvider(): array {
		return [
			'not json'      => ['{nope', 'not valid JSON'],
			'wrong version' => [json_encode(['version' => 2, 'items' => []]), '"version": 1'],
			'no version'    => [json_encode(['items' => []]), '"version": 1'],
			'items object'  => [json_encode(['version' => 1, 'items' => ['a' => 1]]), '"items" must be a list'],
			'items missing' => [json_encode(['version' => 1]), '"items" must be a list'],
			'too many'      => [json_encode(['version' => 1, 'items' => array_fill(0, 11, 1)]), 'at most 10 items, found 11'],
		];
	}//end fileProvider()

	#[DataProvider('fileProvider')]
	public function testFileLevelRefusals(string $raw, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);
		(new AttentionDeclarationValidator())->check(appId: 'a', raw: $raw);
	}//end testFileLevelRefusals()

	public function testExactlyMaxItemsIsAccepted(): void {
		$items = [];
		for ($i = 0; $i < 10; $i++) {
			$items[] = $this->item(['id' => 'item-' . $i]);
		}

		$this->assertCount(10, (new AttentionDeclarationValidator())->check(appId: 'a', raw: $this->raw($items)));
	}//end testExactlyMaxItemsIsAccepted()

	public function testNonObjectItemIsRefusedWithItsIndex(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('item 1 must be an object');
		(new AttentionDeclarationValidator())->check(appId: 'a', raw: $this->raw([$this->item(), 'text']));
	}//end testNonObjectItemIsRefusedWithItsIndex()

	public function testDuplicateIdIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('item "overdue-cases" is declared twice');
		(new AttentionDeclarationValidator())->check(appId: 'a', raw: $this->raw([$this->item(), $this->item()]));
	}//end testDuplicateIdIsRefused()

	/**
	 * Item overrides that are refused, with the expected message part.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function itemProvider(): array {
		$ok = ['register' => 'r', 'schema' => 's'];
		return [
			'upper-case id'     => [['id' => 'Bad'], 'item 0: "id" must be lower-case'],
			'missing id'        => [['id' => null], '"id" must be lower-case'],
			'blank title'       => [['title' => '  '], 'item "overdue-cases": "title" must be a text'],
			'missing reason'    => [['reason' => null], '"reason" must be a text'],
			'missing action'    => [['action' => []], '"action.label" must be a text'],
			'bad severity'      => [['severity' => 'fatal'], '"severity" must be error, warning or info'],
			'bad operator'      => [['op' => 'like'], '"op" must be gt, gte, lt, lte, eq or neq'],
			'string value'      => [['value' => '5'], '"value" must be a number'],
			'no register'       => [['source' => ['schema' => 's']], '"source.register" must be a slug'],
			'bad schema slug'   => [['source' => ['register' => 'r', 'schema' => '../x']], '"source.schema" must be a slug'],
			'filter is list'    => [['source' => $ok + ['filter' => ['a']]], '"source.filter" must be an object'],
			'nested operator'   => [['source' => $ok + ['filter' => ['deadline' => ['lt' => 5]]]], 'filter "deadline" must be a text'],
			'empty list filter' => [['source' => $ok + ['filter' => ['a' => []]]], 'filter "a" must be a text'],
			'path traversal'    => [['action' => ['label' => 'x', 'path' => '/a/../b']], '"action.path" must be a path inside the app'],
			'path no slash'     => [['action' => ['label' => 'x', 'path' => 'cases']], '"action.path" must be a path inside the app'],
			'path missing'      => [['action' => ['label' => 'x']], '"action.path" must be a path inside the app'],
			'path is a url'     => [['action' => ['label' => 'x', 'path' => 'https://evil.example']], '"action.path" must be a path inside the app'],
		];
	}//end itemProvider()

	/**
	 * @param array<string, mixed> $override Item fields to replace.
	 * @param string               $message  Expected message part.
	 */
	#[DataProvider('itemProvider')]
	public function testItemLevelRefusals(array $override, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);
		(new AttentionDeclarationValidator())->check(appId: 'a', raw: $this->raw([$this->item($override)]));
	}//end testItemLevelRefusals()
}//end class
