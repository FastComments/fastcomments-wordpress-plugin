#!/usr/bin/env node
/**
 * End-to-end check of the plugin on a WordPress Multisite network: a site administrator can manage their own site,
 * sites nobody set up stay silent, user changes reach the right site's account, and cleanup covers every site.
 *
 * Builds a throwaway network with docker compose (multisite/docker-compose.yml) and removes it afterwards. The
 * FastComments API is replaced by the recorder mu-plugin, as in clone-safe-mode.js.
 * Usage: node tests/e2e/multisite.js   (add --keep to leave the network running on http://localhost:8091)
 */
const path = require('path');
const {spawnSync} = require('child_process');

const COMPOSE_FILE = path.join(__dirname, 'multisite', 'docker-compose.yml');
const SITE_URL = 'http://localhost:8091';
const SITE_TWO_URL = SITE_URL + '/two/';
const HTTP_LOG = '/var/www/html/wp-content/fc-e2e-http.jsonl';
const HTTP_RESPONSES = '/var/www/html/wp-content/fc-e2e-responses.json';
const PLUGIN_DIR = '/var/www/html/wp-content/plugins/fastcomments';
const KEEP = process.argv.includes('--keep');

function compose(args, allowFailure = false) {
    const result = spawnSync('docker', ['compose', '-f', COMPOSE_FILE, ...args], {encoding: 'utf8'});
    if (result.status !== 0 && !allowFailure) {
        throw new Error('docker compose failed: ' + args.join(' ') + '\n' + result.stdout + result.stderr);
    }
    return result;
}

function wp(args, allowFailure = false) {
    return compose(['run', '--rm', '-T', 'wpcli', ...args], allowFailure);
}

// Markers keep PHP notices printed around the value out of it.
function evalJson(php, url = SITE_URL, user = null) {
    const args = ['eval', `${php}`, '--url=' + url];
    if (user) {
        args.push('--user=' + user);
    }
    const output = wp(args).stdout;
    const match = output.match(/@@START@@([\s\S]*)@@END@@/);
    return match ? JSON.parse(match[1]) : null;
}

function run(php, url = SITE_URL, user = null) {
    const args = ['eval', php, '--url=' + url];
    if (user) {
        args.push('--user=' + user);
    }
    wp(args);
}

function value(expression, url = SITE_URL, user = null) {
    return evalJson(`echo "@@START@@" . wp_json_encode(${expression}) . "@@END@@";`, url, user);
}

function setResponses(responses) {
    const encoded = Buffer.from(JSON.stringify(responses)).toString('base64');
    run(`file_put_contents(${JSON.stringify(HTTP_RESPONSES)}, base64_decode(${JSON.stringify(encoded)}));`);
}

function clearLog() {
    run(`file_put_contents(${JSON.stringify(HTTP_LOG)}, '');`);
}

function requests() {
    const raw = value(`file_exists(${JSON.stringify(HTTP_LOG)}) ? file_get_contents(${JSON.stringify(HTTP_LOG)}) : ''`);
    return raw.split('\n').filter(Boolean).map((line) => JSON.parse(line)).filter((entry) => entry.method !== 'MAIL');
}

function summarize(entries) {
    return entries.map((entry) => `${entry.method} ${entry.path} ${entry.query.token}`);
}

function assertEqual(actual, expected, what) {
    const a = JSON.stringify(actual);
    const e = JSON.stringify(expected);
    if (a !== e) {
        throw new Error(`${what}: expected ${e}, got ${a}`);
    }
    console.log(`    ok ${what}`);
}

/** Connects a site of the network through the normal validation flow, with SSO on. */
function connect(url, token, tenant) {
    setResponses({'PUT /token': {status: 200, body: {status: 'success', isTokenValidated: true, tenantId: tenant, siteMatches: true}}});
    run(`update_option('fastcomments_token', ${JSON.stringify(token)}); update_option('fastcomments_setup_opened_at', time()); fastcomments_cron();
        update_option('fastcomments_setup', true); update_option('fastcomments_sso_key', 'key'); update_option('fastcomments_sso_enabled', true);`, url);
    assertEqual(value('get_option("fastcomments_tenant_id")', url), tenant, `${url} is connected to ${tenant}`);
    setResponses({});
    clearLog();
}

function tableCount(prefix) {
    return value(`count($GLOBALS['wpdb']->get_col("SHOW TABLES LIKE '${prefix}fastcomments%'"))`);
}

function setUp() {
    compose(['down', '-v', '--remove-orphans'], true);
    compose(['up', '-d', 'wordpress']);
    // The wordpress container unpacks core into the shared volume on first start.
    for (let attempt = 0; attempt < 60; attempt++) {
        if (wp(['core', 'version'], true).status === 0 && wp(['config', 'path'], true).status === 0) {
            break;
        }
        spawnSync('sleep', ['2']);
    }
    wp(['core', 'install', '--url=' + SITE_URL, '--title=Network', '--admin_user=admin', '--admin_password=admin', '--admin_email=admin@example.com', '--skip-email']);
    wp(['core', 'multisite-convert', '--title=Network']);
    wp(['site', 'create', '--slug=two', '--title=Two']);
    wp(['user', 'create', 'siteadmin', 'siteadmin@example.com', '--role=administrator', '--user_pass=siteadmin', '--url=' + SITE_TWO_URL]);
    wp(['eval', `wp_mkdir_p(WPMU_PLUGIN_DIR); copy('${PLUGIN_DIR}/tests/e2e/mu-plugin/fc-e2e-http-recorder.php', WPMU_PLUGIN_DIR . '/fc-e2e-http-recorder.php');`]);
    wp(['plugin', 'activate', 'fastcomments', '--network']);
    setResponses({});
    clearLog();
}

const scenarios = {
    'a site nobody set up does not contact FastComments after network activation': () => {
        run('fastcomments_cron();', SITE_TWO_URL);
        run('do_action("wp_loaded");', SITE_TWO_URL);
        assertEqual(summarize(requests()), [], 'no request reached FastComments');
        assertEqual(value('get_option("fastcomments_token")', SITE_TWO_URL), false, 'no token was created for the site');
    },

    'the administrator of one site can set it up, without network privileges': () => {
        assertEqual(value('is_super_admin()', SITE_TWO_URL, 'siteadmin'), false, 'the user is not a network admin');
        assertEqual(value('current_user_can("activate_plugins")', SITE_TWO_URL, 'siteadmin'), false, 'and cannot manage plugins');
        assertEqual(value('fc_can_manage()', SITE_TWO_URL, 'siteadmin'), true, 'but can manage FastComments on their site');
        assertEqual(value('rest_do_request(new WP_REST_Request("GET", "/fastcomments/v1/api/get-config-status"))->get_status()', SITE_TWO_URL, 'siteadmin'), 200, 'the setup API answers them');
        assertEqual(value('fc_can_manage()', SITE_URL, 'siteadmin'), false, 'and they cannot manage another site');
        run('fc_ensure_setup_started();', SITE_TWO_URL, 'siteadmin');
        assertEqual(typeof value('get_option("fastcomments_token")', SITE_TWO_URL), 'string', 'opening setup creates their token');
        assertEqual(value('get_option("fastcomments_token")', SITE_URL), false, 'and none for the main site');
    },

    'each site connects to its own account': () => {
        connect(SITE_URL, 'token-main', 'tenant-main');
        connect(SITE_TWO_URL, 'token-two', 'tenant-two');
        assertEqual(value('get_option("fastcomments_tenant_id")', SITE_URL), 'tenant-main', 'the main site kept its own tenant');
        run('fastcomments_cron();', SITE_TWO_URL);
        assertEqual(summarize(requests()), ['GET /commands token-two'], 'a site syncs with its own token');
        assertEqual(requests()[0].query.siteUrl, SITE_URL + '/two', 'and reports its own address');
    },

    'a user created in the network admin is not pushed to the main site account': () => {
        clearLog();
        run('wpmu_create_user("netuser", "password", "netuser@example.com");');
        assertEqual(summarize(requests()), [], 'no request reached FastComments');
    },

    'a user added to sites is synced once to each of those sites, and only those': () => {
        clearLog();
        run('$user = get_user_by("login", "netuser"); add_user_to_blog(2, $user->ID, "subscriber");');
        assertEqual(summarize(requests()), ['POST /sso-users token-two'], 'added to site two only');

        clearLog();
        run('$id = wpmu_create_user("bothuser", "password", "bothuser@example.com"); add_user_to_blog(1, $id, "subscriber"); add_user_to_blog(2, $id, "subscriber");');
        assertEqual(summarize(requests()).sort(), ['POST /sso-users token-main', 'POST /sso-users token-two'], 'added to both sites in one request');
    },

    'deleting a site drops the plugin tables of that site': () => {
        wp(['site', 'create', '--slug=three', '--title=Three']);
        run('do_action("wp_loaded");', SITE_URL + '/three/');
        assertEqual(tableCount('wp_3_'), 2, 'the new site got its tables');
        wp(['site', 'delete', '3', '--yes']);
        assertEqual(tableCount('wp_3_'), 0, 'and they are gone with the site');
    },

    'network deactivation disconnects every site': () => {
        wp(['plugin', 'deactivate', 'fastcomments', '--network']);
        assertEqual(value('get_option("fastcomments_tenant_id")', SITE_URL), false, 'main site');
        assertEqual(value('get_option("fastcomments_tenant_id")', SITE_TWO_URL), false, 'site two');
        assertEqual(value('get_option("fastcomments_token")', SITE_TWO_URL), false, 'site two token');
        assertEqual(value('wp_next_scheduled("fastcomments_cron_hook")', SITE_TWO_URL), false, 'site two cron');
    },

    'uninstall removes options and tables from every site': () => {
        wp(['plugin', 'activate', 'fastcomments', '--network']);
        run('do_action("wp_loaded");', SITE_TWO_URL);
        run('update_option("fastcomments_tenant_id", "tenant-two"); update_option("fastcomments_site", "https://eu.fastcomments.com");', SITE_TWO_URL);
        assertEqual(tableCount('wp_2_'), 2, 'site two has its tables');
        wp(['plugin', 'deactivate', 'fastcomments', '--network']);
        // Runs the uninstall file directly: "wp plugin uninstall" would also delete the plugin directory, which is this checkout.
        run(`define('WP_UNINSTALL_PLUGIN', 'fastcomments/fastcomments-wordpress-plugin.php'); require '${PLUGIN_DIR}/uninstall.php';`);
        assertEqual(tableCount('wp_2_'), 0, 'site two tables are dropped');
        assertEqual(tableCount('wp_'), 0, 'main site tables are dropped');
        assertEqual(value('get_option("fastcomments_site")', SITE_TWO_URL), false, 'site two options are removed');
    },
};

function main() {
    setUp();
    const failures = [];
    for (const [name, scenario] of Object.entries(scenarios)) {
        console.log(`\n# ${name}`);
        try {
            scenario();
            console.log('  PASS');
        } catch (e) {
            failures.push(name);
            console.log('  FAIL ' + e.message.split('\n').slice(0, 12).join('\n       '));
        }
    }
    console.log(`\n${Object.keys(scenarios).length - failures.length} passed, ${failures.length} failed`);
    for (const name of failures) {
        console.log('  failed: ' + name);
    }
    return failures.length === 0 ? 0 : 1;
}

let exitCode = 1;
try {
    exitCode = main();
} catch (e) {
    console.log(e.message);
} finally {
    if (!KEEP) {
        compose(['down', '-v', '--remove-orphans'], true);
    }
}
process.exit(exitCode);
