<div id="fastcomments-admin">
    <a class="logo" href="<?php echo esc_url(FastCommentsPublic::getSite()) ?>" target="_blank">
        <img src="<?php echo esc_url(plugin_dir_url(dirname(__FILE__))); ?>/admin/images/logo-50.png" alt="FastComments Logo"
             title="FastComments Logo">
        <span class="text">FastComments.com</span>
    </a>
    <a class="fc-back" href="<?php echo esc_url(admin_url('admin.php?page=fastcomments')); ?>">&larr; Dashboard</a>
    <?php fc_render_site_status_panel(); ?>
    <div class="fc-card">
        <h3>Advanced Settings</h3>
        <?php
        require_once plugin_dir_path(__FILE__) . '../core/FastCommentsWordPressIntegration.php';
        $updated = false;
        $sync_schedule_options = FastCommentsWordPressIntegration::getSyncScheduleOptions();
        $log_level_options = array('debug', 'info', 'warn', 'error', 'disabled');
        $widget_options = array('0', '1');
        $is_settings_post = isset($_POST['sync-interval']) || isset($_POST['log-level']) || isset($_POST['widget']);
        if ($is_settings_post && check_admin_referer('fastcomments_advanced_settings')) {
            // sanitize_key returns '' for arrays, which none of the allowlists contain.
            $sync_interval = isset($_POST['sync-interval']) ? sanitize_key(wp_unslash($_POST['sync-interval'])) : '';
            $log_level = isset($_POST['log-level']) ? sanitize_key(wp_unslash($_POST['log-level'])) : '';
            $widget = isset($_POST['widget']) ? sanitize_key(wp_unslash($_POST['widget'])) : '';
            if (array_key_exists($sync_interval, $sync_schedule_options) && $sync_interval !== FastCommentsWordPressIntegration::getSyncSchedule()) {
                update_option('fastcomments_sync_interval', $sync_interval);
                $fastcomments = new FastCommentsWordPressIntegration();
                $fastcomments->scheduleSync($sync_interval);
                $updated = true;
            }
            if (in_array($log_level, $log_level_options, true) && $log_level !== get_option('fastcomments_log_level')) {
                update_option('fastcomments_log_level', $log_level);
                $updated = true;
            }
            if (in_array($widget, $widget_options, true) && $widget !== get_option('fastcomments_widget')) {
                update_option('fastcomments_widget', $widget);
                $updated = true;
            }
        }
        if ($updated) {
            ?>
            <div class="notice notice-success is-dismissible" id="settings-updated-success">
                <p><strong>Changes Saved! <a
                                href="<?php echo esc_url(get_admin_url(null, "/admin.php?page=fastcomments&sub_page=advanced-settings", null)) ?>">Refresh</a>.</strong>
                </p>
                <button type="button" class="notice-dismiss" id="settings-updated-success-dismiss">
                    <span class="screen-reader-text">Dismiss this notice.</span>
                </button>
            </div>
            <?php
        }
        ?>
        <form method="post">
            <?php wp_nonce_field('fastcomments_advanced_settings'); ?>
            <table class="form-table" role="presentation">
                <tbody>
                <tr>
                    <th scope="row">
                        <label for="widget">Widget</label>
                    </th>
                    <td>
                        <select name="widget" id="widget">
                            <option value="0" <?php echo !get_option('fastcomments_widget') || get_option('fastcomments_widget') === "0" ? 'selected' : '' ?> >
                                Live Commenting
                            </option>
                            <option value="1" <?php echo get_option('fastcomments_widget') === "1" ? 'selected' : '' ?> >
                                Streaming Chat
                            </option>
                        </select>
                        <p class="description">
                            Changes the type of commenting widget used.
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="sync-interval">Sync Interval</label>
                    </th>
                    <td>
                        <select name="sync-interval" id="sync-interval">
                            <?php foreach ($sync_schedule_options as $schedule_key => $schedule_label) { ?>
                                <option value="<?php echo esc_attr($schedule_key) ?>" <?php echo FastCommentsWordPressIntegration::getSyncSchedule() === $schedule_key ? 'selected' : '' ?> >
                                    <?php echo esc_html($schedule_label) ?>
                                </option>
                            <?php } ?>
                        </select>
                        <p class="description">
                            How often new comments, edits, and deletions are pulled from FastComments into the WordPress
                            database. Runs via WP-Cron, so it only fires when your site receives traffic unless you
                            trigger wp-cron.php from a system cron.
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="log-level">Log Level</label>
                    </th>
                    <td>
                        <select name="log-level" id="log-level">
                            <option value="debug" <?php echo !get_option('fastcomments_log_level') || get_option('fastcomments_log_level') === 'debug' ? 'selected' : '' ?> >
                                Debug (Verbose)
                            </option>
                            <option value="info" <?php echo get_option('fastcomments_log_level') === 'info' ? 'selected' : '' ?> >
                                Info
                            </option>
                            <option value="warn" <?php echo get_option('fastcomments_log_level') === 'warn' ? 'selected' : '' ?> >
                                Warn
                            </option>
                            <option value="error" <?php echo get_option('fastcomments_log_level') === 'error' ? 'selected' : '' ?> >
                                Error
                            </option>
                            <option value="disabled" <?php echo get_option('fastcomments_log_level') === 'disabled' ? 'selected' : '' ?> >
                                Disabled
                            </option>
                        </select>
                        <p class="description">
                            Changing the log level might be desired to lower the amount of logs FastComments sends to the
                            PHP error log.
                        </p>
                    </td>
                </tr>
                </tbody>
            </table>
            <p class="submit">
                <button type="submit" class="button button-primary">Save Changes</button>
            </p>
        </form>
    </div>
    <?php fc_render_site_connection_settings(); ?>
</div>
<?php
global $FASTCOMMENTS_VERSION;
wp_enqueue_script('fastcomments_admin_advanced_settings_view', plugin_dir_url(__FILE__) . 'fastcomments-admin-advanced-settings-view.js', array(), $FASTCOMMENTS_VERSION);
?>
