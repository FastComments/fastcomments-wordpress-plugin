#!/usr/bin/env node
/**
 * End-to-end check that a copy of a connected site stops talking to FastComments, and that every paused state has a way back.
 *
 * Runs the plugin inside a real WordPress install through wp-cli. The FastComments API is replaced by the recorder
 * mu-plugin next to this file, so each scenario asserts on the exact requests a site would have made.
 *
 * Requires a WordPress install on SQLite with this plugin active as "fastcomments", wp-cli as a "wp" phar next to the
 * "wordpress" directory, and a wp-config.php that takes its database file name from FC_E2E_DB_FILE.
 * Usage: FC_WP_TEST_DIR=/path/to/install node tests/e2e/clone-safe-mode.js
 */
const fs = require('fs');
const os = require('os');
const path = require('path');
const {spawnSync} = require('child_process');

if (!process.env.FC_WP_TEST_DIR) {
    console.error('Set FC_WP_TEST_DIR to the WordPress test install.');
    process.exit(2);
}

const WP_TEST_DIR = path.resolve(process.env.FC_WP_TEST_DIR);
const WP_DIR = path.join(WP_TEST_DIR, 'wordpress');
const WP_CLI = path.join(WP_TEST_DIR, 'wp');
const DB_DIR = path.join(WP_DIR, 'wp-content', 'database');
const MU_PLUGIN_DIR = path.join(WP_DIR, 'wp-content', 'mu-plugins');
const MU_PLUGIN = path.join(MU_PLUGIN_DIR, 'fc-e2e-http-recorder.php');
const WORK_DIR = fs.mkdtempSync(path.join(os.tmpdir(), 'fc-e2e-'));
const HTTP_LOG = path.join(WORK_DIR, 'http.jsonl');
const HTTP_RESPONSES = path.join(WORK_DIR, 'responses.json');

const LIVE_DB = 'fc-e2e-live.db';
const STAGING_DB = 'fc-e2e-staging.db';
const TENANT = 'e2e-tenant';
const TOKEN = 'e2e-token';
const SSO_KEY = 'e2e-sso-key';
const LOAD_PLUGIN = 'require_once WP_PLUGIN_DIR . "/fastcomments/core/FastCommentsWordPressIntegration.php"; $fc = new FastCommentsWordPressIntegration();';

const TOKEN_MATCHES = {status: 200, body: {status: 'success', isTokenValidated: true, tenantId: TENANT, siteMatches: true, registeredDomain: 'example.com', registeredSitePath: '/'}};
const SITE_MISMATCH = {status: 409, body: {status: 'failed', code: 'site-mismatch', reason: 'This token is registered to a different site.', siteMatches: false, registeredDomain: 'live.example.com', registeredSitePath: '/'}};

let liveUrl = '';
let stagingUrl = '';

function setResponses(responses) {
    fs.writeFileSync(HTTP_RESPONSES, JSON.stringify(responses));
}

function clearLog() {
    fs.writeFileSync(HTTP_LOG, '');
}

function readLog() {
    return fs.readFileSync(HTTP_LOG, 'utf8').split('\n').filter(Boolean).map((line) => JSON.parse(line));
}

function requests() {
    return readLog().filter((entry) => entry.method !== 'MAIL');
}

function mails() {
    return readLog().filter((entry) => entry.method === 'MAIL');
}

function summarize(entries) {
    return entries.map((entry) => `${entry.method} ${entry.path}`);
}

class Site {
    constructor(dbFile, extraEnv = {}, exec = null) {
        this.dbFile = dbFile;
        this.extraEnv = extraEnv;
        this.exec = exec;
    }

    with(extraEnv, exec = null) {
        return new Site(this.dbFile, {...this.extraEnv, ...extraEnv}, exec);
    }

    wp(args) {
        const globalArgs = ['--path=' + WP_DIR];
        if (this.exec) {
            globalArgs.push('--exec=' + this.exec);
        }
        const result = spawnSync('php', [WP_CLI, ...args, ...globalArgs], {
            encoding: 'utf8',
            env: {...process.env, FC_E2E_DB_FILE: this.dbFile, FC_E2E_HTTP_LOG: HTTP_LOG, FC_E2E_HTTP_RESPONSES: HTTP_RESPONSES, ...this.extraEnv},
        });
        if (result.status !== 0) {
            throw new Error('wp-cli failed: ' + args.join(' ') + '\n' + result.stdout + result.stderr);
        }
        return result.stdout;
    }

    // Markers keep PHP notices printed around the value out of it.
    eval(php) {
        const output = this.wp(['eval', `${php}`]);
        const match = output.match(/@@START@@([\s\S]*)@@END@@/);
        return match ? match[1] : null;
    }

    json(expression, setup = '') {
        return JSON.parse(this.eval(`${LOAD_PLUGIN} ${setup} echo "@@START@@" . wp_json_encode(${expression}) . "@@END@@";`));
    }

    state() {
        return this.json('$fc->getSiteState()');
    }

    option(name) {
        return this.json(`get_option(${JSON.stringify(name)})`);
    }

    setOption(name, value) {
        this.wp(['eval', `update_option(${JSON.stringify(name)}, json_decode(${JSON.stringify(JSON.stringify(value))}, true));`]);
    }

    deleteOption(name) {
        this.wp(['eval', `delete_option(${JSON.stringify(name)});`]);
    }

    tick() {
        this.wp(['eval', 'fastcomments_cron();']);
    }

    changeUser() {
        this.wp(['user', 'update', '1', '--display_name=Admin ' + Date.now() + Math.random()]);
    }

    widgetConfig() {
        return this.json('FastCommentsPublic::get_config_for_post(get_post(1))', 'wp_set_current_user(1);');
    }

    rest(handler) {
        return this.json(`(new FastCommentsPublic())->${handler}(new WP_REST_Request("PUT", "/fastcomments/v1/api/test"))->get_data()`, 'wp_set_current_user(1);');
    }
}

const live = new Site(LIVE_DB);
const staging = new Site(STAGING_DB);

function assertEqual(actual, expected, what) {
    const a = JSON.stringify(actual);
    const e = JSON.stringify(expected);
    if (a !== e) {
        throw new Error(`${what}: expected ${e}, got ${a}`);
    }
    console.log(`    ok ${what}`);
}

function assertTrue(value, what) {
    if (!value) {
        throw new Error(`${what}: expected truthy, got ${JSON.stringify(value)}`);
    }
    console.log(`    ok ${what}`);
}

const PLUGIN_OPTIONS = ['fastcomments_tenant_id', 'fastcomments_token', 'fastcomments_token_validated', 'fastcomments_token_domain_sent', 'fastcomments_setup',
    'fastcomments_stream_last_fetch_timestamp', 'fastcomments_stream_last_send_timestamp', 'fastcomments_stream_last_send_id',
    'fastcomments_pending_id_mappings', 'fastcomments_sso_key', 'fastcomments_sso_enabled', 'fastcomments_sso_users_last_sent_id',
    'fastcomments_site_pin', 'fastcomments_site_copy_pin', 'fastcomments_site_server_mismatch', 'fastcomments_site_notice_emailed',
    'fastcomments_setup_opened_at', 'lock_commandSendComments'];

/** A live site connected through the normal setup flow, with SSO on. */
function connectLive() {
    fs.copyFileSync(path.join(DB_DIR, 'wordpress.db'), path.join(DB_DIR, LIVE_DB));
    setResponses({'PUT /token': TOKEN_MATCHES});
    live.wp(['eval', PLUGIN_OPTIONS.map((name) => `delete_option(${JSON.stringify(name)});`).join(' ')]);
    live.setOption('fastcomments_token', TOKEN);
    live.setOption('fastcomments_setup_opened_at', Math.floor(Date.now() / 1000));
    live.tick();
    live.setOption('fastcomments_setup', true);
    live.setOption('fastcomments_sso_key', SSO_KEY);
    live.setOption('fastcomments_sso_enabled', true);
    liveUrl = live.option('home');
    stagingUrl = liveUrl.replace('://', '://staging.');
    clearLog();
}

/**
 * Replaces an address in every option, inside serialized values too, the way site copying tools do.
 * Done here because wp-cli's search-replace reports success on SQLite without changing anything.
 */
function replaceAddress(site, from, to) {
    site.wp(['eval', `
        global $wpdb;
        $from = ${JSON.stringify(from)};
        $to = ${JSON.stringify(to)};
        $rows = $wpdb->get_results($wpdb->prepare("SELECT option_id, option_value FROM $wpdb->options WHERE option_value LIKE %s", '%' . $wpdb->esc_like($from) . '%'));
        foreach ($rows as $row) {
            $value = maybe_unserialize($row->option_value);
            $value = map_deep($value, function ($item) use ($from, $to) {
                return is_string($item) ? str_replace($from, $to, $item) : $item;
            });
            $wpdb->update($wpdb->options, array('option_value' => maybe_serialize($value)), array('option_id' => $row->option_id));
        }
        wp_cache_flush();
    `]);
}

/** What a staging tool does: copy the database, then replace the old address everywhere in it. */
function cloneToStaging() {
    fs.copyFileSync(path.join(DB_DIR, LIVE_DB), path.join(DB_DIR, STAGING_DB));
    replaceAddress(staging, liveUrl, stagingUrl);
    assertEqual(staging.option('home'), stagingUrl, 'the copy runs at its own address');
    clearLog();
}

function pushStagingToLive() {
    fs.copyFileSync(path.join(DB_DIR, STAGING_DB), path.join(DB_DIR, LIVE_DB));
    replaceAddress(live, stagingUrl, liveUrl);
    clearLog();
}

const scenarios = {
    'the connected site syncs, and says which site it is': () => {
        connectLive();
        assertEqual(live.option('fastcomments_tenant_id'), TENANT, 'connected to the tenant');
        assertEqual(live.state(), 'normal', 'state');
        const pin = JSON.stringify(live.option('fastcomments_site_pin'));
        assertTrue(pin.length > 20, 'the site is pinned');
        assertTrue(!pin.includes('localhost'), 'the pin does not contain the address, so a search-and-replace cannot rewrite it');

        live.tick();
        assertEqual(summarize(requests()), ['GET /commands'], 'a tick only polls for commands');
        assertEqual(requests()[0].query.siteUrl, liveUrl, 'the poll carries the site URL');

        clearLog();
        live.changeUser();
        assertEqual(summarize(requests()), ['POST /sso-users'], 'a changed user is synced once');
        assertEqual(requests()[0].query.siteUrl, liveUrl, 'the user sync carries the site URL');
    },

    'a copy of the site sends nothing, and tells the admin once': () => {
        connectLive();
        cloneToStaging();
        assertEqual(staging.state(), 'mismatch', 'state');
        staging.tick();
        staging.tick();
        staging.changeUser();
        assertEqual(staging.rest('handle_sync_to_fc_request').code, 'safe-mode', 'manual upload refused');
        assertEqual(staging.rest('handle_sync_to_wp_request').code, 'safe-mode', 'manual download refused');
        assertEqual(staging.rest('handle_sync_sso_users_request').code, 'safe-mode', 'manual user sync refused');
        assertEqual(summarize(requests()), [], 'no request reached FastComments');
        assertEqual(mails().length, 1, 'the admin is emailed once');
        assertTrue(mails()[0].body.message.includes('staging.'), 'the email names the address the copy runs at');

        const production = staging.widgetConfig();
        assertEqual(production.readonly, false, 'comments stay open while a production site waits for the admin');
        assertTrue(production.sso, 'SSO keeps working while a production site waits for the admin');
        const stagingEnv = staging.with({WP_ENVIRONMENT_TYPE: 'staging'}).widgetConfig();
        assertEqual(stagingEnv.readonly, true, 'comments are read-only on a staging environment');
        assertEqual(stagingEnv.sso, null, 'no SSO login is signed on a staging environment');
        assertEqual(stagingEnv.tenantId, TENANT, 'the copy still shows the real comments');

        assertEqual(live.state(), 'normal', 'the live site is unaffected');
    },

    '"This is a copy" keeps it paused, and the flag does not follow the database back to live': () => {
        connectLive();
        cloneToStaging();
        staging.json('$fc->resolveSiteCopy()');
        assertEqual(staging.state(), 'copy', 'state');
        const config = staging.widgetConfig();
        assertEqual(config.readonly, true, 'comments are read-only on a confirmed copy');
        assertEqual(config.sso, null, 'no SSO login is signed on a confirmed copy');
        staging.tick();
        staging.changeUser();
        assertEqual(summarize(requests()), [], 'no request reached FastComments');
        assertEqual(mails().length, 0, 'a confirmed copy is not emailed about');

        pushStagingToLive();
        assertEqual(live.state(), 'normal', 'live is not a copy after the push');
        live.tick();
        assertEqual(summarize(requests()), ['GET /commands'], 'live syncs after the push');
    },

    '"The site moved" re-registers the connection and resumes sync': () => {
        connectLive();
        cloneToStaging();
        setResponses({'PUT /token': {status: 400, body: {status: 'failed', code: 'invalid-site-url', reason: 'A token can only move to a site with a public domain.'}}});
        const refused = staging.json('$fc->resolveSiteMoved()');
        assertEqual(refused.status, 'failure', 'a refused move is reported');
        assertTrue(refused.reason.includes('public domain'), 'with the reason from FastComments');
        assertEqual(staging.state(), 'mismatch', 'and the site stays paused');

        clearLog();
        setResponses({'PUT /token': TOKEN_MATCHES});
        assertEqual(staging.json('$fc->resolveSiteMoved()').status, 'success', 'the move succeeds');
        assertEqual(summarize(requests()), ['PUT /token'], 'one registration request');
        assertEqual(requests()[0].query.siteMoved, '1', 'flagged as a move');
        assertEqual(requests()[0].query.siteUrl, stagingUrl, 'to the new address');
        assertEqual(requests()[0].query.domain, stagingUrl, 'with the address encoded');
        assertEqual(staging.state(), 'normal', 'state');

        clearLog();
        staging.tick();
        staging.changeUser();
        assertEqual(summarize(requests()), ['GET /commands', 'POST /sso-users'], 'sync is back');
    },

    '"The site moved" also brings back a site an admin marked as a copy by mistake': () => {
        connectLive();
        cloneToStaging();
        staging.json('$fc->resolveSiteCopy()');
        setResponses({'PUT /token': TOKEN_MATCHES});
        assertEqual(staging.json('$fc->resolveSiteMoved()').status, 'success', 'the move succeeds');
        assertEqual(staging.state(), 'normal', 'state');
        assertEqual(staging.widgetConfig().readonly, false, 'comments are open again');
    },

    '"This is a new site" disconnects without touching the original connection': () => {
        connectLive();
        cloneToStaging();
        staging.json('$fc->disconnectSite()');
        assertEqual(summarize(requests()), [], 'no request reached FastComments');
        assertEqual(staging.option('fastcomments_tenant_id'), false, 'tenant forgotten');
        assertEqual(staging.option('fastcomments_sso_key'), false, 'SSO secret forgotten');
        assertEqual(staging.option('fastcomments_setup'), false, 'back to setup');
        const token = staging.option('fastcomments_token');
        assertTrue(token && token !== TOKEN, 'a new token replaces the copied one');
        assertEqual(staging.state(), 'normal', 'state');
        assertEqual(live.option('fastcomments_token'), TOKEN, 'the live site keeps its token');
    },

    'a site FastComments refuses pauses itself, and resumes when FastComments accepts it again': () => {
        connectLive();
        setResponses({'GET /commands': SITE_MISMATCH, 'PUT /token': SITE_MISMATCH});
        live.tick();
        assertEqual(live.state(), 'mismatch', 'state after the refusal');

        clearLog();
        live.tick();
        live.changeUser();
        assertEqual(summarize(requests()), ['PUT /token'], 'a paused site only asks whether it is the registered site');
        assertEqual(requests()[0].query.siteMoved, undefined, 'without claiming the token');

        clearLog();
        setResponses({'PUT /token': TOKEN_MATCHES});
        live.tick();
        assertEqual(live.state(), 'normal', 'state once FastComments accepts the site');
        assertEqual(summarize(requests()), ['PUT /token', 'GET /commands'], 'sync resumes in the same run');
    },

    'a refused site can take the connection back with "The site moved"': () => {
        connectLive();
        setResponses({'GET /commands': SITE_MISMATCH, 'PUT /token': SITE_MISMATCH});
        live.tick();
        setResponses({'PUT /token': TOKEN_MATCHES});
        assertEqual(live.json('$fc->resolveSiteMoved()').status, 'success', 'the move succeeds');
        assertEqual(live.state(), 'normal', 'state');
    },

    'a site connected before this version is pinned only once FastComments confirms it': () => {
        connectLive();
        live.deleteOption('fastcomments_site_pin');
        cloneToStaging();
        assertEqual(staging.state(), 'unpinned', 'state of the copy before it has asked');
        setResponses({'PUT /token': SITE_MISMATCH});
        staging.tick();
        assertEqual(summarize(requests()), ['PUT /token'], 'the copy asks, and nothing else');
        assertEqual(staging.state(), 'mismatch', 'the copy pauses');
        assertEqual(staging.option('fastcomments_site_pin'), false, 'the copy is not pinned');

        clearLog();
        setResponses({'PUT /token': TOKEN_MATCHES});
        live.tick();
        assertEqual(summarize(requests()), ['PUT /token', 'GET /commands'], 'the live site asks, then syncs');
        assertEqual(live.state(), 'normal', 'state of the live site');
        assertTrue(live.option('fastcomments_site_pin'), 'the live site is pinned');
    },

    'the FASTCOMMENTS_SAFE_MODE constant overrides detection both ways': () => {
        connectLive();
        const forcedOn = live.with({}, 'define("FASTCOMMENTS_SAFE_MODE", true);');
        assertEqual(forcedOn.state(), 'forced-on', 'state when forced on');
        forcedOn.tick();
        forcedOn.changeUser();
        assertEqual(summarize(requests()), [], 'no request reached FastComments');
        assertEqual(forcedOn.widgetConfig().readonly, true, 'comments are read-only');

        cloneToStaging();
        const forcedOff = staging.with({}, 'define("FASTCOMMENTS_SAFE_MODE", false);');
        assertEqual(forcedOff.state(), 'forced-off', 'state when forced off');
        forcedOff.tick();
        assertEqual(summarize(requests()), ['GET /commands'], 'a site forced off syncs despite the address');
    },

    'a failed event download does not crash the sync': () => {
        connectLive();
        setResponses({
            'GET /commands': {status: 200, body: {status: 'success', commands: [{id: null, command: 'FetchEvents'}]}},
            'GET /events': {status: 500, body: {status: 'failed', code: 'internal'}},
        });
        live.tick();
        assertEqual(summarize(requests()), ['GET /commands', 'GET /events'], 'the failure is survived');
    },

    'a site nobody set up stays silent until an admin opens setup': () => {
        connectLive();
        live.wp(['eval', PLUGIN_OPTIONS.map((name) => `delete_option(${JSON.stringify(name)});`).join(' ')]);
        clearLog();
        live.tick();
        assertEqual(summarize(requests()), [], 'no request reached FastComments');
        assertEqual(live.option('fastcomments_token'), false, 'no token is created by a page load or the cron');

        live.wp(['eval', 'wp_set_current_user(1); fc_ensure_setup_started();']);
        assertTrue(live.option('fastcomments_token'), 'opening setup creates the token');
        setResponses({'PUT /token': {status: 200, body: {status: 'success', isTokenValidated: false}}});
        live.tick();
        assertEqual(summarize(requests()), ['PUT /token'], 'the cron registers the token once setup was opened');

        clearLog();
        live.setOption('fastcomments_setup_opened_at', Math.floor(Date.now() / 1000) - 8 * 24 * 60 * 60);
        live.tick();
        assertEqual(summarize(requests()), [], 'and stops again when setup was abandoned');
    },
};

function cleanup() {
    for (const dbFile of [LIVE_DB, STAGING_DB]) {
        for (const suffix of ['', '-wal', '-shm', '-journal']) {
            fs.rmSync(path.join(DB_DIR, dbFile + suffix), {force: true});
        }
    }
    fs.rmSync(MU_PLUGIN, {force: true});
    fs.rmSync(WORK_DIR, {recursive: true, force: true});
}

function main() {
    fs.mkdirSync(MU_PLUGIN_DIR, {recursive: true});
    fs.copyFileSync(path.join(__dirname, 'mu-plugin', 'fc-e2e-http-recorder.php'), MU_PLUGIN);
    clearLog();
    setResponses({});

    const only = process.argv[2];
    const failures = [];
    let ran = 0;
    for (const [name, run] of Object.entries(scenarios)) {
        if (only && !name.includes(only)) {
            continue;
        }
        ran++;
        console.log(`\n# ${name}`);
        try {
            run();
            console.log('  PASS');
        } catch (e) {
            failures.push(name);
            console.log('  FAIL ' + e.message.split('\n').slice(0, 12).join('\n       '));
        }
    }
    console.log(`\n${ran - failures.length} passed, ${failures.length} failed`);
    for (const name of failures) {
        console.log('  failed: ' + name);
    }
    return failures.length === 0 ? 0 : 1;
}

let exitCode = 1;
try {
    exitCode = main();
} finally {
    cleanup();
}
process.exit(exitCode);
