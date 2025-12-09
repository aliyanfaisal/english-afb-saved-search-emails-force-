<?php
/*
Plugin Name: Modified Saved Search Emails Force Sender (ENGLISH)
Description: NEW VERSION of saved searches email plugin - ENGLISH
Version: 10.0
Author: Aliyan Faisal
*/

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

if (!function_exists('add_action')) {
    echo 'Hi there!  I\'m just a plugin, not much I can do when called directly.';
    exit;
}

// Include required files
require_once plugin_dir_path(__FILE__) . 'CronManager.php';
require_once plugin_dir_path(__FILE__) . 'AdminInterface.php';
require_once plugin_dir_path(__FILE__) . 'FixHouzez.php';
require_once plugin_dir_path(__FILE__) . 'cron-handler.php';
require_once plugin_dir_path(__FILE__) . 'SavedSearchMatcher.php';

// Helper: summarize filters into human-readable badges for logs
if (!function_exists('fix_houzez_summarize_filters')) {
    function fix_houzez_summarize_filters($arguments) {
        $badges = array();
        // Tax filters
        if (isset($arguments['tax_query']) && is_array($arguments['tax_query'])) {
            foreach ($arguments['tax_query'] as $k => $tq) {
                if ($k === 'relation') { continue; }
                if (!is_array($tq)) { continue; }
                $taxonomy = isset($tq['taxonomy']) ? $tq['taxonomy'] : '';
                $terms = isset($tq['terms']) ? (is_array($tq['terms']) ? $tq['terms'] : array($tq['terms'])) : array();
                if ($taxonomy && !empty($terms)) {
                    $safe_terms = array_map('sanitize_text_field', array_filter($terms, function($t){ return $t !== '' && $t !== 'any'; }));
                    if (!empty($safe_terms)) {
                        $badges[] = $taxonomy . ': ' . implode(', ', $safe_terms);
                    }
                }
            }
        }
        // Meta filters (flatten recursively)
        $collect_meta = function($node) use (&$badges, &$collect_meta) {
            if (!is_array($node)) { return; }
            if (isset($node['key']) && array_key_exists('value', $node)) {
                $key = sanitize_text_field($node['key']);
                $compare = isset($node['compare']) ? $node['compare'] : '=';
                $value = $node['value'];
                if (is_array($value)) {
                    $value = implode('..', array_map(function($v){ return is_scalar($v) ? (string)$v : ''; }, $value));
                }
                $value_str = sanitize_text_field((string)$value);
                if ($key !== '' && $value_str !== '') {
                    $badges[] = $key . ' ' . $compare . ' ' . $value_str;
                }
                return;
            }
            foreach ($node as $child) {
                $collect_meta($child);
            }
        };
        if (isset($arguments['meta_query']) && is_array($arguments['meta_query'])) {
            $collect_meta($arguments['meta_query']);
        }
        return $badges;
    }
}

// Initialize the plugin
new Fix_Houzez();

// Handle test email route
add_action('wp_loaded', 'handle_test_email_route');

function handle_test_email_route()
{
    if (isset($_GET['run_forced_mails_test'])) {
        $test_email = sanitize_email($_GET['run_forced_mails_test']);
        $property_id = isset($_GET['property_id']) ? intval($_GET['property_id']) : 0;

        // Validate parameters
        if (empty($test_email) || empty($property_id)) {
            status_header(400);
            header('Content-Type: text/plain; charset=utf-8');
            echo '❌ Error: Both email_address and property_id parameters are required. Usage: ?run_forced_mails_test=email@example.com&property_id=123';
            exit;
        }

        // Check if the test email function exists
        if (!function_exists('houzez_send_test_email')) {
            status_header(500);
            header('Content-Type: text/plain; charset=utf-8');
            echo '❌ Error: Test email function not found. Please ensure the plugin is properly loaded.';
            exit;
        }

        $start_time = microtime(true);

        // Send the test email
        $result = houzez_send_test_email($test_email, $property_id);

        $end_time = microtime(true);
        $execution_time = round($end_time - $start_time, 2);

        // Log the test email attempt
        error_log("Fix Houzez: Test email " . ($result['success'] ? 'SUCCESS' : 'FAILED') . " - Email: {$test_email}, Property ID: {$property_id} (took {$execution_time}s)");

        // Display result
        status_header($result['success'] ? 200 : 400);
        header('Content-Type: text/plain; charset=utf-8');

        if ($result['success']) {
            echo "✅ Test email sent successfully!\n\n";
            echo "📧 Email: " . $test_email . "\n";
            echo "🏠 Property: " . $result['property_title'] . " (ID: " . $result['property_id'] . ")\n";
            echo "⏱️ Execution time: " . $execution_time . " seconds\n\n";
            echo "Please check your email inbox (and spam folder) for the test email.";
        } else {
            echo '❌ Error: ' . $result['message'] . "\n\n⏱️ Execution time: " . $execution_time . " seconds";
        }
        exit;
    }
}

function __houzez_check_new_listing()
{
    // Comment out the original Houzez theme function call
    // $wp_date_query = houzez_get_mail_period();
    
    // Custom 24-hour rolling window date filter
    $current_time = current_time('timestamp');
    $twenty_four_hours_ago = $current_time - (24 * 60 * 60); // 24 hours in seconds
    
    $wp_date_query = array(
        array(
            'after' => date('Y-m-d H:i:s', $twenty_four_hours_ago),
            'before' => date('Y-m-d H:i:s', $current_time),
            'inclusive' => true,
        ),
    );
    

    
    // Create a unique identifier for this 24-hour period (using current hour for more granular tracking)
    $wp_date_query_string = date('Y-m-d-H', $current_time);
    $last = get_option('fix_houzez__last_date_query', false);

    // Check if we should skip execution (only if not force)
    $is_force = isset($_REQUEST['force-houzez_check_new_listing']);
    if (!$is_force && $last && $last == $wp_date_query_string) {
        error_log('Fix Houzez: Already sent emails for this hour, skipping to prevent duplicates');
        return false;
    }

    $args = array(
        'post_type' => 'property',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'date_query' => $wp_date_query
    );
    $properties = new WP_Query($args);

    if ($properties->have_posts()) {
        wp_reset_postdata();

        // Run our independent saved search matcher for last 24 hours
        if (class_exists('SavedSearchMatcher')) {
            $matcher = new SavedSearchMatcher();
            $matcher->process();
        }

        // Update last execution date only after successful sending
        if (get_option('fix_houzez__last_date_query', false)) :
            update_option('fix_houzez__last_date_query', $wp_date_query_string);
        else :
            add_option('fix_houzez__last_date_query', $wp_date_query_string, '', 'yes');
        endif;

        return true;
    }

    wp_reset_postdata();
    return false;
}


//ovewrite functions

if (!function_exists('houzez_check_new_listing')) :
    function houzez_check_new_listing()
    {
        //add_action('init', function(){
        add_action('wp_loaded', function () {
            __houzez_check_new_listing();
        }, 99);
    }
endif;


if (!function_exists('houzez_compose_send_email')) :
    function houzez_compose_send_email($args)
    {
        $mail_content   = '';

        $arguments      = $args;
        $property_ids   = array();
        $filters_summary = function_exists('fix_houzez_summarize_filters') ? fix_houzez_summarize_filters($arguments) : array();

        // $arguments['date_query'] = $date_query_array = houzez_get_mail_period();

        $arguments['post_type'] = 'property';

        // Use the same 24-hour rolling window logic as __houzez_check_new_listing
        $current_time = current_time('timestamp');
        $twenty_four_hours_ago = $current_time - (24 * 60 * 60); // 24 hours in seconds
        
        $arguments['date_query'] = array(
            array(
                'after' => date('Y-m-d H:i:s', $twenty_four_hours_ago),
                'before' => date('Y-m-d H:i:s', $current_time),
                'inclusive' => true,
            ),
        );
        
        $arguments['posts_per_page'] = -1;


        $prop_selection = new WP_Query($arguments);


        if ($prop_selection->have_posts()) {

            $prop_count = $prop_selection->post_count;

            $mail_content .= '<div class="email-wrap">';
            $mail_content .= '<div class="email-content">';
            $mail_content .= '<div class="email-listings">';
            $mail_content .= '<div class="email-listings-table">';

            while ($prop_selection->have_posts()) : $prop_selection->the_post();

                // Additional safety check to ensure only property post types are processed
                if (get_post_type() !== 'property') {
                    continue;
                }

                $post_id = get_the_id();
                $property_ids[] = $post_id;
                $sale_price = get_post_meta(get_the_ID(), 'fave_property_price', true);
                $price_postfix  = get_post_meta(get_the_ID(), 'fave_property_price_postfix', true);
                $price_prefix  = get_post_meta(get_the_ID(), 'fave_property_price_prefix', true);

                $prop_bed     = get_post_meta(get_the_ID(), 'fave_property_bedrooms', true);
                $prop_bath     = get_post_meta(get_the_ID(), 'fave_property_bathrooms', true);
                $prop_size     = get_post_meta(get_the_ID(), 'fave_property_size', true);
                $address     = get_post_meta(get_the_ID(), 'fave_property_map_address', true);

                if (!empty($prop_bed)) {
                    $prop_bed = esc_attr($prop_bed);
                    $prop_bed_label = ($prop_bed > 1) ? fave_option('glc_beds', 'Beds') : fave_option('glc_bed', 'Bed');

                    $beds = '<span>' . $prop_bed . '</span> <span class="item-amenities-text">' . $prop_bed_label . '</span> ';
                }
                if (!empty($prop_bath)) {
                    $prop_bath = esc_attr($prop_bath);
                    $prop_bath_label = ($prop_bath > 1) ? fave_option('glc_baths', 'Baths') : fave_option('glc_bath', 'Bath');

                    $baths = '<span>' . $prop_bath . '</span> <span class="item-amenities-text">' . $prop_bath_label . '</span> ';
                }

                $listing_area_size = houzez_get_listing_area_size($post_id);

                if (!empty($listing_area_size)) {
                    $area = '<span>' . houzez_get_listing_area_size($post_id) . '</span> <span>' . houzez_get_listing_size_unit($post_id) . '</span>';
                }

                if (!empty($price_prefix)) {
                    $price_prefix = '<span class="price-start">' . $price_prefix . '</span>';
                }

                $thumbnail = houzez_get_image_url('houzez-item-image-1', $post_id);


                $mail_content .= '
                    <table style="padding: 0 0 20px 0; margin: 10px auto 30px auto !important; background-color: #fff; border-radius: 4px; overflow: hidden;background:white !important">
                        <tbody>
                        <tr>
                        <td>
                        <div class="email-listings-image">
                            <a href="' . get_permalink() . '">
  										<div class="status-label">' . houzez_taxonomy_simple('property_status') . '</div>
                                <img class="img-fluid" src="' . $thumbnail[0] . '" alt="image">
                            </a>
                        </div>
                        <!-- email-listings-image -->
                        <table style="padding: 5px 25px 5px;max-width: 350px;margin: 0 auto;">
                            <h2 class="item-title"><a href="' . get_permalink() . '">' . get_the_title() . '</a></h2>
										<h3 class="item-title"><strong>' . str_ireplace(["<li", "</li"], ["<span", "</span"], houzez_listing_price_v1()) . '</strong></h3>
                            <address class="item-address">' . esc_attr($address) . '</address>
                            <ul style="list-style: none; margin: 0; padding: 0; padding-start: 0px; text-align: center;" class="item-amenities">
                                <li style="padding-bottom:7px !important;padding-top:6px !important">
								<span class="item-amenities-beds">
									' . $beds . '
								</span>
								&nbsp;
								<span class="item-amenities-baths">
									 ' . $baths . '
								</span>
                                </li>
                                
                                <li class="item-amenities-sqft">
                                    <span style="margin-bottom:5px"> ' . $area . ' </span>
                                </li>
                                <li class="item-amenities-type">
                                    <div class="type-label">' . houzez_taxonomy_simple('property_type') . '</div>
                                </li>
                            </ul>
                        </table>
                        </td>
                        </tr>
                        </tbody>
                    </table>
                ';


            endwhile;
            $mail_content .= '</div>';
            $mail_content .= '</div>';
            $mail_content .= '</div>';
            $mail_content .= "\r\n" . esc_html__('If you no longer wish to be kept informed, please click ', 'houzez') . ' ';
            $mail_content .= '<a href="' . esc_url(home_url('/unsubscribe/')) . '" target="_blank" rel="noopener">' . esc_html__('UNSUBSCRIBE', 'houzez') . '</a>.';
            $mail_content .= '</div>';
        } else {
            $mail_content = '';
            $prop_count = 0;
        }

        wp_reset_postdata();

        $data = array(
            'mail_content' => $mail_content,
            'prop_count'  => $prop_count,
            'property_ids' => $property_ids,
            'filters_summary' => $filters_summary
        );

        return $data;
    }

endif;


if (!function_exists('houzez_send_emails_match_submission')) :
    /**
     * Convert email content to use inline styles for better email client compatibility
     * This function replaces CSS classes with inline styles to ensure Gmail compatibility
     */
    function add_inline_styles_to_email_content($content)
    {
        // Define CSS class to inline style mappings
        $style_mappings = array(
            'email-listings' => 'max-width: 350px; margin: 0 auto;',
            'email-content' => 'max-width: 350px; margin: 0 auto 20px auto; padding: 0 0 10px; font-weight: 300;',
            'email-footer' => 'max-width: 350px; margin: 0 auto; color: #5c6872; text-align: center; font-size: 14px; line-height: 20px; font-weight: 300;',
            'email-header-inner' => 'max-width: 350px; margin: 0 auto;',
            'email-header' => 'background-color: #fff; padding: 15px 0; margin-bottom: 40px; box-shadow: 0 4px 8px rgba(0,0,0,.10);',
            'email-listings-item' => 'padding: 0; margin-bottom: 30px; background-color: #fff; border-radius: 4px; overflow: hidden;',
            'email-listings-content' => 'padding: 20px 25px 25px;',
            'email-listings-image' => 'position: relative;',
            'img-fluid' => 'max-width: 100%;',
            'btn' => 'display: block; text-decoration: none; background-color: #004274; border-color: #004274; color: #fff; border-radius: 4px; padding: 12px; text-align: center; font-size: 16px; line-height: 24px; font-weight: 500;',
            'item-price' => 'font-size: 18px; line-height: 24px; font-weight: bold !important; color: #161616;',
            'item-sub-price' => 'font-size: 15px; line-height: 24px; font-weight: 300;',
            'item-title' => 'color:#1078C8;font-size: 20px; line-height: 24px; font-weight: bold !important; margin-bottom: 10px;',
            'item-address' => 'font-weight: 300; margin: 0 0 10px; font-style: normal; color: #5c6872; font-size: 16px; line-height: 24px;',
            'item-amenities' => 'font-size: 16px; line-height: 24px; font-weight: 400;color:#5c6872',
            'item-amenities-text' => 'font-weight: 300; color: #5c6872; margin-right: 12px;',
            'item-amenities-type' => 'display: block; margin-top: 10px;',
            'item-amenities-sqft' => 'display: block;',
            'status-label' => 'color: #fff; background-color: #e95a28; border-radius: 4px; padding: 4px 10px !important; font-size: 10px; text-transform: uppercase; position: static; top: 25px; left: 25px; z-index: 1; font-weight: 500; letter-spacing: .5px;font-weight: bold !important',
            'type-label' => 'font-size: 14px; text-transform: uppercase;margin-top: 12px !important;text-align:center',
            'item-price-wrap' => 'text-decoration: none; position: static; bottom: 25px; left: 25px; z-index: 1; color:#1078c8; font-size: 18px; font-weight: 400;',
            'social-media' => 'margin: 0 0 20px 0;',
            'follow' => 'text-align: center; margin: 20px 0;'
        );

        // Apply inline styles to elements with classes
        foreach ($style_mappings as $class => $styles) {
            // Replace class attributes with style attributes
            $content = preg_replace(
                '/class=["\']([^"\']*\b' . preg_quote($class, '/') . '\b[^"\']*)["\']/',
                'style="' . $styles . '"',
                $content
            );

            // Also handle cases where the class is the only class
            $content = preg_replace(
                '/class=["\']' . preg_quote($class, '/') . '["\']/',
                'style="' . $styles . '"',
                $content
            );
        }

        // Add default inline styles to common HTML elements
        $content = preg_replace('/<p(?![^>]*style=)/', '<p style="margin-bottom: 20px; font-family: Helvetica, Arial, sans-serif; font-size: 16px; line-height: 24px; font-weight: 300;"', $content);

        // Remove existing style and class attributes from ul elements and add new ones
        $content = preg_replace('/<ul[^>]*style=["\'][^"\']*["\']([^>]*)>/', '<ul$1>', $content);
        $content = preg_replace('/<ul[^>]*class=["\'][^"\']*["\']([^>]*)>/', '<ul$1>', $content);
        $content = preg_replace('/<ul/', '<ul style="list-style-type: none !important; margin: 0; padding: 0 !important ;padding-inline-start: 0px !important; text-align: center;"', $content);

        $content = preg_replace('/<li(?![^>]*style=)/', '<li style="list-style: none;"', $content);
        $content = preg_replace('/<a(?![^>]*style=)/', '<a style="color:#1078c8;text-decoration: none;"', $content);
        $content = preg_replace('/<img(?![^>]*style=)/', '<img style="max-width: 100%; height: auto;"', $content);

        // Handle table elements for better email compatibility
        $content = preg_replace('/<table(?![^>]*style=)/', '<table style="border-collapse: collapse; width: 100%;"', $content);
        $content = preg_replace('/<td(?![^>]*style=)/', '<td style="padding: 0px; vertical-align: top;"', $content);
        $content = preg_replace('/<th(?![^>]*style=)/', '<th style="padding: 10px; text-align: left; font-weight: bold;"', $content);

        return $content;
    }

    function houzez_send_emails_match_submission($user_email, $subject, $message, $context = array())
    {
        // If context not passed (e.g., called via theme's houzez_emails_filter_replace_2), recover from transient
        if (empty($context) || !is_array($context)) {
           $transient_ctx = get_transient('fix_houzez_last_context');
            if (is_array($transient_ctx)) {
                $context = $transient_ctx;
                delete_transient('fix_houzez_last_context');
            } else {
                $context = array();
            }
       }
 
        $headers = array();
        $fromemail = 'noreply@' . $_SERVER['HTTP_HOST'] . '';
        $headers[] = 'From: No Reply <noreply@example.com>';

        $enable_html_emails = fave_option('enable_html_emails');
        $enable_email_header = fave_option('enable_email_header');
        $enable_email_footer = fave_option('enable_email_footer');

        $headers[] = "Content-Type: text/html; charset=UTF-8";


        $headers = apply_filters("houzez_match_listings_mail_header", $headers); // Filter for modify the header in child theme

        $enable_html_emails = fave_option('enable_html_emails');
        $email_head_logo = fave_option('email_head_logo')['url'];
        $email_head_bg_color = fave_option('email_head_bg_color');
        $email_foot_bg_color = fave_option('email_foot_bg_color');
        $email_footer_content = fave_option('email_footer_content');

        $social_1_icon = fave_option('social_1_icon')['url'];
        $social_1_link = fave_option('social_1_link');
        $social_2_icon = fave_option('social_2_icon')['url'];
        $social_2_link = fave_option('social_2_link');
        $social_3_icon = fave_option('social_3_icon')['url'];
        $social_3_link = fave_option('social_3_link');
        $social_4_icon = fave_option('social_4_icon')['url'];
        $social_4_link = fave_option('social_4_link');

        $socials = '';
        if (!empty($social_1_icon) || !empty($social_2_icon) || !empty($social_3_icon) || !empty($social_4_icon)) {
            $socials = '<div class="follow">';
            $socials .= '<p>' . esc_html__('Follow us on', 'houzez') . '</p>';

            $socials .= '<div>';
            if (!empty($social_1_icon)) {
                $socials .= '<a href="' . esc_url($social_1_link) . '" style="margin-right: 5px"><img src="' . esc_url($social_1_icon) . '" width="20" height="20" alt=""> </a>';
            }
            if (!empty($social_2_icon)) {
                $socials .= '<a href="' . esc_url($social_2_link) . '" style="margin-right: 5px"><img src="' . esc_url($social_2_icon) . '" width="20" height="20" alt=""> </a>';
            }
            if (!empty($social_3_icon)) {
                $socials .= '<a href="' . esc_url($social_3_link) . '" style="margin-right: 5px"><img src="' . esc_url($social_3_icon) . '" width="20" height="20" alt=""> </a>';
            }
            if (!empty($social_4_icon)) {
                $socials .= '<a href="' . esc_url($social_4_link) . '" style="margin-right: 5px"><img src="' . esc_url($social_4_icon) . '" width="20" height="20" alt=""> </a>';
            }

            $socials .= '</div>';
            $socials .= '</div>';
        }

        $email_wrap_start = '<!DOCTYPE html>
                        <html>
                        <body style="padding: 0; margin: 0;">

                            <!-- main-wrap -->
                            <div class="main-wrap" style="text-align: center; font-family: Arial, sans-serif; font-size: 14px; line-height: 22px; background-color: #F8F8F8; padding-bottom:20px;">';

        $email_wrap_end = '</div></body></html>';

        $email_header = '<div class="header" style="background-color: ' . esc_attr($email_head_bg_color) . '; padding: 20px 0; margin: 0 0 30px;">
            <a style="display: inline-block; text-decoration: none;" href="#"><img src="' . esc_url($email_head_logo) . '"></a>
        </div>';

        $email_footer = '<div class="footer" style="margin-top: 60px; text-align:center; background: ' . $email_foot_bg_color . '; color: #777777; padding: 60px 10px; margin: 0 auto;">
            ' . $email_footer_content . '

            ' . $socials . '

        </div>';

        $email_content = $email_wrap_start;

        if ($enable_email_footer != 0) {
            $email_content .= $email_header;
        }

        // Remove the <style> tag completely and use inline styles in the message content
        $email_content .= wp_kses_post((wptexturize(add_inline_styles_to_email_content($message))));

        if ($enable_email_footer != 0) {
            $email_content .= $email_footer;
        }

        $email_content .= $email_wrap_end;

        $email_messages = $email_content;


 // Actually send
         $mail_sent = @wp_mail(
            $user_email,
            $subject,
            $email_messages,
            $headers
        );

       
        // $mail_sent = @wp_mail(
        //     'bohoh34460@bablace.com',
        //     $subject . " -- " . $user_email,
        //     $email_messages,
        //     $headers
        // );


     


        // Build logs per property with link and matched filters badges
        $property_ids = isset($context['property_ids']) && is_array($context['property_ids']) ? $context['property_ids'] : array();
        $filters_summary = isset($context['filters_summary']) && is_array($context['filters_summary']) ? $context['filters_summary'] : array();
        $filters_str = implode(' | ', $filters_summary);

        $email_logs = get_option('fix_houzez_email_logs', array());
        if (!empty($property_ids)) {
            foreach ($property_ids as $pid) {
                $email_logs[] = array(
                    'date' => current_time('Y-m-d H:i:s'),
                    'recipient' => $user_email,
                    'property_title' => get_the_title($pid),
                    'property_id' => $pid,
                    'property_link' => get_permalink($pid),
                    'matched_filters' => $filters_summary,
                    'status' => $mail_sent ? 'sent' : 'failed'
                );
            }
        } else {
            // Fallback single row
            $email_logs[] = array(
                'date' => current_time('Y-m-d H:i:s'),
                'recipient' => $user_email,
                'property_title' => 'Multiple Properties',
                'property_id' => 'N/A',
                'property_link' => '',
                'matched_filters' => $filters_summary,
                'status' => $mail_sent ? 'sent' : 'failed'
            );
        }

        // Keep only last 100 logs to prevent database bloat
        if (count($email_logs) > 100) {
            $email_logs = array_slice($email_logs, -100);
        }

        update_option('fix_houzez_email_logs', $email_logs);

        return $mail_sent;
    };
endif;


/**
 * Send test email for a specific property to test email template
 */
if (!function_exists('houzez_send_test_email')) :
    function houzez_send_test_email($test_email, $property_id)
    {
        // Validate email address
        if (!is_email($test_email)) {
            return array('success' => false, 'message' => 'Invalid email address');
        }

        // Validate property ID
        if (!is_numeric($property_id) || !get_post($property_id)) {
            return array('success' => false, 'message' => 'Invalid property ID');
        }

        // Check if the post is actually a property
        if (get_post_type($property_id) !== 'property') {
            return array('success' => false, 'message' => 'Post ID is not a property');
        }

        // Set global variables for logging
        $GLOBALS['current_property_id'] = $property_id;
        $GLOBALS['current_property_title'] = get_the_title($property_id);

        // Create arguments for a single property
        $args = array(
            'post_type' => 'property',
            'post_status' => 'publish',
            'posts_per_page' => 1,
            'post__in' => array($property_id)
        );

        // Generate email content using the existing function
        $email_data = houzez_compose_send_email($args);

        if (empty($email_data['mail_content'])) {
            return array('success' => false, 'message' => 'No email content generated for this property');
        }

        // Prepare email subject
        $property_title = get_the_title($property_id);
        $subject = 'Test Email: ' . $property_title . ' - Property Listing';

        // Send the email
        $mail_sent = houzez_send_emails_match_submission($test_email, $subject, $email_data['mail_content'], $email_data);

        // Clean up global variables
        unset($GLOBALS['current_property_id']);
        unset($GLOBALS['current_property_title']);

        if ($mail_sent) {
            return array(
                'success' => true,
                'message' => 'Test email sent successfully to ' . $test_email,
                'property_title' => $property_title,
                'property_id' => $property_id
            );
        } else {
            return array('success' => false, 'message' => 'Failed to send test email');
        }
    }
endif;
