<?php

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class Fix_Houzez
{
    private $cron_manager;
    private $admin_interface;

    public function __construct()
    {
        // Initialize managers
        $this->cron_manager = new Fix_Houzez_CronManager();
        $this->admin_interface = new Fix_Houzez_AdminInterface($this->cron_manager);
        
        // Initialize plugin
        add_action('init', [$this, 'init']);
        
        add_action('rest_api_init', function () {
            register_rest_route('fix-houzez/v1', '/favorites', [
                'methods' => 'POST',
                'callback' => [$this, 'handle_favorites'],
            ]);
        });
        
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), [$this->admin_interface, 'add_plugin_action_links']);
        add_action('admin_init', [$this, 'check'], 99);
        add_action('admin_notices', function () {
            if (isset($_GET['fix-houzez-info'])) {
                if ($_GET['fix-houzez-info'] == 'mailing-previously-sent') {
                    echo "<div class='error notice'><p>" . __("Mailing previously sent") . "  (" . get_option('fix_houzez__last_date_query') . ")</p></div>";
                } elseif ($_GET['fix-houzez-info'] == 'mailing-sent') {
                    echo "<div class='updated notice'><p>" . __("Mailing sent") . "</p></div>";
                }
            }
        });
    }

    public function init()
    { 
    }

    public function handle_favorites()
    {
        // Handle favorites functionality
        return new WP_REST_Response(['success' => true], 200);
    }

    public function check()
    {
        if (isset($_REQUEST['force-houzez_check_new_listing'])) {
            $result = __houzez_check_new_listing();
            wp_redirect(get_admin_url() . 'plugins.php?fix-houzez-info=' . (($result) ? "mailing-sent" : "mailing-previously-sent"));
        }
    }
}