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
namespace OCA\CustomGroups\Tests\unit\Service;

use OCA\CustomGroups\CustomGroupsDatabaseHandler;
use OCA\CustomGroups\Service\GuestIntegrationHelper;
use OCA\CustomGroups\Service\MembershipHelper;
use OCP\ILogger;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Notification\IManager;

/**
 * Namenssperre gegen die echte Datenbank-Gruppenquelle des Kerns, mit den
 * Namen, mit denen die Gegenprüfung vom 08.12. sie umgangen hat.
 *
 * @group DB
 */
class GroupNameAvailabilityTest extends \Test\TestCase {
	/** @var MembershipHelper */
	private $helper;

	/** @var CustomGroupsDatabaseHandler */
	private $handler;

	/** @var string[] in diesem Test angelegte Gruppen der Datenbank-Quelle */
	private $createdGroups = [];

	/** @var int[] in diesem Test angelegte benutzerdefinierte Gruppen */
	private $createdCustomGroups = [];

	protected function setUp(): void {
		parent::setUp();
		$groupManager = \OC::$server->getGroupManager();
		foreach (['Geschäftsführung', 'IT'] as $gid) {
			if ($groupManager->get($gid) === null) {
				$groupManager->createGroup($gid);
				$this->createdGroups[] = $gid;
			}
		}
		$this->handler = new CustomGroupsDatabaseHandler(
			\OC::$server->getDatabaseConnection(),
			$this->createMock(ILogger::class)
		);
		$this->helper = new MembershipHelper(
			$this->handler,
			$this->createMock(IUserSession::class),
			\OC::$server->getUserManager(),
			$groupManager,
			$this->createMock(IManager::class),
			$this->createMock(IURLGenerator::class),
			\OC::$server->getConfig(),
			$this->createMock(GuestIntegrationHelper::class)
		);
	}

	protected function tearDown(): void {
		\OC::$server->getConfig()->deleteSystemValue('user.search_min_length');
		foreach ($this->createdGroups as $gid) {
			$group = \OC::$server->getGroupManager()->get($gid);
			if ($group !== null) {
				$group->delete();
			}
		}
		foreach ($this->createdCustomGroups as $groupId) {
			$this->handler->deleteGroup($groupId);
		}
		parent::tearDown();
	}

	public function lookAlikeProvider(): array {
		return [
			'gleich' => ['Geschäftsführung'],
			'klein' => ['geschäftsführung'],
			'Leerzeichen am Ende' => ['Geschäftsführung '],
			'geschütztes Leerzeichen am Ende' => ["Geschäftsführung\u{00A0}"],
			'Zeichen ohne Breite' => ["Geschäfts\u{200B}führung"],
			'Vollbreite' => ['ＩＴ'],
			'nicht belegtes ignorierbares Zeichen' => ["Geschäftsführung\u{E0080}"],
			'kurzer Name' => ['IT'],
			'kurzer Name klein' => ['it'],
		];
	}

	/**
	 * @dataProvider lookAlikeProvider
	 */
	public function testLookAlikeOfDatabaseGroupIsTaken(string $name): void {
		self::assertFalse($this->helper->isGroupDisplayNameAvailable($name));
	}

	/**
	 * Mit user.search_min_length=3 übersprang Group\Manager::search die Suche
	 * nach „IT“ ganz, und der Name galt als frei.
	 */
	public function testShortNameIsCheckedDespiteSearchMinLength(): void {
		\OC::$server->getConfig()->setSystemValue('user.search_min_length', 3);

		self::assertFalse($this->helper->isGroupDisplayNameAvailable('IT'));
		self::assertFalse($this->helper->isGroupDisplayNameAvailable('it'));
		self::assertFalse($this->helper->isGroupDisplayNameAvailable("IT\u{00A0}"));
	}

	public function testLookAlikeOfCustomGroupIsTaken(): void {
		$groupId = $this->handler->createGroup('namenstest-team-nord', 'Namenstest Team Nord');
		self::assertNotNull($groupId);
		$this->createdCustomGroups[] = (int)$groupId;

		self::assertFalse($this->helper->isGroupDisplayNameAvailable('Namenstest Team Nord '));
		self::assertFalse($this->helper->isGroupDisplayNameAvailable("Namenstest Team\u{00A0}Nord"));
		self::assertFalse($this->helper->isGroupDisplayNameAvailable("Namenstest  Team Nord\u{200B}"));
		self::assertTrue($this->helper->isGroupDisplayNameAvailable('Namenstest Team'));
	}

	/**
	 * Mehr ähnliche Namen als die Suchgrenze, alphabetisch vor der
	 * gleichnamigen Gruppe: Die Teilstring-Suche liefert sie nicht mehr, die
	 * exakte Suche mit dem bereinigten Namen schon.
	 */
	public function testLookAlikeOfCustomGroupBeyondSearchLimitIsTaken(): void {
		for ($i = 0; $i <= MembershipHelper::NAME_CHECK_SEARCH_LIMIT; $i++) {
			$this->createdCustomGroups[] = (int)$this->handler->createGroup(\sprintf('namenstest-a-%03d', $i), \sprintf('A-Namenstestgruppe %03d', $i));
		}
		$this->createdCustomGroups[] = (int)$this->handler->createGroup('namenstest-ziel', 'Namenstestgruppe');

		self::assertFalse($this->helper->isGroupDisplayNameAvailable("Namenstestgruppe\u{00A0}"));
		self::assertFalse($this->helper->isGroupDisplayNameAvailable("Namens\u{200B}testgruppe"));
		self::assertTrue($this->helper->isGroupDisplayNameAvailable('Namenstestgruppe Nord'));
	}

	/**
	 * Eine ältere Gruppe mit Leerraum am Rand darf ihren bereinigten Namen
	 * bekommen; für jede andere Gruppe bleibt er belegt.
	 */
	public function testRenameIgnoresTheGroupItself(): void {
		$groupId = (int)$this->handler->createGroup('namenstest-alt', 'Namenstest Alt ');
		$this->createdCustomGroups[] = $groupId;

		self::assertTrue($this->helper->isGroupDisplayNameAvailable('Namenstest Alt', $groupId));
		self::assertFalse($this->helper->isGroupDisplayNameAvailable('Namenstest Alt', $groupId + 1000));
		self::assertFalse($this->helper->isGroupDisplayNameAvailable('Namenstest Alt'));
	}

	/**
	 * Großer Umlaut im Namen einer benutzerdefinierten Gruppe: Der Vergleich
	 * lief mit PHP-strtolower (nur ASCII) gegen LOWER() der Datenbank.
	 */
	public function testCustomGroupWithCapitalUmlautIsTaken(): void {
		$this->createdCustomGroups[] = (int)$this->handler->createGroup('namenstest-aerzte', 'Ärzte Namenstest');

		self::assertFalse($this->helper->isGroupDisplayNameAvailable('Ärzte Namenstest'));
		self::assertNotEmpty($this->handler->getGroupsByDisplayName('Ärzte Namenstest'));
	}

	public function testOtherNamesStayAvailable(): void {
		self::assertTrue($this->helper->isGroupDisplayNameAvailable('Geschäftsführung Nord'));
		self::assertTrue($this->helper->isGroupDisplayNameAvailable('ITS'));
		self::assertTrue($this->helper->isGroupDisplayNameAvailable('Kein Treffer'));
	}
}
