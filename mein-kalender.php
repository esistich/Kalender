<?php
/*
Plugin Name: Mein Kalender
Description: Einfacher Kalender mit Serienterminen, Farbkategorien und Legende
Version: 1.3
Author: Timm Sander
Author URI: https://timm-sander.net
Text Domain: mk-textdomain
*/

defined('ABSPATH') or die('Kein Zugriff erlaubt');
/**
 * Defines a constant `MK_PLUGIN_PATH` that stores the absolute file system
 * path to the directory of the defined plugin.
 *
 * This constant uses the `plugin_dir_path()` function to determine the directory
 * path of the file where this code is executed. It can be utilized in the plugin
 * for referencing files and directories relative to the plugin's root folder.
 *
 * @see plugin_dir_path() Retrieves the file system directory path for a plugin.
 */
define("MK_PLUGIN_PATH", plugin_dir_path(__FILE__));

// Konstanten
/**
 * Holds the post type identifier for 'mk_event'.
 *
 * This constant is used to define and reference the custom post type for events
 * throughout the application to maintain consistency and prevent hardcoding.
 *
 * @var string
 */
const MK_EVENT_POST_TYPE = 'mk_event';
/**
 * Text domain used for localization and internationalization.
 *
 * This constant is specified to uniquely identify all strings that need to be translated
 * within the application or theme. It is utilized by localization functions, such as
 * __(), _e(), and others, to load and reference translations specific to the defined
 * text domain.
 */
const MK_TEXT_DOMAIN = 'mk-textdomain';
/**
 * An array containing the default list of supported WordPress features
 * for a custom post type or similar entities. These features indicate
 * which built-in capabilities are enabled for the entity.
 *
 * - `title`: Enables the title field for editing.
 * - `editor`: Enables the content editor for the entity.
 */
const MK_EVENT_SUPPORTS = ['title', 'editor'];
/**
 * The slug identifier for the "Mein Kalender" admin menu in the WordPress admin panel.
 *
 * This constant is used to uniquely identify the menu associated with the
 * "Mein Kalender" plugin within the WordPress admin dashboard.
 *
 * @var string
 */
const MK_MENU_SLUG = 'mein-kalender-admin';
/**
 * A constant used to define the settings slug for the application.
 *
 * This slug serves as a unique identifier for the application settings,
 * typically used in URLs, database keys, or user interface references.
 * It ensures consistency when accessing or storing settings related to
 * the "Mein Kalender" feature.
 */
const MK_SETTINGS_SLUG = 'mein-kalender-settings';
/**
 * Constant representing the required capability level for managing options in WordPress.
 *
 * This constant is used to store the value of the WordPress capability 'manage_options'.
 * It is typically used to determine whether a user has the appropriate permissions
 * to access or modify certain administrative settings or perform specific actions
 * restricted to site administrators.
 *
 * 'manage_options' is a built-in WordPress capability that is commonly assigned to
 * administrators by default. Usage of this constant in specific permission checks
 * ensures consistent and maintainable code.
 */
const MK_CAPABILITY = 'manage_options';

// Include-Dateien laden
require_once MK_PLUGIN_PATH . 'includes/shortcode.php';
require_once MK_PLUGIN_PATH . 'includes/updater.php';
if (is_admin()) {
    require_once MK_PLUGIN_PATH . 'includes/admin.php';
}

// Hält den Zustand, ob der Shortcode auf der Seite verwendet wurde.
global $mk_shortcode_used;
/**
 * Indicates whether a specific shortcode has been used in the content.
 *
 * This variable is typically utilized to track the presence of a shortcode
 * within the processed content or during the rendering of dynamic elements
 * within a theme or plugin.
 *
 * @var bool $mk_shortcode_used True if the shortcode is used, false otherwise.
 */
$mk_shortcode_used = false;

// Wir haken uns früher ein, um den Shortcode zu registrieren.
add_action('init', 'mk_register_all_shortcodes');
/**
 * Registers all shortcodes for Mein Kalender.
 *
 * @return void
 */
function mk_register_all_shortcodes() {
    add_shortcode('mein_kalender', 'mk_render_calendar_shortcode_wrapper');
    add_shortcode('mk_legende', 'mk_get_category_legend');
}

// Eine Wrapper-Funktion für den Shortcode, die das Laden der Skripte anstößt.
/**
 * Wrapper function for rendering the calendar shortcode.
 *
 * @param array $atts Shortcode attributes passed to the calendar rendering function.
 * @return string Rendered HTML content for the calendar shortcode.
 */
function mk_render_calendar_shortcode_wrapper($atts) {
    global $mk_shortcode_used;
    $mk_shortcode_used = true; // Signalisiert, dass die Skripte geladen werden müssen.

    // Die eigentliche Shortcode-Funktion aufrufen.
    return mk_render_event_list_shortcode($atts);
}

/**
 * Registers a custom post type for events.
 *
 * @return void
 */
function mk_register_event_post_type() {
    $labels = [
        'name'          => __('Termine', MK_TEXT_DOMAIN),
        'singular_name' => __('Termin', MK_TEXT_DOMAIN),
    ];

    $args = [
        'labels'       => $labels,
        'public'       => true,
        'has_archive'  => true,
        'supports'     => MK_EVENT_SUPPORTS,
        'show_in_rest' => true,
        'rewrite'      => [
            'slug' => 'termine',
            'with_front' => false
        ],
    ];

    register_post_type(MK_EVENT_POST_TYPE, $args);
}
add_action('init', 'mk_register_event_post_type');

/**
 * Registers a custom taxonomy 'mk_category' for custom post type 'mk_event'.
 *
 * @return void
 */
function mk_register_event_taxonomy() {
    register_taxonomy('mk_category', 'mk_event', [
        'label' => __('Kalender-Kategorien', MK_TEXT_DOMAIN),
        'hierarchical' => true,
        'show_ui' => true,
        'show_in_rest' => true,
    ]);
}
add_action('init', 'mk_register_event_taxonomy');

/**
 * Registriert den REST-API-Endpunkt, um Termine für FullCalendar bereitzustellen.
 */
add_action('rest_api_init', function() {
    register_rest_route('mk/v1', '/events', [
        'methods'             => 'GET',
        'callback'            => 'mk_get_events',
        'permission_callback' => '__return_true',
    ]);
});

/**
 * Retrieves a list of events with their relevant details.
 *
 * This function fetches all published posts of type 'mk_event', gathers
 * their metadata such as start time, end time, category color, and creates
 * an array of event information.
 *
 * @return array An array of events, where each event includes:
 *               - 'title' (string): The title of the event.
 *               - 'start' (string): The start time of the event.
 *               - 'end' (string|null): The end time of the event, or null if not set.
 *               - 'backgroundColor' (string): The background color assigned to the event.
 *               - 'borderColor' (string): The border color assigned to the event.
 *               - 'url' (string): The permalink to the event.
 */
function mk_get_events() {
    $posts = get_posts([
        'post_type'   => 'mk_event',
        'numberposts' => -1,
        'post_status' => 'publish',
    ]);
    $events = [];

    foreach ($posts as $post) {
        $start = get_post_meta($post->ID, 'mk_start', true);
        $end = get_post_meta($post->ID, 'mk_end', true);
        $terms = wp_get_post_terms($post->ID, 'mk_category');
        $color = get_option('mk_default_color', '#3788d8');

        if (!empty($terms) && !is_wp_error($terms)) {
            $term_color = get_term_meta($terms[0]->term_id, 'mk_color', true);
            if ($term_color) {
                $color = $term_color;
            }
        }

        $events[] = [
            'title' => $post->post_title,
            'start' => $start,
            'end' => $end,
            'backgroundColor' => $color,
            'borderColor' => $color,
            'url' => get_permalink($post->ID)
        ];
    }

    return $events;
}
/**
 * Generiert dynamisches CSS basierend auf den Plugin-Einstellungen, um das Aussehen des FullCalendar anzupassen.
 * Diese Funktion liest die in den WordPress-Einstellungen gespeicherten Farbwerte aus und erstellt daraus
 * CSS-Variablen sowie die dazugehörigen Regeln für die verschiedenen Kalender-Elemente.
 *
 * @return string Das generierte CSS.
 */
function mk_generate_calendar_styles() {
    $header_bg = get_option('mk_style_header_bg', '#f2f2f2');
    $header_text = get_option('mk_style_header_text_color', '#333333');
    $border_color = get_option('mk_style_border_color', '#dddddd');
    $today_bg = get_option('mk_style_today_bg', '#fcf8e3');
    $button_bg = get_option('mk_style_button_bg_color', '#007bff');
    $button_text = get_option('mk_style_button_text_color', '#ffffff');
    $button_active_bg = get_option('mk_style_button_active_bg_color', '#0056b3');
    $button_active_text = get_option('mk_style_button_active_text_color', '#ffffff');
    $event_text = get_option('mk_style_event_text_color', '#ffffff');
    $font_family = get_option('mk_style_font_family', 'system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif');

    $css = "
        :root {
            --fc-border-color: " . esc_attr($border_color) . ";
            --mk-header-bg: " . esc_attr($header_bg) . ";
            --mk-header-text: " . esc_attr($header_text) . ";
            --mk-today-bg: " . esc_attr($today_bg) . ";
            --mk-button-bg: " . esc_attr($button_bg) . ";
            --mk-button-text: " . esc_attr($button_text) . ";
            --mk-button-active-bg: " . esc_attr($button_active_bg) . ";
            --mk-button-active-text: " . esc_attr($button_active_text) . ";
            --mk-event-text: " . esc_attr($event_text) . ";
            --mk-font-family: " . esc_attr($font_family) . ";
        }
        .fc {
            font-family: var(--mk-font-family);
        }
        .fc .fc-toolbar {
            background-color: var(--mk-header-bg);
            color: var(--mk-header-text);
            padding: 1em;
            border-bottom: 1px solid var(--fc-border-color);
        }
        .fc .fc-toolbar h2 {
            color: var(--mk-header-text);
        }
        .fc .fc-daygrid-day.fc-day-today {
            background-color: var(--mk-today-bg);
        }
        .fc .fc-button-primary {
            background-color: var(--mk-button-bg) !important;
            border-color: var(--mk-button-bg) !important;
            color: var(--mk-button-text) !important;
        }
        .fc .fc-button-primary:hover {
            background-color: var(--mk-button-active-bg) !important;
            border-color: var(--mk-button-active-bg) !important;
        }
        .fc .fc-button-primary:not(:disabled).fc-button-active,
        .fc .fc-button-primary:not(:disabled):active {
            background-color: var(--mk-button-active-bg) !important;
            border-color: var(--mk-button-active-bg) !important;
            color: var(--mk-button-active-text) !important;
        }
        .fc-event-main {
            color: var(--mk-event-text) !important;
            display: flex;
            align-items: center;
            width: 100%;
        }
        .fc-event-inner-content {
            flex-grow: 1;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            text-align: center;
        }
        .fc-event-arrow {
            font-weight: bold;
        }
        .fc-event-arrow-start {
            padding-right: 5px;
        }
        .fc-event-arrow-end {
            padding-left: 5px;
        }
    ";
    return $css;
}

/**
 * Enqueues necessary styles and scripts for the calendar functionality if the appropriate shortcode has been used.
 * The method ensures that assets are registered and loaded with correct dependencies, including locale-specific scripts and data localization.
 *
 * @return void
 */
function mk_calendar_enqueue_assets() {
    global $mk_shortcode_used;

    // Wir prüfen unsere globale Variable. Wenn sie 'true' ist, laden wir die Skripte.
    // Wir haken uns in 'wp_footer', um sicherzugehen, dass die Shortcode-Funktion bereits lief.
    if ($mk_shortcode_used) {
        // --- START DER AKTUALISIERTEN LOGIK ---

        // 1. Die gewünschte Sprache hier definieren
        $locale_code = 'de'; // Ändern Sie dies zu 'de', 'fr', etc. bei Bedarf.

        // Die originalen CSS-Dateien für Bootstrap und FullCalendar wurden entfernt,
        // um ein komplett eigenes Styling zu ermöglichen.
        // Binden Sie hier Ihre eigene CSS-Datei für das Kalender-Styling ein.
        wp_enqueue_style('mk-custom-calendar-style', plugin_dir_url(__FILE__) . 'assets/custom-calendar.css', [], '1.0');

        // Dynamisches CSS für den Kalender generieren und einbinden
        $dynamic_css = mk_generate_calendar_styles();
        wp_add_inline_style('mk-custom-calendar-style', $dynamic_css);

        // Bootstrap JS Bundle (inkl. Popper.js)
        wp_register_script('bootstrap-js', plugin_dir_url(__FILE__) . 'assets/bootstrap/js/bootstrap.bundle.min.js', [], '5.3', true);

        // FullCalendar JS mit Abhängigkeit zu Bootstrap
        wp_register_script('fullcalendar-js', plugin_dir_url(__FILE__) . 'assets/fullcalendar/index.global.min.js', ['bootstrap-js'], '6.1.8', true);

        // Die Sprachdatei für die oben definierte Sprache registrieren.
        // Wichtig: Hängt von 'fullcalendar-js' ab.
        $locale_handle = 'fullcalendar-locale-' . $locale_code;
        wp_register_script($locale_handle, plugin_dir_url(__FILE__) . 'assets/fullcalendar/locales/' . $locale_code . '.global.min.js', ['fullcalendar-js'], '6.1.8', true);

        // Initialisierungs-Skript für FullCalendar.
        // Wichtig: Hängt jetzt von der Sprachdatei ab, nicht mehr nur von 'fullcalendar-js'.
        wp_register_script('mk-calendar-init', plugin_dir_url(__FILE__) . 'assets/calendar_initialization.js', [$locale_handle], '1.3', true);

        // Daten an das Initialisierungs-Skript übergeben (REST-URL und Sprache)
        wp_localize_script('mk-calendar-init', 'mkCalendarData', [
            'restUrl' => esc_url_raw(rest_url('mk/v1/events')),
            'locale'  => $locale_code,
        ]);

        // Alle registrierten Skripte in die Warteschlange stellen.
        // WordPress sorgt dank der Abhängigkeiten für die korrekte Reihenfolge.
        wp_enqueue_script('bootstrap-js');
        wp_enqueue_script('fullcalendar-js');
        wp_enqueue_script($locale_handle); // Sprachdatei laden
        wp_enqueue_script('mk-calendar-init');

        // --- ENDE DER AKTUALISIERTEN LOGIK ---
    }
}
add_action('wp_footer', 'mk_calendar_enqueue_assets');


/**
 * Retrieves the category legend as an HTML string for the 'mk_category' taxonomy.
 *
 * This method generates a styled legend that displays the list of categories
 * along with their associated colors, as defined in the 'mk_category' taxonomy.
 * Each category is represented with a color indicator and its respective name.
 *
 * @return string HTML formatted category legend with styles and category details.
 */
function mk_get_category_legend() {
    $terms = get_terms(['taxonomy' => 'mk_category', 'hide_empty' => false]);
    $output = '<div class="mk-legend"><h3>' . esc_html__('Legende', MK_TEXT_DOMAIN) . '</h3><ul>';

    foreach ($terms as $term) {
        $color = get_term_meta($term->term_id, 'mk_color', true) ?: '#cccccc';
        $output .= '<li style="list-style: none; margin-bottom: 5px;">
            <span style="display:inline-block; width:15px; height:15px; background:' . esc_attr($color) . '; margin-right:8px; border-radius: 50%;"></span>' .
            esc_html($term->name) .
            '</li>';
    }

    $output .= '</ul></div>';
    return $output;
}

// Initialisiert den Updater.
// BITTE ERSETZEN: 'IHR_GITHUB_USERNAME' und 'IHR_REPOSITORY_NAME' mit den korrekten Werten.
if (is_admin()) {
    new MeinKalender_Updater(__FILE__, 'IHR_GITHUB_USERNAME', 'IHR_REPOSITORY_NAME');
}