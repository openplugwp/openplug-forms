<?php
/**
 * Plugin Name:       OPForms
 * Description:       Forms ready in two steps, styled by your theme, with every message kept on your own site.
 * Version:           1.1.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            OpenPlugWP
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       openplug-forms
 * Update URI:        https://openplugwp.com/plugins/openplug-forms/
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.1.0';
const FORM    = 'openplug_form';
const ENTRY   = 'openplug_entry';
const SPAM    = 'openplug_spam';
const META    = 'openplug_form_settings';

require_once __DIR__ . '/includes/suite.php';
require_once __DIR__ . '/includes/actions.php';
require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/ai.php';
require_once __DIR__ . '/includes/language.php';
require_once __DIR__ . '/includes/types.php';
require_once __DIR__ . '/includes/ready.php';
require_once __DIR__ . '/includes/conditions.php';
require_once __DIR__ . '/includes/rules.php';
require_once __DIR__ . '/includes/fields.php';
require_once __DIR__ . '/includes/look.php';
require_once __DIR__ . '/includes/render.php';
require_once __DIR__ . '/includes/tongues.php';
require_once __DIR__ . '/includes/submit.php';
require_once __DIR__ . '/includes/letter.php';
require_once __DIR__ . '/includes/mail.php';
require_once __DIR__ . '/includes/entries.php';
require_once __DIR__ . '/includes/talk.php';
require_once __DIR__ . '/includes/connections.php';
require_once __DIR__ . '/includes/places.php';
require_once __DIR__ . '/includes/try.php';
require_once __DIR__ . '/includes/health.php';

/**
 * Loads what only the dashboard needs, and who asks for it from outside: see actions.php.
 */
function load_admin() {
	require_once __DIR__ . '/includes/admin.php';
	require_once __DIR__ . '/includes/start.php';
	require_once __DIR__ . '/includes/messages.php';
	require_once __DIR__ . '/includes/ideas.php';
	require_once __DIR__ . '/includes/import.php';
	require_once __DIR__ . '/includes/swap.php';
	require_once __DIR__ . '/includes/abilities.php';
	require_once __DIR__ . '/includes/moves.php';
}
if ( is_admin() ) {
	load_admin();
}

/**
 * Settings of the plugin.
 *
 * @return Settings
 */
function settings() {
	static $settings = null;
	if ( null === $settings ) {
		$settings = new Settings(
			'openplug_forms',
			array(
				'store'     => 1,
				'days'      => 0,
				'limit'     => 10,
				'links'     => 3,
				'blocked'   => 1,
				'file_size' => 5,
				'tidy'      => 1,
				'logo'      => 0,
				'mailchimp_key' => '',
				'news_confirm'  => 1,
				'brevo_key'     => '',
			),
			__NAMESPACE__ . '\\settings_page'
		);
	}
	return $settings;
}
settings();

register_activation_hook(
	__FILE__,
	function () {
		if ( ! wp_next_scheduled( 'openplug_forms_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'openplug_forms_daily' );
		}
	}
);
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'openplug_forms_daily' );
		wp_clear_scheduled_hook( 'openplug_forms_deliver' );
	}
);
