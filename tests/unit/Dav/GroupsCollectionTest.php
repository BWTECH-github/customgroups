<?php
/**
 * @author Vincent Petry <pvince81@owncloud.com>
 *
 * @copyright Copyright (c) 2016, ownCloud GmbH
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
namespace OCA\CustomGroups\Tests\unit\Dav;

use OCA\CustomGroups\Dav\GroupsCollection;
use OCA\CustomGroups\CustomGroupsDatabaseHandler;
use OCA\CustomGroups\Exception\ValidationException;
use OCA\CustomGroups\Service\GuestIntegrationHelper;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\IUser;
use OCA\CustomGroups\Dav\GroupMembershipCollection;
use OCA\CustomGroups\Service\MembershipHelper;
use OCP\IGroupManager;
use OCA\CustomGroups\Search;
use OCP\IURLGenerator;
use OCP\Notification\IManager;
use OCP\IConfig;
use OCP\Share\IManager as IShareManager;
use Symfony\Component\EventDispatcher\GenericEvent;
use Sabre\DAV\MkCol;
use Test\Traits\UserTrait;

/**
 * Class GroupsCollectionTest
 *
 * @group DB
 * @package OCA\CustomGroups\Tests\Unit
 */
class GroupsCollectionTest extends \Test\TestCase {
	use UserTrait;

	/**
	 * @var \OCA\CustomGroups\Service\GuestIntegrationHelper
	 */
	private $guestIntegrationHelper;

	/**
	 * @var CustomGroupsDatabaseHandler
	 */
	private $handler;

	/**
	 * @var GroupsCollection
	 */
	private $collection;

	/**
	 * @var MembershipHelper
	 */
	private $helper;

	/**
	 * @var IUserSession
	 */
	private $userSession;

	/**
	 * @var IConfig
	 */
	private $config;

	/** @var IShareManager|\PHPUnit\Framework\MockObject\MockObject */
	private $shareManager;

	public function setUp(): void {
		parent::setUp();
		$this->handler = $this->createMock(CustomGroupsDatabaseHandler::class);
		$this->handler->expects($this->never())->method('getGroup');
		$userManager = $this->createMock(IUserManager::class);
		$groupManager = $this->createMock(IGroupManager::class);
		$this->userSession = $this->createMock(IUserSession::class);

		$user = $this->createUser('user1');
		\OC::$server->getGroupManager()->createGroup('admin');
		self::loginAsUser("user1");
		\OC::$server->getGroupManager()->get('admin')->addUser($user);

		$this->config = $this->createMock(IConfig::class);
		$this->config->method('getAppValue')
			->with()
			->willReturnMap([
				['customgroups', 'allow_duplicate_names', 'false', false],
				['customgroups', 'only_subadmin_can_create', 'false', false],
			]);

		$this->guestIntegrationHelper = $this->createMock(GuestIntegrationHelper::class);
		$this->helper = new MembershipHelper(
			$this->handler,
			$this->userSession,
			$userManager,
			$groupManager,
			$this->createMock(IManager::class),
			$this->createMock(IURLGenerator::class),
			$this->config,
			$this->guestIntegrationHelper
		);
		// Die Sammlung prüft die Adminrolle über den übergebenen GroupManager;
		// ein Mock ohne isAdmin() lieferte false und führte in den Pfad für
		// Nicht-Admins, dessen Sitzungs-Mock keinen Benutzer kennt.
		$adminGroupManager = $this->createMock(IGroupManager::class);
		$adminGroupManager->method('isAdmin')->with('user1')->willReturn(true);
		$this->shareManager = $this->createMock(IShareManager::class);
		$this->collection = new GroupsCollection(
			$adminGroupManager,
			$this->handler,
			$this->helper,
			$this->config,
			null,
			$this->shareManager
		);
	}

	/**
	 * Nicht-Admins sehen nur Gruppen, in denen sie Mitglied sind (68c0cd6).
	 */
	public function testListGroupsNonAdminOnlyMemberships(): void {
		$sessionUser = $this->createMock(IUser::class);
		$sessionUser->method('getUID')->willReturn('user1');
		$this->userSession->method('getUser')->willReturn($sessionUser);

		$this->handler->expects($this->never())->method('getGroups');
		$this->handler->expects($this->once())
			->method('getUserMemberships')
			->with('user1', null)
			->willReturn([
				['group_id' => 1, 'uri' => 'group1', 'display_name' => 'Group One', 'role' => 1],
			]);

		$collection = new GroupsCollection(
			$this->createMock(IGroupManager::class),
			$this->handler,
			$this->helper,
			$this->config
		);
		$nodes = $collection->getChildren();
		self::assertCount(1, $nodes);
		self::assertEquals('group1', $nodes[0]->getName());
	}

	public function testBase(): void {
		self::assertEquals('groups', $this->collection->getName());
		self::assertNull($this->collection->getLastModified());
	}

	public function testListGroups(): void {
		$this->handler->expects($this->once())
			->method('getGroups')
			->with(null)
			->willReturn([
				['group_id' => 1, 'uri' => 'group1', 'display_name' => 'Group One'],
				['group_id' => 2, 'uri' => 'group2', 'display_name' => 'Group Two'],
			]);

		$nodes = $this->collection->getChildren();
		self::assertCount(2, $nodes);

		self::assertInstanceOf(GroupMembershipCollection::class, $nodes[0]);
		self::assertEquals('group1', $nodes[0]->getName());
		self::assertInstanceOf(GroupMembershipCollection::class, $nodes[1]);
		self::assertEquals('group2', $nodes[1]->getName());
	}

	public function testListGroupsSearchPattern(): void {
		$search = new Search('gr', 16, 256);
		$this->handler->expects($this->once())
			->method('getGroups')
			->with($search)
			->willReturn([
				['group_id' => 1, 'uri' => 'group1', 'display_name' => 'Group One'],
				['group_id' => 2, 'uri' => 'group2', 'display_name' => 'Group Two'],
			]);

		$nodes = $this->collection->search($search);
		self::assertCount(2, $nodes);

		self::assertInstanceOf(GroupMembershipCollection::class, $nodes[0]);
		self::assertEquals('group1', $nodes[0]->getName());
		self::assertInstanceOf(GroupMembershipCollection::class, $nodes[1]);
		self::assertEquals('group2', $nodes[1]->getName());
	}

	public function testListGroupsForUser(): void {
		$collection = new GroupsCollection(
			$this->createMock(IGroupManager::class),
			$this->handler,
			$this->helper,
			$this->config,
			'user1'
		);
		$this->config->method('getSystemValue')
			->willReturn(false);
		$this->handler->expects($this->never())->method('getGroups');
		$this->handler->expects($this->once())
			->method('getUserMemberships')
			->with('user1', null)
			->willReturn([
				['group_id' => 1, 'uri' => 'group1', 'display_name' => 'Group One'],
				['group_id' => 2, 'uri' => 'group2', 'display_name' => 'Group Two'],
			]);

		$nodes = $collection->getChildren();
		self::assertCount(2, $nodes);

		self::assertInstanceOf(GroupMembershipCollection::class, $nodes[0]);
		self::assertEquals('group1', $nodes[0]->getName());
		self::assertInstanceOf(GroupMembershipCollection::class, $nodes[1]);
		self::assertEquals('group2', $nodes[1]->getName());
	}

	public function testListGroupsForUserSearchPattern(): void {
		$search = new Search('gr', 16, 256);

		$collection = new GroupsCollection(
			$this->createMock(IGroupManager::class),
			$this->handler,
			$this->helper,
			$this->config,
			'user1'
		);
		$this->handler->expects($this->never())->method('getGroups');
		$this->handler->expects($this->once())
			->method('getUserMemberships')
			->with('user1', $search)
			->willReturn([
				['group_id' => 1, 'uri' => 'group1', 'display_name' => 'Group One'],
				['group_id' => 2, 'uri' => 'group2', 'display_name' => 'Group Two'],
			]);

		$nodes = $collection->search($search);
		self::assertCount(2, $nodes);

		self::assertInstanceOf(GroupMembershipCollection::class, $nodes[0]);
		self::assertEquals('group1', $nodes[0]->getName());
		self::assertInstanceOf(GroupMembershipCollection::class, $nodes[1]);
		self::assertEquals('group2', $nodes[1]->getName());
	}

	public function testCreateGroup(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('user1');
		$this->userSession->method('getUser')->willReturn($user);

		$this->handler->expects($this->once())
			->method('getGroupsByDisplayName')
			->with('Group One')
			->willReturn([]);
		$this->handler->expects($this->once())
			->method('createGroup')
			->with('group1', 'Group One')
			->willReturn(1);
		$this->handler->expects($this->once())
			->method('addToGroup')
			->with('user1', 1, true);

		$called = [];
		\OC::$server->getEventDispatcher()->addListener('\OCA\CustomGroups::addGroupAndUser', function ($event) use (&$called) {
			$called[] = '\OCA\CustomGroups::addGroupAndUser';
			\array_push($called, $event);
		});

		$mkCol = new MkCol([], [
			GroupMembershipCollection::PROPERTY_DISPLAY_NAME => 'Group One'
		]);
		$this->collection->createExtendedCollection('group1', $mkCol);

		self::assertSame('\OCA\CustomGroups::addGroupAndUser', $called[0]);
		self::assertInstanceOf(GenericEvent::class, $called[1]);
		self::assertArrayHasKey('groupName', $called[1]);
		self::assertArrayHasKey('user', $called[1]);
		self::assertArrayHasKey('groupId', $called[1]);
		self::assertEquals('group1', $called[1]->getArgument('groupName'));
		self::assertEquals('user1', $called[1]->getArgument('user'));
		self::assertEquals(1, $called[1]->getArgument('groupId'));

		self::assertEquals(202, $mkCol->getResult()[GroupMembershipCollection::PROPERTY_DISPLAY_NAME]);
	}

	/**
	 */
	public function testCreateGroupNoDuplicates(): void {
		$this->expectException(\Sabre\DAV\Exception\Conflict::class);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('user1');
		$this->userSession->method('getUser')->willReturn($user);

		$this->handler->expects($this->once())
			->method('getGroupsByDisplayName')
			->with('Group One')
			->willReturn([['duplicate']]);

		$called = [];
		\OC::$server->getEventDispatcher()->addListener('addGroupAndUser', function ($event) use (&$called) {
			$called[] = 'addGroupAndUser';
			\array_push($called, $event);
		});

		$mkCol = new MkCol([], [
			GroupMembershipCollection::PROPERTY_DISPLAY_NAME => 'Group One'
		]);
		$this->collection->createExtendedCollection('group1', $mkCol);
	}

	public function providesTestCreateException(): array {
		return [
			['', 'empty'],
			[null, 'empty'],
			[' abc', 'starts with space'],
			['a', 'only one char'],
			['á', 'one char multibyte'],
			['.', 'single dot'],
			['12345678911234567892123456789312345678941234567895123456789612345', 'name longer than 64 characters']
		];
	}

	/**
	 * @dataProvider providesTestCreateException
	 */
	public function testCreateGroupExceptions($groupName, $displayName): void {
		$this->expectException(\OCA\CustomGroups\Exception\ValidationException::class);

		$mkCol = new MkCol([], [
			GroupMembershipCollection::PROPERTY_DISPLAY_NAME => $displayName
		]);
		$this->collection->createExtendedCollection($groupName, $mkCol);
	}

	/**
	 * Test the status code.
	 * @dataProvider providesTestCreateException
	 * @throws ValidationException
	 */
	public function testCreateGroupExceptionsStatusCode($groupName, $displayName): void {
		$mkCol = new MkCol([], [
			GroupMembershipCollection::PROPERTY_DISPLAY_NAME => $displayName
		]);

		try {
			$this->collection->createExtendedCollection($groupName, $mkCol);
		} catch (ValidationException $exception) {
			self::assertEquals(422, $exception->getHTTPCode());
		}
	}

	/**
	 */
	public function testCreateGroupNoPermission(): void {
		$this->expectException(\Sabre\DAV\Exception\Forbidden::class);

		$helper = $this->createMock(MembershipHelper::class);
		$helper->expects($this->once())
			->method('canCreateGroups')
			->willReturn(false);

		$this->collection = new GroupsCollection(
			$this->createMock(IGroupManager::class),
			$this->handler,
			$helper,
			$this->config
		);

		$this->handler->expects($this->never())
			->method('createGroup');
		$this->handler->expects($this->never())
			->method('addToGroup');

		$this->collection->createDirectory('group1');
	}

	/**
	 */
	public function testCreateGroupAlreadyExists(): void {
		$this->expectException(\Sabre\DAV\Exception\MethodNotAllowed::class);

		$this->handler->expects($this->once())
			->method('createGroup')
			->with('group1', 'group1')
			->willReturn(null);
		$this->handler->expects($this->never())
			->method('addToGroup')
			->with('user1', 1, true);

		$this->collection->createDirectory('group1');
	}

	/**
	 * Freigaben an eine früher gelöschte Gruppe mit derselben Adresse gehen
	 * nicht an die neue Gruppe über.
	 */
	public function testCreateGroupRemovesOrphanedSharesOfTheSameUri(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('user1');
		$this->userSession->method('getUser')->willReturn($user);

		$this->handler->method('getGroupByUri')->with('group1')->willReturn(null);
		$this->shareManager->expects($this->once())
			->method('groupDeleted')
			->with('customgroup_group1');
		$this->handler->expects($this->once())
			->method('createGroup')
			->with('group1', 'Group One')
			->willReturn(1);

		$mkCol = new MkCol([], [
			GroupMembershipCollection::PROPERTY_DISPLAY_NAME => 'Group One'
		]);
		$this->collection->createExtendedCollection('group1', $mkCol);
	}

	/**
	 * Trägt eine Gruppe aus Datenbank oder LDAP zufällig die Kennung
	 * customgroup_<uri>, bleiben ihre Freigaben stehen, und die neue Gruppe
	 * bekommt diese Kennung nicht (405: Die Oberfläche hängt eine Zahl an).
	 */
	public function testCreateGroupKeepsGroupOfAnotherSourceWithTheSameId(): void {
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('get')
			->willReturnCallback(function ($gid) {
				return $gid === 'customgroup_group1' ? $this->createMock(\OCP\IGroup::class) : null;
			});
		$collection = new GroupsCollection(
			$groupManager,
			$this->handler,
			$this->helper,
			$this->config,
			null,
			$this->shareManager
		);
		$this->handler->method('getGroupByUri')->with('group1')->willReturn(null);
		$this->shareManager->expects($this->never())->method('groupDeleted');
		$this->handler->expects($this->never())->method('createGroup');

		$this->expectException(\Sabre\DAV\Exception\MethodNotAllowed::class);
		$collection->createDirectory('group1');
	}

	public function testCreateGroupKeepsSharesOfAnExistingGroup(): void {
		$this->expectException(\Sabre\DAV\Exception\MethodNotAllowed::class);

		$this->handler->method('getGroupByUri')
			->with('group1')
			->willReturn(['group_id' => 1, 'uri' => 'group1', 'display_name' => 'group1']);
		$this->shareManager->expects($this->never())->method('groupDeleted');
		$this->handler->method('createGroup')->willReturn(null);

		$this->collection->createDirectory('group1');
	}

	public function providesInvalidDisplayName(): array {
		return [
			'leer' => [''],
			'beginnt mit Leerzeichen' => [' Gruppe'],
			'ein Zeichen' => ['x'],
			'ein Zeichen, Mehrbyte' => ['á'],
			'länger als 64 Zeichen' => [\str_repeat('g', 65)],
			'kein Text' => [['{http://owncloud.org/ns}x' => 'y']],
			'endet mit Leerzeichen' => ['Gruppe '],
			'endet mit geschütztem Leerzeichen' => ["Gruppe\u{00A0}"],
			'beginnt mit Zeichen ohne Breite' => ["\u{200B}Gruppe"],
			'Steuerzeichen' => ["Grup\tpe"],
			'Richtungsumkehr' => ["\u{202E}eppurG"],
		];
	}

	/**
	 * Der Anzeigename aus dem MKCOL-Körper folgt denselben Regeln wie beim
	 * Umbenennen; bisher wurde er ungeprüft übernommen.
	 *
	 * @dataProvider providesInvalidDisplayName
	 */
	public function testCreateGroupValidatesDisplayName($displayName): void {
		$this->handler->expects($this->never())->method('createGroup');
		$this->shareManager->expects($this->never())->method('groupDeleted');

		$mkCol = new MkCol([], [
			GroupMembershipCollection::PROPERTY_DISPLAY_NAME => $displayName
		]);
		try {
			$this->collection->createExtendedCollection('group1', $mkCol);
			self::fail('Anzeigename hätte abgelehnt werden müssen');
		} catch (ValidationException $e) {
			self::assertSame(422, $e->getHTTPCode());
		}
	}

	/**
	 * Zwei Zeichen mit Ziffer sind nur als Adresse reserviert, als Anzeigename
	 * gültig.
	 */
	public function testCreateGroupAcceptsShortDisplayNameWithDigit(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('user1');
		$this->userSession->method('getUser')->willReturn($user);

		$this->handler->expects($this->once())
			->method('createGroup')
			->with('gruppe-a1', 'A1')
			->willReturn(1);

		$mkCol = new MkCol([], [
			GroupMembershipCollection::PROPERTY_DISPLAY_NAME => 'A1'
		]);
		$this->collection->createExtendedCollection('gruppe-a1', $mkCol);
	}

	public function providesInvalidUri(): array {
		return [
			'beginnt mit Leerzeichen' => [' abc'],
			'ein Zeichen' => ['a'],
			'Zeichen und Ziffer' => ['a1'],
			'länger als 64 Zeichen' => [\str_repeat('g', 65)],
			'endet mit Leerzeichen' => ['abc '],
			'endet mit geschütztem Leerzeichen' => ["abc\u{00A0}"],
		];
	}

	/**
	 * Auch der Weg ohne MKCOL-Körper (etwa COPY) prüft den Namen.
	 *
	 * @dataProvider providesInvalidUri
	 */
	public function testCreateDirectoryValidatesName(string $name): void {
		$this->expectException(ValidationException::class);
		$this->handler->expects($this->never())->method('createGroup');

		$this->collection->createDirectory($name);
	}

	public function testGetGroup(): void {
		$this->handler->expects($this->any())
			->method('getGroupByUri')
			->with('group1')
			->willReturn(['group_id' => 1, 'uri' => 'group1', 'display_name' => 'Group One']);

		$groupNode = $this->collection->getChild('group1');
		self::assertInstanceOf(GroupMembershipCollection::class, $groupNode);
		self::assertEquals('group1', $groupNode->getName());
	}

	/**
	 */
	public function testGetGroupNonExisting(): void {
		$this->expectException(\Sabre\DAV\Exception\NotFound::class);

		$this->handler
			->method('getGroupByUri')
			->with('groupx')
			->willReturn(null);

		$this->collection->getChild('groupx');
	}

	public function testGroupExists(): void {
		$this->handler
			->method('getGroupByUri')
			->willReturnMap([
				['group1', ['group_id' => 1, 'uri' => 'group1', 'display_name' => 'Group One']],
				['group2', null],
			]);

		self::assertTrue($this->collection->childExists('group1'));
		self::assertFalse($this->collection->childExists('group2'));
	}

	/**
	 */
	public function testSetName(): void {
		$this->expectException(\Sabre\DAV\Exception\MethodNotAllowed::class);

		$this->collection->setName('x');
	}

	/**
	 */
	public function testDelete(): void {
		$this->expectException(\Sabre\DAV\Exception\MethodNotAllowed::class);

		$this->collection->delete();
	}

	/**
	 */
	public function testCreateFile(): void {
		$this->expectException(\Sabre\DAV\Exception\MethodNotAllowed::class);

		$this->collection->createFile('somefile.txt');
	}
}
