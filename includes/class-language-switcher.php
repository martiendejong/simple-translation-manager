<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// SPDX-FileCopyrightText: 2026 Martien de Jong
// Source-Id: stm.language-switcher

/**
 * Language Switcher
 *
 * Widget, shortcode, template function, and auto-inject for language switching.
 * Style and position are configurable site-wide via Settings, and per-instance
 * via widget/shortcode attributes.
 *
 * @package SimpleTranslationManager
 */

namespace STM;

if (!defined('ABSPATH')) exit;

class LanguageSwitcher extends \WP_Widget {

    public static function init() {
        add_action('widgets_init', function() {
            register_widget('STM\LanguageSwitcher');
        });

        add_shortcode('stm_language_switcher', [__CLASS__, 'shortcode']);

        // Enqueue frontend CSS on every page load
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_styles']);

        add_filter('the_content', [__CLASS__, 'auto_inject'], 20);
        add_filter('the_excerpt', [__CLASS__, 'auto_inject'], 20);
    }

    // -------------------------------------------------------------------------
    // Widget
    // -------------------------------------------------------------------------

    public function __construct() {
        parent::__construct(
            'stm_language_switcher',
            'Language Switcher',
            ['description' => 'Display language switcher for multilingual content']
        );
    }

    public function widget($args, $instance) {
        // before_widget/after_widget are built by the active theme's register_sidebar() call, not
        // user input; WP_Widget's own contract is that widgets echo them verbatim (every core widget
        // does the same).
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- before_widget is the theme's own register_sidebar() markup; WP_Widget's contract is to echo it verbatim
        echo $args['before_widget'];

        if (!empty($instance['title'])) {
            // before_title/after_title are theme-supplied wrapper markup (same as before_widget
            // above); the title itself is wp_kses_post()'d since the widget_title filter is commonly
            // used by themes/plugins to add inline markup (icons, spans) to the heading.
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- before_title/after_title are the theme's own register_sidebar() markup; the title itself goes through wp_kses_post()
            echo $args['before_title'] . wp_kses_post(apply_filters('widget_title', $instance['title'])) . $args['after_title'];
        }

        self::render([
            'style'      => $instance['style']      ?? Settings::get_switcher_style(),
            'show_flags' => isset($instance['show_flags']) ? (bool) $instance['show_flags'] : Settings::switcher_show_flags(),
            'show_names' => isset($instance['show_names']) ? (bool) $instance['show_names'] : Settings::switcher_show_names(),
        ]);

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme-supplied wrapper markup, see above.
        echo $args['after_widget'];
    }

    public function form($instance) {
        $title      = $instance['title']      ?? '';
        $style      = $instance['style']      ?? Settings::get_switcher_style();
        $show_flags = isset($instance['show_flags']) ? (bool) $instance['show_flags'] : Settings::switcher_show_flags();
        $show_names = isset($instance['show_names']) ? (bool) $instance['show_names'] : Settings::switcher_show_names();
        ?>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('title')); ?>">Title:</label>
            <input class="widefat" id="<?php echo esc_attr($this->get_field_id('title')); ?>"
                   name="<?php echo esc_attr($this->get_field_name('title')); ?>" type="text"
                   value="<?php echo esc_attr($title); ?>">
        </p>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('style')); ?>">Style:</label>
            <select class="widefat" id="<?php echo esc_attr($this->get_field_id('style')); ?>"
                    name="<?php echo esc_attr($this->get_field_name('style')); ?>">
                <option value="list"     <?php selected($style, 'list');     ?>>List</option>
                <option value="dropdown" <?php selected($style, 'dropdown'); ?>>Dropdown</option>
                <option value="buttons"  <?php selected($style, 'buttons');  ?>>Buttons</option>
                <option value="flags"    <?php selected($style, 'flags');    ?>>Flags only</option>
            </select>
        </p>
        <p>
            <label>
                <input type="checkbox" name="<?php echo esc_attr($this->get_field_name('show_flags')); ?>"
                       value="1" <?php checked($show_flags); ?>>
                Show flag emoji
            </label>
        </p>
        <p>
            <label>
                <input type="checkbox" name="<?php echo esc_attr($this->get_field_name('show_names')); ?>"
                       value="1" <?php checked($show_names); ?>>
                Show language name
            </label>
        </p>
        <?php
    }

    public function update($new_instance, $old_instance) {
        return [
            'title'      => sanitize_text_field($new_instance['title'] ?? ''),
            'style'      => sanitize_text_field($new_instance['style'] ?? 'list'),
            'show_flags' => !empty($new_instance['show_flags']),
            'show_names' => !empty($new_instance['show_names']),
        ];
    }

    // -------------------------------------------------------------------------
    // Shortcode
    // -------------------------------------------------------------------------

    public static function shortcode($atts) {
        $atts = shortcode_atts([
            'style'      => Settings::get_switcher_style(),
            'show_flags' => Settings::switcher_show_flags() ? '1' : '0',
            'show_names' => Settings::switcher_show_names() ? '1' : '0',
        ], $atts);

        ob_start();
        self::render([
            'style'      => $atts['style'],
            'show_flags' => (bool) $atts['show_flags'],
            'show_names' => (bool) $atts['show_names'],
        ]);
        return ob_get_clean();
    }

    // -------------------------------------------------------------------------
    // Auto-inject
    // -------------------------------------------------------------------------

    public static function auto_inject($content) {
        if (!is_singular()) {
            return $content;
        }

        // Skip the_content injection when it fires inside wp_trim_excerpt —
        // get_the_excerpt is in the filter stack at that point. The the_excerpt
        // filter runs after HTML-stripping and handles the injection cleanly.
        if (current_filter() === 'the_content' && doing_filter('get_the_excerpt')) {
            return $content;
        }

        $position = Settings::get_switcher_position();
        if ($position === 'none') {
            return $content;
        }

        ob_start();
        self::render();
        $switcher = '<div class="stm-auto-inject">' . ob_get_clean() . '</div>';

        if ($position === 'before_content') {
            return $switcher . $content;
        }
        if ($position === 'after_content') {
            return $content . $switcher;
        }
        // both
        return $switcher . $content . $switcher;
    }

    // -------------------------------------------------------------------------
    // Render
    // -------------------------------------------------------------------------

    /**
     * Render the switcher.
     *
     * @param array $args {
     *   style:      'list'|'dropdown'|'buttons'|'flags'
     *   show_flags: bool
     *   show_names: bool
     * }
     */
    public static function render($args = []) {
        wp_enqueue_style('stm-frontend');

        $style      = $args['style']      ?? Settings::get_switcher_style();
        $show_flags = $args['show_flags'] ?? Settings::switcher_show_flags();
        $show_names = $args['show_names'] ?? Settings::switcher_show_names();

        $languages   = Database::get_languages();
        $current     = Frontend::get_current_language();
        $current_url = self::get_current_url();

        if (count($languages) <= 1) {
            return;
        }

        switch ($style) {
            case 'dropdown':
                self::render_dropdown($languages, $current, $current_url, $show_flags, $show_names);
                break;
            case 'buttons':
                self::render_buttons($languages, $current, $current_url, $show_flags, $show_names);
                break;
            case 'flags':
                self::render_flags($languages, $current, $current_url);
                break;
            default:
                self::render_list($languages, $current, $current_url, $show_flags, $show_names);
                break;
        }
    }

    private static function render_list($languages, $current, $current_url, $show_flags, $show_names) {
        echo '<ul class="stm-language-switcher stm-style-list">';
        foreach ($languages as $lang) {
            $url   = self::get_language_url($lang->code, $current_url);
            $label = self::label($lang, $show_flags, $show_names);
            printf(
                '<li class="%s"><a href="%s">%s</a></li>',
                esc_attr($lang->code === $current ? 'current' : ''),
                esc_url($url),
                esc_html(html_entity_decode($label, ENT_QUOTES | ENT_HTML5))
            );
        }
        echo '</ul>';
    }

    private static function render_dropdown($languages, $current, $current_url, $show_flags, $show_names) {
        echo '<div class="stm-language-switcher stm-style-dropdown">';
        echo '<select onchange="window.location.href=this.value">';
        foreach ($languages as $lang) {
            $url   = self::get_language_url($lang->code, $current_url);
            $label = self::label($lang, $show_flags, $show_names);
            printf(
                '<option value="%s"%s>%s</option>',
                esc_attr($url),
                esc_attr($lang->code === $current ? ' selected' : ''),
                esc_html(html_entity_decode($label, ENT_QUOTES | ENT_HTML5))
            );
        }
        echo '</select>';
        echo '</div>';
    }

    private static function render_buttons($languages, $current, $current_url, $show_flags, $show_names) {
        echo '<div class="stm-language-switcher stm-style-buttons">';
        foreach ($languages as $lang) {
            $url   = self::get_language_url($lang->code, $current_url);
            $label = self::label($lang, $show_flags, $show_names);
            printf(
                '<a href="%s" class="stm-lang-btn%s" lang="%s">%s</a>',
                esc_url($url),
                esc_attr($lang->code === $current ? ' current' : ''),
                esc_attr($lang->code),
                esc_html(html_entity_decode($label, ENT_QUOTES | ENT_HTML5))
            );
        }
        echo '</div>';
    }

    private static function render_flags($languages, $current, $current_url) {
        echo '<div class="stm-language-switcher stm-style-flags">';
        foreach ($languages as $lang) {
            $url = self::get_language_url($lang->code, $current_url);
            printf(
                '<a href="%s" class="%s" title="%s">%s</a>',
                esc_url($url),
                esc_attr($lang->code === $current ? 'current' : ''),
                esc_attr($lang->name),
                esc_html($lang->flag_emoji)
            );
        }
        echo '</div>';
    }

    /**
     * Build the display label for a language, respecting show_flags / show_names.
     * Always returns at least the language code as a fallback.
     */
    private static function label($lang, $show_flags, $show_names) {
        $parts = [];
        if ($show_flags && !empty($lang->flag_emoji)) {
            $parts[] = esc_html($lang->flag_emoji);
        }
        if ($show_names) {
            $parts[] = esc_html($lang->native_name ?: $lang->name);
        }
        return $parts ? implode(' ', $parts) : esc_html(strtoupper($lang->code));
    }

    // -------------------------------------------------------------------------
    // URL helpers
    // -------------------------------------------------------------------------

    private static function get_current_url() {
        $protocol = is_ssl() ? 'https://' : 'http://';
        $uri      = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) );

        // Strip ?lang= parameter
        $uri = preg_replace('/([?&])lang=[^&]*(&|$)/', '$1', $uri);
        $uri = rtrim($uri, '?&');

        // Strip existing language prefix (/en/, /nl/, etc.) when URL routing is on
        if (Settings::is_url_routing_enabled()) {
            $uri = preg_replace('#^/[a-z]{2,3}(/|$)#', '/', $uri);
        }

        return $protocol . sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ?? '' ) ) . $uri;
    }

    private static function get_language_url($lang_code, $base_url) {
        if (Settings::is_url_routing_enabled()) {
            // Op een enkel bericht/pagina: bouw de URL van het bericht zelf (met
            // vertaalde slug), zoals ook hreflang doet. Uit de huidige URL afleiden
            // geeft een dode of omgeleide link zodra de slug per taal verschilt
            // (bv. /algemene-voorwaarden/ <-> /en/terms-and-conditions/).
            $post = is_singular() ? get_queried_object() : null;
            if ($post instanceof \WP_Post) {
                $query     = wp_parse_url($base_url, PHP_URL_QUERY);
                $query     = $query ? '?' . $query : '';
                $permalink = Frontend::get_base_permalink($post);
                if ($lang_code === Settings::get_default_language()) {
                    $sep = $query !== '' ? '&' : '?';
                    return $permalink . $query . $sep . 'lang=' . rawurlencode($lang_code);
                }
                return Frontend::localize_permalink($permalink, $post, $lang_code) . $query;
            }

            // De default-taal heeft géén taal-prefix: de rewrite-regels worden
            // alleen voor niet-default talen gegenereerd (stm_rewrite_rules_array
            // slaat de default over), dus een /nl/-link zou op WordPress'
            // 404-gok-redirect stranden. Een KALE link is echter ook niet
            // genoeg meer: de voorkeur-redirect (Frontend::
            // maybe_redirect_to_preferred_language) zou die meteen terug naar
            // de cookie-taal sturen. ?lang= maakt de keuze expliciet — de
            // server onthoudt hem en redirect door naar de kale canonieke URL.
            if ($lang_code === Settings::get_default_language()) {
                $sep = strpos($base_url, '?') !== false ? '&' : '?';
                return $base_url . $sep . 'lang=' . rawurlencode($lang_code);
            }

            // Parse the base URL and prepend /lang_code/
            $parsed = wp_parse_url($base_url);
            $path   = ltrim($parsed['path'] ?? '/', '/');
            $query  = isset($parsed['query']) ? '?' . $parsed['query'] : '';
            return $parsed['scheme'] . '://' . $parsed['host'] . '/' . $lang_code . '/' . $path . $query;
        }

        // Query-param mode
        $sep = strpos($base_url, '?') !== false ? '&' : '?';
        return $base_url . $sep . 'lang=' . rawurlencode($lang_code);
    }

    // -------------------------------------------------------------------------
    // Assets
    // -------------------------------------------------------------------------

    /**
     * Only registers the switcher stylesheet. render() enqueues it, so pages that do not show a
     * language switcher do not load it.
     */
    public static function enqueue_styles() {
        wp_register_style(
            'stm-frontend',
            STM_PLUGIN_URL . 'assets/frontend.css',
            [],
            STM_VERSION
        );
    }
}

/**
 * Template helper — keeps backwards compatibility with functions.php
 */
function stm_language_switcher($args = []) {
    \STM\LanguageSwitcher::render(is_array($args) ? $args : ['style' => $args]);
}
