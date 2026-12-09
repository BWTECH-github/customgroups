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

namespace OCA\CustomGroups\Service;

/**
 * Gruppennamen so, wie man sie im Freigabedialog liest.
 *
 * Zwei Namen gelten als gleich, wenn sie gleich aussehen: Groß- und
 * Kleinschreibung, Kompatibilitätsformen (NFKC: Vollbreite, Ligaturen,
 * zerlegte Umlaute, geschütztes Leerzeichen), unsichtbare Zeichen sowie Art
 * und Anzahl der Leerzeichen zählen nicht. Gleich aussehende Buchstaben
 * anderer Schriften (kyrillisches „а“ statt „a“) erkennt das nicht.
 */
class GroupName {
	/**
	 * Unsichtbare Zeichen: Formatzeichen (Cf: Zeichen ohne Breite, weiches
	 * Trennzeichen, Richtungszeichen, Tag-Zeichen …) und die übrigen von
	 * Unicode als ignorierbar geführten Zeichen (Füllzeichen,
	 * Variantenselektoren). Dazu die nicht belegten Stellen, die Unicode als
	 * ignorierbar vorsieht (U+2065, U+FFF0–U+FFF8, U+E0000–U+E0FFF): Browser
	 * stellen sie unsichtbar dar, \p{Cf} kennt sie nicht.
	 */
	private const INVISIBLE = '\p{Cf}\x{034F}\x{115F}\x{1160}\x{17B4}\x{17B5}\x{180B}-\x{180F}\x{2065}\x{3164}\x{FE00}-\x{FE0F}\x{FFA0}\x{FFF0}-\x{FFF8}\x{E0000}-\x{E0FFF}';

	/** Leerraum aller Art, Steuerzeichen und die leere Braille-Zelle */
	private const BLANK = '\s\p{Z}\p{Cc}\x{2800}';

	/**
	 * Am Anfang und Ende verboten: Leerraum, Formatzeichen und Füllzeichen.
	 * Variantenselektoren (❤️) und Tag-Zeichen (Flaggen) beenden Emoji und
	 * bleiben erlaubt.
	 */
	private const EDGE = '(?![\x{E0020}-\x{E007F}])[' . self::BLANK . '\p{Cf}\x{115F}\x{1160}\x{3164}\x{FFA0}]';

	/**
	 * Überall verboten: Steuerzeichen, Zeilen- und Absatztrenner, die
	 * Richtungsumschaltungen, die sichtbaren Text umordnen (Einbettung,
	 * Überschreibung, Isolierung), und die nicht belegten ignorierbaren
	 * Stellen – sie haben keinen Gebrauch, nur den, unsichtbar zu sein. Die
	 * Tag-Zeichen der Flaggen (U+E0020–U+E007F) und die Variantenselektoren
	 * (U+E0100–U+E01EF) bleiben erlaubt.
	 */
	private const FORBIDDEN = '[\p{Cc}\x{2028}\x{2029}\x{202A}-\x{202E}\x{2065}-\x{2069}\x{FFF0}-\x{FFF8}\x{E0000}\x{E0002}-\x{E001F}\x{E0080}-\x{E00FF}\x{E01F0}-\x{E0FFF}]';

	/**
	 * Darf ein neuer Name so lauten? Unsichtbare Zeichen im Inneren bleiben
	 * erlaubt (Emoji-Folgen, persische Schrift); der Namensvergleich übergeht
	 * sie.
	 *
	 * @param string $name
	 * @return bool false auch bei ungültigem UTF-8
	 */
	public static function isWellFormed(string $name): bool {
		return \preg_match('/^' . self::EDGE . '|' . self::EDGE . '\z|' . self::FORBIDDEN . '/u', $name) === 0;
	}

	/**
	 * Suchbegriff für die Gruppenquellen: der Name ohne unsichtbare Zeichen,
	 * mit einfachen Leerzeichen und ohne Leerraum am Rand. Groß- und
	 * Kleinschreibung bleiben.
	 *
	 * @param string $name
	 * @return string
	 */
	public static function searchTerm(string $name): string {
		// intl verlangt der Kern; ohne bleibt nur die NFKC-Angleichung aus
		$normalized = \class_exists(\Normalizer::class) ? \Normalizer::normalize($name, \Normalizer::FORM_KC) : $name;
		if (!\is_string($normalized)) {
			// ungültiges UTF-8
			return \trim($name);
		}
		$visible = (string)\preg_replace('/[' . self::INVISIBLE . ']+/u', '', $normalized);
		$visible = (string)\preg_replace('/[' . self::BLANK . ']+/u', ' ', $visible);
		return \trim($visible, ' ');
	}

	/**
	 * Vergleichsform: gleich aussehende Namen ergeben dieselbe Zeichenkette.
	 *
	 * @param string $name
	 * @return string
	 */
	public static function normalize(string $name): string {
		return \mb_strtolower(self::searchTerm($name), 'UTF-8');
	}
}
