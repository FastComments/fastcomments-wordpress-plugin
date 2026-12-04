<?php global $post; ?>
<div id="fastcomments-widget"></div>
<?php
    if (!get_option('fastcomments_tenant_id') && fc_can_manage()) {
        ?>
            <div style="text-align: center">
                <div style="margin-bottom: 20px">FastComments is not yet setup!</div>
                <a class="button button-primary" href="<?php echo esc_url(get_admin_url(null, 'admin.php?page=fastcomments')) ?>">Complete FastComments Setup</a>
            </div>
        <?php
    } else if (!post_password_required($post)) {
        global $FASTCOMMENTS_VERSION;
        $cdn = FastCommentsPublic::getCDN();
        $site = FastCommentsPublic::getSite();
        $config = FastCommentsPublic::get_config_for_post($post);
        $jsonFcConfig = wp_json_encode($config);
        $urlId = $config['urlId'];

        $tenantIdEncoded = rawurlencode($config['tenantId']);
        $urlEncoded = rawurlencode($config['url']);
        $fastcomments_url = "$site/ssr/comments?tenantId=$tenantIdEncoded&urlId=$urlId&url=$urlEncoded";
        if ($config['sso']) {
            $sso_query_string = rawurlencode(wp_json_encode($config['sso']));
            $fastcomments_url = $fastcomments_url . "&sso=$sso_query_string";
        }

        // AMP strips custom JS, so render the server-side comments in an amp-iframe instead of the JS widget.
        $is_amp = (function_exists('amp_is_request') && amp_is_request()) || (function_exists('is_amp_endpoint') && is_amp_endpoint());
        // The server-rendered comments always accept new comments, so a read-only copy of the site cannot use them.
        $can_use_ssr = !FastCommentsPublic::is_widget_read_only();
        if ($is_amp && !$can_use_ssr) {
            // AMP cannot run the read-only widget either, so a copy shows no comments on AMP pages.
        } else if ($is_amp) {
            ?>
            <amp-iframe
                    src="<?php echo esc_url($fastcomments_url); ?>"
                    width="auto"
                    height="1500"
                    layout="fixed-height"
                    sandbox="allow-scripts allow-same-origin allow-popups allow-forms allow-popups-to-escape-sandbox"
                    frameborder="0"
                    title="FastComments">
                <div placeholder>Loading comments&hellip;</div>
            </amp-iframe>
            <?php
        } else {
            $widgetType = get_option('fastcomments_widget');
            $constructorName = $widgetType === "1" ? 'FastCommentsLiveChat' : 'FastCommentsUI';
            $scriptName = $widgetType === "1" ? 'embed-live-chat' : 'embed-v2';
            // Block themes render this before wp_head, so without defer the script would block the whole page from rendering.
            wp_enqueue_script( 'fastcomments_widget_embed', "$cdn/js/$scriptName.min.js", array(), $FASTCOMMENTS_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
            // These "fcInitializedById" checks are for plugins that try to load the comments more than once for the same url id.
            // It runs before the deferred script and waits for its constructor. WordPress won't defer a script with an "after" inline script.
            $script = "
                (function() {
                    if (!window.fcInitializedById) {
                        window.fcInitializedById = {};
                    }
                    if (window.fcInitializedById['$urlId']) {
                        return;
                    }
                    window.fcInitializedById['$urlId'] = true;
                    var attempts = 0;
                    function attemptToLoad() {
                        attempts++;
                        var widgetTarget = document.getElementById('fastcomments-widget');
                        if (window.$constructorName && widgetTarget) {
                            window.$constructorName(widgetTarget, $jsonFcConfig);
                            return;
                        }
                        setTimeout(attemptToLoad, attempts > 50 ? 500 : 50);
                    }
                    attemptToLoad();
                })();
            ";
            wp_add_inline_script('fastcomments_widget_embed', $script, 'before');
            if ($can_use_ssr) {
            ?>
            <noscript>
                <iframe
                        src="<?php echo esc_url($fastcomments_url); ?>"
                        horizontalscrolling="no"
                        allowtransparency="true"
                        frameborder="0"
                        title="FastComments"
                        width="100%"
                        height="1500px"
                        style="width: 1px !important; min-width: 100% !important; border: none !important; overflow: hidden !important;"
                ></iframe>
            </noscript>
            <?php
            }
        }
    }
?>
