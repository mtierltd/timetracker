<?php

namespace OCA\TimeTracker\Tests\Integration\Controller;

use OCA\TimeTracker\Db\WorkIntervalMapper;
use OCP\IDBConnection;
use Test\TestCase;

/**
 * Stopping the timer only names an entry that has no name yet; an
 * existing name is kept (#213, #298).
 *
 * @group DB
 */
#[\PHPUnit\Framework\Attributes\Group('DB')]
class StopTimerTest extends TestCase {
	use CreatesAjaxController;

	private string $user;

	protected function setUp(): void {
		parent::setUp();
		$this->user = 'tt-stop-' . bin2hex(random_bytes(4));
	}

	protected function tearDown(): void {
		$qb = \OCP\Server::get(IDBConnection::class)->getQueryBuilder();
		$qb->delete('timetracker_work_interval')->where($qb->expr()->eq('user_uid', $qb->createNamedParameter($this->user)))->executeStatement();
		parent::tearDown();
	}

	public function testStoppingKeepsAnExistingName(): void {
		$this->ajaxController($this->user)->startTimer(rawurlencode('Write report'));
		$this->ajaxController($this->user)->stopTimer(rawurlencode('Something else'));
		$this->assertSame(['Write report'], $this->names());
	}

	public function testStoppingNamesAnEntryWithoutName(): void {
		$this->ajaxController($this->user)->startTimer(rawurlencode('no description'));
		$this->ajaxController($this->user)->stopTimer(rawurlencode('Phone call'));
		$this->assertSame(['Phone call'], $this->names());
	}

	public function testStoppingWithoutNameKeepsTheName(): void {
		$this->ajaxController($this->user)->startTimer(rawurlencode('Write report'));
		$this->ajaxController($this->user)->stopTimer(rawurlencode('no description'));
		$this->assertSame(['Write report'], $this->names());
		$this->assertSame([], \OCP\Server::get(WorkIntervalMapper::class)->findAllRunning($this->user));
	}

	/** @return string[] */
	private function names(): array {
		return array_map(fn ($wi) => $wi->name, \OCP\Server::get(WorkIntervalMapper::class)->findLatestInterval($this->user, 0, 2147483647));
	}
}
