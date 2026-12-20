<?php
namespace Jdate;

defined( 'ABSPATH' ) || exit;

/**
 * [jdate] shortcode and the jdate_render() function.
 *
 * Source (first match wins): name (saved date) > date (fixed Jalali date) > offset (days from today) > today.
 * Presentation attributes (format, digits, tag, class, before, after) override a saved date's own settings.
 * Output: <time class="jdate {class}" datetime="2026-09-29">۰۷ مهر ۱۴۰۵</time>
 */
class Shortcode {

    public static function init(): void {
        add_shortcode( 'jdate', [ self::class, 'handle' ] );
    }

    /** @param array<string,string>|string $atts */
    public static function handle( $atts = [] ): string {
        return self::render( is_array( $atts ) ? $atts : [] );
    }

    /**
     * @param array<string,mixed> $atts Shortcode attributes (see the class comment).
     */
    public static function render( array $atts ): string {
        $atts = shortcode_atts(
            [ 'name' => '', 'date' => '', 'offset' => '', 'format' => '', 'digits' => '', 'tag' => '', 'class' => '', 'before' => '', 'after' => '' ],
            $atts,
            'jdate'
        );

        $cfg  = Store::defaults();
        $name = Store::clean_name( (string) $atts['name'] );
        if ( $name !== '' ) {
            $saved = Store::get( $name );
            if ( ! $saved ) {
                return '';
            }
            $cfg = $saved;
        } elseif ( trim( (string) $atts['date'] ) !== '' ) {
            $cfg['source'] = 'fixed';
            $cfg['date']   = (string) $atts['date'];
        } elseif ( trim( (string) $atts['offset'] ) !== '' ) {
            $offset = Calendar::en_digits( trim( (string) $atts['offset'] ) );
            if ( ! preg_match( '/^[+-]?\d{1,5}$/u', $offset ) ) {
                return '';
            }
            $cfg['source'] = 'offset';
            $cfg['offset'] = (int) $offset;
        }

        // Presentation overrides.
        if ( trim( (string) $atts['format'] ) !== '' ) {
            $cfg['format'] = Store::clean_text( (string) $atts['format'], 60 );
        }
        if ( in_array( $atts['digits'], [ 'fa', 'en' ], true ) ) {
            $cfg['digits'] = $atts['digits'];
        }
        if ( in_array( $atts['tag'], [ 'time', 'span', 'none' ], true ) ) {
            $cfg['tag'] = $atts['tag'];
        }
        foreach ( [ 'class' => 'clean_classes', 'before' => 'clean_text', 'after' => 'clean_text' ] as $key => $cleaner ) {
            if ( (string) $atts[ $key ] !== '' ) {
                $cfg[ $key ] = Store::$cleaner( (string) $atts[ $key ] );
            }
        }

        return self::render_config( $cfg );
    }

    /**
     * Prints one date from a config (see Store::defaults()). Empty string when the date cannot be resolved.
     *
     * @param array<string,mixed> $cfg
     */
    public static function render_config( array $cfg ): string {
        $cfg = array_merge( Store::defaults(), $cfg );
        $dt  = self::resolve( $cfg );
        if ( ! $dt ) {
            return '';
        }

        $format = (string) $cfg['format'] !== '' ? (string) $cfg['format'] : Store::DEFAULT_FORMAT;
        $text   = Calendar::format( $dt, $format, $cfg['digits'] !== 'en' );
        $before = esc_html( (string) $cfg['before'] );
        $after  = esc_html( (string) $cfg['after'] );

        if ( $cfg['tag'] === 'none' ) {
            return $before . esc_html( $text ) . $after;
        }

        $class = esc_attr( trim( 'jdate ' . (string) $cfg['class'] ) );
        if ( $cfg['tag'] === 'span' ) {
            return $before . '<span class="' . $class . '">' . esc_html( $text ) . '</span>' . $after;
        }
        $datetime = $dt->format( Calendar::has_time( $format ) ? 'Y-m-d\TH:i' : 'Y-m-d' );
        return $before . '<time class="' . $class . '" datetime="' . esc_attr( $datetime ) . '">' . esc_html( $text ) . '</time>' . $after;
    }

    /** @param array<string,mixed> $cfg */
    public static function resolve( array $cfg ): ?\DateTimeImmutable {
        switch ( $cfg['source'] ) {
            case 'fixed':
                $parsed = Calendar::parse( (string) $cfg['date'] );
                return $parsed ? Calendar::from_jalali( $parsed[0], $parsed[1], $parsed[2] ) : null;
            case 'offset':
                return Calendar::now()->modify( sprintf( '%+d days', (int) $cfg['offset'] ) ) ?: null;
            default:
                return Calendar::now();
        }
    }
}
