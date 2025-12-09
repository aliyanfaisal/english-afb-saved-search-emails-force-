<?php

if (!defined('ABSPATH')) {
    exit;  
}

class Fix_Houzez_AdminInterface
{
    private $cron_manager;

    public function __construct($cron_manager)
    {
        $this->cron_manager = $cron_manager;
        add_action('admin_menu', [$this, 'add_admin_menu']);
    }

      public function add_admin_menu()
    {
        add_options_page(
            __('Fix Houzez Settings', 'afb-forced-mails'),
            __('Fix Houzez', 'afb-forced-mails'),
            'manage_options',
            'fix-houzez-settings',
            [$this, 'render_admin_page']
        );
    }

    public function render_admin_page()
    {
        // Enqueue admin styles
        wp_enqueue_style('fix-houzez-admin', plugin_dir_url(__FILE__) . 'admin-style.css');
        
        // Handle settings save
        if (isset($_POST['save_settings']) && wp_verify_nonce($_POST['_wpnonce'], 'fix_houzez_save_settings')) {
            $this->handle_settings_save();
        }
        
        // Handle manual trigger form submission
        if (isset($_POST['manual_trigger']) && wp_verify_nonce($_POST['_wpnonce'], 'fix_houzez_manual_trigger')) {
            $this->handle_manual_trigger();
        }

        // Handle cron reschedule
        if (isset($_POST['reschedule_cron']) && wp_verify_nonce($_POST['_wpnonce'], 'fix_houzez_reschedule')) {
            $this->cron_manager->reschedule_cron();
            echo '<div class="notice notice-success is-dismissible"><p>' . __('Cron job rescheduled successfully!', 'afb-forced-mails') . '</p></div>';
        }
        
        // Handle clear logs
        if (isset($_POST['clear_logs']) && wp_verify_nonce($_POST['_wpnonce'], 'fix_houzez_clear_logs')) {
            delete_option('fix_houzez_email_logs');
            echo '<div class="notice notice-success is-dismissible"><p>' . __('Email logs cleared successfully!', 'afb-forced-mails') . '</p></div>';
        }

        // Get cron status information
        $next_scheduled = $this->cron_manager->get_next_scheduled_time();
        $last_sent = get_option('fix_houzez__last_date_query', __('Never', 'afb-forced-mails'));
        
        // Render the admin page HTML
        $this->render_page_html($next_scheduled, $last_sent);
    }

    /**
     * Get current cron time setting
     */
    private function get_cron_time()
    {
        return get_option('fix_houzez_cron_time', '16:00'); // Default to 4 PM
    }

  
    /**
     * Handle settings save
     */
    private function handle_settings_save()
    {
        $cron_time = sanitize_text_field($_POST['cron_time']);
        
        // Validate time format (HH:MM)
        if (preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]$/', $cron_time)) {
            update_option('fix_houzez_cron_time', $cron_time);
            
            // Reschedule cron with new time
            $this->cron_manager->reschedule_cron();
            
            echo '<div class="notice notice-success is-dismissible"><p>' . sprintf(__('Settings saved successfully! Cron rescheduled for %s daily.', 'afb-forced-mails'), esc_html($cron_time)) . '</p></div>';
        } else {
            echo '<div class="notice notice-error is-dismissible"><p>' . __('Invalid time format. Please use HH:MM format (24-hour).', 'afb-forced-mails') . '</p></div>';
        }
    }

    /**
     * Handle manual trigger
     */
    private function handle_manual_trigger()
    {
        if (function_exists('__houzez_check_new_listing')) {
            $_REQUEST['force-houzez_check_new_listing'] = true;
            $result = __houzez_check_new_listing();
            unset($_REQUEST['force-houzez_check_new_listing']);
            
            echo '<div class="notice notice-' . ($result ? 'success' : 'warning') . ' is-dismissible"><p>';
            echo $result ? __('Mailing sent successfully!', 'afb-forced-mails') : __('No new properties to send or mailing already sent today.', 'afb-forced-mails');
            echo '</p></div>';
        } else {
            echo '<div class="notice notice-error is-dismissible"><p>' . __('Email function not available.', 'afb-forced-mails') . '</p></div>';
        }
    }

    /**
     * Render the main page HTML
     */
    private function render_page_html($next_scheduled, $last_sent)
    {
        echo '<div class="wrap fix-houzez-admin">';
        echo '<h1>' . __('Fix Houzez Settings', 'afb-forced-mails') . '</h1>';
        
        // Start grid for first three cards
        echo '<div class="card-grid">';
        
        // Settings Card
        echo '<div class="card">';
        echo '<h2>' . __('Cron Schedule Settings', 'afb-forced-mails') . '</h2>';
        echo '<form method="post">';
        wp_nonce_field('fix_houzez_save_settings');
        echo '<table class="form-table">';
        echo '<tr>';
        echo '<th scope="row"><label for="cron_time">' . __('Daily Email Time', 'afb-forced-mails') . '</label></th>';
        echo '<td>';
        echo '<input type="time" id="cron_time" name="cron_time" value="' . esc_attr($this->get_cron_time()) . '" />';
        echo '<p class="description">' . __('Select the time when daily emails should be sent (24-hour format). Default is 16:00 (4 PM).', 'afb-forced-mails') . '</p>';
        echo '</td>';
        echo '</tr>';
        echo '</table>';
        echo '<div class="server-time-info" style="margin: 15px 0; padding: 10px; background-color: #f0f0f1; border-left: 4px solid #0073aa; border-radius: 3px;">';
        echo '<strong>' . __('Current Server Time:', 'afb-forced-mails') . '</strong> ' . esc_html(current_time('Y-m-d H:i:s'));
        echo '</div>';
        echo '<p class="submit">';
        echo '<input type="submit" name="save_settings" class="button-primary" value="' . esc_attr__('Save Settings', 'afb-forced-mails') . '" />';
        echo '</p>';
        echo '</form>';
        echo '</div>';
        
        // Cron Status Card
        echo '<div class="card">';
        echo '<h2>' . __('Cron Status', 'afb-forced-mails') . '</h2>';
        echo '<div class="status-info">';
        echo '<div class="status-item"><strong>' . __('Next Scheduled:', 'afb-forced-mails') . '</strong> ' . esc_html($next_scheduled) . '</div>';
        echo '<div class="status-item"><strong>' . __('Last Sent:', 'afb-forced-mails') . '</strong> ' . esc_html($last_sent) . '</div>';
        echo '<div class="status-item"><strong>' . __('Scheduled Time:', 'afb-forced-mails') . '</strong> ' . esc_html($this->get_cron_time()) . ' ' . __('daily', 'afb-forced-mails') . '</div>';
        echo '</div>';
        echo '</div>';
        
        // Manual Actions Card spans full width
        echo '<div class="card full-span">';
        echo '<h2>' . __('Manual Actions', 'afb-forced-mails') . '</h2>';
        echo '<div class="manual-actions">';
        
        // Manual trigger form
        echo '<form method="post" style="display: inline-block; margin-right: 20px;">';
        wp_nonce_field('fix_houzez_manual_trigger');
        echo '<input type="submit" name="manual_trigger" class="button button-primary" value="' . esc_attr__('Send Emails Now', 'afb-forced-mails') . '" />';
        echo '</form>';
        
        echo '</div>';
        echo '</div>'; // end full-span manual actions
        
        echo '</div>'; // end card-grid
        
        // Cron Details Card (full width below grid)
        echo '<div class="card">';
        echo '<h2>' . __('Cron Details', 'afb-forced-mails') . '</h2>';
        echo '<p><strong>' . __('Cron Hook:', 'afb-forced-mails') . '</strong> fix_houzez_send_saved_search_emails</p>';
        echo '<p><strong>' . __('Frequency:', 'afb-forced-mails') . '</strong> ' . __('Daily', 'afb-forced-mails') . '</p>';
        echo '<p><strong>' . __('Status:', 'afb-forced-mails') . '</strong> ' . (wp_next_scheduled('fix_houzez_send_saved_search_emails') ? __('Active', 'afb-forced-mails') : __('Inactive', 'afb-forced-mails')) . '</p>';
        echo '</div>';
        
        // Email Recipients Card (full width)
        echo '<div class="card">';
        echo '<h2>' . __('Email Recipients & Properties', 'afb-forced-mails') . '</h2>';
        $this->render_email_recipients_section();
        echo '</div>';
        
        echo '</div>';
    }

    private function render_email_recipients_section()
    {
        // Get recent email logs
        $email_logs = get_option('fix_houzez_email_logs', array());
        
        if (empty($email_logs)) {
            echo '<p>' . __('No email logs available yet. Emails will be tracked after the next sending.', 'afb-forced-mails') . '</p>';
            return;
        }
        
        // Display recent email logs (full width, with badges)
        echo '<div class="email-logs">';
        echo '<h3>' . __('Recent Email Activity', 'afb-forced-mails') . '</h3>';
        echo '<table class="wp-list-table widefat fixed striped">';
        echo '<thead><tr>';
        echo '<th>' . __('Date', 'afb-forced-mails') . '</th>';
        echo '<th>' . __('Recipient', 'afb-forced-mails') . '</th>';
        echo '<th>' . __('Property', 'afb-forced-mails') . '</th>';
        echo '<th>' . __('Matched Filters', 'afb-forced-mails') . '</th>';
        echo '<th>' . __('Status', 'afb-forced-mails') . '</th>';
        echo '</tr></thead>';
        echo '<tbody>';
        
        // Show last 20 email logs
        $recent_logs = array_slice(array_reverse($email_logs), 0, 20);
        
        foreach ($recent_logs as $log) {
            $prop_title = isset($log['property_title']) ? $log['property_title'] : 'Multiple Properties';
            $prop_id = isset($log['property_id']) ? $log['property_id'] : 'N/A';
            $prop_link = isset($log['property_link']) ? $log['property_link'] : '';
            $badges = isset($log['matched_filters']) && is_array($log['matched_filters']) ? $log['matched_filters'] : array();

            echo '<tr>';
            echo '<td>' . esc_html($log['date']) . '</td>';
            echo '<td>' . esc_html($log['recipient']) . '</td>';
            if (!empty($prop_link)) {
                echo '<td><a href="' . esc_url($prop_link) . '" target="_blank" rel="noopener">' . esc_html($prop_title) . '</a> (ID: ' . esc_html($prop_id) . ')</td>';
            } else {
                echo '<td>' . esc_html($prop_title) . ' (ID: ' . esc_html($prop_id) . ')</td>';
            }
            echo '<td>';
            if (!empty($badges)) {
                echo '<div class="fh-badges">';
                foreach ($badges as $b) {
                    echo '<span class="fh-badge">' . esc_html($b) . '</span> ';
                }
                echo '</div>';
            } else {
                echo '<em>' . __('No filters', 'afb-forced-mails') . '</em>';
            }
            echo '</td>';
            echo '<td><span class="status-' . esc_attr($log['status']) . '">' . esc_html(ucfirst($log['status'])) . '</span></td>';
            echo '</tr>';
        }
        
        echo '</tbody></table>';
        echo '</div>';
        
        // Clear logs button
        echo '<form method="post" style="margin-top: 15px;">';
        wp_nonce_field('fix_houzez_clear_logs');
        echo '<input type="submit" name="clear_logs" class="button button-secondary" value="' . esc_attr__('Clear Email Logs', 'afb-forced-mails') . '" onclick="return confirm(\'' . esc_js(__('Are you sure you want to clear all email logs?', 'afb-forced-mails')) . '\')" />';
        echo '</form>';
    }

    public function add_plugin_action_links($links)
    {
        if (current_user_can('manage_options')) {
            $url = admin_url('options-general.php?page=fix-houzez-settings');
            $links[] = "<a href='$url'>" . __('Settings', 'afb-forced-mails') . "</a>";
        }
        return $links;
    }
}