<?php

defined('ABSPATH') or die('Kein Zugriff erlaubt');

/**
 * Updater-Klasse für das Plugin, um automatische Updates via GitHub zu ermöglichen.
 */
class MeinKalender_Updater {
    private $plugin_slug;
    private $plugin_data;
    private $github_repo_url;
    private $github_api_url;
    private $plugin_file;
    private $github_username;
    private $github_repository;


    /**
     * Konstruktor der Updater-Klasse.
     *
     * @param string $plugin_file Der Pfad zur Haupt-Plugin-Datei.
     * @param string $github_username Der GitHub-Benutzername.
     * @param string $github_repository Der Name des GitHub-Repositorys.
     */
    public function __construct($plugin_file, $github_username, $github_repository) {
        $this->plugin_file = $plugin_file;
        $this->github_username = $github_username;
        $this->github_repository = $github_repository;

        $this->plugin_slug = plugin_basename($this->plugin_file);
        $this->github_repo_url = "https://github.com/{$this->github_username}/{$this->github_repository}";
        $this->github_api_url = "https://api.github.com/repos/{$this->github_username}/{$this->github_repository}/releases/latest";

        add_filter('pre_set_site_transient_update_plugins', [$this, 'check_for_updates']);
        add_filter('plugins_api', [$this, 'plugins_api_filter'], 10, 3);
    }

    /**
     * Prüft auf neue Plugin-Versionen.
     *
     * @param object $transient Das WordPress-Update-Transient.
     * @return object Das modifizierte Transient.
     */
    public function check_for_updates($transient) {
        if (empty($transient->checked)) {
            return $transient;
        }

        // Plugin-Daten erst hier abrufen, um sicherzustellen, dass die Funktion verfügbar ist.
        if (!function_exists('get_plugin_data')) {
            require_once(ABSPATH . 'wp-admin/includes/plugin.php');
        }
        $this->plugin_data = get_plugin_data($this->plugin_file);


        $latest_release = $this->get_latest_release_info();
        if ($latest_release && version_compare($this->plugin_data['Version'], $latest_release->tag_name, '<')) {
            $transient->response[$this->plugin_slug] = (object) [
                'slug'        => $this->plugin_slug,
                'new_version' => $latest_release->tag_name,
                'url'         => $this->plugin_data['PluginURI'],
                'package'     => $latest_release->zipball_url,
            ];
        }

        return $transient;
    }

    /**
     * Ruft die Informationen zum neuesten Release von der GitHub-API ab.
     *
     * @return object|null Die Release-Informationen oder null bei einem Fehler.
     */
    private function get_latest_release_info() {
        // Zwischenspeichern der API-Antwort für 1 Stunde, um API-Limits zu vermeiden.
        $transient_key = 'mk_updater_release_info';
        $cached_release = get_transient($transient_key);
        if ($cached_release !== false) {
            return $cached_release;
        }

        $response = wp_remote_get($this->github_api_url);

        if (is_wp_error($response) || 200 !== wp_remote_retrieve_response_code($response)) {
            return null;
        }

        $release = json_decode(wp_remote_retrieve_body($response));
        set_transient($transient_key, $release, HOUR_IN_SECONDS);

        return $release;
    }

    /**
     * Filtert die Plugin-API-Antwort, um Details für das Update-Modal bereitzustellen.
     *
     * @param bool|object $result Das Ergebnis der API-Anfrage.
     * @param string      $action Die Aktion.
     * @param object      $args   Die Argumente.
     * @return object|bool Das modifizierte Ergebnis.
     */
    public function plugins_api_filter($result, $action, $args) {
        if ('plugin_information' !== $action || !isset($args->slug) || $this->plugin_slug !== $args->slug) {
            return $result;
        }

        $latest_release = $this->get_latest_release_info();
        if (!$latest_release) {
            return $result;
        }

        // Plugin-Daten hier erneut abrufen, falls sie nicht gesetzt sind.
        if (empty($this->plugin_data)) {
            if (!function_exists('get_plugin_data')) {
                require_once(ABSPATH . 'wp-admin/includes/plugin.php');
            }
            $this->plugin_data = get_plugin_data($this->plugin_file);
        }

        $result = (object) [
            'name'              => $this->plugin_data['Name'],
            'slug'              => $this->plugin_slug,
            'version'           => $latest_release->tag_name,
            'author'            => $this->plugin_data['Author'],
            'author_profile'    => $this->plugin_data['AuthorURI'],
            'last_updated'      => $latest_release->published_at,
            'homepage'          => $this->plugin_data['PluginURI'],
            'short_description' => $this->plugin_data['Description'],
            'sections'          => [
                'description' => $this->plugin_data['Description'],
                'changelog'   => !empty($latest_release->body) ? nl2br(esc_html($latest_release->body)) : 'Keine Informationen zum Changelog verfügbar.',
            ],
            'download_link'     => $latest_release->zipball_url
        ];

        return $result;
    }
}