<?php

class FastCommentsPublic {

    public function setup_api_listeners() {
        add_action('rest_api_init', function () {
            register_rest_route('fastcomments/v1', '/api/get-config-status', array(
                'methods' => 'GET',
                'callback' => array($this, 'handle_get_config_status_request'),
                'permission_callback' => function () {
                    return fc_can_manage();
                }
            ));
            register_rest_route('fastcomments/v1', '/api/tick', array(
                'methods' => 'GET',
                'callback' => array($this, 'handle_tick_request'),
                'permission_callback' => function () {
                    return fc_can_manage();
                }
            ));
            register_rest_route('fastcomments/v1', '/api/set-sso-enabled', array(
                'methods' => 'PUT',
                'callback' => array($this, 'handle_set_sso_enabled_request'),
                'permission_callback' => function () {
                    return fc_can_manage();
                }
            ));
            register_rest_route('fastcomments/v1', '/api/sync-to-wp', array(
                'methods' => 'PUT',
                'callback' => array($this, 'handle_sync_to_wp_request'),
                'permission_callback' => function () {
                    return fc_can_manage();
                }
            ));
            register_rest_route('fastcomments/v1', '/api/sync-to-fc', array(
                'methods' => 'PUT',
                'callback' => array($this, 'handle_sync_to_fc_request'),
                'permission_callback' => function () {
                    return fc_can_manage();
                }
            ));
            register_rest_route('fastcomments/v1', '/api/sync-sso-users', array(
                'methods' => 'PUT',
                'callback' => array($this, 'handle_sync_sso_users_request'),
                'permission_callback' => function () {
                    return fc_can_manage();
                }
            ));
        });
    }

    public function handle_get_config_status_request(WP_REST_Request $request) {
        require_once plugin_dir_path(__FILE__) . '../core/FastCommentsWordPressIntegration.php';
        $fastcomments = new FastCommentsWordPressIntegration();
        return new WP_REST_Response(array('status' => 'success', 'config' => array(
            'fastcomments_tenant_id' => $fastcomments->getSettingValue('fastcomments_tenant_id') ? 'setup' : 'not-set',
            'fastcomments_token' => $fastcomments->getSettingValue('fastcomments_token') ? 'setup' : 'not-set',
            'fastcomments_sso_key' => $fastcomments->getSettingValue('fastcomments_sso_key') ? 'setup' : 'not-set',
            'fastcomments_setup' => $fastcomments->getSettingValue('fastcomments_setup') ? 'setup' : 'not-set',
        )), 200);
    }

    public function handle_tick_request(WP_REST_Request $request) {
        require_once plugin_dir_path(__FILE__) . '../core/FastCommentsWordPressIntegration.php';
        $fastcomments = new FastCommentsWordPressIntegration();
        $fastcomments->tick();
        return new WP_REST_Response(array('status' => 'success'), 200);
    }

    /** The answer for an admin action that would sync with FastComments while this site is paused, or null when it may go ahead. */
    private static function get_paused_response($fastcomments) {
        if (!$fastcomments->isSyncPaused()) {
            return null;
        }
        return new WP_REST_Response(array(
            'status' => 'failure',
            'code' => 'safe-mode',
            'reason' => __('FastComments sync is paused on this site. Choose what this site is on the FastComments page first.', 'fastcomments'),
        ), 200);
    }

    public function handle_set_sso_enabled_request(WP_REST_Request $request) {
        $should_set_enabled = $request->get_param('is-enabled');
        if ($should_set_enabled == null) {
            return new WP_REST_Response(array('status' => 'failure', 'reason' => 'flag is-enabled missing in request body'), 200);
        }
        require_once plugin_dir_path(__FILE__) . '../core/FastCommentsWordPressIntegration.php';
        $fastcomments = new FastCommentsWordPressIntegration();
        if ($should_set_enabled === true || $should_set_enabled === 'true') {
            $paused_response = self::get_paused_response($fastcomments);
            if ($paused_response) {
                return $paused_response;
            }
            $fastcomments->enableSSO();
        } else {
            $fastcomments->disableSSO();
        }

        return new WP_REST_Response(array('status' => 'success'), 200);
    }

    public function handle_sync_to_wp_request(WP_REST_Request $request) {
        $includeCount = $request->get_param('includeCount');
        $skip = $request->get_param('skip');
        require_once plugin_dir_path(__FILE__) . '../core/FastCommentsWordPressIntegration.php';
        $fastcomments = new FastCommentsWordPressIntegration();
        $paused_response = self::get_paused_response($fastcomments);
        if ($paused_response) {
            return $paused_response;
        }
        $token = $fastcomments->getSettingValue('fastcomments_token');
        $site = FastCommentsPublic::getSite();
        $request_url = "$site/integrations/v1/comments?token=$token";
        if ($includeCount) {
            $request_url .= '&includeCount=true';
        }
        if ($skip) {
            $request_url .= "&skip=$skip";
        }
        $get_comments_response_raw = $fastcomments->makeHTTPRequest('GET', $request_url, null);
        $get_comments_response = $get_comments_response_raw->responseBody ? json_decode($get_comments_response_raw->responseBody) : null;
        if ($get_comments_response && isset($get_comments_response->status) && $get_comments_response->status === 'success') {
            $count = count($get_comments_response->comments);
            if ($count > 0) {
                $mappings = array();
                foreach ($get_comments_response->comments as $comment) {
                    $wp_comment = $fastcomments->fc_to_wp_comment($comment, true);
                    if (is_numeric($wp_comment['comment_ID'])) {
                        // Existing comment found - update it
                        wp_update_comment($wp_comment);
                        update_comment_meta($wp_comment['comment_ID'], 'fastcomments_id', $comment->_id);
                    } else {
                        // No existing mapping found - insert new comment
                        unset($wp_comment['comment_ID']);
                        $new_id = wp_insert_comment($wp_comment);
                        if ($new_id > 0) {
                            $fastcomments->recordSyncMapping($comment->_id, $new_id);
                            $mappings[] = array('fcId' => $comment->_id, 'wpId' => $new_id);
                        } else {
                            $fastcomments->log('error', "Failed to insert WP comment for FC ID $comment->_id");
                        }
                    }
                }
                $fastcomments->sendCommentIdMappings($mappings);
                return new WP_REST_Response(array('status' => 'success', 'hasMore' => $get_comments_response->hasMore, 'totalCount' => $includeCount ? $get_comments_response->totalCount : null, 'count' => $count), 200);
            } else {
                return new WP_REST_Response(array('status' => 'success'), 200);
            }
        } else {
            return new WP_REST_Response(array('status' => 'failed'), 500);
        }
    }

    public static function getSite() {
        return get_option('fastcomments_site', 'https://fastcomments.com');
    }

    public static function getCDN() {
        return get_option('fastcomments_cdn', 'https://cdn.fastcomments.com');
    }

    public function handle_sync_to_fc_request(WP_REST_Request $request) {
        $includeCount = $request->get_param('includeCount');
        $reset = $request->get_param('reset');

        require_once plugin_dir_path(__FILE__) . '../core/FastCommentsWordPressIntegration.php';
        $fastcomments = new FastCommentsWordPressIntegration();
        $paused_response = self::get_paused_response($fastcomments);
        if ($paused_response) {
            return $paused_response;
        }

        if ($reset) {
            $fastcomments->setSettingValue('fastcomments_stream_last_send_timestamp', null);
            $fastcomments->setSettingValue('fastcomments_stream_last_send_id', null);
        }

        $token = $fastcomments->getSettingValue('fastcomments_token');
        $countSyncedOrErrorMessage = $fastcomments->commandSendComments($token);

        return new WP_REST_Response(array(
            'status' => $countSyncedOrErrorMessage === 'SEND_FAILED' ? 'failure' : 'success',
            'hasMore' => $countSyncedOrErrorMessage === 'LOCK_WAITING' || (is_int($countSyncedOrErrorMessage) && $countSyncedOrErrorMessage > 0),
            'totalCount' => $includeCount ? $fastcomments->getCommentCount(-1) : null,
            'commandResult' => $countSyncedOrErrorMessage
        ), 200);
    }

    public function handle_sync_sso_users_request(WP_REST_Request $request) {
        $includeCount = $request->get_param('includeCount');
        $reset = $request->get_param('reset');

        require_once plugin_dir_path(__FILE__) . '../core/FastCommentsWordPressIntegration.php';
        $fastcomments = new FastCommentsWordPressIntegration();
        $paused_response = self::get_paused_response($fastcomments);
        if ($paused_response) {
            return $paused_response;
        }

        if (!$fastcomments->getSettingValue('fastcomments_sso_enabled')) {
            return new WP_REST_Response(array('status' => 'failure', 'reason' => 'SSO must be enabled to sync users.'), 200);
        }

        if ($reset) {
            $fastcomments->setSettingValue('fastcomments_sso_users_last_sent_id', null);
        }

        $token = $fastcomments->getSettingValue('fastcomments_token');
        $result = $fastcomments->sendSSOUsers($token);

        return new WP_REST_Response(array(
            'status' => $result['status'],
            'hasMore' => $result['hasMore'],
            'totalCount' => $includeCount ? $fastcomments->getUserCount(-1) : null,
            'count' => $result['synced'],
            'createdCount' => $result['created'],
            'failedCount' => $result['failed']
        ), 200);
    }

    public static function get_config_for_post($post) {
        $ssoKey = get_option('fastcomments_sso_key');
        $isSSOEnabled = $ssoKey && get_option('fastcomments_sso_enabled');
        $userId = null;
        $wp_user = wp_get_current_user();
        // On a copy of the site visitors still see the real comments, but must not post into the live site's threads
        // or be signed in as its users.
        $isCopy = FastCommentsPublic::is_widget_read_only();
        return array(
            'tenantId' => get_option('fastcomments_tenant_id') ? get_option('fastcomments_tenant_id') : 'demo',
            'urlId' => strval($post->ID),
            'url' => get_permalink($post),
            'readonly' => $isCopy || 'open' != $post->comment_status,
            'sso' => $isSSOEnabled && !$isCopy ? FastCommentsPublic::getSSOConfig($ssoKey, $wp_user) : null,
            'apiHost' => null, // For local builds, the CI system will replace this with localhost. This mechanism prevents us from having to read files etc at run time for production sites.
            'commentMeta' => array(
                'wpPostId' => $post->ID,
                'wpUserId' => $wp_user ? $wp_user->ID : null
            )
        );
    }

    public static function is_widget_read_only() {
        require_once plugin_dir_path(__FILE__) . '../core/FastCommentsWordPressIntegration.php';
        $fastcomments = new FastCommentsWordPressIntegration();
        return $fastcomments->isWidgetReadOnly();
    }

    /** The FastComments SSO user for a WordPress user. Shared by the SSO login payload and the user sync, so both describe a user the same way. */
    public static function getSSOUserData($wp_user) {
        $sso_user = array();
        $sso_user['id'] = $wp_user->ID;
        if ($wp_user->user_email) {
            $sso_user['email'] = $wp_user->user_email;
        }
        if ($wp_user->display_name) {
            $sso_user['username'] = $wp_user->display_name;
        }
        $avatar_url = get_avatar_url($wp_user->ID, 95);
        if ($avatar_url) {
            $sso_user['avatar'] = $avatar_url;
        }
        $sso_user['optedInNotifications'] = true;
        $sso_user['optedInSubscriptionNotifications'] = true;
        $sso_user['isAdmin'] = user_can($wp_user, 'administrator');
        $sso_user['isModerator'] = user_can($wp_user, 'moderate_comments');
        return $sso_user;
    }

    private static function getSSOConfig($ssoKey, $wp_user) {
        $timestamp = time() * 1000;

        $result = array();
        $result['timestamp'] = $timestamp;

        if ($wp_user && ($wp_user->user_email || $wp_user->display_name)) {
            $sso_user = FastCommentsPublic::getSSOUserData($wp_user);
            $userDataJSONBase64 = base64_encode(json_encode($sso_user));
            $verificationHash = hash_hmac('sha256', $timestamp . $userDataJSONBase64, $ssoKey);

            $result['userDataJSONBase64'] = $userDataJSONBase64;
            $result['verificationHash'] = $verificationHash;
        }
        $result['loginURL'] = wp_login_url();
        $result['logoutURL'] = wp_logout_url();

        return $result;
    }
}