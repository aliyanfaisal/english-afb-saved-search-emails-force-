<?php
if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class SavedSearchMatcher {
    /**
     * Normalize saved search args: remove empty meta/tax entries, preserve relations.
     */
    private function normalize_query_args($args) {
        if (!is_array($args)) { return array(); }

        // Clean tax_query
        if (isset($args['tax_query']) && is_array($args['tax_query'])) {
            $relation = isset($args['tax_query']['relation']) ? $args['tax_query']['relation'] : 'AND';
            $clean_tax = array();
            foreach ($args['tax_query'] as $k => $tq) {
                if ($k === 'relation') { continue; }
                if (!is_array($tq)) { continue; }
                $taxonomy = isset($tq['taxonomy']) ? $tq['taxonomy'] : '';
                $terms = isset($tq['terms']) ? (is_array($tq['terms']) ? array_filter($tq['terms']) : array($tq['terms'])) : array();
                if ($taxonomy && !empty($terms)) {
                    $clean_tax[] = array(
                        'taxonomy' => $taxonomy,
                        'field' => isset($tq['field']) ? $tq['field'] : 'slug',
                        'terms' => $terms,
                    );
                }
            }
            if (!empty($clean_tax)) {
                $clean_tax['relation'] = $relation;
                $args['tax_query'] = $clean_tax;
            } else {
                unset($args['tax_query']);
            }
        }

        // Clean meta_query recursively
        if (isset($args['meta_query']) && is_array($args['meta_query'])) {
            $relation = isset($args['meta_query']['relation']) ? $args['meta_query']['relation'] : 'AND';
            $flatten = function($node) use (&$flatten) {
                $result = array();
                if (!is_array($node)) { return $result; }
                foreach ($node as $k => $child) {
                    if ($k === 'relation') { continue; }
                    if (is_array($child) && isset($child['key']) && array_key_exists('value', $child)) {
                        $val = $child['value'];
                        $has_value = (is_array($val) && count(array_filter($val, function($v){ return $v !== '' && $v !== null; })) > 0) || (is_scalar($val) && $val !== '' && $val !== 'any');
                        $has_key = !empty($child['key']);
                        if ($has_key && $has_value) {
                            $result[] = array(
                                'key' => $child['key'],
                                'value' => $child['value'],
                                'compare' => isset($child['compare']) ? $child['compare'] : '=',
                                'type' => isset($child['type']) ? $child['type'] : 'CHAR',
                            );
                        }
                    } elseif (is_array($child)) {
                        $result = array_merge($result, $flatten($child));
                    }
                }
                return $result;
            };
            $clean_meta = $flatten($args['meta_query']);
            if (!empty($clean_meta)) {
                $clean_meta['relation'] = $relation;
                $args['meta_query'] = $clean_meta;
            } else {
                unset($args['meta_query']);
            }
        }

        return $args;
    }

    /**
     * True if there is at least one tax_query or meta_query with conditions.
     */
    private function has_meaningful_filters($args) {
        $has_tax = isset($args['tax_query']) && is_array($args['tax_query']) && count(array_filter(array_keys($args['tax_query']), function($k){ return $k !== 'relation'; })) > 0;
        $has_meta = isset($args['meta_query']) && is_array($args['meta_query']) && count(array_filter(array_keys($args['meta_query']), function($k){ return $k !== 'relation'; })) > 0;
        return $has_tax || $has_meta;
    }

    /**
     * Process saved searches and send emails for properties matching in the last 24 hours.
     * Returns true if any attempt was made, false if no saved searches were found.
     */
    public function process() {
        global $wpdb;

        $table_name = $wpdb->prefix . 'houzez_search';
        $batch_size = 200;
        $offset = 0;
        $results = array();
        while (true) {
            $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . $table_name . ' LIMIT %d OFFSET %d', $batch_size, $offset), OBJECT);
            if (empty($rows)) { break; }
            $results = array_merge($results, $rows);
            $offset += $batch_size;
        }

        if (empty($results)) {
            return false;
        }

        foreach ($results as $saved_search) {

            // $user_email = isset($saved_search->email) ? $saved_search->email : '';
            // $debug_file = plugin_dir_path(__FILE__) . 'debug_user_matches.log';
            // if (!empty($user_email)) {
            //     $entry = array($user_email => 'yes');
            //     @file_put_contents($debug_file, json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL, FILE_APPEND | LOCK_EX);
               
            // }

            //  continue;


            $raw_query = isset($saved_search->query) ? $saved_search->query : '';
            $arguments = array();
            if ($raw_query !== '') {
                $decoded = base64_decode($raw_query, true);
                if ($decoded !== false) {
                    $maybe = @unserialize($decoded);
                    if (is_array($maybe)) {
                        $arguments = $maybe;
                    }
                    if (empty($arguments)) {
                        $t = trim($decoded);
                        $j = json_decode($t, true);
                        if (is_array($j)) {
                            $arguments = $j;
                        } elseif (is_string($j)) {
                            $j_inner = json_decode($j, true);
                            if (is_array($j_inner)) {
                                $arguments = $j_inner;
                            }
                        }
                        if (empty($arguments)) {
                            $u = stripslashes(trim($t, "\"'"));
                            $j2 = json_decode($u, true);
                            if (is_array($j2)) {
                                $arguments = $j2;
                            } elseif (is_string($j2)) {
                                $j2_inner = json_decode($j2, true);
                                if (is_array($j2_inner)) {
                                    $arguments = $j2_inner;
                                }
                            }
                        }
                    }
                }
            }


          


            if (!is_array($arguments)) {
                $arguments = array();
            }

            // Normalize and skip if no meaningful filters remain
            $arguments = $this->normalize_query_args($arguments);
            if (!$this->has_meaningful_filters($arguments)) {
                continue;
            }

            // Enforce property type and 24-hour rolling window
            $current_time = current_time('timestamp');
            $twenty_four_hours_ago = $current_time - (24 * 60 * 60);

            $arguments['post_type'] = 'property';
            $arguments['post_status'] = 'publish';
            $arguments['posts_per_page'] = -1;
            $arguments['date_query'] = array(
                array(
                    'after' => date('Y-m-d H:i:s', $twenty_four_hours_ago),
                    'before' => date('Y-m-d H:i:s', $current_time),
                    'inclusive' => true,
                ),
            );

            // Compose email content for the matched properties
            $data = houzez_compose_send_email($arguments);

            $user_email = isset($saved_search->email) ? $saved_search->email : '';


            
            if (!empty($user_email) && !empty($data['mail_content'])) {
                // Subject and message from theme options, fallback to defaults
                $value_message = function_exists('fave_option') ? fave_option('houzez_matching_submissions') : '';
                $value_subject = function_exists('fave_option') ? fave_option('houzez_subject_matching_submissions') : __('Matching Submissions', 'houzez');

                // WPML compatibility (mirroring core behavior)
                if (function_exists('do_action')) {
                    do_action('wpml_register_single_string', 'houzez', 'houzez_email_' . $value_message, $value_message);
                    do_action('wpml_register_single_string', 'houzez', 'houzez_email_subject_' . $value_subject, $value_subject);
                    $value_message = apply_filters('wpml_translate_single_string', $value_message, 'houzez', 'houzez_email_' . $value_message);
                    $value_subject = apply_filters('wpml_translate_single_string', $value_subject, 'houzez', 'houzez_email_subject_' . $value_subject);
                }

                // Build args for placeholder replacement like core
                $args = array(
                    'matching_submissions' => $data['mail_content'],
                    'listing_count' => isset($data['prop_count']) ? (int)$data['prop_count'] : 0,
                );

                // Send notification action (align with core)
                $notificationArgs = array(
                    'title' => $value_subject,
                    'message' => $value_message,
                    'type' => 'matching_submissions',
                    'to' => $user_email,
                    'search_url' => isset($saved_search->url) ? $saved_search->url : '',
                );
                do_action('houzez_send_notification', $notificationArgs);

                // Preserve our detailed context for logs when theme calls sender
                set_transient('fix_houzez_last_context', $data, 60);

                // Use core email maker; it will call our overridden houzez_send_emails_match_submission
                if (function_exists('houzez_emails_filter_replace_2')) {
                    houzez_emails_filter_replace_2($user_email, $value_message, $value_subject, $args);
                } else {
                    // Fallback to our direct sender
                    houzez_send_emails_match_submission($user_email, $value_subject, $data['mail_content'], $data);
                }
            }
        }

        return true;
    }
}