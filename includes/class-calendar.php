<?php
namespace Jdate;

defined( 'ABSPATH' ) || exit;

/**
 * Jalali calendar core: conversion, parsing and formatting. No external dependency and deliberately no wp_date():
 * Jalali calendar plugins (like wp-parsidate) rewrite its output and would break the calculation.
 */
class Calendar {

    public const MONTHS = [ 'فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند' ];

    /** Index = PHP weekday number (0 = Sunday). */
    public const WEEKDAYS = [ 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه' ];

    /** Format tokens: letter => meaning. Anything else is printed as typed; "\" escapes the next character. */
    public const TOKENS = [
        'd' => 'روز دو رقمی (۰۷)',
        'j' => 'روز (۷)',
        'm' => 'ماه دو رقمی (۰۷)',
        'n' => 'ماه (۷)',
        'F' => 'نام ماه (مهر)',
        'y' => 'سال دو رقمی (۰۵)',
        'Y' => 'سال (۱۴۰۵)',
        'l' => 'روز هفته (شنبه)',
        't' => 'تعداد روزهای ماه (۳۰)',
        'H' => 'ساعت دو رقمی (۰۸)',
        'G' => 'ساعت (۸)',
        'i' => 'دقیقه دو رقمی (۰۵)',
        's' => 'ثانیه دو رقمی (۰۹)',
    ];

    private const TIME_TOKENS = [ 'H', 'G', 'i', 's' ];

    public static function fa_digits( string|int $s ): string {
        return strtr( (string) $s, [ '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹' ] );
    }

    public static function en_digits( string $s ): string {
        return strtr( $s, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ] );
    }

    /** @return int[] [jy, jm, jd] */
    public static function to_jalali( int $gy, int $gm, int $gd ): array {
        $g_d_m = [ 0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334 ];
        $gy2   = $gm > 2 ? $gy + 1 : $gy;
        $days  = 355666 + ( 365 * $gy ) + intdiv( $gy2 + 3, 4 ) - intdiv( $gy2 + 99, 100 ) + intdiv( $gy2 + 399, 400 ) + $gd + $g_d_m[ $gm - 1 ];
        $jy    = -1595 + ( 33 * intdiv( $days, 12053 ) );
        $days %= 12053;
        $jy   += 4 * intdiv( $days, 1461 );
        $days %= 1461;
        if ( $days > 365 ) {
            $jy  += intdiv( $days - 1, 365 );
            $days = ( $days - 1 ) % 365;
        }
        if ( $days < 186 ) {
            $jm = 1 + intdiv( $days, 31 );
            $jd = 1 + ( $days % 31 );
        } else {
            $jm = 7 + intdiv( $days - 186, 30 );
            $jd = 1 + ( ( $days - 186 ) % 30 );
        }
        return [ $jy, $jm, $jd ];
    }

    /** @return int[] [gy, gm, gd] */
    public static function to_gregorian( int $jy, int $jm, int $jd ): array {
        $jy  += 1595;
        $days = -355668 + ( 365 * $jy ) + ( intdiv( $jy, 33 ) * 8 ) + intdiv( ( $jy % 33 ) + 3, 4 ) + $jd + ( $jm < 7 ? ( $jm - 1 ) * 31 : ( ( $jm - 7 ) * 30 ) + 186 );
        $gy   = 400 * intdiv( $days, 146097 );
        $days %= 146097;
        if ( $days > 36524 ) {
            $days--;
            $gy  += 100 * intdiv( $days, 36524 );
            $days %= 36524;
            if ( $days >= 365 ) {
                $days++;
            }
        }
        $gy  += 4 * intdiv( $days, 1461 );
        $days %= 1461;
        if ( $days > 365 ) {
            $gy  += intdiv( $days - 1, 365 );
            $days = ( $days - 1 ) % 365;
        }
        $gd    = $days + 1;
        $leap  = ( $gy % 4 === 0 && $gy % 100 !== 0 ) || $gy % 400 === 0;
        $sal_a = [ 0, 31, $leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31 ];
        $gm    = 0;
        while ( $gm < 13 && $gd > $sal_a[ $gm ] ) {
            $gd -= $sal_a[ $gm ];
            $gm++;
        }
        return [ $gy, $gm, $gd ];
    }

    /** Is 30 Esfand a real day in this Jalali year? (Round trip through the Gregorian calendar.) */
    public static function is_leap( int $jy ): bool {
        [ $gy, $gm, $gd ] = self::to_gregorian( $jy, 12, 30 );
        return self::to_jalali( $gy, $gm, $gd ) === [ $jy, 12, 30 ];
    }

    public static function month_days( int $jy, int $jm ): int {
        if ( $jm <= 6 ) {
            return 31;
        }
        if ( $jm <= 11 ) {
            return 30;
        }
        return self::is_leap( $jy ) ? 30 : 29;
    }

    /** Now, in the site time zone. */
    public static function now(): \DateTimeImmutable {
        return new \DateTimeImmutable( 'now', wp_timezone() );
    }

    /** Midnight of a Jalali date in the site time zone; null for an impossible date. */
    public static function from_jalali( int $jy, int $jm, int $jd ): ?\DateTimeImmutable {
        if ( $jy < 1000 || $jy > 3000 || $jm < 1 || $jm > 12 || $jd < 1 || $jd > self::month_days( $jy, $jm ) ) {
            return null;
        }
        [ $gy, $gm, $gd ] = self::to_gregorian( $jy, $jm, $jd );
        try {
            return new \DateTimeImmutable( sprintf( '%04d-%02d-%02d 00:00:00', $gy, $gm, $gd ), wp_timezone() );
        } catch ( \Exception $e ) {
            return null;
        }
    }

    /** '1405/07/07', '1405-7-7' or the same with Persian digits -> [jy, jm, jd]; null when invalid. */
    public static function parse( string $date ): ?array {
        $date = self::en_digits( trim( $date ) );
        if ( ! preg_match( '#^(\d{4})[/\-.](\d{1,2})[/\-.](\d{1,2})$#u', $date, $m ) ) {
            return null;
        }
        [ $jy, $jm, $jd ] = [ (int) $m[1], (int) $m[2], (int) $m[3] ];
        return self::from_jalali( $jy, $jm, $jd ) ? [ $jy, $jm, $jd ] : null;
    }

    /**
     * Calendar parts of a moment (Gregorian fields are read from the object itself, so the site time zone is respected).
     *
     * @return array{jy:int,jm:int,jd:int,w:int,H:int,i:int,s:int}
     */
    public static function parts( \DateTimeImmutable $dt ): array {
        [ $jy, $jm, $jd ] = self::to_jalali( (int) $dt->format( 'Y' ), (int) $dt->format( 'n' ), (int) $dt->format( 'j' ) );
        return [
            'jy' => $jy,
            'jm' => $jm,
            'jd' => $jd,
            'w'  => (int) $dt->format( 'w' ),
            'H'  => (int) $dt->format( 'G' ),
            'i'  => (int) $dt->format( 'i' ),
            's'  => (int) $dt->format( 's' ),
        ];
    }

    /**
     * Splits a format into ['t', letter] tokens and ['l', text] literals.
     *
     * @return array<int,array{0:string,1:string}>
     */
    public static function tokenize( string $format ): array {
        $out    = [];
        $escape = false;
        foreach ( preg_split( '//u', $format, -1, PREG_SPLIT_NO_EMPTY ) ?: [] as $char ) {
            if ( $escape ) {
                $out[]  = [ 'l', $char ];
                $escape = false;
            } elseif ( $char === '\\' ) {
                $escape = true;
            } elseif ( isset( self::TOKENS[ $char ] ) ) {
                $out[] = [ 't', $char ];
            } else {
                $out[] = [ 'l', $char ];
            }
        }
        return $out;
    }

    /** Does the format print the time of day? */
    public static function has_time( string $format ): bool {
        foreach ( self::tokenize( $format ) as [ $type, $value ] ) {
            if ( $type === 't' && in_array( $value, self::TIME_TOKENS, true ) ) {
                return true;
            }
        }
        return false;
    }

    /** Formats a moment as Jalali text. $fa = Persian digits for the numbers the tokens print (typed text is left alone). */
    public static function format( \DateTimeImmutable $dt, string $format, bool $fa = true ): string {
        $p   = self::parts( $dt );
        $out = '';
        foreach ( self::tokenize( $format ) as [ $type, $value ] ) {
            if ( $type === 'l' ) {
                $out .= $value;
                continue;
            }
            switch ( $value ) {
                case 'F':
                    $out .= self::MONTHS[ $p['jm'] - 1 ];
                    continue 2;
                case 'l':
                    $out .= self::WEEKDAYS[ $p['w'] ];
                    continue 2;
                case 'd':
                    $num = sprintf( '%02d', $p['jd'] );
                    break;
                case 'j':
                    $num = (string) $p['jd'];
                    break;
                case 'm':
                    $num = sprintf( '%02d', $p['jm'] );
                    break;
                case 'n':
                    $num = (string) $p['jm'];
                    break;
                case 'y':
                    $num = sprintf( '%02d', $p['jy'] % 100 );
                    break;
                case 'Y':
                    $num = (string) $p['jy'];
                    break;
                case 't':
                    $num = (string) self::month_days( $p['jy'], $p['jm'] );
                    break;
                case 'H':
                    $num = sprintf( '%02d', $p['H'] );
                    break;
                case 'G':
                    $num = (string) $p['H'];
                    break;
                case 'i':
                    $num = sprintf( '%02d', $p['i'] );
                    break;
                default: // 's'
                    $num = sprintf( '%02d', $p['s'] );
            }
            $out .= $fa ? self::fa_digits( $num ) : $num;
        }
        return $out;
    }
}
