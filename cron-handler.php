<?php

/**
 * Cron Handler for Fix Houzez Plugin
 * Handles automated mail sending for saved searches
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}
 
class Fix_Houzez_Cron {
    
    public function __construct() {
        // Add custom cron intervals
        add_filter('cron_schedules', [$this, 'add_custom_cron_intervals']);
        
        // Schedule cron events on plugin activation
        add_action('init', [$this, 'schedule_cron_events']);
        
        // Register cron hook
        add_action('fix_houzez_send_saved_search_emails', [$this, 'send_saved_search_emails']);
        
        // Add admin interface for manual trigger
        add_action('admin_init', [$this, 'handle_manual_trigger']);
		
		
		 // Public route
    	add_action('wp_loaded', [$this, 'handle_public_trigger']);
    }
    
    /**
     * Add custom cron intervals
     */
    public function add_custom_cron_intervals($schedules) {
        // Add daily interval if not exists
        if (!isset($schedules['daily'])) {
            $schedules['daily'] = array(
                'interval' => 86400,  // 24 hours
                'display' => 'Once Daily'
            );
        }
        
        // Add twice daily interval if not exists
        if (!isset($schedules['twicedaily'])) {
            $schedules['twicedaily'] = array(
                'interval' => 43200,  
                'display' => 'Twice Daily'
            );
        }
        
        return $schedules;
    }
    
    
    public function schedule_cron_events() {
        // Check if saved search emails are enabled
        $saved_search_enabled = fave_option('enable_disable_save_search');
        
        if ($saved_search_enabled == '1') {
            $hook_name = 'fix_houzez_send_saved_search_emails';
            
            // Clear existing scheduled events
            if (wp_next_scheduled($hook_name)) {
                wp_clear_scheduled_hook($hook_name);
            }
            
            // Get the scheduled time from settings (default 4 PM)
            $cron_time = get_option('fix_houzez_cron_time', '16:00');
            $timestamp = $this->get_next_scheduled_timestamp($cron_time);
            
            // Schedule daily at the specified time
            if (!wp_next_scheduled($hook_name)) {
                wp_schedule_event($timestamp, 'daily', $hook_name);
            }
        } else {
            // Clear scheduled events if disabled
            wp_clear_scheduled_hook('fix_houzez_send_saved_search_emails');
        }
    }
    
    /**
     * Get next scheduled timestamp based on time setting
     */
    private function get_next_scheduled_timestamp($time)
    {
        list($hour, $minute) = explode(':', $time);
        
        // Use WordPress timezone for consistent local time handling
        $wp_timezone = wp_timezone();
        $current_local = new DateTime('now', $wp_timezone);
        
        // Create target time for today in local timezone
        $target_time = new DateTime($current_local->format('Y-m-d') . " {$hour}:{$minute}:00", $wp_timezone);
        
        // If the time has already passed today, schedule for tomorrow
        if ($target_time <= $current_local) {
            $target_time->add(new DateInterval('P1D'));
        }
        
        // Convert to UTC timestamp for WordPress cron system
        return $target_time->getTimestamp();
    }
    
 
    public function send_saved_search_emails() {
        // Log cron execution
        error_log('Fix Houzez Cron: Starting saved search email sending at ' . current_time('Y-m-d H:i:s'));
        
        try {
            // Call the mailing function WITHOUT force mode to respect duplicate prevention
            if (function_exists('__houzez_check_new_listing')) {
                $result = __houzez_check_new_listing();
                
                if ($result) {
                    error_log('Fix Houzez Cron: Emails sent successfully');
                } else {
                    error_log('Fix Houzez Cron: No emails sent (no new properties or already sent today)');
                }
            } else {
                error_log('Fix Houzez Cron Error: __houzez_check_new_listing function not found');
            }
        } catch (Exception $e) {
            error_log('Fix Houzez Cron Error: ' . $e->getMessage());
        }
    }
    

    
    /**
     * Handle manual trigger from admin
     */
    public function handle_manual_trigger() {
        if (isset($_REQUEST['fix-houzez-cron-trigger']) && current_user_can('manage_options')) {
            // Call the force mailing function directly
            if (function_exists('__houzez_check_new_listing')) {
                $_REQUEST['force-houzez_check_new_listing'] = true;
                $result = __houzez_check_new_listing();
                unset($_REQUEST['force-houzez_check_new_listing']);
            } else {
                $result = false;
                error_log('Fix Houzez Cron Error: __houzez_check_new_listing function not found');
            }
            
            $redirect_url = get_admin_url() . 'plugins.php?fix-houzez-info=' . 
                           (($result) ? "mailing-sent" : "mailing-previously-sent");
            
            wp_redirect($redirect_url);
            exit;
        }
    }
	
	public function handle_public_trigger() {
		if (isset($_GET['run_forced_mails'])) {
			// Get the configured cron time to check if we should run
			$cron_time = get_option('fix_houzez_cron_time', '16:00');
			list($cron_hour, $cron_minute) = explode(':', $cron_time);
			
			// Check if cron has already run today
			$last_public_run = get_option('fix_houzez_last_public_run_date', '');
			$today = current_time('Y-m-d');
			$current_time = current_time('H:i');
			
			if ($last_public_run === $today) {
				status_header(200);
				header('Content-Type: text/plain; charset=utf-8');
				echo "⚠️ Cron has already been triggered today ($today). It can only run once per day.";
				exit;
			}
			
			// Optional: Check if it's the right time to run (uncomment if needed)
			if ($current_time < $cron_time) {
			    status_header(200);
			    header('Content-Type: text/plain; charset=utf-8');
			    echo "⏰ Too early to run. Scheduled time is {$cron_time}, current time is {$current_time}.";
			    exit;
			}
			
			if (function_exists('__houzez_check_new_listing')) {
				// Set force flag to bypass internal daily check
				$_REQUEST['force-houzez_check_new_listing'] = true;
				$result = __houzez_check_new_listing();
				unset($_REQUEST['force-houzez_check_new_listing']);

			 
				// Update the last run date regardless of result to prevent multiple attempts
				update_option('fix_houzez_last_public_run_date', $today);
				
				// Log the execution
				error_log("Fix Houzez Public Trigger: Executed at " . current_time('Y-m-d H:i:s') . " - Result: " . ($result ? 'Success' : 'No action needed'));

				status_header(200);
				header('Content-Type: text/plain; charset=utf-8');
				echo $result 
					? "✅ Forced mailing executed successfully at " . current_time('H:i:s') 
					: "⚠️ No mails sent (already processed or no new listings).";
				exit;
			} else {
				status_header(200);
				header('Content-Type: text/plain; charset=utf-8');
				echo "❌ Function __houzez_check_new_listing not found.";
				exit;
			}
		}
	}
 
    public function get_next_scheduled_time() {
        $timestamp = wp_next_scheduled('fix_houzez_send_saved_search_emails');
        return $timestamp ? current_time('Y-m-d H:i:s', $timestamp) : 'Not scheduled';
    }
    
 
    public function reschedule_cron() {
        wp_clear_scheduled_hook('fix_houzez_send_saved_search_emails');
        $this->schedule_cron_events();
    }
    
}

// Initialize the cron handler
new Fix_Houzez_Cron();