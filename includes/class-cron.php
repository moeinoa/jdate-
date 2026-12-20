<?php
namespace Jdate;

defined( 'ABSPATH' ) || exit;

/**
 * Optional nightly cache purge, so "today" on cached pages never shows yesterday's date for long.
 * One daily event at 00:00:05 site time (hook `jdate_midnight`). Scheduled only while the setting is on.
 */
class Cron {

    public const HOOK = 'jdate_midnight';

    public static function init(): void {
        add_action( self::HOOK, [ self::class, 'purge' ] );
    }

    /** Makes the schedule match the setting (idempotent). */
    public static function sync(): void {
        $enabled = Store::settings()['midnight_purge'];
        if ( ! $enabled ) {
            wp_clear_scheduled_hook( self::HOOK );
            return;
        }
        if ( ! wp_next_scheduled( self::HOOK ) ) {
            $first = new \DateTimeImmutable( 'tomorrow 00:00:05', wp_timezone() );
            wp_schedule_event( $first->getTimestamp(), 'daily', self::HOOK );
        }
    }

    /** Clears the page caches of the common cache plugins; `jdate_purge_cache` lets a theme add its own. */
    public static function purge(): void {
        if ( function_exists( 'rocket_clean_domain' ) ) {
            rocket_clean_domain();
        }
        do_action( 'litespeed_purge_all' );
        do_action( 'jdate_purge_cache' );
    }
}
