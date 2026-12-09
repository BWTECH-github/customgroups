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

use OCA\CustomGroups\Service\GroupName;

/**
 * Gruppennamen, die im Freigabedialog gleich aussehen, gelten als gleich.
 */
class GroupNameTest extends \Test\TestCase {
	public function lookAlikeProvider(): array {
		return [
			'Leerzeichen am Ende' => ['Geschäftsführung '],
			'Leerzeichen am Anfang' => [' Geschäftsführung'],
			'geschütztes Leerzeichen am Ende' => ["Geschäftsführung\u{00A0}"],
			'schmales geschütztes Leerzeichen' => ["Geschäftsführung\u{202F}"],
			'Zeichen ohne Breite' => ["Geschäfts\u{200B}führung"],
			'Verbinder ohne Breite' => ["Geschäfts\u{200D}führung"],
			'weiches Trennzeichen' => ["Geschäfts\u{00AD}führung"],
			'Byte-Order-Mark' => ["\u{FEFF}Geschäftsführung"],
			'Richtungszeichen' => ["Geschäftsführung\u{200F}"],
			'zerlegter Umlaut' => ["Gescha\u{0308}ftsfu\u{0308}hrung"],
			'Großbuchstaben' => ['GESCHÄFTSFÜHRUNG'],
			'Tabulator' => ["Geschäftsführung\t"],
			'leere Braille-Zelle' => ["Geschäftsführung\u{2800}"],
			'Hangul-Füllzeichen' => ["Geschäftsführung\u{3164}"],
			// nicht belegte ignorierbare Stellen: im Browser unsichtbar, nicht in \p{Cf}
			'U+2065' => ["Geschäfts\u{2065}führung"],
			'U+FFF0' => ["Geschäftsführung\u{FFF0}"],
			'U+E0000' => ["Geschäftsführung\u{E0000}"],
			'U+E0002' => ["Geschäfts\u{E0002}führung"],
			'U+E0080' => ["Geschäftsführung\u{E0080}"],
			'U+E01F0' => ["Geschäfts\u{E01F0}führung"],
			'U+E0FFF' => ["Geschäftsführung\u{E0FFF}"],
		];
	}

	/**
	 * @dataProvider lookAlikeProvider
	 */
	public function testLookAlikesNormalizeToTheSameName(string $lookAlike): void {
		self::assertSame(GroupName::normalize('Geschäftsführung'), GroupName::normalize($lookAlike));
	}

	public function testCompatibilityFormsAndRepeatedSpacesCount(): void {
		self::assertSame('it team', GroupName::normalize("ＩＴ  Team"));
		self::assertSame('it team', GroupName::normalize("IT\u{3000}Team"));
		self::assertSame('it team', GroupName::normalize("IT\u{00A0}Team"));
	}

	public function testDifferentNamesStayDifferent(): void {
		self::assertNotSame(GroupName::normalize('Geschäftsführung'), GroupName::normalize('Geschäftsführung Nord'));
		self::assertNotSame(GroupName::normalize('IT'), GroupName::normalize('ITS'));
		self::assertNotSame(GroupName::normalize('IT Team'), GroupName::normalize('ITTeam'));
	}

	public function testSearchTermKeepsCaseAndDropsInvisibleCharacters(): void {
		self::assertSame('Geschäftsführung', GroupName::searchTerm("Geschäfts\u{200B}führung\u{00A0}"));
		self::assertSame('IT Team', GroupName::searchTerm("  IT \u{2003} Team "));
	}

	public function wellFormedProvider(): array {
		return [
			'einfach' => ['Geschäftsführung'],
			'kurz' => ['IT'],
			'mit Leerzeichen' => ['Team Nord'],
			'Emoji mit Verbinder' => ["Team \u{1F469}\u{200D}\u{1F4BB}"],
			'Emoji mit Variantenselektor am Ende' => ["Fans \u{2764}\u{FE0F}"],
			'Flagge mit Tag-Zeichen am Ende' => ["Team \u{1F3F4}\u{E0067}\u{E0062}\u{E0065}\u{E006E}\u{E0067}\u{E007F}"],
			'persisch mit ZWNJ' => ["\u{0645}\u{06CC}\u{200C}\u{062E}\u{0648}\u{0627}\u{0647}\u{0645}"],
			'weiches Trennzeichen innen' => ["Geschäfts\u{00AD}führung"],
			'Variantenselektor der Ideogramme' => ["\u{845B}\u{E0100}飾"],
		];
	}

	/**
	 * @dataProvider wellFormedProvider
	 */
	public function testWellFormedNames(string $name): void {
		self::assertTrue(GroupName::isWellFormed($name));
	}

	public function malformedProvider(): array {
		return [
			'Leerzeichen am Ende' => ['Team '],
			'Leerzeichen am Anfang' => [' Team'],
			'geschütztes Leerzeichen am Ende' => ["Team\u{00A0}"],
			'geschütztes Leerzeichen am Anfang' => ["\u{00A0}Team"],
			'Geviert-Leerzeichen am Ende' => ["Team\u{2003}"],
			'Zeichen ohne Breite am Ende' => ["Team\u{200B}"],
			'Zeichen ohne Breite am Anfang' => ["\u{200B}Team"],
			'Byte-Order-Mark am Anfang' => ["\u{FEFF}Team"],
			'Verbinder am Ende' => ["Team\u{200D}"],
			'leere Braille-Zelle am Ende' => ["Team\u{2800}"],
			'Hangul-Füllzeichen am Ende' => ["Team\u{3164}"],
			'Tabulator innen' => ["Te\tam"],
			'Zeilenumbruch am Ende' => ["Team\n"],
			'Nullbyte' => ["Te\0am"],
			'Zeilentrenner innen' => ["Te\u{2028}am"],
			'Richtungsumkehr' => ["\u{202E}gnurhüfstfähcseG"],
			'Richtungsumkehr innen' => ["Ge\u{202E}gnurhüfstfähcs"],
			'Isolierung innen' => ["IT \u{2067}Team Nord\u{2069}"],
			'ungültiges UTF-8' => ["Team\xFF"],
			'U+2065 innen' => ["Te\u{2065}am"],
			'U+FFF0 am Ende' => ["Team\u{FFF0}"],
			'U+FFF8 innen' => ["Te\u{FFF8}am"],
			'U+E0000 am Ende' => ["Team\u{E0000}"],
			'U+E0002 innen' => ["Te\u{E0002}am"],
			'U+E0080 am Ende' => ["Team\u{E0080}"],
			'U+E01F0 innen' => ["Te\u{E01F0}am"],
			'U+E0FFF am Anfang' => ["\u{E0FFF}Team"],
		];
	}

	/**
	 * @dataProvider malformedProvider
	 */
	public function testMalformedNames(string $name): void {
		self::assertFalse(GroupName::isWellFormed($name));
	}
}
