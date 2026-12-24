<?php

/**
 * SftpUploaderTest
 *
 * The SFTP channel's configuration (REQ-SCH-005): the host key is pinned and
 * required, password or key authentication, and the remote URL is built
 * from encoded segments with no traversal.
 *
 * @category  Test
 * @package   Unit\Service\ScheduledExport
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

namespace Unit\Service\ScheduledExport;

use OCA\LaunchPad\Service\ScheduledExport\DeliveryException;
use OCA\LaunchPad\Service\ScheduledExport\RenderResult;
use OCA\LaunchPad\Service\ScheduledExport\SftpUploader;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 *
 * @spec openspec/changes/scheduled-exports/tasks.md#task-23
 */
#[CoversClass(\OCA\LaunchPad\Service\ScheduledExport\SftpUploader::class)]
#[UsesClass(\OCA\LaunchPad\Service\ScheduledExport\RenderResult::class)]
class SftpUploaderTest extends TestCase {

	/**
	 * An uploader on a Nextcloud with the given system config.
	 *
	 * @param array<string, mixed> $system The config.php values.
	 *
	 * @return SftpUploader
	 */
	private function uploader(array $system = []): SftpUploader {
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getSystemValueString')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (string)($system[$key] ?? $default)
		);
		$config->method('getSystemValue')->willReturnCallback(
			static fn (string $key, mixed $default = ''): mixed => $system[$key] ?? $default
		);
		return new SftpUploader($config);
	}//end uploader()

	/**
	 * Without a proxy in config.php the transfer goes direct.
	 *
	 * @return void
	 */
	public function testNoProxyConfiguredMeansADirectTransfer(): void {
		$options = $this->uploader()->options(config: ['hostKeySha256' => 'abc', 'username' => 'u', 'password' => 'p'], keyFile: null);

		$this->assertArrayNotHasKey(key: CURLOPT_PROXY, array: $options);
		$this->assertArrayNotHasKey(key: CURLOPT_HTTPPROXYTUNNEL, array: $options);
	}//end testNoProxyConfiguredMeansADirectTransfer()

	/**
	 * The organisation's proxy carries the SFTP transfer, tunnelled, with its
	 * credentials and its no-proxy list (platform-baseline REQ-PLB-008).
	 *
	 * @return void
	 */
	public function testTheTransferGoesThroughTheServersProxy(): void {
		$uploader = $this->uploader(
			system: [
				'proxy'        => 'proxy.gemeente.local:3128',
				'proxyuserpwd' => 'svc:secret',
				'noproxy'      => ['intranet.gemeente.local', ' ', 'sftp.gemeente.local'],
			]
		);

		$options = $uploader->options(config: ['hostKeySha256' => 'abc', 'username' => 'u', 'password' => 'p'], keyFile: null);

		$this->assertSame(expected: 'proxy.gemeente.local:3128', actual: $options[CURLOPT_PROXY]);
		$this->assertTrue(condition: $options[CURLOPT_HTTPPROXYTUNNEL]);
		$this->assertSame(expected: 'svc:secret', actual: $options[CURLOPT_PROXYUSERPWD]);
		$this->assertSame(expected: 'intranet.gemeente.local,sftp.gemeente.local', actual: $options[CURLOPT_NOPROXY]);
		$this->assertSame(expected: 'abc', actual: $options[CURLOPT_SSH_HOST_PUBLIC_KEY_SHA256]);
	}//end testTheTransferGoesThroughTheServersProxy()

	/**
	 * A proxy without credentials or a no-proxy list sends neither option.
	 *
	 * @return void
	 */
	public function testAProxyWithoutCredentialsSendsNone(): void {
		$options = $this->uploader(system: ['proxy' => 'proxy.gemeente.local:3128', 'noproxy' => 'not-a-list'])->proxyOptions();

		$this->assertSame(expected: [CURLOPT_PROXY => 'proxy.gemeente.local:3128', CURLOPT_HTTPPROXYTUNNEL => true], actual: $options);
	}//end testAProxyWithoutCredentialsSendsNone()

	/**
	 * Password auth pins the host key and sends the credentials.
	 *
	 * @return void
	 */
	public function testPasswordOptionsPinTheHostKey(): void {
		$options = ($this->uploader())->options(config: ['hostKeySha256' => 'SHA256:abc=', 'username' => 'u', 'password' => 'p'], keyFile: null);

		$this->assertSame('abc=', $options[CURLOPT_SSH_HOST_PUBLIC_KEY_SHA256]);
		$this->assertSame(CURLPROTO_SFTP, $options[CURLOPT_PROTOCOLS]);
		$this->assertSame('u:p', $options[CURLOPT_USERPWD]);
		$this->assertSame(CURLSSH_AUTH_PASSWORD, $options[CURLOPT_SSH_AUTH_TYPES]);
	}//end testPasswordOptionsPinTheHostKey()

	/**
	 * Key auth uses the key file and no password.
	 *
	 * @return void
	 */
	public function testKeyOptions(): void {
		$options = ($this->uploader())->options(config: ['hostKeySha256' => 'abc', 'username' => 'u'], keyFile: '/tmp/k');

		$this->assertSame('/tmp/k', $options[CURLOPT_SSH_PRIVATE_KEYFILE]);
		$this->assertSame(CURLSSH_AUTH_PUBLICKEY, $options[CURLOPT_SSH_AUTH_TYPES]);
		$this->assertArrayNotHasKey(CURLOPT_USERPWD, $options);
	}//end testKeyOptions()

	/**
	 * Without a host key, or without credentials, nothing is sent.
	 *
	 * @return void
	 */
	public function testMissingHostKeyOrCredentialsIsRefused(): void {
		$uploader = $this->uploader();
		try {
			$uploader->options(config: ['password' => 'p'], keyFile: null);
			$this->fail('expected a refusal');
		} catch (DeliveryException $e) {
			$this->assertSame('SFTP needs the server host key fingerprint (hostKeySha256)', $e->getMessage());
		}

		$this->expectExceptionMessage('SFTP needs a password or a private key');
		$uploader->upload(config: ['host' => 'h', 'hostKeySha256' => 'abc'], artefact: new RenderResult(format: 'csv', filename: 'a.csv', content: 'x'));
	}//end testMissingHostKeyOrCredentialsIsRefused()

	/**
	 * The URL encodes each segment; a bad host or .. is refused.
	 *
	 * @return void
	 */
	public function testUrl(): void {
		$uploader = $this->uploader();
		$this->assertSame('sftp://sftp.cbs.nl:2222/dropbox/gemeente%200355/r%C3%A9sum%C3%A9.xlsx', $uploader->url(config: ['host' => 'sftp.cbs.nl', 'port' => 2222, 'remotePath' => '/dropbox/gemeente 0355/'], filename: 'résumé.xlsx'));
		$this->assertSame('sftp://h:22/a.csv', $uploader->url(config: ['host' => 'h'], filename: 'a.csv'));

		foreach ([['host' => 'h;rm'], ['host' => 'h', 'remotePath' => '/a/../etc']] as $config) {
			try {
				$uploader->url(config: $config, filename: 'a');
				$this->fail('expected a refusal');
			} catch (DeliveryException $e) {
				$this->assertNotSame('', $e->getMessage());
			}
		}
	}//end testUrl()

	/**
	 * A transfer that cannot connect is refused with curl's error, and the
	 * temporary private key file is removed again.
	 *
	 * @return void
	 */
	public function testAFailedTransferIsRefusedAndTheKeyFileRemoved(): void {
		$keyFiles = static fn (): array => (glob(sys_get_temp_dir() . '/lpk*') ?: []);
		$before   = $keyFiles();

		try {
			($this->uploader())->upload(
				config: ['host' => '127.0.0.1', 'port' => 1, 'username' => 'u', 'privateKey' => "-----BEGIN KEY-----\nx\n-----END KEY-----\n", 'hostKeySha256' => 'abc'],
				artefact: new RenderResult(format: 'csv', filename: 'a.csv', content: 'x')
			);
			$this->fail('expected a refusal');
		} catch (DeliveryException $e) {
			$this->assertStringStartsWith(prefix: 'SFTP transfer failed: ', string: $e->getMessage());
			$this->assertNotSame(expected: 'SFTP transfer failed: ', actual: $e->getMessage());
		}

		$this->assertSame(expected: $before, actual: $keyFiles());
	}//end testAFailedTransferIsRefusedAndTheKeyFileRemoved()
}//end class
