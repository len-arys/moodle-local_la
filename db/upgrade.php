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

/**
 * Upgrade steps for Lenarys Analytics.
 *
 * @package    local_la
 * @copyright  2026 Lenarys, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_la\local\validator;

defined('MOODLE_INTERNAL') || die();

/**
 * Upgrade the plugin from the installed version.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_la_upgrade(int $oldversion): bool {
    if ($oldversion < 2026101653) {
        if (get_config('local_la', 'api') === 'manual') {
            set_config('api', \local_la\local\helper::API_MODE_LOCAL, 'local_la');
        }
        $trialends = (int) get_config('local_la', 'licensetrialends');
        if ($trialends && !get_config('local_la', 'freetrialends')) {
            set_config('freetrialends', $trialends, 'local_la');
        }
        \local_la\local\api::clear_license();
        \local_la\local\installer::install_default_license();
        upgrade_plugin_savepoint(true, 2026101653, 'local', 'la');
    }

    if ($oldversion < 2026101654) {
        $defaults = validator::get_default_restricted_tables();
        $previous = array_merge($defaults, validator::LESSON_REPORT_TABLES);
        sort($previous);
        if (get_config('local_la', 'restrictedtables') === implode(',', $previous)) {
            set_config('restrictedtables', implode(',', $defaults), 'local_la');
        }
        upgrade_plugin_savepoint(true, 2026101654, 'local', 'la');
    }

    return true;
}
