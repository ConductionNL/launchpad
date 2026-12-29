<?php

/**
 * JoseEncoding test
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/embedded-analytics/tasks.md#task-3
 */

declare(strict_types=1);

namespace Unit\Service\Embed;

use OCA\LaunchPad\Exception\InvalidTokenException;
use OCA\LaunchPad\Service\Embed\JoseEncoding;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The JWS byte encodings: unpadded base64url, and the DER and R||S forms of an ES256 signature.
 */
#[CoversClass(JoseEncoding::class)]
class JoseEncodingTest extends TestCase {

	/**
	 * Base64url drops the padding and uses - and _ in place of + and /.
	 *
	 * @return void
	 */
	public function testBase64UrlIsUnpaddedAndUrlSafe(): void {
		$encoding = new JoseEncoding();

		$this->assertSame(expected: '-_8', actual: $encoding->base64Url(bytes: "\xfb\xff"));
		$this->assertSame(expected: 'Zm8', actual: $encoding->base64Url(bytes: 'fo'));
		$this->assertSame(expected: '', actual: $encoding->base64Url(bytes: ''));
	}//end testBase64UrlIsUnpaddedAndUrlSafe()

	/**
	 * Decoding gives back the bytes that were encoded, padding or not.
	 *
	 * @return void
	 */
	public function testBase64UrlDecodeRoundTrips(): void {
		$encoding = new JoseEncoding();
		$bytes    = "\x00\x01\xfb\xff\xfe binary";

		$this->assertSame(expected: $bytes, actual: $encoding->base64UrlDecode(segment: $encoding->base64Url(bytes: $bytes)));
	}//end testBase64UrlDecodeRoundTrips()

	/**
	 * A segment with a character outside the base64url alphabet is refused.
	 *
	 * @return void
	 */
	public function testBase64UrlDecodeRefusesOtherCharacters(): void {
		$this->expectException(exception: InvalidTokenException::class);

		(new JoseEncoding())->base64UrlDecode(segment: 'Zm8+');
	}//end testBase64UrlDecodeRefusesOtherCharacters()

	/**
	 * A raw signature turns into a DER sequence of two integers, and a half whose top bit is set gets a leading zero.
	 *
	 * @return void
	 */
	public function testRawToDerPadsAHalfWithTheTopBitSet(): void {
		$encoding = new JoseEncoding();
		$raw      = str_repeat("\x01", 32) . str_repeat("\x80", 32);

		$der = $encoding->rawToDer(raw: $raw);

		$this->assertSame(expected: "\x30\x45", actual: substr($der, 0, 2));
		$this->assertSame(expected: "\x02\x20" . str_repeat("\x01", 32), actual: substr($der, 2, 34));
		$this->assertSame(expected: "\x02\x21\x00" . str_repeat("\x80", 32), actual: substr($der, 36));
	}//end testRawToDerPadsAHalfWithTheTopBitSet()

	/**
	 * Leading zero bytes of a half are dropped, and an all-zero half becomes a single zero byte.
	 *
	 * @return void
	 */
	public function testRawToDerTrimsLeadingZeros(): void {
		$encoding = new JoseEncoding();
		$raw      = str_repeat("\x00", 30) . "\x05\x06" . str_repeat("\x00", 32);

		$der = $encoding->rawToDer(raw: $raw);

		$this->assertSame(expected: "\x30\x07\x02\x02\x05\x06\x02\x01\x00", actual: $der);
	}//end testRawToDerTrimsLeadingZeros()

	/**
	 * A raw signature that is not 64 bytes is refused.
	 *
	 * @return void
	 */
	public function testRawToDerRefusesTheWrongLength(): void {
		$this->expectException(exception: InvalidTokenException::class);

		(new JoseEncoding())->rawToDer(raw: str_repeat("\x01", 63));
	}//end testRawToDerRefusesTheWrongLength()

	/**
	 * A DER signature, short or long form, turns into 64 bytes with each half padded on the left.
	 *
	 * @return void
	 */
	public function testDerToRawPadsEachHalfTo32Bytes(): void {
		$encoding = new JoseEncoding();
		$der      = "\x30\x09\x02\x02\x05\x06\x02\x01\x07";

		$raw = $encoding->derToRaw(der: $der);

		$this->assertSame(expected: str_repeat("\x00", 30) . "\x05\x06" . str_repeat("\x00", 31) . "\x07", actual: $raw);
	}//end testDerToRawPadsEachHalfTo32Bytes()

	/**
	 * A DER signature with a sign byte and the long length form still yields the two halves.
	 *
	 * @return void
	 */
	public function testDerToRawReadsTheLongLengthFormAndDropsTheSignByte(): void {
		$encoding = new JoseEncoding();
		$body     = "\x02\x21\x00" . str_repeat("\xff", 32) . "\x02\x20" . str_repeat("\x11", 32);
		$der      = "\x30\x81" . chr(strlen($body)) . $body;

		$raw = $encoding->derToRaw(der: $der);

		$this->assertSame(expected: str_repeat("\xff", 32) . str_repeat("\x11", 32), actual: $raw);
	}//end testDerToRawReadsTheLongLengthFormAndDropsTheSignByte()

	/**
	 * Converting raw to DER and back gives the original signature.
	 *
	 * @return void
	 */
	public function testRawAndDerRoundTrip(): void {
		$encoding = new JoseEncoding();
		$raw      = random_bytes(32) . random_bytes(32);

		$this->assertSame(expected: $raw, actual: $encoding->derToRaw(der: $encoding->rawToDer(raw: $raw)));
	}//end testRawAndDerRoundTrip()
}//end class
