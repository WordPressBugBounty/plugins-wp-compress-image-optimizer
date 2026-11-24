<?php

/**
 * Class - Notices
 */
class wps_ic_notices extends wps_ic {

  public static $slug;
  public static $options;
  public $templates;
  private static $custom_notices = array();

  public function __construct() {
    $this::$slug = parent::$slug;
    $this->templates = new wps_ic_templates();


    static $hook_registered = false;
    if (!$hook_registered) {
      $hook_registered = true;
      add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_scripts'));
    }
  }

  public function show_notice(
    string $title,
    string $message,
    string $type = 'warning',
    bool $global = true,
    string $dismiss_tag = '',
           $info = [],
           $support = false
  ) {
    self::$custom_notices[] = array(
      'title' => $title,
      'message' => $message,
      'type' => $type,
      'global' => $global,
      'dismiss_tag' => $dismiss_tag,
      'info' => $info,
      'support' => $support
    );

    new wps_ic_admin_notice($title, $message, $type, $global, $dismiss_tag, $info, $support);
  }

  public static function enqueue_scripts() {
    wp_enqueue_script('wps_admin_notices_script', WPS_IC_URI . 'assets/js/admin/admin-notices.min.js');
    wp_localize_script('wps_admin_notices_script', 'wps_ic_notices_vars', ['nonce' => wp_create_nonce('wps_ic_nonce_action')]);
    wp_enqueue_style('wps_admin_notices_style', WPS_IC_URI . 'assets/css/admin_notices.min.css');
  }

  public static function connect_api_notice() {
    if (empty(parent::$api_key)) {
      wpc_set_state_notice('api_connection', 'info', __('Connect this site for faster load times.', WPS_IC_TEXTDOMAIN),
        wpc_settings_page_url(), __('Get Started', WPS_IC_TEXTDOMAIN));
    } else {
      wpc_clear_state_notice('api_connection');
    }

    $state = wpc_state_notices_list()['media_list_mode'] ?? [];
    if (!empty($state['dismissed'])) {
      update_option('wps_ic_list_mode_notice', 'hide');
    }
    if (get_option('wps_ic_allow_local') == 'true' && !get_option('wps_ic_list_mode_notice')
      && (get_user_option('media_library_mode') ?: 'grid') === 'grid') {
      wpc_set_state_notice('media_list_mode', 'info', __('Switch to list mode to compress single images.', WPS_IC_TEXTDOMAIN),
        admin_url('upload.php?mode=list'), __('Go to List Mode', WPS_IC_TEXTDOMAIN));
    } else {
      wpc_clear_state_notice('media_list_mode');
    }
  }

  /**
   * @return void
   * Render all notices, can use wherever we want
   */
  public function render_plugin_notices() {
    foreach (self::$custom_notices as $notice) {
      if ($notice['dismiss_tag'] != '') {
        $notice_dismiss_info = get_option('wps_ic_notice_info');
        if (isset($notice_dismiss_info[$notice['dismiss_tag']]) && $notice_dismiss_info[$notice['dismiss_tag']] == '0') {
          continue;
        }
      }
      wps_ic_admin_notice::render_notice_html(
        $notice['title'],
        $notice['message'],
        $notice['type'],
        $notice['dismiss_tag'],
        $notice['info'],
        $notice['support']
      );
    }
  }
}

class wps_ic_admin_notice {

  private $title;
  private $message;
  private $type;
  private $tag;
  private $global;
  private $info;
  private $support;

  public function __construct($title, $message, $type, $global, $dismiss_tag, $info, $support) {
    $this->title = $title;
    $this->message = $message;
    $this->type = $type;
    $this->tag = $dismiss_tag;
    $this->global = $global;
    $this->info = $info;
    $this->support = $support;

    if ($dismiss_tag != '') {
      $notice_dismiss_info = get_option('wps_ic_notice_info');
      if (isset($notice_dismiss_info[$dismiss_tag]) && $notice_dismiss_info[$dismiss_tag] == '0') {
        return true;
      }
    }

  }

  public function render_notice() {
    $screen = get_current_screen();

    $own_slug = function_exists('wpc_settings_page_target') ? wpc_settings_page_target()['slug'] : 'wpcompress';
    if (!$this->global && !in_array($screen->id, ['settings_page_' . $own_slug, 'toplevel_page_' . $own_slug, 'settings_page_wpcompress', 'toplevel_page_wpcompress'], true)) {
      return true;
    }

    self::render_notice_html($this->title, $this->message, $this->type, $this->tag, $this->info, $this->support);
  }

  public static function render_notice_html($title, $message, $type, $tag, $info, $support) {
    $type = in_array($type, ['error', 'warning', 'success', 'info'], true) ? $type : 'warning';
    ?>
      <div class="notice notice-<?php echo esc_attr($type); ?> wpc-ic-notice wps-ic-tag-<?php echo esc_attr($tag); ?>">
          <div class="wps-ic-notice-header">
              <img src="<?php echo esc_url(WPS_IC_URI . 'assets/images/logo/blue-icon.svg'); ?>" class="wps-ic-notice-icon"/>
              <h4><?php echo esc_html($title); ?></h4>
          </div>
          <div class="wps-ic-notice-content">
              <p><?php echo wp_kses_post($message); ?></p>

              <div style="margin-left:auto">
                <?php
                if (!empty($support)) {
	                $support_url = function_exists('wpc_get_whitelabel_url') ? wpc_get_whitelabel_url('https://www.wpcompress.com/support') : 'https://www.wpcompress.com/support';
                  echo '<a href="'.esc_url($support_url).'" target="_blank" class="button-secondary wpc-notice-link" style="margin-right:5px;">Contact Support</a>';
                }
                if (!empty($info)) {
                  echo '<a href="#" class="wps-ic-fix-notice button-secondary" style="margin-right:5px;" data-tag="' .
                    esc_attr($tag) .
                    '" data-plugin="' .
                    esc_attr($info['plugin']) . '" data-setting="' . esc_attr($info['setting']) .
                    '">Fix</a>';
                }
                if ($tag) {
                  echo '<a href="#" class="wps-ic-dismiss-notice button-secondary" data-tag="' . esc_attr($tag) .
                    '">Dismiss</a>';
                }
                ?>
              </div>
          </div>
      </div>
    <?php
  }

  /** The warning sign of every inline warning row (one copy; the bulk splash's restore card draws it too). */
  public static function warning_icon() {
    return '<svg class="is-warning" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>';
  }

  /**
   * One notice line inside a page (the bulk splash, the completion card), where
   * render_notice_html()'s admin-notice box does not fit: the icon, the text and an optional
   * link, on one row. $type is 'warning'; $text is plain text, escaped here. $class adds the
   * host's row classes; $text_attrs are attributes of the text element (a script that fills
   * the same markup reads them). Answers the markup.
   */
  public static function render_inline($type, $text, $link_url = '', $link_text = '', $class = '', array $text_attrs = []) {
    $type = $type === 'warning' ? 'warning' : 'info';
    $attrs = '';
    foreach ($text_attrs as $k => $v) {
      $attrs .= ' ' . esc_attr($k) . '="' . esc_attr($v) . '"';
    }
    $html = '<div class="wpc-inline-notice is-' . $type . ($class !== '' ? ' ' . esc_attr($class) : '') . '" role="status">';
    $html .= $type === 'warning' ? self::warning_icon() : '';
    $html .= '<span><span class="wpc-inline-notice-text"' . $attrs . '>' . esc_html($text) . '</span>';
    if ($link_url !== '' && $link_text !== '') {
      $html .= ' &mdash; <a class="wpc-inline-notice-link" href="' . esc_url($link_url) . '">' . esc_html($link_text) . '</a>';
    }
    return $html . '</span></div>';
  }
}
