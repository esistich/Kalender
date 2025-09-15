<?php

defined('ABSPATH') or die('Kein Zugriff erlaubt');

// 3. Farbfeld für Kategorien
/**
 * Adds a color picker field to the "Add New Category" form.
 *
 * @return void
 */
function mk_add_category_color_field_on_add_form() {
    echo '<div class="form-field">
        <label for="mk_color">' . esc_html__('Farbe', 'mk-textdomain') . '</label>
        <input type="color" name="mk_color" id="mk_color" value="#3788d8">
        <p>' . esc_html__('Wählen Sie eine Farbe für diese Kategorie.', 'mk-textdomain') . '</p>
    </div>';
}
add_action('mk_category_add_form_fields', 'mk_add_category_color_field_on_add_form');

/**
 * Adds a color picker field to the term edit form for setting a category color.
 *
 * @param WP_Term $term The term object being edited.
 * @return void
 */
function mk_add_category_color_field($term) {
    $color = get_term_meta($term->term_id, 'mk_color', true);
    echo '<tr class="form-field">
        <th><label for="mk_color">' . esc_html__('Farbe', 'mk-textdomain') . '</label></th>
        <td><input type="color" name="mk_color" value="' . esc_attr($color) . '"></td>
    </tr>';
}
add_action('mk_category_edit_form_fields', 'mk_add_category_color_field');

/**
 * Saves the color associated with a taxonomy term.
 *
 * @param int $term_id The ID of the term for which the color is being saved.
 * @return void
 */
function mk_save_category_color($term_id) {
    if (isset($_POST['mk_color'])) {
        update_term_meta($term_id, 'mk_color', sanitize_hex_color($_POST['mk_color']));
    }
}
add_action('create_mk_category', 'mk_save_category_color');
add_action('edited_mk_category', 'mk_save_category_color');

// 4. Metaboxen für Termindetails und Wiederholung
/**
 * Adds meta boxes to the 'mk_event' post type for managing event details and recurrence settings.
 *
 * @return void
 */
function mk_add_meta_boxes() {
    add_meta_box(
        'mk_event_details_box',
        __('Termindetails', 'mk-textdomain'),
        'mk_event_details_callback',
        'mk_event',
        'side',
        'high'
    );
    add_meta_box(
        'mk_recurrence_box',
        __('Wiederholung', 'mk-textdomain'),
        'mk_recurrence_callback',
        'mk_event',
        'side'
    );
}



add_action('add_meta_boxes', 'mk_add_meta_boxes');

/**
 * Displays the meta box for event details, allowing users to input the start and end times.
 *
 * @param WP_Post $post The current post object for which the meta box is displayed.
 * @return void
 */
function mk_event_details_callback($post) {
    wp_nonce_field('mk_event_details_save', 'mk_event_details_nonce');
    $start = get_post_meta($post->ID, 'mk_start', true);
    $end   = get_post_meta($post->ID, 'mk_end', true);

    echo '<p><label for="mk_start"><strong>' . esc_html__('Startzeitpunkt', 'mk-textdomain') . '</strong></label>
        <input type="datetime-local" id="mk_start" name="mk_start" value="' . esc_attr($start) . '" style="width: 100%;"></p>';
    echo '<p><label for="mk_end"><strong>' . esc_html__('Endzeitpunkt', 'mk-textdomain') . '</strong></label>
        <input type="datetime-local" id="mk_end" name="mk_end" value="' . esc_attr($end) . '" style="width: 100%;"></p>';
}

/**
 * Generates a recurrence dropdown menu for a post edit screen with options for daily, weekly, or monthly recurrence.
 *
 * @param WP_Post $post The current post object being edited.
 * @return void
 */
function mk_recurrence_callback($post) {
    $value = get_post_meta($post->ID, 'mk_recurrence', true);
    wp_nonce_field('mk_recurrence_save', 'mk_recurrence_nonce');
    echo '<select name="mk_recurrence" style="width:100%;">
            <option value="">' . esc_html__('Keine', 'mk-textdomain') . '</option>
            <option value="daily" '.selected($value, 'daily', false).'>' . esc_html__('Täglich', 'mk-textdomain') . '</option>
            <option value="weekly" '.selected($value, 'weekly', false).'>' . esc_html__('Wöchentlich', 'mk-textdomain') . '</option>
            <option value="monthly" '.selected($value, 'monthly', false).'>' . esc_html__('Monatlich', 'mk-textdomain') . '</option>
          </select>';
}

/**
 * Handles the saving of meta data for custom post type 'mk_event', including event details
 * and recurrence settings. Additionally, generates repeated event posts based on recurrence rules.
 *
 * @param int $post_id The ID of the post being saved.
 * @return void
 */
function mk_save_event_meta($post_id) {
    if (get_post_type($post_id) !== 'mk_event' || !current_user_can('edit_post', $post_id)) return;
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;

    // Termindetails speichern
    if (isset($_POST['mk_event_details_nonce']) && wp_verify_nonce($_POST['mk_event_details_nonce'], 'mk_event_details_save')) {
        update_post_meta($post_id, 'mk_start', sanitize_text_field($_POST['mk_start']));
        update_post_meta($post_id, 'mk_end', sanitize_text_field($_POST['mk_end']));
    }

    // Wiederholung speichern
    if (isset($_POST['mk_recurrence_nonce']) && wp_verify_nonce($_POST['mk_recurrence_nonce'], 'mk_recurrence_save')) {
        update_post_meta($post_id, 'mk_recurrence', sanitize_text_field($_POST['mk_recurrence']));
    }

    // Wiederholungen nur einmal erzeugen
    if (get_post_meta($post_id, 'mk_repeats_generated', true) || !isset($_POST['mk_recurrence'])) {
        return;
    }

    $recurrence = get_post_meta($post_id, 'mk_recurrence', true);
    $start = get_post_meta($post_id, 'mk_start', true);
    $end   = get_post_meta($post_id, 'mk_end', true);

    if ($recurrence && $start && $end) {
        try {
            $startDate = new DateTime($start);
            $endDate   = new DateTime($end);
        } catch (Exception $e) {
            return;
        }

        $max_repeats = get_option('mk_max_repeats', 10);

        for ($i = 1; $i <= $max_repeats; $i++) {
            switch ($recurrence) {
                case 'daily':
                    $startDate->modify('+1 day');
                    $endDate->modify('+1 day');
                    break;
                case 'weekly':
                    $startDate->modify('+1 week');
                    $endDate->modify('+1 week');
                    break;
                case 'monthly':
                    $startDate->modify('+1 month');
                    $endDate->modify('+1 month');
                    break;
                default:
                    break 2;
            }

            wp_insert_post([
                'post_type'    => 'mk_event',
                'post_title'   => sprintf(__('%s (Rep. %d)', 'mk-textdomain'), get_the_title($post_id), $i),
                'post_status'  => 'publish',
                'post_content' => get_post_field('post_content', $post_id),
                'meta_input'   => [
                    'mk_start'      => $startDate->format('Y-m-d\TH:i'),
                    'mk_end'        => $endDate->format('Y-m-d\TH:i'),
                    'mk_recurrence' => '',
                    'mk_parent'     => $post_id
                ]
            ]);
        }

        update_post_meta($post_id, 'mk_repeats_generated', 1);
    }
}
add_action('save_post', 'mk_save_event_meta');

/**
 * Registers the admin menu and submenu pages for the custom calendar plugin.
 *
 * Adds a top-level menu along with submenus for managing events, categories, and settings.
 *
 * @return void
 */
function mk_admin_menu() {
    add_menu_page(
        __('Mein Kalender', 'mk-textdomain'),
        __('Kalender', 'mk-textdomain'),
        'manage_options',
        'mein-kalender-admin',
        'mk_admin_page',
        'dashicons-calendar-alt',
        20
    );

    add_submenu_page(
        'mein-kalender-admin',
        __('Neuer Termin', 'mk-textdomain'),
        __('Neuer Termin', 'mk-textdomain'),
        'manage_options',
        'post-new.php?post_type=mk_event'
    );
    add_submenu_page(
        'mein-kalender-admin',
        __('Kategorien', 'mk-textdomain'),
        __('Kategorien', 'mk-textdomain'),
        'manage_options',
        'edit-tags.php?taxonomy=mk_category&post_type=mk_event'
    );
    add_submenu_page(
        'mein-kalender-admin',
        __('Einstellungen', 'mk-textdomain'),
        __('Einstellungen', 'mk-textdomain'),
        'manage_options',
        'mein-kalender-settings',
        'mk_settings_page'
    );

}
add_action('admin_menu', 'mk_admin_menu');

/**
 * Renders the administrative page for managing events.
 *
 * This method dynamically retrieves and displays a list of
 * events of the 'mk_event' post type in a table format.
 * Each row displays the event's title, start and end date,
 * category, and provides action links to edit or delete the event.
 *
 * @return void
 */
function mk_admin_page() {
    echo '<div class="wrap"><h1>' . esc_html__('Termine verwalten', 'mk-textdomain') . '</h1>';
    $events = get_posts(['post_type' => 'mk_event', 'numberposts' => -1]);

    echo '<table class="widefat"><thead><tr>
        <th>' . esc_html__('Titel', 'mk-textdomain') . '</th><th>' . esc_html__('Start', 'mk-textdomain') . '</th><th>' . esc_html__('Ende', 'mk-textdomain') . '</th><th>' . esc_html__('Kategorie', 'mk-textdomain') . '</th><th>' . esc_html__('Aktionen', 'mk-textdomain') . '</th>
    </tr></thead><tbody>';

    foreach ($events as $event) {
        $start = get_post_meta($event->ID, 'mk_start', true);
        $end = get_post_meta($event->ID, 'mk_end', true);
        $terms = wp_get_post_terms($event->ID, 'mk_category');
        $cat = !empty($terms) ? esc_html($terms[0]->name) : '-';

        echo '<tr>
            <td>' . esc_html($event->post_title) . '</td>
            <td>' . esc_html($start) . '</td>
            <td>' . esc_html($end) . '</td>
            <td>' . $cat . '</td>
            <td>
                <a href="' . get_edit_post_link($event->ID) . '">' . esc_html__('Bearbeiten', 'mk-textdomain') . '</a> |
                <a href="' . get_delete_post_link($event->ID) . '">' . esc_html__('Löschen', 'mk-textdomain') . '</a>
            </td>
        </tr>';
    }

    echo '</tbody></table></div>';
}

/**
 * Displays the settings page for the plugin, allowing users to configure calendar-related settings.
 *
 * The settings page includes a form for updating options, which utilizes WordPress functions
 * for managing settings fields and sections.
 *
 * @return void
 */
function mk_settings_page() {
    echo '<div class="wrap"><h1>' . esc_html__('Kalender-Einstellungen', 'mk-textdomain') . '</h1>';
    echo '<form method="post" action="options.php">';
    settings_fields('mk_settings_group');
    do_settings_sections('mein-kalender-settings');
    submit_button();
    echo '</form></div>';
}

/**
 * Registers settings and fields for the settings page.
 *
 * This function sets up the settings group, adds the main section for settings,
 * and registers fields for user preferences such as the default color and maximum repeat count.
 *
 * @return void
 */

function mk_register_settings() {
    register_setting('mk_settings_group', 'mk_default_color');
    register_setting('mk_settings_group', 'mk_max_repeats');
    register_setting('mk_settings_group', 'mk_style_border_color');
    register_setting('mk_settings_group', 'mk_style_today_bg');
    register_setting('mk_settings_group', 'mk_style_header_bg');
    register_setting('mk_settings_group', 'mk_style_header_text_color');
    register_setting('mk_settings_group', 'mk_style_button_bg_color');
    register_setting('mk_settings_group', 'mk_style_button_text_color');
    register_setting('mk_settings_group', 'mk_style_button_active_bg_color');
    register_setting('mk_settings_group', 'mk_style_button_active_text_color');
    register_setting('mk_settings_group', 'mk_style_event_text_color');
    register_setting('mk_settings_group', 'mk_style_font_family');
    add_settings_section('mk_main_section', __('Allgemeine Einstellungen', 'mk-textdomain'), null, 'mein-kalender-settings');
    add_settings_field('mk_default_color', __('Standardfarbe', 'mk-textdomain'), function() {
        $val = get_option('mk_default_color', '#3788d8');
        echo '<input type="color" name="mk_default_color" value="' . esc_attr($val) . '">';
    }, 'mein-kalender-settings', 'mk_main_section');
    add_settings_field('mk_max_repeats', __('Max. Wiederholungen', 'mk-textdomain'), function() {
        $val = get_option('mk_max_repeats', 10);
        echo '<input type="number" name="mk_max_repeats" value="' . esc_attr($val) . '" min="1" max="100">';
    }, 'mein-kalender-settings', 'mk_main_section');
    add_settings_section('mk_style_section', __('Design-Einstellungen', 'mk-textdomain'), function() {
        echo '<p>' . __('Passen Sie hier das Aussehen des Kalenders an.', 'mk-textdomain') . '</p>';
    }, 'mein-kalender-settings');
    add_settings_field('mk_style_header_bg', __('Hintergrund (Kopfzeile)', 'mk-textdomain'), function() {
        $val = get_option('mk_style_header_bg', '#f2f2f2');
        echo '<input type="color" name="mk_style_header_bg" value="' . esc_attr($val) . '">';
    }, 'mein-kalender-settings', 'mk_style_section');
    add_settings_field('mk_style_header_text_color', __('Schriftfarbe (Kopfzeile)', 'mk-textdomain'), function() {
        $val = get_option('mk_style_header_text_color', '#333333');
        echo '<input type="color" name="mk_style_header_text_color" value="' . esc_attr($val) . '">';
    }, 'mein-kalender-settings', 'mk_style_section');
    add_settings_field('mk_style_button_bg_color', __('Hintergrund (Buttons)', 'mk-textdomain'), function() {
        $val = get_option('mk_style_button_bg_color', '#007bff');
        echo '<input type="color" name="mk_style_button_bg_color" value="' . esc_attr($val) . '">';
    }, 'mein-kalender-settings', 'mk_style_section');
    add_settings_field('mk_style_button_text_color', __('Schriftfarbe (Buttons)', 'mk-textdomain'), function() {
        $val = get_option('mk_style_button_text_color', '#ffffff');
        echo '<input type="color" name="mk_style_button_text_color" value="' . esc_attr($val) . '">';
    }, 'mein-kalender-settings', 'mk_style_section');
    add_settings_field('mk_style_button_active_bg_color', __('Hintergrund (Aktiver Button)', 'mk-textdomain'), function() {
        $val = get_option('mk_style_button_active_bg_color', '#0056b3');
        echo '<input type="color" name="mk_style_button_active_bg_color" value="' . esc_attr($val) . '">';
    }, 'mein-kalender-settings', 'mk_style_section');
    add_settings_field('mk_style_button_active_text_color', __('Schriftfarbe (Aktiver Button)', 'mk-textdomain'), function() {
        $val = get_option('mk_style_button_active_text_color', '#ffffff');
        echo '<input type="color" name="mk_style_button_active_text_color" value="' . esc_attr($val) . '">';
    }, 'mein-kalender-settings', 'mk_style_section');
    add_settings_field('mk_style_event_text_color', __('Schriftfarbe (Termine)', 'mk-textdomain'), function() {
        $val = get_option('mk_style_event_text_color', '#ffffff');
        echo '<input type="color" name="mk_style_event_text_color" value="' . esc_attr($val) . '">';
    }, 'mein-kalender-settings', 'mk_style_section');
    add_settings_field('mk_style_font_family', __('Schriftart', 'mk-textdomain'), function() {
        $current_font = get_option('mk_style_font_family', 'system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif');
        $fonts = [
            'system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif' => 'System Standard',
            'Arial, Helvetica, sans-serif' => 'Arial',
            '"Times New Roman", Times, serif' => 'Times New Roman',
            '"Courier New", Courier, monospace' => 'Courier New',
            'Verdana, Geneva, sans-serif' => 'Verdana',
            'Georgia, serif' => 'Georgia',
        ];

        echo '<select name="mk_style_font_family">';
        foreach ($fonts as $font_stack => $font_name) {
            echo '<option value="' . esc_attr($font_stack) . '" ' . selected($current_font, $font_stack, false) . '>' . esc_html($font_name) . '</option>';
        }
        echo '</select>';
    }, 'mein-kalender-settings', 'mk_style_section');
    add_settings_field('mk_style_border_color', __('Rahmenfarbe (Kalender)', 'mk-textdomain'), function() {
        $val = get_option('mk_style_border_color', '#dddddd');
        echo '<input type="color" name="mk_style_border_color" value="' . esc_attr($val) . '">';
    }, 'mein-kalender-settings', 'mk_style_section');
    add_settings_field('mk_style_today_bg', __('Hintergrund (Heutiger Tag)', 'mk-textdomain'), function() {
        $val = get_option('mk_style_today_bg', '#fcf8e3');
        echo '<input type="color" name="mk_style_today_bg" value="' . esc_attr($val) . '">';
    }, 'mein-kalender-settings', 'mk_style_section');
}
add_action('admin_init', 'mk_register_settings');
/**
 * Enqueues admin-specific styles for the plugin.
 *
 * @param string $hook The current admin page hook suffix.
 * @return void
 */
function mk_enqueue_admin_styles($hook) {
    $screen = get_current_screen();

    // Only load styles on our settings pages or for the 'mk_event' post type screens.
    if ($screen && (strpos($screen->id, 'mein-kalender') !== false || $screen->post_type === MK_EVENT_POST_TYPE)) {
        wp_enqueue_style(
            'mk-admin-style',
            plugin_dir_url(__FILE__) . '../assets/admin-style.css',
            [],
            '1.0'
        );
    }
}
add_action('admin_enqueue_scripts', 'mk_enqueue_admin_styles');
