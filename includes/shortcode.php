<?php

/**
 * Rendert den Kalender-Shortcode.
 *
 * @param array $atts Shortcode-Attribute.
 * @return string HTML-Ausgabe für den Kalender.
 */
function mk_render_event_list_shortcode($atts) {
    $atts = shortcode_atts([
        'category' => '',
        'month'    => current_time('m'),
        'year'     => current_time('Y'),
        'view'     => 'voll', // 'voll' für FullCalendar, 'list' für eine einfache Liste
    ], $atts);

    // Wenn die Ansicht NICHT 'list' ist, wird der Container für den FullCalendar ausgegeben.
    // Die eigentliche Kalender-Initialisierung erfolgt über die JavaScript-Datei.
    if ($atts['view'] !== 'list') {
        return '<div id="mk-calendar"></div>';
    }

    // Die folgende Logik wird NUR für die Listenansicht ([mein_kalender view="list"]) ausgeführt.
    // -----------------------------------------------------------------------------------------

    // Parameter validieren und bereinigen
    $month = max(1, min(12, (int) $atts['month']));
    $year  = max(1970, min(2100, (int) $atts['year']));
    $category_raw = is_array($atts['category']) ? $atts['category'] : explode(',', (string) $atts['category']);
    $category_slugs = array_values(array_filter(array_map(function($v){ return sanitize_text_field(trim($v)); }, $category_raw)));

    // Monatsgrenzen in der korrekten WordPress-Zeitzone bestimmen
    $tz = wp_timezone();
    $first_day_dt     = new DateTime("{$year}-{$month}-01 00:00:00", $tz);
    $first_day_ts     = $first_day_dt->getTimestamp();
    $month_start_str  = $first_day_dt->format('Y-m-d H:i:s');

    $days_in_month    = (int) $first_day_dt->format('t');
    $last_day_dt      = new DateTime("{$year}-{$month}-{$days_in_month} 23:59:59", $tz);
    $month_end_str    = $last_day_dt->format('Y-m-d H:i:s');

    // WP_Query-Argumente für die Abfrage von Terminen im angegebenen Monat
    $args = [
        'post_type'      => 'mk_event',
        'posts_per_page' => -1,
        'orderby'        => 'meta_value',
        'meta_key'       => 'mk_start',
        'meta_type'      => 'DATETIME',
        'order'          => 'ASC',
        'meta_query'     => [
            'relation' => 'AND',
            [
                'key'     => 'mk_start',
                'value'   => $month_end_str,
                'compare' => '<=',
                'type'    => 'DATETIME',
            ],
            [
                'relation' => 'OR',
                [
                    'key'     => 'mk_end',
                    'value'   => $month_start_str,
                    'compare' => '>=',
                    'type'    => 'DATETIME',
                ],
                [
                    'key'     => 'mk_end',
                    'compare' => 'NOT EXISTS',
                ],
                [
                    'key'     => 'mk_end',
                    'value'   => '',
                    'compare' => '=',
                ],
            ],
        ],
    ];

    // Termine nach Kategorie filtern, falls angegeben
    if (!empty($category_slugs)) {
        $args['tax_query'] = [[
            'taxonomy' => 'mk_category',
            'field'    => 'slug',
            'terms'    => $category_slugs,
        ]];
    }

    $events = get_posts($args);
    $default_color = get_option('mk_default_color', '#0B3C1C');

    // HTML-Ausgabe für die Listenansicht generieren
    $output = '<div class="container my-4">';
    $output .= '<h2 class="mb-4">' . esc_html(wp_date('F Y', $first_day_ts)) . '</h2>';

    if (!empty($events)) {
        // Post-Meta-Daten für alle gefundenen Beiträge auf einmal cachen (Performance)
        update_postmeta_cache(wp_list_pluck($events, 'ID'));

        foreach ($events as $event) {
            $start_raw = get_post_meta($event->ID, 'mk_start', true);
            if (!$start_raw) continue;

            try {
                $start_dt = new DateTime($start_raw, $tz);
            } catch (Exception $e) {
                // Bei ungültigem Datum diesen Termin überspringen
                continue;
            }

            $date_text = wp_date(get_option('date_format') . ' ' . get_option('time_format'), $start_dt->getTimestamp());
            $title     = esc_html($event->post_title);
            $url       = esc_url(get_permalink($event->ID));

            // Farbe aus der Terminkategorie holen
            $terms = get_the_terms($event->ID, 'mk_category');
            $color = null;
            if (!empty($terms) && !is_wp_error($terms)) {
                $color = get_term_meta($terms[0]->term_id, 'mk_color', true);
            }
            $bg_color  = $color ? sanitize_hex_color($color) : $default_color;

            // Bootstrap Card für jeden Termin
            $output .= '<div class="card mb-3 shadow-sm">';
            $output .= '<div class="card-body d-flex justify-content-between align-items-center">';
            $output .= '<div>';
            $output .= '<h5 class="card-title mb-1"><a href="' . $url . '" class="text-decoration-none text-dark">' . $title . '</a></h5>';
            $output .= '<p class="card-text mb-2">';
            $output .= '<span class="badge fs-5 fw-bold px-3 py-2" style="background-color:' . esc_attr($bg_color) . '; color: #fff;">' . $date_text . '</span>';
            $output .= '</p>';
            $output .= '</div>';
            $output .= '<a href="' . $url . '" class="btn btn-outline-primary">Details</a>';
            $output .= '</div>';
            $output .= '</div>';
        }
    } else {
        $output .= '<div class="alert alert-info">Keine Events für ' . esc_html(wp_date('F Y', $first_day_ts)) . ' gefunden.</div>';
    }

    $output .= '</div>';
    return $output;
}

// Registriert den Shortcode '[mein_kalender]'
add_shortcode('mein_kalender', 'mk_render_event_list_shortcode');