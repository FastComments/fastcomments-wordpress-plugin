<?php
/*
Plugin Name: FastComments
Plugin URI: https://fastcomments.com
Description: A live, fast, privacy-focused commenting system with advanced spam prevention capabilities.
Version: 3.20.0
Author: winrid @ FastComments
License: GPL-2.0+
*/

// Safe guard to prevent loading this from outside wordpress.
if (!defined('WPINC')) {
    die;
}

// wp-cli loads plugins inside a function, where this would otherwise be a local that the rest of the plugin never sees.
global $FASTCOMMENTS_VERSION;
// A string, since a float would print 3.19.10 as "3.191", the same as 3.19.1.
$FASTCOMMENTS_VERSION = '3.20.0';

/**
 * Who may connect, configure and sync FastComments. manage_options and not activate_plugins, which a site
 * administrator on a multisite network does not have unless the network enables the plugins menu.
 */
function fc_can_manage()
{
    return current_user_can('manage_options');
}

require_once plugin_dir_path(__FILE__) . 'admin/fastcomments-admin.php';
require_once plugin_dir_path(__FILE__) . 'public/fastcomments-public.php';
require_once plugin_dir_path(__FILE__) . 'public/fastcomments-sidebar-widgets.php';
$fastcomments_public = new FastCommentsPublic();
$fastcomments_public->setup_api_listeners(); // TODO able to do this without new()?

// Returns the FastComments embed comments template
function fc_comments_template()
{
    $path = plugin_dir_path(__FILE__) . 'public/fastcomments-widget-view.php';
    if (!file_exists($path)) {
        throw new Exception('Could not find file! ' . esc_html($path));
    }
    return $path;
}

// Returns the FastComments embed comments template
// This method takes more arguments, like post id, but we found it not to be reliable.
function fc_comment_count_template($text_no_comments = "")
{
    global $post;
    $post_id = -1;
    if (isset($post) && $post->ID) {
        $post_id = $post->ID;
    }
    // we add opacity here to prevent flash of content when rendering the original text and then loading our script. We have a style override for users without JS.
    return "<span class=\"fast-comments-count\" data-fast-comments-url-id=\"$post_id\" style=\"opacity: 0;\">$text_no_comments</span>";
}

// Sets up the FastComments embed comment count script if needed. This is done this way, with wp_footer, to prevent loading an external script.
function fc_add_comment_count_scripts()
{
    global $post;

    if (!isset($post) || is_singular()) {
        return;
    }

    global $FASTCOMMENTS_VERSION;
    $cdn = FastCommentsPublic::getCDN();
    wp_enqueue_script('fastcomments_widget_count', "$cdn/js/embed-widget-comment-count-bulk.min.js", array(), $FASTCOMMENTS_VERSION, true);
    $jsonFcConfig = wp_json_encode(array(
        "tenantId" => get_option('fastcomments_tenant_id')
    ));
    wp_add_inline_script('fastcomments_widget_count', "window.FastCommentsBulkCountConfig = $jsonFcConfig;", 'before');
}

// Shows the counts when JS is off, since they start hidden to prevent a flash of the original text.
function fc_add_comment_count_config()
{
    global $post;

    if (!isset($post) || is_singular()) {
        return;
    }

    echo "<noscript><style>.fast-comments-count { opacity: 1 !important; }</style></noscript>";
}

// Comments can load as long as we have a tenant id.
if (get_option('fastcomments_tenant_id')) {
    add_filter('comments_template', 'fc_comments_template', 9001);
    function fc_comment_block_template($block_content, $parsed_block)
    {
        if ('core/comments' === $parsed_block['blockName'] && get_option('fastcomments_tenant_id')) {
            $path = fc_comments_template();
            ob_start();
            require_once $path;
            return ob_get_clean();
        }
        return $block_content;
    }

    add_filter('pre_render_block', 'fc_comment_block_template', 9002, 2);
    add_filter('comments_number', 'fc_comment_count_template', 9002);
    add_action('wp_enqueue_scripts', 'fc_add_comment_count_scripts', 100);
    add_action('wp_footer', 'fc_add_comment_count_config', 100);

    // Prevent spam bots from submitting to WordPress's native comment endpoints
    add_action('pre_comment_on_post', 'fc_block_native_submissions');
    add_filter('rest_pre_insert_comment', 'fc_block_rest_comments', 10, 2);
}

// Block submissions to wp-comments-post.php
function fc_block_native_submissions($comment_post_ID) {
    // When FastComments is active, block native WordPress comment submissions
    if (get_option('fastcomments_tenant_id')) {
        wp_die(esc_html__('Comments must be submitted through FastComments.', 'fastcomments'), esc_html__('Comments Disabled', 'fastcomments'), array('response' => 403));
    }
}

// Block REST API comment submissions
function fc_block_rest_comments($prepared_comment, $request) {
    // When FastComments is active, block REST API comment submissions
    if (get_option('fastcomments_tenant_id')) {
        return new WP_Error(
            'fastcomments_rest_blocked',
            __('Comments must be submitted through FastComments.', 'fastcomments'),
            array('status' => 403)
        );
    }
    return $prepared_comment;
}

function fastcomments_cron()
{
    require_once plugin_dir_path(__FILE__) . 'core/FastCommentsWordPressIntegration.php';
    $fastcomments = new FastCommentsWordPressIntegration();
    try {
        $fastcomments->log('debug', 'Begin cron tick.');
        $fastcomments->tick();
        $fastcomments->log('debug', 'End cron tick.');
    } catch (Exception $e) {
        $fastcomments->log('error', 'FastComments cron failed: ' . $e->getMessage());
    }
}

add_action('fastcomments_cron_hook', 'fastcomments_cron');
add_action('fastcomments_send_comments_continue_hook', 'fastcomments_cron');

/**
 * Keeps the FastComments account of a user current as they change in WordPress, so the user sync only has to run once.
 * The user is sent when the request ends, for the site the change happened on. One save fires several user hooks, and
 * on a network WordPress gives a new user a role on the current site and takes it away again before the request is
 * over, so only by then is it known who changed and which sites they belong to.
 */
function fc_sync_changed_user($user_id)
{
    global $fc_changed_users;
    if (!is_array($fc_changed_users)) {
        $fc_changed_users = array();
        add_action('shutdown', 'fc_flush_changed_users');
    }
    $fc_changed_users[get_current_blog_id()][(int)$user_id] = true;
}

function fc_flush_changed_users()
{
    global $fc_changed_users;
    $changed_users = is_array($fc_changed_users) ? $fc_changed_users : array();
    $fc_changed_users = array();
    require_once plugin_dir_path(__FILE__) . 'core/FastCommentsWordPressIntegration.php';
    foreach ($changed_users as $blog_id => $user_ids) {
        $switched = is_multisite() && (int)$blog_id !== get_current_blog_id();
        if ($switched) {
            switch_to_blog($blog_id);
        }
        $fastcomments = new FastCommentsWordPressIntegration();
        foreach ($user_ids as $user_id => $changed) {
            try {
                $fastcomments->syncUser($user_id);
            } catch (Exception $e) {
                $fastcomments->log('error', 'FastComments failed to sync changed user ' . $user_id . ': ' . $e->getMessage());
            }
        }
        if ($switched) {
            restore_current_blog();
        }
    }
}

// Avatar plugins keep the picture in user meta, so a changed picture only shows up as a meta change.
function fc_sync_changed_user_meta($meta_id, $user_id, $meta_key)
{
    global $wpdb;
    $avatar_meta_keys = apply_filters('fastcomments_user_avatar_meta_keys', array('simple_local_avatar', 'basic_user_avatar', $wpdb->prefix . 'user_avatar'));
    if (in_array($meta_key, $avatar_meta_keys, true)) {
        fc_sync_changed_user($user_id);
    }
}

add_action('user_register', 'fc_sync_changed_user');
add_action('profile_update', 'fc_sync_changed_user');
add_action('set_user_role', 'fc_sync_changed_user');
add_action('add_user_role', 'fc_sync_changed_user');
add_action('remove_user_role', 'fc_sync_changed_user');
// WordPress switches to the site the user is added to before firing this, so the change is queued for that site.
add_action('add_user_to_blog', 'fc_sync_changed_user');
add_action('added_user_meta', 'fc_sync_changed_user_meta', 10, 3);
add_action('updated_user_meta', 'fc_sync_changed_user_meta', 10, 3);
add_action('deleted_user_meta', 'fc_sync_changed_user_meta', 10, 3);

function fastcomments_cron_schedules($schedules)
{
    $schedules['fastcomments_five_minutes'] = array(
        'interval' => 300,
        'display' => 'Every 5 minutes (FastComments)'
    );
    $schedules['fastcomments_fifteen_minutes'] = array(
        'interval' => 900,
        'display' => 'Every 15 minutes (FastComments)'
    );
    return $schedules;
}

add_filter('cron_schedules', 'fastcomments_cron_schedules');

function fastcomments_activate()
{
    require_once plugin_dir_path(__FILE__) . 'core/FastCommentsWordPressIntegration.php';
    $fastcomments = new FastCommentsWordPressIntegration();
    $fastcomments->activate();
}

/** Runs $callback once in every site of the network, or once here on a single site. */
function fc_for_each_site($callback)
{
    if (!is_multisite()) {
        call_user_func($callback);
        return;
    }
    $offset = 0;
    do {
        $site_ids = get_sites(array('fields' => 'ids', 'number' => 100, 'offset' => $offset));
        foreach ($site_ids as $site_id) {
            switch_to_blog($site_id);
            call_user_func($callback);
            restore_current_blog();
        }
        $offset += 100;
    } while (count($site_ids) === 100);
}

function fc_deactivate_site()
{
    $fastcomments = new FastCommentsWordPressIntegration();
    $fastcomments->deactivate();
}

// WordPress runs this once for the whole network, in the main site, so the other sites have to be visited from here.
function fastcomments_deactivate($network_wide = false)
{
    require_once plugin_dir_path(__FILE__) . 'core/FastCommentsWordPressIntegration.php';
    if ($network_wide) {
        fc_for_each_site('fc_deactivate_site');
    } else {
        fc_deactivate_site();
    }
}

// WordPress only drops its own tables when a site is deleted from a network.
function fc_drop_site_tables($tables, $site_id)
{
    global $wpdb;
    $prefix = $wpdb->get_blog_prefix($site_id);
    $tables[] = $prefix . 'fastcomments_comment_ids';
    $tables[] = $prefix . 'fastcomments_event_ids';
    return $tables;
}

add_filter('wpmu_drop_tables', 'fc_drop_site_tables', 10, 2);

function fastcomments_update()
{
    require_once plugin_dir_path(__FILE__) . 'core/FastCommentsWordPressIntegration.php';
    $fastcomments = new FastCommentsWordPressIntegration();
    $fastcomments->update();
}

register_activation_hook(__FILE__, 'fastcomments_activate');
register_deactivation_hook(__FILE__, 'fastcomments_deactivate');
add_action('plugins_loaded', 'fastcomments_update');

