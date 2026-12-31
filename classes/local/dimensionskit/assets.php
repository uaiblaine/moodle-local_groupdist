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

namespace local_groupdist\local\dimensionskit;

use core\output\pix_icon;

/**
 * What the filter bar needs from the server: its words in the page's language and its icons, rendered.
 *
 * A surface puts export() in its props as "assets". The icons are core's pix keys, so a theme's icon map and its pix
 * overrides reach the bar; the client writes them as HTML, and takes HTML from nowhere else.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assets {
    /**
     * The automatic view: a table beside two cards, which is what it chooses between.
     *
     * Font Awesome has no glyph of it, and a pix file would be an image, which takes no colour from its button.
     */
    private const AUTO_ICON = '<svg class="icon" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"'
        . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
        . '<path d="M2 3h7v10H2zM11 3h3v4h-3zM11 9h3v4h-3z"/></svg>';

    /**
     * The words and the icons.
     *
     * A surface may add icons of its own under keys of its own, rendered by the same renderer and never from text a
     * user wrote.
     *
     * @return array strings and icons, each name => value.
     */
    public static function export(): array {
        return ['strings' => self::strings(), 'icons' => self::icons()];
    }

    /**
     * The Font Awesome icons behind the pix keys core has no glyph for.
     *
     * The plugin's own icon map callback returns it. There is no pix file behind these keys: they are drawn by the
     * themes that render icons through Font Awesome.
     *
     * @return array Icon name => Font Awesome class.
     */
    public static function icon_map(): array {
        return [
            'local_groupdist:cards' => 'fa-grip',
            'local_groupdist:columns' => 'fa-table-columns',
            'local_groupdist:list' => 'fa-list',
            'local_groupdist:organise' => 'fa-arrow-down-wide-short',
        ];
    }

    /**
     * The words, with their placeholders: the client fills them, since only it knows the values.
     *
     * @return array Name => string.
     */
    private static function strings(): array {
        return [
            'allgroupings' => get_string('kit_allgroupings', 'local_groupdist'),
            'alwaysshown' => get_string('kit_alwaysshown', 'local_groupdist'),
            'any' => get_string('kit_any', 'local_groupdist'),
            'cards' => get_string('kit_cards', 'local_groupdist'),
            'clearall' => get_string('kit_clearall', 'local_groupdist'),
            'clearfilters' => get_string('kit_clearfilters', 'local_groupdist'),
            'cleartext' => get_string('kit_cleartext', 'local_groupdist'),
            'columns' => get_string('kit_columns', 'local_groupdist'),
            'columnsets' => get_string('kit_columnsets', 'local_groupdist'),
            'count' => get_string('kit_count', 'local_groupdist'),
            'defaultcolumns' => get_string('kit_defaultcolumns', 'local_groupdist'),
            'download' => get_string('kit_download', 'local_groupdist'),
            'facetchip' => get_string('kit_facetchip', 'local_groupdist'),
            'favourites' => get_string('kit_favourites', 'local_groupdist'),
            'favouritescount' => get_string('kit_favouritescount', 'local_groupdist'),
            'filters' => get_string('kit_filters', 'local_groupdist'),
            'filtersinforce' => get_string('kit_filtersinforce', 'local_groupdist'),
            'groupby' => get_string('kit_groupby', 'local_groupdist'),
            'grouping' => get_string('kit_grouping', 'local_groupdist'),
            'list' => get_string('kit_list', 'local_groupdist'),
            'more' => get_string('kit_more', 'local_groupdist'),
            'moregrouping' => get_string('kit_moregrouping', 'local_groupdist'),
            'new' => get_string('kit_new', 'local_groupdist'),
            'nomatch' => get_string('kit_nomatch', 'local_groupdist'),
            'organise' => get_string('kit_organise', 'local_groupdist'),
            'removefilter' => get_string('kit_removefilter', 'local_groupdist'),
            'resetwidths' => get_string('kit_resetwidths', 'local_groupdist'),
            'searchchip' => get_string('kit_searchchip', 'local_groupdist'),
            'searchoptions' => get_string('kit_searchoptions', 'local_groupdist'),
            'show' => get_string('kit_show', 'local_groupdist'),
            'showcount' => get_string('kit_showcount', 'local_groupdist'),
            'sortby' => get_string('kit_sortby', 'local_groupdist'),
            'startfilter' => get_string('kit_startfilter', 'local_groupdist'),
            'table' => get_string('kit_table', 'local_groupdist'),
            'view' => get_string('kit_view', 'local_groupdist'),
            'viewauto' => get_string('kit_viewauto', 'local_groupdist'),
            'viewautohint' => get_string('kit_viewautohint', 'local_groupdist'),
        ];
    }

    /**
     * The icons, each decorative: the control it is in has the name.
     *
     * @return array Name => HTML.
     */
    private static function icons(): array {
        global $OUTPUT;

        return [
            'auto' => self::AUTO_ICON,
            'cards' => $OUTPUT->render(new pix_icon('cards', '', 'local_groupdist')),
            'chevron' => $OUTPUT->render(new pix_icon('t/expanded', '')),
            'columns' => $OUTPUT->render(new pix_icon('columns', '', 'local_groupdist')),
            'download' => $OUTPUT->render(new pix_icon('t/download', '')),
            'eraser' => $OUTPUT->render(new pix_icon('e/clear_formatting', '')),
            'filter' => $OUTPUT->render(new pix_icon('i/filter', '')),
            'list' => $OUTPUT->render(new pix_icon('list', '', 'local_groupdist')),
            'organise' => $OUTPUT->render(new pix_icon('organise', '', 'local_groupdist')),
            'remove' => $OUTPUT->render(new pix_icon('e/cancel', '')),
            'reset' => $OUTPUT->render(new pix_icon('t/reset', '')),
            'search' => $OUTPUT->render(new pix_icon('i/search', '')),
            'star' => $OUTPUT->render(new pix_icon('i/star-o', '')),
            'staron' => $OUTPUT->render(new pix_icon('i/star', '')),
            'table' => $OUTPUT->render(new pix_icon('e/table', '')),
            'tick' => $OUTPUT->render(new pix_icon('i/checked', '')),
        ];
    }
}
