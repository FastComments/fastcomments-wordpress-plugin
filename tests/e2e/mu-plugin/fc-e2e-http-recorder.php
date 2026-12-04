<?php
/**
 * Test double for the FastComments API. Records every request the plugin makes to /integrations/v1 and answers from a
 * JSON file, so a test can assert on what a site would have sent without a backend. Inert unless FC_E2E_HTTP_LOG is set.
 */

if (getenv('FC_E2E_HTTP_LOG')) {
    add_filter('pre_http_request', 'fc_e2e_record_http_request', 10, 3);
    add_filter('pre_wp_mail', 'fc_e2e_record_mail', 10, 2);
}

function fc_e2e_record_mail($pre, $atts) {
    file_put_contents(getenv('FC_E2E_HTTP_LOG'), json_encode(array(
        'method' => 'MAIL',
        'path' => is_array($atts['to']) ? implode(',', $atts['to']) : $atts['to'],
        'query' => array(),
        'body' => array('subject' => $atts['subject'], 'message' => $atts['message']),
    )) . "\n", FILE_APPEND);
    return true;
}

function fc_e2e_record_http_request($pre, $args, $url) {
    $marker = '/integrations/v1';
    $position = strpos($url, $marker);
    if ($position === false) {
        return $pre;
    }
    $rest = substr($url, $position + strlen($marker));
    $query_position = strpos($rest, '?');
    $path = $query_position === false ? $rest : substr($rest, 0, $query_position);
    $query = array();
    if ($query_position !== false) {
        parse_str(substr($rest, $query_position + 1), $query);
    }
    $method = isset($args['method']) ? strtoupper($args['method']) : 'GET';
    $body = isset($args['body']) && is_string($args['body']) ? json_decode($args['body'], true) : null;

    file_put_contents(getenv('FC_E2E_HTTP_LOG'), json_encode(array(
        'method' => $method,
        'path' => $path,
        'query' => $query,
        'body' => $body,
    )) . "\n", FILE_APPEND);

    $responses = array();
    $responses_file = getenv('FC_E2E_HTTP_RESPONSES');
    if ($responses_file && file_exists($responses_file)) {
        $responses = json_decode(file_get_contents($responses_file), true);
    }
    $key = $method . ' ' . $path;
    if (isset($responses[$key])) {
        $response = $responses[$key];
    } else if ($key === 'GET /commands') {
        $response = array('status' => 200, 'body' => array('status' => 'success', 'commands' => array()));
    } else {
        $response = array('status' => 200, 'body' => array('status' => 'success'));
    }

    return array(
        'headers' => array(),
        'body' => json_encode($response['body']),
        'response' => array('code' => $response['status'], 'message' => ''),
        'cookies' => array(),
        'filename' => null,
    );
}
