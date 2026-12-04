#!/usr/bin/env node
/**
 * Contract check between the plugin and a real FastComments backend: the server refuses a copy of a connected site,
 * and "The site moved" hands the connection over and back.
 *
 * Requires the same WordPress install as clone-safe-mode.js, a backend, and database access to approve the token the
 * way an admin does in the browser.
 * Usage: FC_WP_TEST_DIR=/path/to/install FC_E2E_BACKEND=http://localhost:3001 FC_E2E_MONGO_URI=mongodb://... FC_E2E_TENANT_ID=... node tests/e2e/server-contract.js
 */
const fs = require('fs');
const path = require('path');
const {spawnSync} = require('child_process');

for (const name of ['FC_WP_TEST_DIR', 'FC_E2E_BACKEND', 'FC_E2E_MONGO_URI', 'FC_E2E_TENANT_ID']) {
    if (!process.env[name]) {
        console.error(`Set ${name}.`);
        process.exit(2);
    }
}

const WP_TEST_DIR = path.resolve(process.env.FC_WP_TEST_DIR);
const WP_DIR = path.join(WP_TEST_DIR, 'wordpress');
const WP_CLI = path.join(WP_TEST_DIR, 'wp');
const DB_DIR = path.join(WP_DIR, 'wp-content', 'database');
const BACKEND = process.env.FC_E2E_BACKEND;
const TENANT = process.env.FC_E2E_TENANT_ID;
const TOKEN = 'fc-contract-' + Date.now();
const LIVE_DB = 'fc-contract-live.db';
const STAGING_DB = 'fc-contract-staging.db';
const LIVE_DOMAIN = 'fc-contract-live.example.com';
const STAGING_DOMAIN = 'fc-contract-staging.example.com';
const LOAD_PLUGIN = 'require_once WP_PLUGIN_DIR . "/fastcomments/core/FastCommentsWordPressIntegration.php"; $fc = new FastCommentsWordPressIntegration();';

function mongo(js) {
    const result = spawnSync('mongosh', [process.env.FC_E2E_MONGO_URI, '--quiet', '--eval', js], {encoding: 'utf8'});
    if (result.status !== 0) {
        throw new Error('mongosh failed: ' + result.stderr);
    }
    return result.stdout.trim();
}

function wp(dbFile, args) {
    const result = spawnSync('php', [WP_CLI, ...args, '--path=' + WP_DIR], {encoding: 'utf8', env: {...process.env, FC_E2E_DB_FILE: dbFile}});
    if (result.status !== 0) {
        throw new Error('wp-cli failed: ' + args.join(' ') + '\n' + result.stdout + result.stderr);
    }
    return result.stdout;
}

function json(dbFile, expression) {
    const output = wp(dbFile, ['eval', `${LOAD_PLUGIN} echo "@@START@@" . wp_json_encode(${expression}) . "@@END@@";`]);
    return JSON.parse(output.match(/@@START@@([\s\S]*)@@END@@/)[1]);
}

function setOptions(dbFile, options) {
    wp(dbFile, ['eval', Object.entries(options).map(([name, value]) => value === null
        ? `delete_option(${JSON.stringify(name)});`
        : `update_option(${JSON.stringify(name)}, json_decode(${JSON.stringify(JSON.stringify(value))}, true));`).join(' ')]);
}

function tick(dbFile) {
    wp(dbFile, ['eval', 'fastcomments_cron();']);
}

function registeredDomain() {
    return mongo(`print(db.integrationtokens.findOne({token: '${TOKEN}'}).domain)`);
}

function assertEqual(actual, expected, what) {
    if (JSON.stringify(actual) !== JSON.stringify(expected)) {
        throw new Error(`FAIL ${what}: expected ${JSON.stringify(expected)}, got ${JSON.stringify(actual)}`);
    }
    console.log(`ok ${what}`);
}

function cleanup() {
    for (const dbFile of [LIVE_DB, STAGING_DB]) {
        for (const suffix of ['', '-wal', '-shm', '-journal']) {
            fs.rmSync(path.join(DB_DIR, dbFile + suffix), {force: true});
        }
    }
    mongo(`
        db.integrationtokens.deleteMany({token: '${TOKEN}'});
        db.integrationstreamcommands.deleteMany({token: '${TOKEN}'});
        db.integrationlogentries.deleteMany({token: '${TOKEN}'});
        db.tenants.updateOne({_id: '${TENANT}'}, {$pull: {domainConfiguration: {domain: {$in: ['${LIVE_DOMAIN}', '${STAGING_DOMAIN}']}}}});
    `);
}

function main() {
    fs.copyFileSync(path.join(DB_DIR, 'wordpress.db'), path.join(DB_DIR, LIVE_DB));
    setOptions(LIVE_DB, {
        home: `https://${LIVE_DOMAIN}`,
        siteurl: `https://${LIVE_DOMAIN}`,
        fastcomments_site: BACKEND,
        fastcomments_token: TOKEN,
        fastcomments_setup_opened_at: Math.floor(Date.now() / 1000),
        fastcomments_tenant_id: null,
        fastcomments_token_validated: null,
        fastcomments_setup: null,
        fastcomments_sso_enabled: null,
        fastcomments_site_pin: null,
        fastcomments_site_copy_pin: null,
        fastcomments_site_server_mismatch: null,
    });

    tick(LIVE_DB);
    assertEqual(registeredDomain(), LIVE_DOMAIN, 'the server registers the token to the live site');
    mongo(`db.integrationtokens.updateOne({token: '${TOKEN}'}, {$set: {validated: true, tenantId: '${TENANT}', validatedByUserId: 'contract-test', initialSyncDone: true}})`);
    tick(LIVE_DB);
    assertEqual(json(LIVE_DB, 'get_option("fastcomments_tenant_id")'), TENANT, 'the live site is connected');
    assertEqual(json(LIVE_DB, '$fc->getSiteState()'), 'normal', 'the live site is pinned and in sync');

    // A copy made by a plugin version that had no pin yet, so only the server can tell it is not the owner.
    fs.copyFileSync(path.join(DB_DIR, LIVE_DB), path.join(DB_DIR, STAGING_DB));
    setOptions(STAGING_DB, {home: `https://${STAGING_DOMAIN}`, siteurl: `https://${STAGING_DOMAIN}`, fastcomments_site_pin: null});
    assertEqual(json(STAGING_DB, '$fc->getSiteState()'), 'unpinned', 'the copy does not know it is a copy');
    tick(STAGING_DB);
    assertEqual(json(STAGING_DB, '$fc->getSiteState()'), 'mismatch', 'the server refuses the copy, which pauses');
    assertEqual(json(STAGING_DB, '$fc->getRegisteredSiteLabel()'), LIVE_DOMAIN, 'the copy knows where the connection is registered');
    assertEqual(registeredDomain(), LIVE_DOMAIN, 'the token stays with the live site');
    assertEqual(mongo(`print(db.integrationlogentries.countDocuments({token: '${TOKEN}', type: 'site-mismatch-refused'}))`), '1', 'the refusal is logged for the tenant');
    tick(LIVE_DB);
    assertEqual(json(LIVE_DB, '$fc->getSiteState()'), 'normal', 'the live site keeps syncing');

    assertEqual(json(STAGING_DB, '$fc->resolveSiteMoved()').status, 'success', '"The site moved" on the copy');
    assertEqual(registeredDomain(), STAGING_DOMAIN, 'the token moves to the copy');
    assertEqual(json(STAGING_DB, '$fc->getSiteState()'), 'normal', 'the copy syncs');
    tick(LIVE_DB);
    assertEqual(json(LIVE_DB, '$fc->getSiteState()'), 'mismatch', 'the live site is now refused, and pauses');

    assertEqual(json(LIVE_DB, '$fc->resolveSiteMoved()').status, 'success', '"The site moved" on the live site takes it back');
    assertEqual(registeredDomain(), LIVE_DOMAIN, 'the token is back with the live site');
    tick(LIVE_DB);
    assertEqual(json(LIVE_DB, '$fc->getSiteState()'), 'normal', 'the live site syncs again');
    tick(STAGING_DB);
    assertEqual(json(STAGING_DB, '$fc->getSiteState()'), 'mismatch', 'the copy is refused again');
    console.log('\nALL PASSED');
}

let exitCode = 0;
try {
    main();
} catch (e) {
    console.log(e.message);
    exitCode = 1;
} finally {
    cleanup();
}
process.exit(exitCode);
