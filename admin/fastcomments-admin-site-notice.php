<?php
/**
 * Lets an admin say what this site is when its address is not the one FastComments was connected at: a copy, the same
 * site at a new address, or a new site. Until one of those is chosen the site does not sync, so the choice is offered
 * on every admin page. A site with nothing wrong only shows its connection under Advanced Settings, where a wrong
 * choice can still be changed.
 */

function fc_site_integration()
{
    require_once plugin_dir_path(__FILE__) . '../core/FastCommentsWordPressIntegration.php';
    return new FastCommentsWordPressIntegration();
}

/** Whether an admin still has to choose what this site is. */
function fc_site_needs_answer($fastcomments)
{
    $state = $fastcomments->getSiteState();
    return $state === FastCommentsSiteIdentity::STATE_MISMATCH
        || ($state === FastCommentsSiteIdentity::STATE_FORCED_OFF && $fastcomments->isRefusedByServer());
}

function fc_site_action_labels()
{
    return array(
        'copy' => array(
            'button' => __('This is a copy', 'fastcomments'),
            'description' => __('A staging or development copy. Sync stays off and comments are read-only here.', 'fastcomments'),
            'confirm' => '',
        ),
        'moved' => array(
            'button' => __('The site moved', 'fastcomments'),
            'description' => __('This site replaces the old address. The connection moves here and sync resumes. The site at the old address stops syncing.', 'fastcomments'),
            'confirm' => __('Move the FastComments connection to this address? The site at the old address stops syncing.', 'fastcomments'),
        ),
        'new' => array(
            'button' => __('This is a new site', 'fastcomments'),
            'description' => __('A separate site. This disconnects it and starts setup again. Comments in WordPress stay.', 'fastcomments'),
            'confirm' => __('Disconnect this site from FastComments and start setup again?', 'fastcomments'),
        ),
    );
}

/**
 * @return array{title: string, body: string, actions: string[], issue: bool}|null Null when there is nothing to say (not connected).
 */
function fc_site_panel_content($fastcomments)
{
    if (!get_option('fastcomments_tenant_id')) {
        return null;
    }
    $state = $fastcomments->getSiteState();
    $registered = $fastcomments->getRegisteredSiteLabel();
    $current = $fastcomments->getCurrentSiteLabel();
    $connected_at = $registered
        /* translators: 1: address the site was connected at, 2: address the site runs at now */
        ? sprintf(__('FastComments was connected at %1$s. This site is at %2$s.', 'fastcomments'), $registered, $current)
        /* translators: %s: the site's address */
        : sprintf(__('FastComments is connected to a different site than %s.', 'fastcomments'), $current);

    switch ($state) {
        case FastCommentsSiteIdentity::STATE_MISMATCH:
            return array(
                'title' => __('FastComments sync is paused on this site', 'fastcomments'),
                'body' => $connected_at . ' ' . __('Comments and users stop syncing until you choose what this site is.', 'fastcomments'),
                'actions' => array('copy', 'moved', 'new'),
                'issue' => true,
            );
        case FastCommentsSiteIdentity::STATE_COPY:
            return array(
                'title' => __('This site is marked as a copy', 'fastcomments'),
                'body' => $connected_at . ' ' . __('Sync is off and comments are read-only here.', 'fastcomments'),
                'actions' => array('moved', 'new'),
                'issue' => true,
            );
        case FastCommentsSiteIdentity::STATE_FORCED_ON:
            return array(
                'title' => __('FastComments sync is off on this site', 'fastcomments'),
                'body' => __('FASTCOMMENTS_SAFE_MODE is set to true in wp-config.php. Sync is off and comments are read-only until it is removed.', 'fastcomments'),
                'actions' => array(),
                'issue' => true,
            );
        case FastCommentsSiteIdentity::STATE_FORCED_OFF:
            if ($fastcomments->isRefusedByServer()) {
                return array(
                    'title' => __('FastComments refuses to sync with this site', 'fastcomments'),
                    'body' => $connected_at . ' ' . __('FASTCOMMENTS_SAFE_MODE is set to false in wp-config.php, but FastComments only syncs with the address the connection is registered to.', 'fastcomments'),
                    'actions' => array('moved', 'new'),
                    'issue' => true,
                );
            }
            break;
    }
    return array(
        'title' => __('Site Connection', 'fastcomments'),
        /* translators: %s: the site's address */
        'body' => sprintf(__('FastComments is connected to this site at %s. If that is not right, say what this site is.', 'fastcomments'), $current),
        'actions' => array('copy', 'new'),
        'issue' => false,
    );
}

/**
 * @param array{title: string, body: string, actions: string[], issue: bool} $content
 * @param bool $is_card A card inside the FastComments page, styled by its stylesheet. Otherwise a WordPress admin notice.
 */
function fc_render_site_panel($content, $is_card)
{
    $labels = fc_site_action_labels();
    $wrapper_class = $is_card
        ? 'fc-card fc-site-card' . ($content['issue'] ? ' fc-site-card-issue' : '')
        : 'notice';
    // "notice" keeps WordPress placing it under the page title. Its one-sided accent border is replaced by a full one,
    // inline because the plugin's stylesheet is not loaded on other admin pages.
    $wrapper_style = $is_card ? '' : 'border: 1px solid #FF9F38; border-radius: 8px; background: #fff; padding: 8px 16px;';
    ?>
    <div class="<?php echo esc_attr($wrapper_class); ?> fc-site-panel"
         style="<?php echo esc_attr($wrapper_style); ?>"
         data-fc-site-panel
         data-fc-nonce="<?php echo esc_attr(wp_create_nonce('fc_site_action')); ?>"
         data-fc-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
         data-fc-failed="<?php echo esc_attr__('That did not work. Reload the page and try again.', 'fastcomments'); ?>">
        <?php if ($is_card) { ?>
            <h3><?php echo esc_html($content['title']); ?></h3>
        <?php } else { ?>
            <p><strong><?php echo esc_html($content['title']); ?></strong></p>
        <?php } ?>
        <p><?php echo esc_html($content['body']); ?></p>
        <?php if (count($content['actions']) > 0) { ?>
            <table class="fc-site-actions" role="presentation" style="border-collapse: collapse; margin: 8px 0;">
                <?php foreach ($content['actions'] as $action) { ?>
                    <?php
                    $secondary_class = $is_card ? 'fc-btn fc-btn-secondary' : 'button';
                    $button_class = $action === 'new' ? $secondary_class : 'button button-primary';
                    ?>
                    <tr>
                        <td style="padding: 6px 12px 6px 0; vertical-align: top; white-space: nowrap;">
                            <button type="button"
                                    class="<?php echo esc_attr($button_class); ?>"
                                    data-fc-site-action="<?php echo esc_attr($action); ?>"
                                    data-fc-confirm="<?php echo esc_attr($labels[$action]['confirm']); ?>"><?php echo esc_html($labels[$action]['button']); ?></button>
                        </td>
                        <td style="padding: 6px 0; vertical-align: middle;"><?php echo esc_html($labels[$action]['description']); ?></td>
                    </tr>
                <?php } ?>
            </table>
        <?php } ?>
        <p class="fc-site-result" role="status" hidden></p>
    </div>
    <?php
    fc_print_site_panel_script();
}

function fc_print_site_panel_script()
{
    static $printed = false;
    if ($printed) {
        return;
    }
    $printed = true;
    ?>
    <script>
    (function () {
        document.addEventListener('click', function (e) {
            var button = e.target.closest('[data-fc-site-action]');
            if (!button) {
                return;
            }
            var panel = button.closest('[data-fc-site-panel]');
            var confirmText = button.getAttribute('data-fc-confirm');
            if (confirmText && !window.confirm(confirmText)) {
                return;
            }
            var buttons = panel.querySelectorAll('[data-fc-site-action]');
            var result = panel.querySelector('.fc-site-result');
            function setBusy(isBusy) {
                for (var i = 0; i < buttons.length; i++) {
                    buttons[i].disabled = isBusy;
                }
            }
            function show(text) {
                result.textContent = text;
                result.hidden = false;
            }
            setBusy(true);
            var body = new URLSearchParams();
            body.append('action', 'fc_site_action');
            body.append('nonce', panel.getAttribute('data-fc-nonce'));
            body.append('fc_action', button.getAttribute('data-fc-site-action'));
            fetch(panel.getAttribute('data-fc-ajax-url'), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: body.toString()
            }).then(function (response) {
                return response.json();
            }).then(function (json) {
                if (json && json.success) {
                    window.location.href = json.data.redirect;
                    return;
                }
                setBusy(false);
                show(json && json.data && json.data.message ? json.data.message : panel.getAttribute('data-fc-failed'));
            }).catch(function () {
                setBusy(false);
                show(panel.getAttribute('data-fc-failed'));
            });
        });
    })();
    </script>
    <?php
}

/** At the top of each FastComments page, under the logo: only when sync is off here, or a move just went through. */
function fc_render_site_status_panel()
{
    if (!fc_can_manage()) {
        return;
    }
    $result = isset($_GET['fc_site_result']) ? sanitize_key(wp_unslash($_GET['fc_site_result'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks a message to show.
    if ($result === 'moved') {
        ?>
        <div class="fc-card fc-site-card fc-site-card-success">
            <p>
                <?php esc_html_e('The connection moved to this address and sync resumed.', 'fastcomments'); ?>
                <?php if (get_option('fastcomments_sso_enabled')) { ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=fastcomments&sub_page=sso')); ?>"><?php esc_html_e('Run the user sync to update users changed while sync was paused.', 'fastcomments'); ?></a>
                <?php } ?>
            </p>
        </div>
        <?php
    }
    $content = fc_site_panel_content(fc_site_integration());
    if ($content && $content['issue']) {
        fc_render_site_panel($content, true);
    }
}

/** Under Advanced Settings, for a site with nothing wrong: where it is connected, and the way to say that is wrong. */
function fc_render_site_connection_settings()
{
    if (!fc_can_manage()) {
        return;
    }
    $content = fc_site_panel_content(fc_site_integration());
    if ($content && !$content['issue']) {
        fc_render_site_panel($content, true);
    }
}

/** The notice on every other admin page, while the site waits for an answer. */
function fc_site_notice()
{
    if (!fc_can_manage()) {
        return;
    }
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if ($screen && $screen->id === 'toplevel_page_fastcomments') {
        return;
    }
    $fastcomments = fc_site_integration();
    $content = fc_site_needs_answer($fastcomments) ? fc_site_panel_content($fastcomments) : null;
    if ($content) {
        fc_render_site_panel($content, false);
    }
}

function fc_site_handle_action()
{
    if (!fc_can_manage()) {
        wp_send_json_error(array('message' => __('You are not allowed to do this.', 'fastcomments')), 403);
    }
    check_ajax_referer('fc_site_action', 'nonce');

    $fastcomments = fc_site_integration();
    if ($fastcomments->getSiteState() === FastCommentsSiteIdentity::STATE_FORCED_ON) {
        wp_send_json_error(array('message' => __('FASTCOMMENTS_SAFE_MODE is set in wp-config.php. Remove it first.', 'fastcomments')), 409);
    }

    $action = isset($_POST['fc_action']) ? sanitize_key(wp_unslash($_POST['fc_action'])) : '';
    $redirect = admin_url('admin.php?page=fastcomments');
    switch ($action) {
        case 'copy':
            $result = $fastcomments->resolveSiteCopy();
            break;
        case 'moved':
            $result = $fastcomments->resolveSiteMoved();
            $redirect = admin_url('admin.php?page=fastcomments&fc_site_result=moved');
            break;
        case 'new':
            $result = $fastcomments->disconnectSite();
            break;
        default:
            wp_send_json_error(array('message' => 'bad_action'), 400);
    }
    if ($result['status'] !== 'success') {
        wp_send_json_error(array('message' => $result['reason']), 200);
    }
    wp_send_json_success(array('redirect' => $redirect));
}

add_action('wp_ajax_fc_site_action', 'fc_site_handle_action');
add_action('admin_notices', 'fc_site_notice');
