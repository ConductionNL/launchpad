<?php

/**
 * LaunchPad opens no connection of its own (platform-baseline REQ-PLB-008):
 * every outbound request goes through Nextcloud's IClientService, so the
 * proxy in config.php applies. The one exception is the SFTP delivery
 * channel, which that client cannot carry; it takes the same proxy settings
 * itself (SftpUploaderTest). This test scans lib/ so a new curl call, a
 * self-built client or a file_get_contents on a URL fails the build.
 *
 * @category Test
 * @package  OCA\LaunchPad\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/platform-baseline/spec.md#requirement-outbound-requests-use-the-servers-proxy-setting-req-plb-008
 */

declare(strict_types=1);

namespace Unit\Service;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * No curl, no own client, no URL read outside the SFTP channel.
 */
class NoConnectionOfItsOwnTest extends TestCase {

	/**
	 * The one file that may call libcurl, relative to lib/.
	 */
	private const SFTP_CHANNEL = 'Service/ScheduledExport/SftpUploader.php';

	/**
	 * Every PHP file under lib/ with its code, comments stripped.
	 *
	 * @return array<string, string> Path relative to lib/ => code.
	 */
	private function sources(): array {
		$root  = realpath(path: __DIR__ . '/../../../lib');
		$files = [];
		$walk  = new RecursiveIteratorIterator(iterator: new RecursiveDirectoryIterator(directory: (string) $root));
		foreach ($walk as $file) {
			if ($file->isFile() === false || $file->getExtension() !== 'php') {
				continue;
			}

			$code = '';
			foreach (token_get_all(code: (string) file_get_contents(filename: $file->getPathname())) as $token) {
				if (is_array(value: $token) === true && in_array(needle: $token[0], haystack: [T_COMMENT, T_DOC_COMMENT], strict: true) === true) {
					continue;
				}

				if (is_array(value: $token) === true) {
					$token = $token[1];
				}

				$code .= $token;
			}

			$files[substr(string: $file->getPathname(), offset: strlen(string: (string) $root) + 1)] = $code;
		}

		ksort(array: $files);
		return $files;
	}//end sources()

	/**
	 * The scan reads the whole tree, so an empty result cannot pass.
	 *
	 * @return void
	 */
	public function testTheTreeIsScanned(): void {
		$sources = $this->sources();
		$this->assertGreaterThan(expected: 300, actual: count(value: $sources));
		$this->assertArrayHasKey(key: self::SFTP_CHANNEL, array: $sources);
	}//end testTheTreeIsScanned()

	/**
	 * Only the SFTP channel calls libcurl.
	 *
	 * @return void
	 */
	public function testOnlyTheSftpChannelCallsCurl(): void {
		$callers = array_keys(
			array: array_filter(
				array: $this->sources(),
				callback: static fn (string $code): bool => preg_match(pattern: '/\bcurl_[a-z_]+\s*\(/', subject: $code) === 1
			)
		);

		$this->assertSame(expected: [self::SFTP_CHANNEL], actual: $callers);
	}//end testOnlyTheSftpChannelCallsCurl()

	/**
	 * No file builds an HTTP client of its own or reads a URL as a file.
	 *
	 * @return void
	 */
	public function testNoOwnClientAndNoUrlRead(): void {
		$found = [];
		foreach ($this->sources() as $path => $code) {
			if (preg_match(pattern: '/new\s+\\\\?(GuzzleHttp\\\\)?Client\s*\(/', subject: $code) === 1) {
				$found[] = $path . ': new Client(';
			}

			if (preg_match(pattern: '/file_get_contents\s*\(\s*(filename\s*:\s*)?[\'"](https?|ftp):/i', subject: $code) === 1) {
				$found[] = $path . ': file_get_contents on a URL';
			}

			if (preg_match(pattern: '/\b(fsockopen|stream_socket_client)\s*\(/', subject: $code) === 1) {
				$found[] = $path . ': socket';
			}
		}

		$this->assertSame(expected: [], actual: $found);
	}//end testNoOwnClientAndNoUrlRead()
}//end class
