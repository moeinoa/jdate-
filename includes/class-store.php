<?php
namespace Jdate;

defined( 'ABSPATH' ) || exit;

/** Saved (named) dates and plugin settings. Options: `jdate_items` = { name => config }, `jdate_settings`. */
class Store {

    public const ITEMS_OPTION    = 'jdate_items';
    public const SETTINGS_OPTION = 'jdate_settings';
    public const DEFAULT_FORMAT  = 'd F Y';

    /** @return array<string,mixed> */
    public static function defaults(): array {
        return [
            'label'  => '',
            'source' => 'today',   // today | fixed | offset
            'date'   => '',        // Jalali Y/m/d, for source = fixed
            'offset' => 0,         // days from today, for source = offset
            'format' => self::DEFAULT_FORMAT,
            'digits' => 'fa',      // fa | en
            'tag'    => 'time',    // time | span | none
            'class'  => '',
            'before' => '',
            'after'  => '',
        ];
    }

    /** @return array<string,array<string,mixed>> */
    public static function all(): array {
        $items = get_option( self::ITEMS_OPTION, [] );
        return is_array( $items ) ? $items : [];
    }

    /** @return array<string,mixed>|null */
    public static function get( string $name ): ?array {
        $items = self::all();
        return isset( $items[ $name ] ) && is_array( $items[ $name ] ) ? array_merge( self::defaults(), $items[ $name ] ) : null;
    }

    /** 'price-update' style key: latin letters, digits, dash and underscore. */
    public static function clean_name( string $name ): string {
        return substr( preg_replace( '/[^a-z0-9_\-]/u', '', strtolower( trim( $name ) ) ) ?? '', 0, 40 );
    }

    /** Text for before / after / format: no tags, no control characters, no characters that break a shortcode; spaces are kept. */
    public static function clean_text( string $text, int $max = 80 ): string {
        $text = strip_tags( $text ); // Not wp_strip_all_tags(): it trims, and "آخرین بروزرسانی: " needs its trailing space.
        $text = preg_replace( '/[\x00-\x1F\x7F\[\]"]/u', '', $text ) ?? '';
        return mb_substr( $text, 0, $max );
    }

    /** Space-separated CSS classes, each cleaned. */
    public static function clean_classes( string $classes ): string {
        $list = array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/u', trim( $classes ) ) ?: [] ) );
        return implode( ' ', array_unique( $list ) );
    }

    /**
     * Cleans a posted config.
     *
     * @param  array<string,mixed> $raw Unslashed input.
     * @return array{0:array<string,mixed>|null,1:string} [config, error message]
     */
    public static function sanitize( array $raw ): array {
        $cfg = self::defaults();

        $source        = (string) ( $raw['source'] ?? 'today' );
        $cfg['source'] = in_array( $source, [ 'today', 'fixed', 'offset' ], true ) ? $source : 'today';

        if ( $cfg['source'] === 'fixed' ) {
            $parsed = Calendar::parse( (string) ( $raw['date'] ?? '' ) );
            if ( ! $parsed ) {
                return [ null, 'تاریخ ثابت معتبر نیست؛ مثلاً ۱۴۰۵/۰۷/۰۷.' ];
            }
            $cfg['date'] = sprintf( '%04d/%02d/%02d', $parsed[0], $parsed[1], $parsed[2] );
        }
        if ( $cfg['source'] === 'offset' ) {
            $cfg['offset'] = max( -36500, min( 36500, (int) Calendar::en_digits( (string) ( $raw['offset'] ?? 0 ) ) ) );
        }

        $format        = self::clean_text( (string) ( $raw['format'] ?? '' ), 60 );
        $cfg['format'] = $format !== '' ? $format : self::DEFAULT_FORMAT;
        $cfg['digits'] = ( $raw['digits'] ?? 'fa' ) === 'en' ? 'en' : 'fa';
        $tag           = (string) ( $raw['tag'] ?? 'time' );
        $cfg['tag']    = in_array( $tag, [ 'time', 'span', 'none' ], true ) ? $tag : 'time';
        $cfg['class']  = self::clean_classes( (string) ( $raw['class'] ?? '' ) );
        $cfg['before'] = self::clean_text( (string) ( $raw['before'] ?? '' ) );
        $cfg['after']  = self::clean_text( (string) ( $raw['after'] ?? '' ) );
        $cfg['label']  = self::clean_text( (string) ( $raw['label'] ?? '' ), 80 );

        return [ $cfg, '' ];
    }

    /** @param array<string,mixed> $cfg A config from sanitize(). */
    public static function save( string $name, array $cfg ): void {
        $items          = self::all();
        $items[ $name ] = $cfg;
        update_option( self::ITEMS_OPTION, $items, false );
    }

    public static function delete( string $name ): void {
        $items = self::all();
        unset( $items[ $name ] );
        update_option( self::ITEMS_OPTION, $items, false );
    }

    /** @return array{midnight_purge:bool} */
    public static function settings(): array {
        $saved = get_option( self::SETTINGS_OPTION, [] );
        return [ 'midnight_purge' => is_array( $saved ) && ! empty( $saved['midnight_purge'] ) ];
    }

    public static function save_settings( bool $midnight_purge ): void {
        update_option( self::SETTINGS_OPTION, [ 'midnight_purge' => $midnight_purge ? 1 : 0 ], false );
    }
}
