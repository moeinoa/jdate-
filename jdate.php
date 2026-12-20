<?php
/**
 * Plugin Name: Jdate 
 * Plugin URI:  https://github.com/moeinoa/
 * Description: سازنده‌ی تاریخ شمسی با تقویم: تاریخ امروز، تاریخ ثابت یا چند روز بعد/قبل، با قالب دلخواه و شورت‌کد آماده. تاریخ‌ها را می‌توان با نام ذخیره کرد تا با یک تغییر، همه‌جا عوض شود. شورت‌کد: [jdate]
 * Author: Moein Akbari
 * Author URI: https://moein-akbari.ir/
 * Version: 1.0.0
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * Text Domain: jdate
 */

defined( 'ABSPATH' ) || exit;

define( 'JDATE_VERSION', '1.0.0' );
define( 'JDATE_DIR', plugin_dir_path( __FILE__ ) );
define( 'JDATE_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register( static function ( string $class ): void {
    if ( ! str_starts_with( $class, 'Jdate\\' ) ) {
        return;
    }
    $name = strtolower( str_replace( [ 'Jdate\\', '_' ], [ '', '-' ], $class ) );
    $file = JDATE_DIR . 'includes/class-' . $name . '.php';
    if ( is_readable( $file ) ) {
        require_once $file;
    }
} );

/**
 * Prints a date from PHP code, with the same arguments as the [jdate] shortcode.
 * Example: echo jdate_render( [ 'offset' => '-1', 'format' => 'l j F Y' ] );
 *
 * @param array<string,mixed> $args name, date, offset, format, digits, tag, class, before, after.
 */
function jdate_render( array $args = [] ): string {
    return Jdate\Shortcode::render( $args );
}

add_action( 'plugins_loaded', static function (): void {
    Jdate\Shortcode::init();
    Jdate\Cron::init();
    if ( is_admin() ) {
        Jdate\Admin::init();
    }
} );

register_activation_hook( __FILE__, [ 'Jdate\\Cron', 'sync' ] );
register_deactivation_hook( __FILE__, static function (): void {
    wp_clear_scheduled_hook( 'jdate_midnight' );
} );
