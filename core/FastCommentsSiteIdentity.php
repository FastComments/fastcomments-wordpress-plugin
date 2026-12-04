<?php

/**
 * Tells the site FastComments was connected on apart from a copy of its database. A copy carries the same token, tenant and
 * SSO key, so the only thing that differs is the address it runs at.
 */
class FastCommentsSiteIdentity {
    const STATE_NORMAL = 'normal';
    // Connected before pins existed. The server decides whether this is the owning site.
    const STATE_UNPINNED = 'unpinned';
    const STATE_MISMATCH = 'mismatch';
    const STATE_COPY = 'copy';
    const STATE_FORCED_ON = 'forced-on';
    const STATE_FORCED_OFF = 'forced-off';

    /**
     * Host and path the way the FastComments server compares them: no scheme, port, www. or trailing slash, lowercase.
     * @return string Empty when the URL has no host.
     */
    public static function normalize($url) {
        $url = trim((string) $url);
        if ($url === '') {
            return '';
        }
        if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
            $url = 'https://' . $url;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- this class runs without WordPress in the unit tests.
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return '';
        }
        $host = preg_replace('/^www\./', '', strtolower($parts['host']));
        $path = isset($parts['path']) ? rtrim(strtolower($parts['path']), '/') : '';
        return $host . $path;
    }

    /**
     * A hash and not the address itself, because tools that copy a site search the database for its old address and
     * replace it with the new one, which would rewrite a stored address to match the copy.
     */
    public static function hash($url) {
        $normalized = self::normalize($url);
        return $normalized === '' ? '' : hash('sha256', $normalized);
    }

    /**
     * @param bool $isConnected Whether the site has a validated token.
     * @param string $pinHash Hash of the address the site was connected at.
     * @param string $currentHash Hash of the address the site runs at now.
     * @param string $copyHash Hash of the address an admin confirmed as a copy. Tied to that address, so pushing a copy's database to the live site drops the flag.
     * @param string $serverMismatchFor Hash of the address FastComments refused as not being the token's site.
     * @param bool|null $constant The FASTCOMMENTS_SAFE_MODE constant, null when undefined.
     */
    public static function resolveState($isConnected, $pinHash, $currentHash, $copyHash, $serverMismatchFor, $constant) {
        if ($constant === true) {
            return self::STATE_FORCED_ON;
        }
        if ($constant === false) {
            return self::STATE_FORCED_OFF;
        }
        if (!$isConnected) {
            return self::STATE_NORMAL;
        }
        if ($copyHash && $copyHash === $currentHash) {
            return self::STATE_COPY;
        }
        if ($serverMismatchFor && $serverMismatchFor === $currentHash) {
            return self::STATE_MISMATCH;
        }
        if (!$pinHash) {
            return self::STATE_UNPINNED;
        }
        return $pinHash === $currentHash ? self::STATE_NORMAL : self::STATE_MISMATCH;
    }

    /** Whether the site must not send anything to, or take anything from, the FastComments account. */
    public static function isSyncPaused($state) {
        return $state === self::STATE_MISMATCH || $state === self::STATE_COPY || $state === self::STATE_FORCED_ON;
    }

    /**
     * An unresolved mismatch on a production site may be a genuine address change, so comments keep working there until
     * an admin answers. Anywhere the site is known to be a copy, visitors must not post into the live site's threads.
     */
    public static function isWidgetReadOnly($state, $environmentType) {
        if ($state === self::STATE_COPY || $state === self::STATE_FORCED_ON) {
            return true;
        }
        return $state === self::STATE_MISMATCH && $environmentType !== 'production';
    }
}
