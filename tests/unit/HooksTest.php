<?php
/**
 * @copyright Copyright (c) 2026, BW-Tech GmbH
 * @license AGPL-3.0
 *
 * This code is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License, version 3,
 * as published by the Free Software Foundation.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License, version 3,
 * along with this program.  If not, see <http://www.gnu.org/licenses/>
 *
 */
namespace OCA\CustomGroups\Tests\unit;

use OCA\CustomGroups\CustomGroupsBackend;
use OCA\CustomGroups\CustomGroupsDatabaseHandler;
use OCA\CustomGroups\Hooks;
use OCA\CustomGroups\Search;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\ILogger;

/**
 * Löschen eines Kontos: War es das letzte Mitglied einer Gruppe, geht die
 * Gruppe über den Kern weg, damit auch ihre Freigaben verschwinden.
 *
 * @group DB
 */
class HooksTest extends \Test\TestCase {
	/** @var CustomGroupsDatabaseHandler|\PHPUnit\Framework\MockObject\MockObject */
	private $handler;

	/** @var IGroupManager|\PHPUnit\Framework\MockObject\MockObject */
	private $groupManager;

	/** @var array Hooks vor dem Test */
	private $savedHooks;

	/** @var \OCP\GroupInterface[] Gruppenquellen des Kerns vor dem Test */
	private $savedBackends;

	protected function setUp(): void {
		parent::setUp();
		$this->handler = $this->createMock(CustomGroupsDatabaseHandler::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		// Der Datenbank-Test hängt einen Hook und womöglich eine Gruppenquelle
		// an; tearDown stellt den Stand davor wieder her
		$this->savedHooks = \OC_Hook::getHooks();
		$this->savedBackends = \OC::$server->getGroupManager()->getBackends();
	}

	protected function tearDown(): void {
		$registered = new \ReflectionProperty(\OC_Hook::class, 'registered');
		$registered->setValue(null, $this->savedHooks);
		$groupManager = \OC::$server->getGroupManager();
		$groupManager->clearBackends();
		foreach ($this->savedBackends as $backend) {
			$groupManager->addBackend($backend);
		}

		// nur die Zeilen dieses Tests, nicht die anderer Tests
		$connection = \OC::$server->getDatabaseConnection();
		$qb = $connection->getQueryBuilder();
		$qb->delete('share')
			->where($qb->expr()->like('share_with', $qb->createNamedParameter('customgroup_hooktest%')))
			->execute();
		$qb = $connection->getQueryBuilder();
		$qb->delete('custom_group_member')
			->where($qb->expr()->like('user_id', $qb->createNamedParameter('hooktest_%')))
			->execute();
		$qb = $connection->getQueryBuilder();
		$qb->delete('custom_group')
			->where($qb->expr()->like('uri', $qb->createNamedParameter('hooktest_%')))
			->execute();
		parent::tearDown();
	}

	private function membership(): array {
		return ['group_id' => 5, 'user_id' => 'alice', 'role' => 1, 'uri' => 'Projekt X', 'display_name' => 'Projekt X'];
	}

	public function testLastMemberDeletesGroupThroughCore(): void {
		$this->handler->method('getUserMemberships')->with('alice', null)->willReturn([$this->membership()]);
		$this->handler->expects($this->once())
			->method('getGroupMembers')
			->with(5, $this->callback(static function ($search) {
				// zwei Einträge genügen für „einziges Mitglied“
				return $search instanceof Search && $search->getLimit() === 2;
			}))
			->willReturn([['user_id' => 'alice', 'group_id' => 5, 'role' => 1]]);

		$group = $this->createMock(IGroup::class);
		$group->expects($this->once())->method('delete')->willReturn(true);
		$this->groupManager->expects($this->once())
			->method('get')
			->with(CustomGroupsBackend::GROUP_ID_PREFIX . 'Projekt X')
			->willReturn($group);

		// nicht mehr am Kern vorbei
		$this->handler->expects($this->never())->method('deleteGroup');
		$this->handler->expects($this->once())->method('removeFromGroup')->with('alice', 5);

		(new Hooks($this->handler, $this->groupManager))->removeDeletedUser('alice');
	}

	public function testGroupWithOtherMembersStays(): void {
		$this->handler->method('getUserMemberships')->willReturn([$this->membership()]);
		$this->handler->method('getGroupMembers')->willReturn([
			['user_id' => 'alice', 'group_id' => 5, 'role' => 1],
			['user_id' => 'bob', 'group_id' => 5, 'role' => 0],
		]);

		$this->groupManager->expects($this->never())->method('get');
		$this->handler->expects($this->never())->method('deleteGroup');
		$this->handler->expects($this->once())->method('removeFromGroup')->with('alice', 5);

		(new Hooks($this->handler, $this->groupManager))->removeDeletedUser('alice');
	}

	public function testGroupUnknownToCoreIsDeletedInDatabase(): void {
		$this->handler->method('getUserMemberships')->willReturn([$this->membership()]);
		$this->handler->method('getGroupMembers')->willReturn([['user_id' => 'alice', 'group_id' => 5, 'role' => 1]]);
		$this->groupManager->method('get')->willReturn(null);

		$this->handler->expects($this->once())->method('deleteGroup')->with(5);

		(new Hooks($this->handler, $this->groupManager))->removeDeletedUser('alice');
	}

	/**
	 * Ganzer Weg gegen die Datenbank: Freigaben an die Gruppe des gelöschten
	 * letzten Mitglieds verschwinden, Freigaben an andere Gruppen bleiben.
	 */
	public function testSharesToTheGroupOfTheLastMemberAreRemoved(): void {
		$connection = \OC::$server->getDatabaseConnection();
		$handler = new CustomGroupsDatabaseHandler($connection, $this->createMock(ILogger::class));
		$groupManager = \OC::$server->getGroupManager();
		// bootstrap.php leert die Hooks; der Kern hängt hier seine Freigaben-Aufräumung an
		\OC_Hook::connect('OC_User', 'post_deleteGroup', 'OC\Share20\Hooks', 'post_deleteGroup');

		$alleinId = $handler->createGroup('hooktest_allein', 'Hooktest allein');
		if ($groupManager->get('customgroup_hooktest_allein') === null) {
			// Gruppenquelle der App wie in appinfo/app.php, falls sie fehlt
			$groupManager->addBackend(new CustomGroupsBackend($handler));
		}
		$handler->addToGroup('hooktest_alice', $alleinId, CustomGroupsDatabaseHandler::ROLE_ADMIN);
		$geteiltId = $handler->createGroup('hooktest_geteilt', 'Hooktest geteilt');
		$handler->addToGroup('hooktest_alice', $geteiltId, CustomGroupsDatabaseHandler::ROLE_ADMIN);
		$handler->addToGroup('hooktest_bob', $geteiltId, CustomGroupsDatabaseHandler::ROLE_MEMBER);
		$this->insertGroupShare('customgroup_hooktest_allein');
		$this->insertGroupShare('customgroup_hooktest_geteilt');

		(new Hooks($handler, $groupManager))->removeDeletedUser('hooktest_alice');

		self::assertNull($handler->getGroupByUri('hooktest_allein'));
		self::assertSame(0, $this->countGroupShares('customgroup_hooktest_allein'));
		self::assertNotNull($handler->getGroupByUri('hooktest_geteilt'));
		self::assertSame(1, $this->countGroupShares('customgroup_hooktest_geteilt'));
		self::assertFalse($handler->inGroup('hooktest_alice', $geteiltId));
		self::assertTrue($handler->inGroup('hooktest_bob', $geteiltId));
	}

	private function insertGroupShare(string $gid): void {
		$qb = \OC::$server->getDatabaseConnection()->getQueryBuilder();
		$qb->insert('share')
			->values([
				'share_type' => $qb->createNamedParameter(\OCP\Share::SHARE_TYPE_GROUP),
				'share_with' => $qb->createNamedParameter($gid),
				'uid_owner' => $qb->createNamedParameter('hooktest_owner'),
				'uid_initiator' => $qb->createNamedParameter('hooktest_owner'),
				'item_type' => $qb->createNamedParameter('folder'),
				'item_source' => $qb->createNamedParameter('4711'),
				'file_source' => $qb->createNamedParameter(4711),
				'file_target' => $qb->createNamedParameter('/Projekt'),
				'permissions' => $qb->createNamedParameter(1),
				'stime' => $qb->createNamedParameter(\time()),
			])
			->execute();
	}

	private function countGroupShares(string $gid): int {
		$qb = \OC::$server->getDatabaseConnection()->getQueryBuilder();
		$cursor = $qb->select('id')
			->from('share')
			->where($qb->expr()->eq('share_with', $qb->createNamedParameter($gid)))
			->execute();
		$rows = $cursor->fetchAllAssociative();
		$cursor->free();
		return \count($rows);
	}
}
