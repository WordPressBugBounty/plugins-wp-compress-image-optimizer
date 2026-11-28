<?php

class wps_ic_meta_box
{

    public function __construct()
    {
        add_action('add_meta_boxes', [$this, 'wpc_add_meta_box']);
        add_action('save_post', [$this, 'save_meta_box_data'], 16, 2);
    }

    public function wpc_add_meta_box()
    {
        add_meta_box(
            'wpc_page_settings_meta_box',
            'WP Compress',
            [$this, 'meta_box_html'],
            ['page', 'post', 'product'],
            'side',
            'high'
        );
    }

    public function meta_box_html($post)
    {
        // Use nonce for verification to ensure data comes from this form
        wp_nonce_field('wpc_meta_box', 'wpc_meta_box_settings');

        $preload_warmup = new wps_ic_preload_warmup();
        $page = $preload_warmup->getOptimizationsStatus('', '', '', '', '', $post->ID);

        $locked = [];
        $locked['cdn'] = true;
        $locked['advanced_cache'] = true;
        $locked['adaptive'] = true;
        $locked['critical_css'] = true;
        $locked['delay_js'] = true;

        $settings = get_option(WPS_IC_SETTINGS);
        $globalSettings = [
            'cdn' => $settings['live-cdn'],
            'adaptive' => $settings['generate_adaptive'],
            'advanced_cache' => $settings['cache']['advanced'],
            'critical_css' => $settings['critical']['css'],
            'delay_js' => $settings['delay-js']
        ];

        // Output the HTML form fields
        echo '<div style="padding: 20px;">';
        foreach ($globalSettings as $settingName => $globalSetting) {
            if (is_array($globalSetting)) {
                foreach ($globalSetting as $subSettingName => $subSettingValue) {
                    echo $this->createDropdown($page[0], $subSettingName, $subSettingValue, $locked[$subSettingName]);
                }
            } else {
                echo $this->createDropdown($page[0], $settingName, $globalSetting, $locked[$settingName]);
            }
        }
        echo '</div>';
    }

    public function isFeatureEnabled($featureName)
    {
        // v7.10.505 — delegate to the single durable reader.
        if (function_exists('wpc_caps_enabled')) {
            return wpc_caps_enabled($featureName);
        }
        $feature = get_transient($featureName . 'Enabled');
        return !(!$feature || $feature == '0');
    }

    private function createDropdown($page, $settingName, $globalSetting, $locked)
    {
        $disabled = $locked ? 'disabled' : '';

        // Create a simple dropdown menu
        $html = "<div style='margin-bottom: 10px;'>";
        $html .= "<label for='{$settingName}'>{$settingName}: </label>";
        $html .= "<select id='{$settingName}' name='{$settingName}' {$disabled} style='";
        if ($locked) {
            $html .= "background-color: #e9ecef;";  // Adding background color to visually indicate it's disabled
        }
        $html .= "'>";
        $html .= "<option value='force_on'" . ((isset($page[$settingName]) && $page[$settingName] === '1') ? " selected" :
                "") . ">Force On</option>";
        $html .= "<option value='force_off'" . ((isset($page[$settingName]) && $page[$settingName] === '0') ? " selected" :
                "") . ">Force Off</option>";
        $html .= "<option value='global'" . (!isset($page[$settingName]) ? " selected" : "") . ">Global</option>";
        $html .= "</select>";
        $html .= "</div>";

        return $html;
    }


    public function save_meta_box_data($post_id, $post)
    {
        // Check if our nonce is set and verify it.
        if (!isset($_POST['wpc_meta_box_settings']) || !wp_verify_nonce($_POST['wpc_meta_box_settings'], 'wpc_meta_box')) {
            return;
        }

        // Check if this is an autosave or if the user cannot edit the post.
        if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || !current_user_can('edit_post', $post_id)) {
            return;
        }

        // Define the settings we expect from the form
        $settings = ['cdn', 'adaptive', 'advanced_cache', 'critical_css', 'delay_js']; // Include all settings you handle

        // Get existing settings from the options table
        $wpc_excludes = get_option('wpc-excludes', []);
        if (!isset($wpc_excludes['page_excludes'])) {
            $wpc_excludes['page_excludes'] = [];
        }


        // Make sure the $post_id index is an array
        if (!isset($wpc_excludes['page_excludes'][$post_id])) {
            $wpc_excludes['page_excludes'][$post_id] = [];
        }

        $changed = false;
        $becameExcluded = false;

        foreach ($settings as $setting_name) {
            if (isset($_POST[$setting_name])) {
                $setting_action = $_POST[$setting_name];
                $current_value = $wpc_excludes['page_excludes'][$post_id][$setting_name] ?? null;

                if (($setting_action === 'force_on' && $current_value !== '1') ||
                    ($setting_action === 'force_off' && $current_value !== '0') ||
                    ($setting_action === 'global' && $current_value !== null)) {
                    if ($setting_action === 'global') {
                        unset($wpc_excludes['page_excludes'][$post_id][$setting_name]);
                    } else {
                        $wpc_excludes['page_excludes'][$post_id][$setting_name] = $setting_action === 'force_on' ? '1' : '0';
                    }
                    $changed = true;
                    if ($setting_name === 'advanced_cache' && $setting_action === 'force_off') {
                        $becameExcluded = true;
                    }
                }
            }
        }

        if ($changed) {
            // A per-page setting changed by a person: the purges it runs are hard, so the next
            // request shows it (greenvalleytint.com, 2026-09-28: a soft save purge kept serving
            // the pre-save copy). Scoped to this block only: a post save that leaves these alone,
            // and anything the post save purges after it, stays an automatic, soft purge.
            if (function_exists('wpc_purge_as_human_save')) {
                wpc_purge_as_human_save('meta-box', function () use ($post_id, $wpc_excludes, $setting_name, $becameExcluded) {
                    $this->persist_page_settings($post_id, $wpc_excludes, $setting_name, $becameExcluded);
                });
            } else {
                $this->persist_page_settings($post_id, $wpc_excludes, $setting_name, $becameExcluded);
            }
        }
    }

    /** Store the post's changed per-page settings and purge what they change. */
    private function persist_page_settings($post_id, $wpc_excludes, $setting_name, $becameExcluded = false)
    {
        update_option('wpc-excludes', $wpc_excludes);
        wps_ic_cache_integrations::syncExcludedPageKeys();

        // Invalidate caches if needed, the logic below will depend on your caching setup and might need adjustment
        $keys = new wps_ic_url_key();
        $url_key = ($post_id == 'home') ? $keys->setup(home_url()) : $keys->setup(get_permalink($post_id));
        $cache = new wps_ic_cache_integrations();
        if ($becameExcluded) {
            $cache::retireExcludedPage($url_key, $post_id == 'home' ? home_url() : (string) get_permalink($post_id), 'excluded-meta-box', false, $cache::postIsPublished($post_id));
        }
        $cache::purgeAll($url_key);

        // Additional cache purging logic for specific settings
        if (in_array($setting_name, ['combine_js', 'delay_js', 'critical_css'])) {
            $cache::purgeCombinedFiles($url_key);
            if ($setting_name == 'critical_css') {
                $cache::invalidateCritical($url_key, 'meta-box', 'wipe');
            }
        }
    }


}