<?php
namespace Jdate;

defined( 'ABSPATH' ) || exit;

/** Admin page "تاریخ‌ها": builder with a Jalali calendar, saved dates, settings. Administrators only. */
class Admin {

    private const SLUG = 'jdate';

    /** Format presets offered in the builder (the example next to each is drawn live by the script). */
    private const PRESETS = [ 'd F Y', 'j F Y', 'Y/m/d', 'Y-m-d', 'l j F Y', 'l d F Y', 'F Y', 'j F', 'F', 'Y', 'l', 'Y/m/d H:i', 'd F Y - H:i' ];

    public static function init(): void {
        add_action( 'admin_menu', [ self::class, 'menu' ] );
        add_action( 'admin_enqueue_scripts', [ self::class, 'assets' ] );
        add_action( 'admin_post_jdate_save_item', [ self::class, 'save_item' ] );
        add_action( 'admin_post_jdate_delete_item', [ self::class, 'delete_item' ] );
        add_action( 'admin_post_jdate_save_settings', [ self::class, 'save_settings' ] );
        add_action( 'admin_init', [ Cron::class, 'sync' ] );
    }

    public static function menu(): void {
        add_menu_page( 'تاریخ‌ها', 'تاریخ‌ها', 'manage_options', self::SLUG, [ self::class, 'render' ], 'dashicons-calendar-alt', 58 );
    }

    private static function is_page(): bool {
        return isset( $_GET['page'] ) && $_GET['page'] === self::SLUG; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    }

    private static function url( array $args = [] ): string {
        return add_query_arg( array_merge( [ 'page' => self::SLUG ], $args ), admin_url( 'admin.php' ) );
    }

    public static function assets(): void {
        if ( ! self::is_page() ) {
            return;
        }
        wp_enqueue_style( 'jdate-admin', JDATE_URL . 'assets/css/admin.css', [], (string) filemtime( JDATE_DIR . 'assets/css/admin.css' ) );
        wp_enqueue_script( 'jdate-admin', JDATE_URL . 'assets/js/admin.js', [], (string) filemtime( JDATE_DIR . 'assets/js/admin.js' ), true );

        $now  = Calendar::now();
        $data = [
            'now'      => Calendar::parts( $now ),
            'months'   => Calendar::MONTHS,
            'weekdays' => Calendar::WEEKDAYS,
            'defaults' => Store::defaults(),
        ];
        wp_add_inline_script( 'jdate-admin', 'window.jdateAdmin=' . wp_json_encode( $data ) . ';', 'before' );
    }

    /** @param array<string,mixed> $args */
    private static function redirect( array $args ): void {
        wp_safe_redirect( self::url( $args ) );
        exit;
    }

    private static function guard( string $action ): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'دسترسی غیرمجاز.', '', [ 'response' => 403 ] );
        }
        check_admin_referer( $action );
    }

    public static function save_item(): void {
        self::guard( 'jdate_save_item' );

        $raw  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
        $name = Store::clean_name( (string) ( $raw['name'] ?? '' ) );
        if ( $name === '' ) {
            self::redirect( [ 'msg' => 'no-name' ] );
        }
        [ $cfg, $error ] = Store::sanitize( (array) $raw );
        if ( ! $cfg ) {
            self::redirect( [ 'msg' => 'bad-date', 'edit' => $name ] );
        }
        Store::save( $name, $cfg );
        self::redirect( [ 'msg' => 'saved', 'edit' => $name ] );
    }

    public static function delete_item(): void {
        self::guard( 'jdate_delete_item' );
        $name = Store::clean_name( (string) wp_unslash( $_POST['name'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
        if ( $name !== '' ) {
            Store::delete( $name );
        }
        self::redirect( [ 'msg' => 'deleted' ] );
    }

    public static function save_settings(): void {
        self::guard( 'jdate_save_settings' );
        Store::save_settings( ! empty( $_POST['midnight_purge'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
        Cron::sync();
        self::redirect( [ 'msg' => 'settings' ] );
    }

    private static function notice(): void {
        $messages = [
            'saved'    => [ 'success', 'تاریخ ذخیره شد. شورت‌کد نام‌دار آماده است.' ],
            'deleted'  => [ 'success', 'تاریخ حذف شد. شورت‌کدهایی که از این نام استفاده می‌کردند، دیگر چیزی نشان نمی‌دهند.' ],
            'settings' => [ 'success', 'تنظیمات ذخیره شد.' ],
            'no-name'  => [ 'error', 'برای ذخیره، یک نام لاتین (حروف کوچک، عدد، خط تیره) وارد کنید؛ مثلاً price-update.' ],
            'bad-date' => [ 'error', 'تاریخ ثابت معتبر نیست؛ ذخیره نشد.' ],
        ];
        $key = isset( $_GET['msg'] ) ? sanitize_key( wp_unslash( $_GET['msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( isset( $messages[ $key ] ) ) {
            printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $messages[ $key ][0] ), esc_html( $messages[ $key ][1] ) );
        }
    }

    public static function render(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $edit_name = isset( $_GET['edit'] ) ? Store::clean_name( (string) wp_unslash( $_GET['edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $editing   = $edit_name !== '' ? Store::get( $edit_name ) : null;
        $cfg       = $editing ?: Store::defaults();
        $items     = Store::all();
        $settings  = Store::settings();
        $preset    = in_array( $cfg['format'], self::PRESETS, true );
        $now       = Calendar::now();
        ?>
        <div class="wrap jdate-admin" dir="rtl">
            <h1>تاریخ‌ها</h1>
            <p class="description">تاریخ شمسی بسازید، شورت‌کد بگیرید و هرجای سایت (نوشته، برگه، ویجت) بگذارید.</p>
            <?php self::notice(); ?>

            <section class="jdate-card">
                <h2 class="jdate-card__title"><?php echo $editing ? 'ویرایش «' . esc_html( $edit_name ) . '»' : 'سازنده'; ?></h2>

                <form class="jdate-builder" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-jdate-builder>
                    <input type="hidden" name="action" value="jdate_save_item">
                    <?php wp_nonce_field( 'jdate_save_item' ); ?>

                    <div class="jdate-builder__fields">
                        <fieldset class="jdate-field">
                            <legend>تاریخ از کجا بیاید؟</legend>
                            <label class="jdate-choice"><input type="radio" name="source" value="today" <?php checked( $cfg['source'], 'today' ); ?>> تاریخ امروز <small>(هر روز خودکار عوض می‌شود)</small></label>
                            <label class="jdate-choice"><input type="radio" name="source" value="fixed" <?php checked( $cfg['source'], 'fixed' ); ?>> تاریخ ثابت <small>(از تقویم انتخاب می‌کنید)</small></label>
                            <label class="jdate-choice"><input type="radio" name="source" value="offset" <?php checked( $cfg['source'], 'offset' ); ?>> چند روز بعد یا قبل از امروز</label>
                        </fieldset>

                        <div class="jdate-field" data-jdate-when="fixed" <?php echo $cfg['source'] === 'fixed' ? '' : 'hidden'; ?>>
                            <label class="jdate-field__label" for="jdate-date">تاریخ (سال/ماه/روز)</label>
                            <input class="jdate-input jdate-input--date" type="text" id="jdate-date" name="date" value="<?php echo esc_attr( (string) $cfg['date'] ); ?>" placeholder="<?php echo esc_attr( Calendar::fa_digits( '1405/07/07' ) ); ?>" autocomplete="off" inputmode="numeric" dir="ltr">
                            <div class="jdate-cal" data-jdate-cal></div>
                        </div>

                        <div class="jdate-field" data-jdate-when="offset" <?php echo $cfg['source'] === 'offset' ? '' : 'hidden'; ?>>
                            <label class="jdate-field__label" for="jdate-offset">تعداد روز (مثبت = بعد، منفی = قبل)</label>
                            <input class="jdate-input jdate-input--num" type="number" id="jdate-offset" name="offset" value="<?php echo esc_attr( (string) $cfg['offset'] ); ?>" min="-36500" max="36500" step="1" dir="ltr">
                            <p class="description">۱- = دیروز، ۱ = فردا، ۷ = یک هفته‌ی دیگر.</p>
                        </div>

                        <div class="jdate-field">
                            <label class="jdate-field__label" for="jdate-preset">قالب نمایش</label>
                            <select class="jdate-input" id="jdate-preset" data-jdate-preset>
                                <?php foreach ( self::PRESETS as $format ) : ?>
                                    <option value="<?php echo esc_attr( $format ); ?>" <?php selected( $preset && $cfg['format'] === $format ); ?>><?php echo esc_html( Calendar::format( $now, $format ) ); ?></option>
                                <?php endforeach; ?>
                                <option value="__custom" <?php selected( ! $preset ); ?>>قالب دلخواه…</option>
                            </select>
                            <input class="jdate-input jdate-input--format" type="text" name="format" value="<?php echo esc_attr( (string) $cfg['format'] ); ?>" dir="ltr" maxlength="60" data-jdate-format <?php echo $preset ? 'hidden' : ''; ?>>
                        </div>

                        <fieldset class="jdate-field jdate-field--inline">
                            <legend>ارقام</legend>
                            <label class="jdate-choice"><input type="radio" name="digits" value="fa" <?php checked( $cfg['digits'], 'fa' ); ?>> فارسی (۱۴۰۵)</label>
                            <label class="jdate-choice"><input type="radio" name="digits" value="en" <?php checked( $cfg['digits'], 'en' ); ?>> لاتین (1405)</label>
                        </fieldset>

                        <div class="jdate-row">
                            <div class="jdate-field">
                                <label class="jdate-field__label" for="jdate-tag">برچسب HTML</label>
                                <select class="jdate-input" id="jdate-tag" name="tag">
                                    <option value="time" <?php selected( $cfg['tag'], 'time' ); ?>>time (پیشنهادی)</option>
                                    <option value="span" <?php selected( $cfg['tag'], 'span' ); ?>>span</option>
                                    <option value="none" <?php selected( $cfg['tag'], 'none' ); ?>>فقط متن</option>
                                </select>
                            </div>
                            <div class="jdate-field">
                                <label class="jdate-field__label" for="jdate-class">کلاس اضافه</label>
                                <input class="jdate-input" type="text" id="jdate-class" name="class" value="<?php echo esc_attr( (string) $cfg['class'] ); ?>" dir="ltr" placeholder="my-class">
                            </div>
                        </div>

                        <div class="jdate-row">
                            <div class="jdate-field">
                                <label class="jdate-field__label" for="jdate-before">متن قبل از تاریخ</label>
                                <input class="jdate-input" type="text" id="jdate-before" name="before" value="<?php echo esc_attr( (string) $cfg['before'] ); ?>" maxlength="80" placeholder="آخرین بروزرسانی: ">
                            </div>
                            <div class="jdate-field">
                                <label class="jdate-field__label" for="jdate-after">متن بعد از تاریخ</label>
                                <input class="jdate-input" type="text" id="jdate-after" name="after" value="<?php echo esc_attr( (string) $cfg['after'] ); ?>" maxlength="80">
                            </div>
                        </div>
                    </div>

                    <aside class="jdate-builder__out" aria-live="polite">
                        <div class="jdate-out">
                            <span class="jdate-out__label">پیش‌نمایش</span>
                            <output class="jdate-out__preview" data-jdate-preview></output>
                        </div>
                        <div class="jdate-out">
                            <span class="jdate-out__label">شورت‌کد (مستقل، همه‌ی تنظیمات داخلش است)</span>
                            <div class="jdate-copy">
                                <input class="jdate-input jdate-copy__field" type="text" readonly dir="ltr" data-jdate-code>
                                <button class="button" type="button" data-jdate-copy>کپی</button>
                            </div>
                        </div>
                        <div class="jdate-out jdate-out--save">
                            <span class="jdate-out__label">ذخیره با نام (برای تغییر یک‌جا، اثر همه‌جا)</span>
                            <div class="jdate-copy">
                                <input class="jdate-input" type="text" name="name" value="<?php echo esc_attr( $edit_name ); ?>" dir="ltr" maxlength="40" placeholder="price-update" data-jdate-name <?php echo $editing ? 'readonly' : ''; ?>>
                            </div>
                            <input class="jdate-input" type="text" name="label" value="<?php echo esc_attr( (string) $cfg['label'] ); ?>" maxlength="80" placeholder="توضیح (اختیاری): مثلاً تاریخ بروزرسانی قیمت‌ها">
                            <div class="jdate-copy">
                                <input class="jdate-input jdate-copy__field" type="text" readonly dir="ltr" data-jdate-named>
                                <button class="button" type="button" data-jdate-copy-named>کپی</button>
                            </div>
                            <p class="description">شورت‌کد نام‌دار بعد از ذخیره کار می‌کند.</p>
                            <p>
                                <button class="button button-primary" type="submit"><?php echo $editing ? 'ذخیره‌ی تغییرات' : 'ذخیره با نام'; ?></button>
                                <?php if ( $editing ) : ?>
                                    <a class="button" href="<?php echo esc_url( self::url() ); ?>">تاریخ جدید</a>
                                <?php endif; ?>
                            </p>
                        </div>
                    </aside>
                </form>
            </section>

            <section class="jdate-card">
                <h2 class="jdate-card__title">تاریخ‌های ذخیره‌شده</h2>
                <?php if ( ! $items ) : ?>
                    <p class="description">هنوز تاریخی ذخیره نشده است.</p>
                <?php else : ?>
                    <table class="widefat striped jdate-table">
                        <thead><tr><th>نام و شورت‌کد</th><th>منبع</th><th>نمایش فعلی</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ( $items as $name => $item ) : ?>
                            <?php
                            $item   = array_merge( Store::defaults(), (array) $item );
                            $source = [ 'today' => 'امروز', 'fixed' => 'ثابت: ' . $item['date'], 'offset' => 'امروز ' . sprintf( '%+d', (int) $item['offset'] ) . ' روز' ][ $item['source'] ] ?? '';
                            ?>
                            <tr>
                                <td>
                                    <code dir="ltr">[jdate name="<?php echo esc_html( (string) $name ); ?>"]</code>
                                    <?php if ( $item['label'] !== '' ) : ?><br><small><?php echo esc_html( (string) $item['label'] ); ?></small><?php endif; ?>
                                </td>
                                <td><?php echo esc_html( $source ); ?></td>
                                <td><?php echo Shortcode::render_config( array_merge( $item, [ 'tag' => 'none', 'before' => '', 'after' => '' ] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside render_config(). ?></td>
                                <td class="jdate-table__actions">
                                    <a class="button" href="<?php echo esc_url( self::url( [ 'edit' => (string) $name ] ) ); ?>">ویرایش</a>
                                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('این تاریخ حذف شود؟');">
                                        <input type="hidden" name="action" value="jdate_delete_item">
                                        <input type="hidden" name="name" value="<?php echo esc_attr( (string) $name ); ?>">
                                        <?php wp_nonce_field( 'jdate_delete_item' ); ?>
                                        <button class="button button-link-delete" type="submit">حذف</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

            <section class="jdate-card">
                <h2 class="jdate-card__title">تنظیمات</h2>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <input type="hidden" name="action" value="jdate_save_settings">
                    <?php wp_nonce_field( 'jdate_save_settings' ); ?>
                    <label class="jdate-choice">
                        <input type="checkbox" name="midnight_purge" value="1" <?php checked( $settings['midnight_purge'] ); ?>>
                        <strong>پاک‌سازی کش سایت هر شب ساعت ۰۰:۰۰:۰۵</strong>
                    </label>
                    <p class="description">تاریخ «امروز» در صفحه‌های کش‌شده همان روزِ ساخت کش می‌ماند؛ این گزینه کش (WP Rocket و LiteSpeed) را هر شب پاک می‌کند تا روز عوض شود. اجرا با WP-Cron است و با اولین بازدید بعد از نیمه‌شب انجام می‌شود. تاریخ‌های ثابت نیازی به آن ندارند.</p>
                    <?php submit_button( 'ذخیره‌ی تنظیمات', 'secondary', 'submit', false ); ?>
                </form>
            </section>

            <section class="jdate-card">
                <h2 class="jdate-card__title">راهنما</h2>
                <details class="jdate-help">
                    <summary>ویژگی‌های شورت‌کد</summary>
                    <table class="widefat striped jdate-table">
                        <tbody>
                        <tr><td><code>name</code></td><td>تاریخ ذخیره‌شده (ویژگی‌های دیگر ظاهر آن را عوض می‌کنند، نه تاریخش را)</td></tr>
                        <tr><td><code>date</code></td><td>تاریخ ثابت، مثلاً <code dir="ltr">1405/07/07</code></td></tr>
                        <tr><td><code>offset</code></td><td>چند روز از امروز: <code dir="ltr">+7</code> یا <code dir="ltr">-1</code></td></tr>
                        <tr><td><code>format</code></td><td>قالب (جدول پایین)؛ پیش‌فرض <code dir="ltr">d F Y</code></td></tr>
                        <tr><td><code>digits</code></td><td><code>fa</code> (پیش‌فرض) یا <code>en</code></td></tr>
                        <tr><td><code>tag</code></td><td><code>time</code> (پیش‌فرض)، <code>span</code> یا <code>none</code> (فقط متن)</td></tr>
                        <tr><td><code>class</code></td><td>کلاس اضافه روی برچسب؛ کلاس پایه همیشه <code>jdate</code> است</td></tr>
                        <tr><td><code>before</code> / <code>after</code></td><td>متن قبل و بعد از تاریخ</td></tr>
                        </tbody>
                    </table>
                    <p class="description">در کد PHP: <code dir="ltr">echo jdate_render( [ 'offset' => '-1', 'format' => 'l j F Y' ] );</code></p>
                </details>
                <details class="jdate-help">
                    <summary>حروف قالب</summary>
                    <table class="widefat striped jdate-table">
                        <tbody>
                        <?php foreach ( Calendar::TOKENS as $letter => $meaning ) : ?>
                            <tr><td><code dir="ltr"><?php echo esc_html( $letter ); ?></code></td><td><?php echo esc_html( $meaning ); ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p class="description">هر نویسه‌ی دیگر همان‌طور که نوشته شده چاپ می‌شود. برای چاپ یک حرف قالب به‌صورت متن، قبلش <code dir="ltr">\</code> بگذارید.</p>
                </details>
            </section>
        </div>
        <?php
    }
}
