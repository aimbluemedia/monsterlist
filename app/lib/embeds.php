<?php
// ---------------------------------------------------------------------------
// Snippets a member pastes in from a sister site, shown on their storefront.
//
// ===========================================================================
// WHY THIS DOES NOT JUST STORE WHAT WAS PASTED
//
// A storefront is a public page. "Paste your embed code and we will print it"
// is stored cross-site scripting with a form around it: whatever arrives runs
// on monsterlist.org, under this site's domain, for every visitor. A member
// is not necessarily hostile, but an account is cheap and the listing review
// a page goes through is a person reading copy, not auditing JavaScript.
//
// So nothing pasted is ever echoed. The paste is PARSED, one address is
// pulled out of it, that address must be https and on a Toutify family
// domain, and the tag written to the page is rebuilt here from the address
// alone. Anything that does not reduce to such an address is refused with a
// reason. Markup, attributes, inline script and anything clever in between
// are discarded by never being read in the first place.
// ===========================================================================

/**
 * Is users.toutify_embeds there yet? Code ships before the SQL runs.
 *
 * It hangs off the MEMBER, not the listing. A member can have a PromoMonster
 * widget set up before they have written their listing — that is the normal
 * order, since the widget is a thing they made on another site — and keying
 * it to a listing meant the box could not be filled in until one existed.
 * One account is one business here, so the member is the right owner for it
 * and whatever storefront they end up with displays it.
 */
function embeds_ready(): bool
{
    static $ok = null;
    if ($ok === null) $ok = column_exists('users', 'toutify_embeds');
    return $ok;
}

/**
 * The three slots, in the order they appear in the member area.
 *
 * 'service' ties a slot to the Toutify site that produces its code, which is
 * what the member page uses to say whether they have that site switched on.
 */
function embed_slots(): array
{
    return [
        'reviews' => [
            'key'      => 'reviews',
            'service'  => 'promomonster',
            'label'    => 'Customer Reviews',
            'product'  => 'PromoMonster',
            'icon'     => 'star',
            'path'     => '/members/reviews',
            'blurb'    => 'Ask every customer for a review, reply to what comes back, and show it off. '
                        . 'Reviews are the single biggest thing a stranger reads before they decide to call '
                        . 'you rather than the next firm on the page.',
            'field'    => 'Your PromoMonster review code',
            'help'     => 'Paste the embed code from PromoMonster. Your reviews then appear on your '
                        . 'storefront, under the description.',
            'heading'  => 'Customer reviews',
        ],
        'leadform' => [
            'key'      => 'leadform',
            'service'  => 'leadcrazy',
            'label'    => 'Lead Form',
            'product'  => 'LeadCrazy',
            'icon'     => 'form',
            'path'     => '/members/lead-form',
            'blurb'    => 'Turn the people already reading your page into quote requests. A visitor who has '
                        . 'to find your phone number and ring it is a visitor you mostly lose; a form in '
                        . 'front of them while they are still interested is one you mostly keep.',
            'field'    => 'Your LeadCrazy form code',
            'help'     => 'Paste the embed code from LeadCrazy. The form then appears on your storefront, '
                        . 'where people can fill it in without leaving the page.',
            'heading'  => 'Request a quote',
        ],
        'content' => [
            'key'      => 'content',
            'service'  => 'contentvendor',
            'label'    => 'Content Studio',
            'product'  => 'ContentVendor',
            'icon'     => 'megaphone',
            'path'     => '/members/content',
            'blurb'    => 'Posts and pages written for you on a schedule, so there is always something new '
                        . 'for search engines to index and for customers to read. A page that never changes '
                        . 'is a page that slowly stops being found.',
            'field'    => 'Your ContentVendor article code or link',
            'help'     => 'Paste the code or the article address from ContentVendor. It then appears on '
                        . 'your storefront as a promotion section.',
            'heading'  => 'Latest from us',
        ],
    ];
}

function embed_slot(string $key): ?array
{
    return embed_slots()[$key] ?? null;
}

/** The slot a member-area path belongs to, or null. */
function embed_slot_for_path(string $path): ?array
{
    foreach (embed_slots() as $s) if ($s['path'] === $path) return $s;
    return null;
}

/**
 * Hosts a snippet is allowed to load from.
 *
 * Built from the sister-site addresses this build already knows — the live
 * list Toutify publishes, with the static list behind it — rather than typed
 * out again here, so a site that moves does not have to be remembered in two
 * places. Returns registrable-looking hosts; subdomains are matched against
 * these by embed_host_allowed().
 */
function embed_allowed_hosts(): array
{
    static $hosts = null;
    if ($hosts !== null) return $hosts;

    $urls = [toutify_issuer()];
    foreach (toutify_site_cards_for(null) as $c) if ($c['url'] !== '') $urls[] = $c['url'];
    foreach (toutify_products() as $p)           if ($p['url'] !== '') $urls[] = $p['url'];

    $out = [];
    foreach ($urls as $u) {
        $h = strtolower((string)parse_url($u, PHP_URL_HOST));
        if ($h === '') continue;
        // www.contentvendor.com and contentvendor.com are the same permission.
        $h = preg_replace('/^www\./', '', $h);
        if (!in_array($h, $out, true)) $out[] = $h;
    }
    return $hosts = $out;
}

/** Is this host one of the allowed ones, or a subdomain of one? */
function embed_host_allowed(string $host): bool
{
    $host = strtolower(trim($host));
    if ($host === '') return false;
    foreach (embed_allowed_hosts() as $ok) {
        if ($host === $ok || str_ends_with($host, '.' . $ok)) return true;
    }
    return false;
}

/**
 * Reduce a paste to [type, url] or fail with a reason.
 *
 * Accepts the three shapes a provider hands out — a <script src>, an
 * <iframe src>, or the bare address — and nothing else. Returns
 * ['type' => 'script'|'iframe', 'url' => '...', 'error' => ''].
 */
function embed_parse(string $raw): array
{
    $fail = fn(string $why) => ['type' => '', 'url' => '', 'error' => $why];
    $raw  = trim($raw);
    if ($raw === '') return ['type' => '', 'url' => '', 'error' => ''];      // cleared, not broken

    $type = '';
    $url  = '';

    if (preg_match('#<script[^>]*\bsrc\s*=\s*["\']([^"\']+)["\']#i', $raw, $m)) {
        $type = 'script'; $url = trim($m[1]);
    } elseif (preg_match('#<iframe[^>]*\bsrc\s*=\s*["\']([^"\']+)["\']#i', $raw, $m)) {
        $type = 'iframe'; $url = trim($m[1]);
    } elseif (preg_match('#^https?://\S+$#i', $raw)) {
        // A bare address. .js is a script; anything else is a page to frame.
        $url  = $raw;
        $type = preg_match('#\.js(\?|$)#i', parse_url($url, PHP_URL_PATH) . '?' . (parse_url($url, PHP_URL_QUERY) ?? ''))
                ? 'script' : 'iframe';
    } else {
        return $fail('That does not look like embed code. Paste the whole snippet the tool gave you, '
                   . 'or just the address it points at.');
    }

    $parts = parse_url($url);
    if (!$parts || empty($parts['host'])) return $fail('That snippet has no web address in it.');
    if (strtolower($parts['scheme'] ?? '') !== 'https') {
        return $fail('The address has to start with https. A storefront is served securely and a '
                   . 'snippet loaded over http would be blocked by the browser anyway.');
    }
    if (!embed_host_allowed($parts['host'])) {
        return $fail('That snippet points at ' . $parts['host'] . ', which is not one of the '
                   . trim(setting('site_byline', 'Toutify')) . ' tools. Only code from '
                   . implode(', ', embed_allowed_hosts()) . ' can go on a storefront.');
    }
    if (mb_strlen($url) > 500) return $fail('That address is too long.');

    return ['type' => $type, 'url' => $url, 'error' => ''];
}

/**
 * Everything stored for one member: ['reviews' => ['type','url'], ...].
 *
 * Takes any row carrying a toutify_embeds field — a user row in the member
 * area, or a storefront's joined owner row on the public side.
 */
function embeds_for(array $row): array
{
    $raw = json_decode((string)($row['toutify_embeds'] ?? ''), true);
    $out = [];
    foreach (embed_slots() as $k => $s) {
        $v = is_array($raw) && is_array($raw[$k] ?? null) ? $raw[$k] : null;
        $url = trim((string)($v['url'] ?? ''));
        // Re-checked on the way OUT as well as in. The allowlist can tighten,
        // and a row written under an older one must not keep its licence.
        if ($url === '' || !embed_host_allowed((string)parse_url($url, PHP_URL_HOST))) continue;
        $out[$k] = ['type' => ($v['type'] ?? '') === 'script' ? 'script' : 'iframe', 'url' => $url];
    }
    return $out;
}

/** Store one slot for a member. Returns [saved?, message]. Empty clears it. */
function embed_save(int $userId, string $key, string $raw): array
{
    if (!embeds_ready())        return [false, 'The database is not ready for this yet.'];
    if (!embed_slot($key))      return [false, 'Unknown section.'];

    $u = row('SELECT toutify_embeds FROM users WHERE id = ?', [$userId]);
    if (!$u) return [false, 'That account no longer exists.'];

    $all = json_decode((string)($u['toutify_embeds'] ?? ''), true);
    if (!is_array($all)) $all = [];

    $parsed = embed_parse($raw);
    if ($parsed['error'] !== '') return [false, $parsed['error']];

    if ($parsed['url'] === '') {
        unset($all[$key]);
        $msg = 'Removed from your storefront.';
    } else {
        $all[$key] = ['type' => $parsed['type'], 'url' => $parsed['url']];
        $msg = 'Saved.';
    }

    q('UPDATE users SET toutify_embeds = ? WHERE id = ?',
      [$all ? json_encode($all) : null, $userId]);
    return [true, $msg];
}

/**
 * The HTML for one slot on a storefront, or '' when there is nothing to show.
 *
 * Written from the stored address, never from what was pasted. An iframe is
 * sandboxed: it may run its own scripts and open links the visitor clicks,
 * and nothing else — no forms posting to third parties, no reaching into
 * this page, no top-level navigation it was not asked for.
 */
function embed_render(array $row, string $key): string
{
    $slot = embed_slot($key);
    $all  = embeds_for($row);
    if (!$slot || empty($all[$key])) return '';
    $e = $all[$key];

    if ($e['type'] === 'script') {
        return '<script src="' . e($e['url']) . '" async></script>';
    }
    return '<iframe src="' . e($e['url']) . '" loading="lazy" class="sf-embed-frame" '
         . 'title="' . e($slot['heading']) . '" '
         . 'sandbox="allow-scripts allow-popups allow-popups-to-escape-sandbox allow-forms"'
         . ' referrerpolicy="strict-origin-when-cross-origin"></iframe>';
}
