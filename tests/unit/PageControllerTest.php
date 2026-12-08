<?php
/**
 * @author Vincent Petry <pvince81@owncloud.com>
 *
 * @copyright Copyright (c) 2017, ownCloud GmbH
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

use OCA\CustomGroups\CustomGroupsDatabaseHandler;
use OCA\CustomGroups\Service\GuestIntegrationHelper;
use OCA\CustomGroups\Controller\PageController;
use OCA\CustomGroups\Service\MembershipHelper;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IConfig;
use OCP\IUserSession;
use OCP\IGroupManager;
use OCP\IUserManager;

/**
 * Class PageControllerTest
 *
 * @package OCA\CustomGroups\Tests\Unit
 */
class PageControllerTest extends \Test\TestCase {
	public const CURRENT_USER = 'currentuser';

	/**
	 * @var CustomGroupsDatabaseHandler
	 */
	private $handler;

	/**
	 * @var PageController
	 */
	private $pageController;

	/**
	 * @var IConfig
	 */
	private $config;

	/**
	 * @var IUserSession
	 */
	private $userSession;

	/**
	 * @var IUserManager
	 */
	private $userManager;

	/**
	 * @var IGroupManager
	 */
	private $groupManager;

	/**
	 * @var GuestIntegrationHelper
	 */
	private $guestIntegrationHelper;

	/**
	 * @var MembershipHelper|\PHPUnit\Framework\MockObject\MockObject
	 */
	private $helper;

	/** @var bool Ergebnis von isUserAdmin() für die Gruppe der Suche */
	private $isGroupAdmin = true;

	public function setUp(): void {
		parent::setUp();
		$this->handler = $this->createMock(CustomGroupsDatabaseHandler::class);
		$this->config = $this->createMock(IConfig::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->guestIntegrationHelper = $this->createMock(GuestIntegrationHelper::class);
		$this->helper = $this->createMock(MembershipHelper::class);
		// Die Suche dient dem Hinzufügen und verlangt die Adminrolle in der Gruppe
		$this->helper->method('isUserAdmin')->willReturnCallback(function () {
			return $this->isGroupAdmin;
		});

		$this->pageController = new PageController(
			'customgroups',
			$this->createMock(IRequest::class),
			$this->config,
			$this->userSession,
			$this->userManager,
			$this->groupManager,
			$this->handler,
			$this->guestIntegrationHelper,
			$this->helper
		);
	}

	public function canCreateProvider(): array {
		return [[true], [false]];
	}

	/**
	 * Die Vorlage schreibt data-cancreategroups; ohne den Wert fehlte das
	 * Anlegeformular auf der App-Seite immer.
	 *
	 * @dataProvider canCreateProvider
	 */
	public function testIndexPassesCanCreateGroups(bool $canCreate): void {
		$this->helper->expects($this->once())
			->method('canCreateGroups')
			->willReturn($canCreate);

		$response = $this->pageController->index();

		$this->assertInstanceOf(TemplateResponse::class, $response);
		$this->assertSame('index', $response->getTemplateName());
		$parameter = $response->getParams();
		$this->assertSame($canCreate, $parameter['canCreateGroups']);
		$this->assertNotEmpty($parameter['modules']);
	}

	/**
	 * Make a test user
	 *
	 * @param string $uid user id
	 * @param string $displayName display name
	 * @param string $email email address
	 * @param string[] $searchTerms search terms
	 */
	private function makeUser($uid, $displayName, $email = '', $searchTerms = null) {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$user->method('getDisplayName')->willReturn($displayName);
		$user->method('getEMailAddress')->willReturn($email);
		if ($searchTerms !== null) {
			$user->method('getSearchTerms')->willReturn($searchTerms);
		} else {
			$user->method('getSearchTerms')->willReturn([]);
		}
		return $user;
	}

	public function testSearchAllUsers(): void {
		$user1 = $this->makeUser('user1', 'User One');
		$user2 = $this->makeUser('user2', 'User Two');
		$user3 = $this->makeUser('user3', 'User Three');

		$this->config->method('getAppValue')
			->willReturnMap([
				['core', 'shareapi_only_share_with_group_members', 'no', 'no'],
				['core', 'shareapi_allow_share_dialog_user_enumeration', 'yes', 'yes'],
				['core', 'shareapi_share_dialog_user_enumeration_group_members', 'no', 'no'],
			]);

		$this->handler->expects($this->once())
			->method('getGroupByUri')
			->with('group1')
			->willReturn(['group_id' => 128]);
		$this->handler->expects($this->once())
			->method('getGroupMembers')
			->with(128)
			->willReturn([
				['user_id' => 'user3'],
			]);
		$this->userManager->expects($this->once())
			->method('find')
			->with('us', 150, 0)
			->willReturn([$user1, $user2, $user3]);

		$response = $this->pageController->searchUsers('group1', 'us', 150);
		$data = $response->getData();

		self::assertTrue(isset($data['results']));
		self::assertEquals([
			// user3 excluded because already a member
			['userId' => 'user1', 'displayName' => 'User One', 'type' => 'user'],
			['userId' => 'user2', 'displayName' => 'User Two', 'type' => 'user'],
		], $data['results']);
	}

	/**
	 * Vorhandene Gastkonten tragen in den Vorschlägen den Typ „guest“ –
	 * die Mitgliederliste zeigt sie als „Mitglied (Gast)“, die Vorschläge
	 * sollen nicht „Benutzer“ dazu sagen. Eine Abfrage für alle Treffer.
	 */
	public function testSearchMarksExistingGuests(): void {
		$user1 = $this->makeUser('user1', 'User One');
		$guest = $this->makeUser('gast@example.com', 'Gast Eins');

		$this->config->method('getAppValue')
			->willReturnMap([
				['core', 'shareapi_only_share_with_group_members', 'no', 'no'],
				['core', 'shareapi_allow_share_dialog_user_enumeration', 'yes', 'yes'],
				['core', 'shareapi_share_dialog_user_enumeration_group_members', 'no', 'no'],
			]);
		$abfragen = [];
		$this->config->expects($this->exactly(2))
			->method('getUserValueForUsers')
			->willReturnCallback(static function ($app, $key, $uids) use (&$abfragen) {
				$abfragen[] = [$app, $key, $uids];
				return $key === 'isGuest' ? ['user1' => '0', 'gast@example.com' => '1'] : [];
			});

		$this->handler->method('getGroupByUri')->willReturn(['group_id' => 128]);
		$this->handler->method('getGroupMembers')->willReturn([]);
		$this->userManager->method('find')->willReturn([$user1, $guest]);

		$data = $this->pageController->searchUsers('group1', '', 200)->getData();

		self::assertEquals([
			['userId' => 'user1', 'displayName' => 'User One', 'type' => 'user'],
			['userId' => 'gast@example.com', 'displayName' => 'Gast Eins', 'type' => 'guest'],
		], $data['results']);
		// je eine Abfrage für alle Treffer: Vorschlagssperre, Gastkennzeichen
		self::assertSame([
			['files_sharing', 'allow_share_dialog_user_enumeration', ['user1', 'gast@example.com']],
			['owncloud', 'isGuest', ['user1', 'gast@example.com']],
		], $abfragen);
	}

	/**
	 * Wer die Vorschläge in den persönlichen Einstellungen abgeschaltet hat,
	 * erscheint nicht - gelesen in einer Abfrage für alle Treffer.
	 */
	public function testSearchSkipsUsersWithAutoCompleteDisabled(): void {
		$user1 = $this->makeUser('user1', 'User One');
		$user2 = $this->makeUser('user2', 'User Two');

		$this->config->method('getAppValue')
			->willReturnMap([
				['core', 'shareapi_only_share_with_group_members', 'no', 'no'],
				['core', 'shareapi_allow_share_dialog_user_enumeration', 'yes', 'yes'],
				['core', 'shareapi_share_dialog_user_enumeration_group_members', 'no', 'no'],
			]);
		$this->config->expects($this->never())->method('getUserValue');
		$this->config->method('getUserValueForUsers')
			->willReturnCallback(static function ($app, $key, $uids) {
				return $key === 'allow_share_dialog_user_enumeration' ? ['user2' => 'no'] : [];
			});

		$this->handler->method('getGroupByUri')->willReturn(['group_id' => 128]);
		$this->handler->method('getGroupMembers')->willReturn([]);
		$this->userManager->method('find')->willReturn([$user1, $user2]);

		$data = $this->pageController->searchUsers('group1', 'us', 200)->getData();

		self::assertEquals([
			['userId' => 'user1', 'displayName' => 'User One', 'type' => 'user'],
		], $data['results']);
	}

	public function limitProvider(): array {
		return [
			'riesig' => [1000000, 200],
			'als Text' => ['50', 50],
			'negativ (sonst unbegrenzt)' => [-1, 1],
			'null' => [0, 1],
		];
	}

	/**
	 * Die Trefferzahl ist auf das begrenzt, was die Oberfläche anfragt (200).
	 *
	 * @dataProvider limitProvider
	 */
	public function testSearchLimitIsBounded($limit, int $expected): void {
		$this->config->method('getAppValue')
			->willReturnMap([
				['core', 'shareapi_only_share_with_group_members', 'no', 'no'],
				['core', 'shareapi_allow_share_dialog_user_enumeration', 'yes', 'yes'],
				['core', 'shareapi_share_dialog_user_enumeration_group_members', 'no', 'no'],
			]);
		$this->handler->method('getGroupByUri')->willReturn(['group_id' => 128]);
		$this->handler->method('getGroupMembers')->willReturn([]);
		$this->userManager->expects($this->once())
			->method('find')
			->with('us', $expected, 0)
			->willReturn([]);

		$this->pageController->searchUsers('group1', 'us', $limit);
	}

	/**
	 * Nur Gruppenadmins suchen neue Mitglieder. Sonst verriet die Suche die
	 * Mitglieder fremder Gruppen (sie lässt vorhandene Mitglieder weg).
	 */
	public function testSearchRequiresGroupAdmin(): void {
		$this->isGroupAdmin = false;
		$this->handler->method('getGroupByUri')->with('fremd')->willReturn(['group_id' => 128]);
		$this->handler->expects($this->never())->method('getGroupMembers');
		$this->userManager->expects($this->never())->method('find');
		$this->groupManager->expects($this->never())->method('findUsersInGroup');

		$response = $this->pageController->searchUsers('fremd', 'anna', 200);

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertArrayNotHasKey('results', $response->getData());
	}

	public function testSearchAllUsersLimit(): void {
		$allUsers = [];

		for ($i = 1; $i < 25; $i++) {
			$allUsers[] = $this->makeUser('user' . $i, 'User ' . $i);
		}

		$this->config->method('getAppValue')
			->willReturnMap([
				['core', 'shareapi_only_share_with_group_members', 'no', 'no'],
				['core', 'shareapi_allow_share_dialog_user_enumeration', 'yes', 'yes'],
				['core', 'shareapi_share_dialog_user_enumeration_group_members', 'no', 'no'],
			]);

		$this->handler->expects($this->once())
			->method('getGroupByUri')
			->with('group1')
			->willReturn(['group_id' => 128]);
		$this->handler->expects($this->once())
			->method('getGroupMembers')
			->with(128)
			->willReturn([
				['user_id' => 'user3'],
			]);

		$allUsersChunks = \array_chunk($allUsers, 20);

		$this->userManager
			->expects($this->exactly(2))
			->method('find')
			->withConsecutive(
				['us', 20, 0],
				['us', 20, 20],
			)
			->willReturnOnConsecutiveCalls(
				$allUsersChunks[0],
				$allUsersChunks[1],
			);

		$response = $this->pageController->searchUsers('group1', 'us', 20);
		$data = $response->getData();

		self::assertTrue(isset($data['results']));
		self::assertCount(20, $data['results']);

		$expectedResults = [];
		for ($i = 1; $i <= 21; $i++) {
			if ($i === 3) {
				// user3 was already member and is excluded
				continue;
			}
			$expectedResults[] = ['userId' => 'user' . $i, 'displayName' => 'User ' . $i, 'type' => 'user'];
		}

		self::assertEquals(
			$expectedResults,
			$data['results']
		);
	}

	public function exactSearchDataProvider(): array {
		$singleResult = [
			['userId' => 'user1', 'displayName' => 'User One', 'type' => 'user'],
		];
		$doubleResult = [
			['userId' => 'user1', 'displayName' => 'User One', 'type' => 'user'],
			['userId' => 'userone', 'displayName' => 'User One', 'type' => 'user'],
		];
		return [
			// partial fails
			['us', []],
			['test', []],
			// exact match of any field returns result
			['user1', $singleResult],
			['User One', $doubleResult],
			['test@example.com', $singleResult],
			['meh', $singleResult],
			['moo', $singleResult],
		];
	}

	/**
	 * @dataProvider exactSearchDataProvider
	 */
	public function testSearchAllUsersExact($searchPattern, $expectedResults): void {
		$user1 = $this->makeUser('user1', 'User One', 'test@example.com', ['meh', 'moo']);
		$user2 = $this->makeUser('user2', 'User Two');
		$userone = $this->makeUser('userone', 'User One'); // sometimes people have same display names
		$memberone = $this->makeUser('memberone', 'User One'); // same name but already member
		$membertwo = $this->makeUser('membertwo', 'Member Two'); // same name but already member

		$this->config->method('getAppValue')
			->willReturnMap([
				['core', 'shareapi_only_share_with_group_members', 'no', 'no'],
				['core', 'shareapi_allow_share_dialog_user_enumeration', 'yes', 'no'],
				['core', 'shareapi_share_dialog_user_enumeration_group_members', 'no', 'no'],
			]);

		$this->handler->expects($this->once())
			->method('getGroupByUri')
			->with('group1')
			->willReturn(['group_id' => 128]);
		$this->handler->expects($this->once())
			->method('getGroupMembers')
			->with(128)
			->willReturn([
				['user_id' => 'memberone'],
				['user_id' => 'membertwo'],
			]);
		$this->userManager->expects($this->once())
			->method('find')
			->with(\strtolower($searchPattern), 150, 0)
			->willReturn([$user1, $user2, $userone, $memberone, $membertwo]);

		$response = $this->pageController->searchUsers('group1', $searchPattern, 150);
		$data = $response->getData();
		self::assertTrue(isset($data['results']));
		self::assertEquals($expectedResults, $data['results']);
	}

	public function testSearchAllUsersExactLimit(): void {
		$allUsers = [];
		// imagine a world where lots of people have the same names
		for ($i = 1; $i < 25; $i++) {
			$allUsers[] = $this->makeUser('user' . $i, 'User One');
		}

		$this->config->method('getAppValue')
			->willReturnMap([
				['core', 'shareapi_only_share_with_group_members', 'no', 'no'],
				['core', 'shareapi_allow_share_dialog_user_enumeration', 'yes', 'no'],
				['core', 'shareapi_share_dialog_user_enumeration_group_members', 'no', 'no'],
			]);

		$this->handler->expects($this->once())
			->method('getGroupByUri')
			->with('group1')
			->willReturn(['group_id' => 128]);
		$this->handler->expects($this->once())
			->method('getGroupMembers')
			->with(128)
			->willReturn([
				['user_id' => 'user3'],
			]);

		$allUsersChunks = \array_chunk($allUsers, 20);
		$this->userManager
			->expects($this->exactly(2))
			->method('find')
			->withConsecutive(
				['user one', 20, 0],
				['user one', 20, 20],
			)
			->willReturnOnConsecutiveCalls(
				$allUsersChunks[0],
				$allUsersChunks[1],
			);

		$response = $this->pageController->searchUsers('group1', 'User One', 20);
		$data = $response->getData();
		self::assertTrue(isset($data['results']));
		self::assertCount(20, $data['results']);

		$expectedResults = [];
		for ($i = 1; $i <= 21; $i++) {
			if ($i === 3) {
				// user3 was already member and is excluded
				continue;
			}
			$expectedResults[] = ['userId' => 'user' . $i, 'displayName' => 'User One', 'type' => 'user'];
		}

		self::assertEquals(
			$expectedResults,
			$data['results']
		);
	}

	public function testSearchUsersInGroup(): void {
		$user1 = $this->makeUser('user1', 'User One');
		$user2 = $this->makeUser('user2', 'User Two');
		$user3 = $this->makeUser('user3', 'User Three');

		$this->config->method('getAppValue')
			->willReturnMap([
				['core', 'shareapi_only_share_with_group_members', 'no', 'yes'],
				['core', 'shareapi_allow_share_dialog_user_enumeration', 'yes', 'yes'],
				['core', 'shareapi_share_dialog_user_enumeration_group_members', 'no', 'no'],
			]);

		$currentUser = $this->makeUser('currentuser', 'Current User');
		$this->userSession->method('getUser')->willReturn($currentUser);

		$this->groupManager->expects($this->once())
			->method('getUserGroupIds')
			->with($currentUser)
			->willReturn(['group1', 'group2']);

		$this->groupManager
			->method('findUsersInGroup')
			->willReturnMap([
				['group1', 'us', 150, 0, ['user1' => $user1, 'user2' => $user2]],
				['group2', 'us', 150, 0, ['user2' => $user2, 'user3' => $user3]],
			]);

		$this->handler->expects($this->once())
			->method('getGroupByUri')
			->with('group1')
			->willReturn(['group_id' => 128]);

		// user3 is already member so it will be filtered out of the result
		$this->handler->expects($this->once())
			->method('getGroupMembers')
			->with(128)
			->willReturn([['user_id' => 'user3']]);

		$response = $this->pageController->searchUsers('group1', 'us', 150);
		$data = $response->getData();

		self::assertTrue(isset($data['results']));
		self::assertEquals([
			['userId' => 'user1', 'displayName' => 'User One', 'type' => 'user'],
			['userId' => 'user2', 'displayName' => 'User Two', 'type' => 'user'],
		], $data['results']);
	}

	public function groupDataProvider(): array {
		$allUsers = [];

		for ($i = 1; $i < 100; $i++) {
			$allUsers['user' . $i] = $this->makeUser('user' . $i, 'User ' . $i);
		}

		$group1Users = \array_chunk($allUsers, 52)[0];
		$group1UsersChunks = \array_chunk($group1Users, 20);

		$group2Users = \array_chunk($allUsers, 50)[1];
		$group2UsersChunks = \array_chunk($group2Users, 20);

		return [
			[
				$allUsers, [
					// first group: 52 entries, user1 to user52
					['group1', 'us', 20, 0, $group1UsersChunks[0]],
					['group1', 'us', 20, 20, $group1UsersChunks[1]],
					['group1', 'us', 20, 40, $group1UsersChunks[2]],
					// second group: 50 entries, user50 to user100 (two users overlap)
					['group2', 'us', 20, 0, $group2UsersChunks[0]],
					['group2', 'us', 20, 20, $group2UsersChunks[1]],
					['group2', 'us', 20, 40, $group2UsersChunks[2]],
					// third group, single user overlapping
					['group3', 'us', 20, 0, ['user4' => $allUsers['user4']]],
				],
			],
			[
				$allUsers, [
					// first group: user1 to user10
					['group1', 'us', 20, 0, \array_chunk($allUsers, 10)[0]],
					// second group: user11 to user20
					['group2', 'us', 20, 0, \array_chunk($allUsers, 10)[1]],
					// third group empty
					['group3', 'us', 20, 0, ['user21' => $allUsers['user21']]],
				],
			],
		];
	}

	/**
	 * @dataProvider groupDataProvider
	 */
	public function testSearchUsersInGroupLimit($allUsers, $groupData): void {
		$this->config->method('getAppValue')
			->willReturnMap([
				['core', 'shareapi_only_share_with_group_members', 'no', 'yes'],
				['core', 'shareapi_allow_share_dialog_user_enumeration', 'yes', 'yes'],
				['core', 'shareapi_share_dialog_user_enumeration_group_members', 'no', 'no'],
			]);

		$currentUser = $this->makeUser('currentuser', 'Current User');
		$this->userSession->method('getUser')->willReturn($currentUser);

		$this->groupManager->expects($this->once())
			->method('getUserGroupIds')
			->with($currentUser)
			->willReturn(['group1', 'group2', 'group3']);

		$this->groupManager
			->method('findUsersInGroup')
			->willReturnMap($groupData);

		$this->handler->expects($this->once())
			->method('getGroupByUri')
			->with('group1')
			->willReturn(['group_id' => 128]);

		// user3 is already member so it will be filtered out of the result
		$this->handler->expects($this->once())
			->method('getGroupMembers')
			->with(128)
			->willReturn([['user_id' => 'user3']]);

		$response = $this->pageController->searchUsers('group1', 'us', 20);
		$data = $response->getData();

		self::assertTrue(isset($data['results']));
		self::assertCount(20, $data['results']);

		$expectedResults = [];
		for ($i = 1; $i <= 21; $i++) {
			if ($i === 3) {
				// user3 was already member and is excluded
				continue;
			}
			$expectedResults[] = ['userId' => 'user' . $i, 'displayName' => 'User ' . $i, 'type' => 'user'];
		}

		self::assertEquals(
			$expectedResults,
			$data['results']
		);
	}

	/**
	 * @dataProvider exactSearchDataProvider
	 */
	public function testSearchUsersInGroupExact($searchPattern, $expectedResults): void {
		$user1 = $this->makeUser('user1', 'User One', 'test@example.com', ['meh', 'moo']);
		$user2 = $this->makeUser('user2', 'User Two');
		$user3 = $this->makeUser('user3', 'User Three');
		$userone = $this->makeUser('userone', 'User One'); // sometimes people have same display names

		$this->config->method('getAppValue')
			->willReturnMap([
				['core', 'shareapi_only_share_with_group_members', 'no', 'yes'],
				['core', 'shareapi_allow_share_dialog_user_enumeration', 'yes', 'no'],
				['core', 'shareapi_share_dialog_user_enumeration_group_members', 'no', 'no'],
			]);

		$currentUser = $this->makeUser('currentuser', 'Current User');
		$this->userSession->method('getUser')->willReturn($currentUser);

		$this->groupManager->expects($this->once())
			->method('getUserGroupIds')
			->with($currentUser)
			->willReturn(['group1', 'group2']);

		$this->groupManager
			->method('findUsersInGroup')
			->willReturnMap([
				['group1', \strtolower($searchPattern), 150, 0, ['user1' => $user1, 'user2' => $user2]],
				['group2', \strtolower($searchPattern), 150, 0, ['user2' => $user2, 'user3' => $user3, 'userone' => $userone]],
			]);

		$this->handler->expects($this->once())
			->method('getGroupByUri')
			->with('group1')
			->willReturn(['group_id' => 128]);

		// user3 is already member so it will be filtered out of the result
		$this->handler
			->method('getGroupMembers')
			->with(128)
			->willReturn([['user_id' => 'user3']]);

		$this->userManager->method('find')
			->willReturn([]);

		$response = $this->pageController->searchUsers('group1', $searchPattern, 150);
		$data = $response->getData();
		self::assertTrue(isset($data['results']));
		self::assertEquals($expectedResults, $data['results']);
	}

	public function testSearchUsersShareWithGroupOnlyAndEnumGroupMembers(): void {
		$user1 = $this->makeUser('user1', 'User One');
		$user2 = $this->makeUser('user2', 'User Two');
		$user3 = $this->makeUser('user3', 'User Three');

		$this->config->method('getAppValue')
			->willReturnMap([
				['core', 'shareapi_only_share_with_group_members', 'no', 'no'],
				['core', 'shareapi_allow_share_dialog_user_enumeration', 'yes', 'yes'],
				['core', 'shareapi_share_dialog_user_enumeration_group_members', 'no', 'yes'],
			]);

		$currentUser = $this->makeUser('currentuser', 'Current User');
		$this->userSession->method('getUser')->willReturn($currentUser);

		$this->groupManager->expects($this->once())
			->method('getUserGroupIds')
			->with($currentUser)
			->willReturn(['group1']);

		$this->groupManager
			->method('findUsersInGroup')
			->willReturnMap([
				['group1', \strtolower('user3'), 150, 0, []],
			]);

		$this->handler->expects($this->once())
			->method('getGroupByUri')
			->with('group1')
			->willReturn(['group_id' => 128]);

		// user3 is already member so it will be filtered out of the result
		$this->handler
			->method('getGroupMembers')
			->with(128)
			->willReturn([['user_id' => 'user1'], ['user_id' => 'user2']]);

		$this->userManager->method('find')
			->willReturn([$user3]);

		$response = $this->pageController->searchUsers('group1', 'user3', 150);
		$data = $response->getData();
		self::assertTrue(isset($data['results']));
		$expectedResults = [['userId' => 'user3', 'displayName' => 'User Three', 'type' => 'user']];
		self::assertEquals($expectedResults, $data['results']);
	}

	public function testSearchUsersInGroupExactLimit(): void {
		$allUsers = [];

		for ($i = 1; $i < 25; $i++) {
			$allUsers[] = $this->makeUser('user-out-' . $i, 'User ' . $i);
		}

		for ($i = 1; $i < 25; $i++) {
			$allUsers[] = $this->makeUser('user' . $i, 'User One');
		}

		$this->config->method('getAppValue')
			->willReturnMap([
				['core', 'shareapi_only_share_with_group_members', 'no', 'yes'],
				['core', 'shareapi_allow_share_dialog_user_enumeration', 'yes', 'no'],
				['core', 'shareapi_share_dialog_user_enumeration_group_members', 'no', 'no'],
			]);

		$currentUser = $this->makeUser('currentuser', 'Current User');
		$this->userSession->method('getUser')->willReturn($currentUser);

		$this->groupManager->expects($this->once())
			->method('getUserGroupIds')
			->with($currentUser)
			->willReturn(['group1', 'group2']);

		$allUsersChunk = \array_chunk($allUsers, 20);

		$this->groupManager
			->method('findUsersInGroup')
			->willReturnMap([
				['group1', 'user one', 20, 0, $allUsersChunk[0]],
				['group1', 'user one', 20, 20, $allUsersChunk[1]],
				['group1', 'user one', 20, 40, $allUsersChunk[2]],
				['group2', 'user one', 20, 0, ['user' => $allUsers[10]]],
			]);

		$this->handler->expects($this->once())
			->method('getGroupByUri')
			->with('group1')
			->willReturn(['group_id' => 128]);

		// user3 is already member so it will be filtered out of the result
		$this->handler->expects($this->once())
			->method('getGroupMembers')
			->with(128)
			->willReturn([['user_id' => 'user3']]);

		$response = $this->pageController->searchUsers('group1', 'User One', 20);
		$data = $response->getData();

		self::assertTrue(isset($data['results']));
		self::assertCount(20, $data['results']);

		$expectedResults = [];
		for ($i = 1; $i <= 21; $i++) {
			if ($i === 3) {
				// user3 was already member and is excluded
				continue;
			}
			$expectedResults[] = ['userId' => 'user' . $i, 'displayName' => 'User One', 'type' => 'user'];
		}

		self::assertEquals(
			$expectedResults,
			$data['results']
		);
	}
}
