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
 * Admin settings and the monitoring page.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// The category and the monitoring page are registered outside $hassiteconfig so that holders
// of tool/eportal_xapi:viewstatus (managers) can reach the page.
$ADMIN->add('tools', new admin_category('tool_eportal_xapi_cat', new lang_string('pluginname', 'tool_eportal_xapi')));
$ADMIN->add('tool_eportal_xapi_cat', new admin_externalpage(
    'tool_eportal_xapi_monitor',
    new lang_string('monitor', 'tool_eportal_xapi'),
    new moodle_url('/admin/tool/eportal_xapi/index.php'),
    'tool/eportal_xapi:viewstatus'
));

if ($hassiteconfig) {
    $settings = new admin_settingpage('tool_eportal_xapi', new lang_string('settings', 'tool_eportal_xapi'));

    // General.
    $settings->add(new admin_setting_heading(
        'tool_eportal_xapi/general',
        new lang_string('settings_general', 'tool_eportal_xapi'),
        new lang_string('settings_general_desc', 'tool_eportal_xapi')
    ));
    $settings->add(new admin_setting_configcheckbox(
        'tool_eportal_xapi/enabled',
        new lang_string('enabled', 'tool_eportal_xapi'),
        new lang_string('enabled_desc', 'tool_eportal_xapi'),
        0
    ));

    // MEXCBT study-log API.
    $settings->add(new admin_setting_heading(
        'tool_eportal_xapi/mexcbt',
        new lang_string('settings_mexcbt', 'tool_eportal_xapi'),
        new lang_string('settings_mexcbt_desc', 'tool_eportal_xapi')
    ));
    $settings->add(new \tool_eportal_xapi\admin\setting_secureurl(
        'tool_eportal_xapi/mexcbt_tokenurl',
        new lang_string('mexcbt_tokenurl', 'tool_eportal_xapi'),
        new lang_string('mexcbt_tokenurl_desc', 'tool_eportal_xapi'),
        '',
        PARAM_RAW_TRIMMED,
        60
    ));
    $settings->add(new admin_setting_configtext(
        'tool_eportal_xapi/portalid',
        new lang_string('portalid', 'tool_eportal_xapi'),
        new lang_string('portalid_desc', 'tool_eportal_xapi'),
        '',
        PARAM_RAW_TRIMMED,
        30
    ));
    $settings->add(new \tool_eportal_xapi\admin\setting_secureurl(
        'tool_eportal_xapi/mexcbt_studylogurl',
        new lang_string('mexcbt_studylogurl', 'tool_eportal_xapi'),
        new lang_string('mexcbt_studylogurl_desc', 'tool_eportal_xapi'),
        '',
        PARAM_URL,
        60
    ));
    $settings->add(new \tool_eportal_xapi\admin\setting_secureurl(
        'tool_eportal_xapi/mexcbt_metainfourl',
        new lang_string('mexcbt_metainfourl', 'tool_eportal_xapi'),
        new lang_string('mexcbt_metainfourl_desc', 'tool_eportal_xapi'),
        '',
        PARAM_URL,
        60
    ));
    $settings->add(new admin_setting_configtext(
        'tool_eportal_xapi/scope_studylog',
        new lang_string('scope_studylog', 'tool_eportal_xapi'),
        new lang_string('scope_studylog_desc', 'tool_eportal_xapi'),
        \tool_eportal_xapi\local\config::DEFAULT_SCOPE_STUDYLOG,
        PARAM_RAW_TRIMMED,
        60
    ));
    $settings->add(new admin_setting_configtext(
        'tool_eportal_xapi/scope_testmeta',
        new lang_string('scope_testmeta', 'tool_eportal_xapi'),
        new lang_string('scope_testmeta_desc', 'tool_eportal_xapi'),
        \tool_eportal_xapi\local\config::DEFAULT_SCOPE_TESTMETA,
        PARAM_RAW_TRIMMED,
        60
    ));
    $settings->add(new admin_setting_configcheckbox(
        'tool_eportal_xapi/requestbothscopes',
        new lang_string('requestbothscopes', 'tool_eportal_xapi'),
        new lang_string('requestbothscopes_desc', 'tool_eportal_xapi'),
        1
    ));
    $settings->add(new admin_setting_configtext(
        'tool_eportal_xapi/initialsince',
        new lang_string('initialsince', 'tool_eportal_xapi'),
        new lang_string('initialsince_desc', 'tool_eportal_xapi'),
        '',
        PARAM_RAW_TRIMMED,
        30
    ));
    $settings->add(new admin_setting_configtext(
        'tool_eportal_xapi/pagelimit',
        new lang_string('pagelimit', 'tool_eportal_xapi'),
        new lang_string('pagelimit_desc', 'tool_eportal_xapi'),
        0,
        PARAM_INT,
        6
    ));

    // LRS forwarding.
    $settings->add(new admin_setting_heading(
        'tool_eportal_xapi/lrs',
        new lang_string('settings_lrs', 'tool_eportal_xapi'),
        new lang_string('settings_lrs_desc', 'tool_eportal_xapi')
    ));
    $settings->add(new admin_setting_configcheckbox(
        'tool_eportal_xapi/lrs_enabled',
        new lang_string('lrs_enabled', 'tool_eportal_xapi'),
        new lang_string('lrs_enabled_desc', 'tool_eportal_xapi'),
        0
    ));
    $settings->add(new \tool_eportal_xapi\admin\setting_secureurl(
        'tool_eportal_xapi/lrs_endpoint',
        new lang_string('lrs_endpoint', 'tool_eportal_xapi'),
        new lang_string('lrs_endpoint_desc', 'tool_eportal_xapi'),
        '',
        PARAM_URL,
        60
    ));
    $settings->add(new admin_setting_configselect(
        'tool_eportal_xapi/lrs_authtype',
        new lang_string('lrs_authtype', 'tool_eportal_xapi'),
        new lang_string('lrs_authtype_desc', 'tool_eportal_xapi'),
        'oauth2',
        [
            'oauth2' => new lang_string('lrs_authtype_oauth2', 'tool_eportal_xapi'),
            'basic' => new lang_string('lrs_authtype_basic', 'tool_eportal_xapi'),
        ]
    ));
    $settings->add(new admin_setting_configtext(
        'tool_eportal_xapi/lrs_username',
        new lang_string('lrs_username', 'tool_eportal_xapi'),
        new lang_string('lrs_username_desc', 'tool_eportal_xapi'),
        '',
        PARAM_RAW_TRIMMED,
        30
    ));
    $settings->add(new admin_setting_configpasswordunmask(
        'tool_eportal_xapi/lrs_password',
        new lang_string('lrs_password', 'tool_eportal_xapi'),
        new lang_string('lrs_password_desc', 'tool_eportal_xapi'),
        ''
    ));
    $settings->add(new \tool_eportal_xapi\admin\setting_secureurl(
        'tool_eportal_xapi/lrs_tokenurl',
        new lang_string('lrs_tokenurl', 'tool_eportal_xapi'),
        new lang_string('lrs_tokenurl_desc', 'tool_eportal_xapi'),
        '',
        PARAM_URL,
        60
    ));
    $settings->add(new admin_setting_configtext(
        'tool_eportal_xapi/lrs_clientid',
        new lang_string('lrs_clientid', 'tool_eportal_xapi'),
        new lang_string('lrs_clientid_desc', 'tool_eportal_xapi'),
        '',
        PARAM_RAW_TRIMMED,
        30
    ));
    $settings->add(new admin_setting_configpasswordunmask(
        'tool_eportal_xapi/lrs_clientsecret',
        new lang_string('lrs_clientsecret', 'tool_eportal_xapi'),
        new lang_string('lrs_clientsecret_desc', 'tool_eportal_xapi'),
        ''
    ));
    $settings->add(new admin_setting_configtext(
        'tool_eportal_xapi/lrs_scope',
        new lang_string('lrs_scope', 'tool_eportal_xapi'),
        new lang_string('lrs_scope_desc', 'tool_eportal_xapi'),
        '',
        PARAM_RAW_TRIMMED,
        40
    ));
    $settings->add(new admin_setting_configtext(
        'tool_eportal_xapi/forwardbatchsize',
        new lang_string('forwardbatchsize', 'tool_eportal_xapi'),
        new lang_string('forwardbatchsize_desc', 'tool_eportal_xapi'),
        100,
        PARAM_INT,
        6
    ));

    // Storage and validation.
    $settings->add(new admin_setting_heading(
        'tool_eportal_xapi/storage',
        new lang_string('settings_storage', 'tool_eportal_xapi'),
        ''
    ));
    $settings->add(new admin_setting_configtext(
        'tool_eportal_xapi/retentiondays',
        new lang_string('retentiondays', 'tool_eportal_xapi'),
        new lang_string('retentiondays_desc', 'tool_eportal_xapi'),
        400,
        PARAM_INT,
        6
    ));
    $settings->add(new admin_setting_configtext(
        'tool_eportal_xapi/validators',
        new lang_string('validators', 'tool_eportal_xapi'),
        new lang_string('validators_desc', 'tool_eportal_xapi'),
        'actor_uuid',
        PARAM_RAW_TRIMMED,
        40
    ));

    $ADMIN->add('tool_eportal_xapi_cat', $settings);
}
