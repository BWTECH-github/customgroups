<?php
/**
 * @author Pasquale Tripodi <pasquale.tripodi@kiteworks.com>
 * @author Ilja Neumann <ilja.neumann@kiteworks.com>
 *
 * @copyright Copyright (c) 2024, ownCloud GmbH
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

namespace OCA\CustomGroups;

use OCP\IGroupManager;

class Hooks {
	/** @var CustomGroupsDatabaseHandler */
	private $handler;

	/** @var IGroupManager */
	private $groupManager;

	public function __construct(CustomGroupsDatabaseHandler $handler, IGroupManager $groupManager) {
		$this->handler = $handler;
		$this->groupManager = $groupManager;
	}

	public static function register(): void {
		\OCP\Util::connectHook(
			'OC_User',
			'post_deleteUser',
			self::class,
			'userDelete'
		);
	}

	public static function userDelete($params) {
		$hooks = new self(
			\OC::$server->query(CustomGroupsDatabaseHandler::class),
			\OC::$server->getGroupManager()
		);
		$hooks->removeDeletedUser($params['uid']);
	}

	/**
	 * Entfernt ein gelöschtes Konto aus allen Gruppen. War es das letzte
	 * Mitglied, verschwindet die Gruppe mit.
	 *
	 * @param string $uid
	 */
	public function removeDeletedUser($uid) {
		foreach ($this->handler->getUserMemberships($uid, null) as $customGroup) {
			// Zwei Einträge genügen, um „einziges Mitglied“ zu erkennen
			$members = $this->handler->getGroupMembers($customGroup['group_id'], new Search(null, 0, 2));
			if (\count($members) === 1 && $members[0]['user_id'] === $uid) {
				// removing custom group as deleted user is the only member/admin left
				$this->deleteGroup($customGroup);
			}
			$this->handler->removeFromGroup($uid, $customGroup['group_id']);
		}
	}

	/**
	 * Löscht die Gruppe über den Kern wie das Löschen per WebDAV: Erst dessen
	 * post_deleteGroup entfernt die Freigaben an die Gruppe. Direkt in der
	 * Datenbank gelöscht, blieben sie stehen und gingen an die nächste Gruppe
	 * mit derselben Adresse (gid customgroup_<uri>).
	 *
	 * @param array $customGroup Mitgliedschaft samt uri der Gruppe
	 */
	private function deleteGroup(array $customGroup) {
		$group = $this->groupManager->get(CustomGroupsBackend::GROUP_ID_PREFIX . $customGroup['uri']);
		if ($group !== null) {
			$group->delete();
			return;
		}
		// Ohne angemeldete Gruppenquelle kennt der Kern die Gruppe nicht
		$this->handler->deleteGroup($customGroup['group_id']);
	}
}
