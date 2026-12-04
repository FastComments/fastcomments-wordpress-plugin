<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../core/FastCommentsSiteIdentity.php';

class SiteIdentityTest extends TestCase {

    public function testNormalizeIgnoresSchemeWwwCasePortAndTrailingSlash() {
        $expected = 'example.com';
        foreach (array(
            'https://example.com',
            'http://example.com/',
            'https://www.example.com',
            'HTTPS://WWW.Example.COM/',
            'https://example.com:8443',
            'example.com',
        ) as $url) {
            $this->assertSame($expected, FastCommentsSiteIdentity::normalize($url), $url);
        }
    }

    public function testNormalizeKeepsSubdomainAndPath() {
        $this->assertSame('staging.example.com', FastCommentsSiteIdentity::normalize('https://staging.example.com'));
        $this->assertSame('example.com/blog', FastCommentsSiteIdentity::normalize('https://example.com/Blog/'));
        $this->assertSame('localhost/wp', FastCommentsSiteIdentity::normalize('http://localhost:8080/wp'));
    }

    public function testNormalizeOfNothingIsEmpty() {
        $this->assertSame('', FastCommentsSiteIdentity::normalize(''));
        $this->assertSame('', FastCommentsSiteIdentity::normalize(null));
        $this->assertSame('', FastCommentsSiteIdentity::hash(''));
    }

    public function testHashIsStableAcrossSpellingsOfOneSiteAndHidesTheUrl() {
        $hash = FastCommentsSiteIdentity::hash('https://example.com');
        $this->assertSame($hash, FastCommentsSiteIdentity::hash('http://www.example.com/'));
        $this->assertNotSame($hash, FastCommentsSiteIdentity::hash('https://staging.example.com'));
        $this->assertNotSame($hash, FastCommentsSiteIdentity::hash('https://example.com/blog'));
        // A database search-and-replace of the old address must not be able to rewrite the pin.
        $this->assertStringNotContainsString('example', $hash);
        $this->assertSame(64, strlen($hash));
    }

    public function stateCases() {
        $live = FastCommentsSiteIdentity::hash('https://example.com');
        $staging = FastCommentsSiteIdentity::hash('https://staging.example.com');
        return array(
            'not connected' => array('normal', false, '', $live, '', '', null),
            'connected at the pinned address' => array('normal', true, $live, $live, '', '', null),
            'connected before pins existed' => array('unpinned', true, '', $live, '', '', null),
            'copy at another address' => array('mismatch', true, $live, $staging, '', '', null),
            'admin confirmed this copy' => array('copy', true, $live, $staging, $staging, '', null),
            'copy flag pushed back to live with the database' => array('normal', true, $live, $live, $staging, '', null),
            'server refused this address' => array('mismatch', true, $live, $live, '', $live, null),
            'server refusal recorded for another address' => array('normal', true, $live, $live, '', $staging, null),
            'unpinned and refused by the server' => array('mismatch', true, '', $staging, '', $staging, null),
            'forced on' => array('forced-on', true, $live, $live, '', '', true),
            'forced off over a mismatch' => array('forced-off', true, $live, $staging, '', '', false),
            'forced off over a confirmed copy' => array('forced-off', true, $live, $staging, $staging, '', false),
        );
    }

    /**
     * @dataProvider stateCases
     */
    public function testResolveState($expected, $isConnected, $pinHash, $currentHash, $copyHash, $serverMismatchFor, $constant) {
        $this->assertSame($expected, FastCommentsSiteIdentity::resolveState($isConnected, $pinHash, $currentHash, $copyHash, $serverMismatchFor, $constant));
    }

    public function testSyncIsPausedOnlyWhereThisSiteIsNotTheOwner() {
        foreach (array('mismatch', 'copy', 'forced-on') as $state) {
            $this->assertTrue(FastCommentsSiteIdentity::isSyncPaused($state), $state);
        }
        foreach (array('normal', 'unpinned', 'forced-off') as $state) {
            $this->assertFalse(FastCommentsSiteIdentity::isSyncPaused($state), $state);
        }
    }

    public function testWidgetStaysWritableOnAnUnresolvedProductionMismatch() {
        // A genuine domain change must not turn comments off before an admin has seen the notice.
        $this->assertFalse(FastCommentsSiteIdentity::isWidgetReadOnly('mismatch', 'production'));
        $this->assertTrue(FastCommentsSiteIdentity::isWidgetReadOnly('mismatch', 'staging'));
        $this->assertTrue(FastCommentsSiteIdentity::isWidgetReadOnly('mismatch', 'development'));
        $this->assertTrue(FastCommentsSiteIdentity::isWidgetReadOnly('mismatch', 'local'));
        $this->assertTrue(FastCommentsSiteIdentity::isWidgetReadOnly('copy', 'production'));
        $this->assertTrue(FastCommentsSiteIdentity::isWidgetReadOnly('forced-on', 'production'));
        foreach (array('normal', 'unpinned', 'forced-off') as $state) {
            $this->assertFalse(FastCommentsSiteIdentity::isWidgetReadOnly($state, 'staging'), $state);
        }
    }
}
