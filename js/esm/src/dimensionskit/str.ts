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

/**
 * Words and numbers: filling the strings the props carry, and comparing what a reader types.
 *
 * The strings arrive translated with their placeholders ("{$a} more"), and only the client knows the value. A value
 * goes into its sentence here, before any markup: the finished sentence is a text node or an attribute.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/str
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Put a value into every placeholder of a string, as get_string() does in PHP.
 *
 * Split and join rather than replace(): a replacement string would read "$&" in a name as a pattern.
 *
 * @param {string} template The translated string.
 * @param {string} value What replaces {$a}.
 * @returns {string} The filled string.
 */
export const fill = (template: string | undefined, value: string): string => (template ?? '').split('{$a}').join(value);

/**
 * Put several values into a string's object placeholders ({$a->name}).
 *
 * In one pass, so a value that itself reads like a placeholder is left as it is.
 *
 * @param {string} template The translated string.
 * @param {object} values What replaces each one, by name.
 * @returns {string} The filled string.
 */
export const fillObject = (template: string | undefined, values: Record<string, string>): string =>
    (template ?? '').replace(/\{\$a->(\w+)\}/g, (whole, name: string) => (Object.hasOwn(values, name) ? values[name] : whole));

/**
 * Put a count into the string that fits it: the `<key>_one` string for exactly 1, when there is one.
 *
 * @param {object} strings The strings, by name.
 * @param {string} key The plain string's name.
 * @param {number} count The number the string states.
 * @param {string} shown What the placeholder reads; the number in the reader's grouping when absent.
 * @returns {string} The string with the count in it.
 */
export const fillCount = (strings: Record<string, string>, key: string, count: number, shown: string = num(count)): string =>
    fill(count === 1 && strings[`${key}_one`] ? strings[`${key}_one`] : strings[key], shown);

/**
 * A number in the reader's own grouping, as the page's language writes it.
 *
 * @param {number} value The number.
 * @returns {string} The number, formatted.
 */
export function num(value: number): string {
    try {
        return new Intl.NumberFormat(document.documentElement.lang || undefined).format(value);
    } catch {
        // The page's language tag is one Intl does not read.
        return String(value);
    }
}

/**
 * A text as it is compared: without case and without accents.
 *
 * @param {string} text The text.
 * @returns {string} What is compared.
 */
export const normalise = (text: string): string =>
    text.normalize('NFD').replace(/\p{M}/gu, '').toLocaleLowerCase().trim();
