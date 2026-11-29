<?php

namespace OCA\TimeTracker\Tests\Integration\Controller;

use OCA\TimeTracker\Db\WorkInterval;
use OCA\TimeTracker\Db\WorkIntervalMapper;
use OCP\IDBConnection;
use Test\TestCase;

/**
 * Manual entries and time edits need an end after the start; an invalid
 * time changes nothing (#370).
 *
 * @group DB
 */
#[\PHPUnit\Framework\Attributes\Group('DB')]
class WorkIntervalTimesTest extends TestCase {
	use CreatesAjaxController;

	private string $user;

	protected function setUp(): void {
		parent::setUp();
		$this->user = 'tt-times-' . bin2hex(random_bytes(4));
	}

	protected function tearDown(): void {
		$db = \OCP\Server::get(IDBConnection::class);
		$qb = $db->getQueryBuilder();
		$qb->delete('timetracker_work_interval')->where($qb->expr()->eq('user_uid', $qb->createNamedParameter($this->user)))->executeStatement();
		parent::tearDown();
	}

	public function testManualEntryNeedsEndAfterStart(): void {
		$add = fn (string $start, string $end) => $this->ajaxController($this->user,
			['name' => 'Manual', 'start' => $start, 'end' => $end, 'tzoffset' => 0, 'tzoffsetEnd' => 0])->addWorkInterval()->getData();

		$this->assertSame('The end must be after the start', $add('20/07/26 10:00', '20/07/26 10:00')['Error']);
		$this->assertSame('The end must be after the start', $add('20/07/26 10:00', '20/07/26 09:00')['Error']);
		$this->assertSame('Please enter a valid start and end', $add('20/07/26 10:00', 'later')['Error']);
		$this->assertSame([], $this->entries());

		$this->assertArrayNotHasKey('Error', $add('20/07/26 10:00', '20/07/26 11:30'));
		$entries = $this->entries();
		$this->assertCount(1, $entries);
		$this->assertSame(5400, (int)$entries[0]->duration);
	}

	public function testInvalidTimeEditChangesNothing(): void {
		$wi = new WorkInterval();
		$wi->setUserUid($this->user);
		$wi->setName('Original');
		$wi->setStart(gmmktime(10, 0, 0, 7, 20, 2026));
		$wi->setDuration(3600);
		$wi->setRunning(0);
		$wi = \OCP\Server::get(WorkIntervalMapper::class)->insert($wi);

		$response = $this->ajaxController($this->user, ['name' => 'Renamed', 'start' => '20/07/26 12:00', 'end' => '20/07/26 11:00', 'tzoffset' => 0])
			->updateWorkInterval($wi->id)->getData();
		$this->assertSame('The end must be after the start', $response['Error']);
		$entry = $this->entries()[0];
		$this->assertSame('Original', $entry->name);
		$this->assertSame(3600, (int)$entry->duration);
	}

	/** @return WorkInterval[] */
	private function entries(): array {
		return \OCP\Server::get(WorkIntervalMapper::class)->findLatestInterval($this->user, 0, 2147483647); // the start column is a 32-bit integer
	}
}
