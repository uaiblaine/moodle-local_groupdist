<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_groupdist\fixtures;

/**
 * Stands in for the class of the address library, with places on a line.
 *
 * A place is a number of metres, so that a test reads its distances at sight.
 * It lets proximity::compare() run where the library is not installed.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fake_address_api {
    /** @var int The version the real class declares. */
    public const VERSION = 1;

    /** @var string[] The texts asked to be located, in order. */
    public static array $asked = [];

    /**
     * A place.
     *
     * @param int|null $at Where it is, null for a place that is not known.
     * @param string $state Its state.
     * @param string $country Its country.
     * @return object The place, with what the library's location offers.
     */
    public static function place(?int $at, string $state = '', string $country = ''): object {
        return new class ($at, $state, $country) {
            /**
             * Constructor.
             *
             * @param int|null $at Where it is.
             * @param string $state Its state.
             * @param string $country Its country.
             */
            public function __construct(
                /** @var int|null Where it is. */
                public readonly ?int $at,
                /** @var string State. */
                public readonly string $state,
                /** @var string Country. */
                public readonly string $country,
            ) {
            }

            /**
             * Whether a distance may be measured from here.
             *
             * @return bool True when known.
             */
            public function is_located(): bool {
                return $this->at !== null;
            }
        };
    }

    /**
     * The place a text names: its number of metres.
     *
     * @param string $text The text.
     * @return object The place; not located for a text that is no number.
     */
    public static function locate_text(string $text): object {
        self::$asked[] = $text;
        return self::place(is_numeric($text) ? (int) $text : null);
    }

    /**
     * The distance between two places.
     *
     * @param object $a One.
     * @param object $b The other.
     * @return int Metres.
     */
    public static function distance(object $a, object $b): int {
        return abs($a->at - $b->at);
    }
}
