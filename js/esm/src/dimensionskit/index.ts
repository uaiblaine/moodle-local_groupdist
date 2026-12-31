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
 * The kit's one public module: the filter bar, its parts, and what a surface needs to feed them.
 *
 * The colours and sizes come from tokens the bar, a menu, the panel and the segmented control declare on themselves.
 * Any other part drawn outside a bar goes inside an element of the class local-groupdist-kit-root, or it is drawn bare.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/index
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

export {ChoiceMenu, Menu} from './Menu';
export type {ChoiceGroup, MenuItem, MenuSection} from './Menu';
export {Chips} from './Chips';
export {Counter} from './Counter';
export {FilterBar} from './FilterBar';
export {FilterPanel} from './FilterPanel';
export {IconButton} from './IconButton';
export type {IconButtonProps} from './IconButton';
export {mount} from './mount';
export type {BarCallbacks, BarData, BarHandle} from './mount';
export {SearchField} from './SearchField';
export {Segmented} from './Segmented';
export {fill, fillCount, fillObject, num} from './str';
export type * from './types';
export {usePress} from './usePress';
