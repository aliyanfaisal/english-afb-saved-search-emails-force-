<?php

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class Fix_Houzez_CronManager
{
    public function __construct()
    {
        add_action('init', [$this, 'init']);
        add_filter('cron_schedules', [$this, 'add_cron_interval']);
        register_activation_hook(__FILE__, [$this, 'schedule_cron_events']);
        register_deactivation_hook(__FILE__, [$this, 'clear_scheduled_events']);
    }

   
    public function init()
    {
        // Schedule cron if not already scheduled
        if (!wp_next_scheduled('fix_houzez_send_saved_search_emails')) {
            $this->schedule_cron_events();
        }
    }

   
    public function add_cron_interval($schedules)
    {
        $schedules['daily'] = array(
            'interval' => 24 * 60 * 60, // 24 hours
            'display'  => __('Once Daily')
        );
        return $schedules;
    }

    /**
     * Schedule cron events
     */
    public function schedule_cron_events()
    {
        if (!wp_next_scheduled('fix_houzez_send_saved_search_emails')) {
            $cron_time = get_option('fix_houzez_cron_time', '16:00'); // Default to 4 PM
            $timestamp = $this->get_next_scheduled_timestamp($cron_time);
            wp_schedule_event($timestamp, 'daily', 'fix_houzez_send_saved_search_emails');
        }
        
        // Hook the cron action to our function
        add_action('fix_houzez_send_saved_search_emails', [$this, 'send_saved_search_emails']);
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

   
    public function clear_scheduled_events()
    {
        wp_clear_scheduled_hook('fix_houzez_send_saved_search_emails');
    }

 
    
    public function send_saved_search_emails()
    {
        try {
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
     * Get next scheduled time for cron
     */
    public function get_next_scheduled_time()
    {
        $timestamp = wp_next_scheduled('fix_houzez_send_saved_search_emails');
        if (!$timestamp) {
            return 'Not scheduled';
        }
        
        // Convert UTC timestamp to WordPress local time
        $wp_timezone = wp_timezone();
        $datetime = new DateTime('@' . $timestamp);
        $datetime->setTimezone($wp_timezone);
        
        return $datetime->format('Y-m-d H:i:s');
    }

    /**
     * Manually reschedule cron (useful for debugging)
     */
    public function reschedule_cron()
    {
        wp_clear_scheduled_hook('fix_houzez_send_saved_search_emails');
        $this->schedule_cron_events();
    }

    /**
     * Check if cron is active
     */
    public function is_cron_active()
    {
        return wp_next_scheduled('fix_houzez_send_saved_search_emails') !== false;
    }

    /**
     * Get cron status information
     */
    public function get_cron_status()
    {
        return [
            'is_active' => $this->is_cron_active(),
            'next_run' => $this->get_next_scheduled_time(),
            'last_sent' => get_option('fix_houzez__last_date_query', 'Never')
        ];
    }
}