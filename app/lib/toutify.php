<?php
// ---------------------------------------------------------------------------
// The Toutify membership band that sits above the footer.
//
// One free Toutify account covers every tool, so each tool's site carries the
// same panel listing all of them, with the one you are standing on marked.
//
// ===========================================================================
// ADDRESSES. A product with no url still gets its card — it just is not a
// link yet, because a wrong link looks right until somebody clicks it.
//
// Filled in on the owner's instruction. SearchMonster is .org, which the
// owner gave directly; the other three are .com and were guessed, so the
// pattern is demonstrably not uniform and a guessed one may well be wrong.
// None has been reached from here — contentvendor.com did not resolve from
// this container, which proves nothing either way about the live site but
// does mean nobody has clicked them. Worth one click each after a deploy.
// Official Directories stays empty.
// ===========================================================================
//
// 'key' is matched against TOUTIFY_HERE to decide which card says "you are
// here". That card is never a link — it is this site.
//
// 'blurb' is the full sentence for the band above the footer; 'short' is the
// two or three words the hero strip uses, where six cards share one row and a
// sentence would not fit. Both come from here so the two never drift apart.
// ---------------------------------------------------------------------------

const TOUTIFY_HERE = 'monsterlist';

function toutify_products(): array
{
    return [
        ['key'  => 'leadcrazy',
         'name' => 'LeadCrazy',
         'blurb' => 'Turn visitors into quote requests with the Million Dollar Lead Form.',
         'short' => 'Lead conversion',
         'icon' => 'form',
         'url'  => 'https://leadcrazy.com'],

        ['key'  => 'searchmonster',
         'name' => 'SearchMonster',
         'blurb' => 'Show up when customers ask AI who to hire.',
         'short' => 'AI search & free listing',
         'icon' => 'search',
         'url'  => 'https://searchmonster.org'],

        ['key'  => 'monsterlist',
         'name' => 'MonsterList',
         'blurb' => 'Get listed in directories across the web, free.',
         'short' => 'Free listings everywhere',
         'icon' => 'list',
         'url'  => ''],

        ['key'  => 'promomonster',
         'name' => 'PromoMonster',
         'blurb' => 'Ask every customer for a review, reply to what comes back, show it off.',
         'short' => 'Reviews & reputation',
         'icon' => 'star',
         'url'  => 'https://promomonster.com'],

        ['key'  => 'contentvendor',
         'name' => 'ContentVendor',
         'blurb' => 'Posts and pages written for you, on a schedule.',
         'short' => 'AI posts & content',
         'icon' => 'megaphone',
         'url'  => 'https://contentvendor.com'],

        ['key'  => 'directories',
         'name' => 'Official Directories',
         'blurb' => 'Claim your free spot in official state directories.',
         'short' => 'Free state directory listings',
         'icon' => 'shield',
         'url'  => ''],
    ];
}

// ---------------------------------------------------------------------------
// The storefront cards, as Toutify publishes them.
//
// GET /api/v1/sites?group=main,promo is public — no sign-in, no secret — and
// returns the sites in the order to show them. Driving the cards off it means
// a site Toutify adds appears here without a deploy, which is the whole point
// of reading it rather than keeping a second copy of the list in PHP.
//
// toutify_products() above still feeds the other four places that show the
// family — the hero strip, the band above the footer, How it Works and the
// member dashboard. Those are marketing copy written for this site, not a
// live status panel, and they are deliberately left alone here.
// ---------------------------------------------------------------------------

/**
 * Toutify's own member area — where a member switches a tool on.
 *
 * Every "activate this" link inside MonsterList's member area points here
 * rather than at the tool's marketing site. A member who already pays for
 * all of it does not need to be sold ContentVendor; they need the switch,
 * and the switch is on Toutify.
 *
 * The PUBLIC storefront keeps pointing at the products themselves — a
 * visitor reading about a plumber is not a Toutify member and has no
 * business being dropped on somebody's account page.
 */
function toutify_members_url(): string
{
    return toutify_issuer() . '/members/';
}

/**
 * Where a member upgrades their membership.
 *
 * Billing belongs to the account, and the account is Toutify's — so the
 * member area sends people there to change plan rather than taking a card
 * here. Stripe is not gone: a member who already subscribed through
 * MonsterList keeps their subscription and the billing portal that manages
 * it. New upgrades simply start at the place that owns the account.
 *
 * The exact page is a SETTING rather than a path written into the code,
 * because Toutify's member area is not this repository's to know. Unset, the
 * button lands on the member area itself — a page that certainly exists —
 * rather than on a guess that 404s. Set `upgrade_url` in the toutify block of
 * app/config.php to the real one and every button here follows, no deploy.
 *
 * $plan is MonsterList's key ('pro', 'featured'), passed along so the
 * destination can preselect it. Harmless where nothing reads it.
 */
function toutify_upgrade_url(string $plan = ''): string
{
    $base = trim(toutify_cfg('upgrade_url'));
    if ($base === '')            $base = toutify_members_url();
    elseif ($base[0] === '/')    $base = toutify_issuer() . $base;

    if ($plan === '') return $base;
    return $base . (strpos($base, '?') === false ? '?' : '&')
         . 'site=' . rawurlencode(toutify_client_id())
         . '&plan=' . rawurlencode($plan);
}

/**
 * Every web address this member is associated with, best first.
 *
 * Three sources, because a member acquires addresses in three ways and any
 * one of them on its own leaves somebody with none: the website on a listing
 * they have published, the domain they gave at sign-up, and the domains
 * staff queued for them through intake. Deduplicated on the bare host, so
 * www.x.com and https://x.com/ do not show up as two.
 *
 * Returns ['host' => 'x.com', 'url' => the address as stored, 'from' => ...].
 */
function member_domains(array $u): array
{
    $out = [];
    $add = function (?string $raw, string $from) use (&$out) {
        $raw = trim((string)$raw);
        if ($raw === '') return;
        $host = strtolower((string)(parse_url(
            preg_match('#^https?://#i', $raw) ? $raw : 'https://' . $raw, PHP_URL_HOST) ?: ''));
        $host = preg_replace('/^www\./', '', $host);
        if ($host === '' || isset($out[$host])) return;
        $out[$host] = ['host' => $host, 'url' => $raw, 'from' => $from];
    };

    foreach (rows("SELECT website FROM businesses WHERE owner_id = ? AND website IS NOT NULL
                    AND TRIM(website) <> '' ORDER BY id", [(int)$u['id']]) as $r) {
        $add($r['website'], 'listing');
    }
    $add($u['website'] ?? null, 'sign-up');
    if (function_exists('intake_member_domains')) {
        foreach (intake_member_domains((int)$u['id']) as $d) $add($d['domain'] ?? null, 'added by staff');
    }
    return array_values($out);
}

/**
 * The live site cards for a MEMBER rather than for one address.
 *
 * Uses their first known domain. Without this a member with no listing yet
 * has no address to ask about, and every tool reads "not active" on a page
 * whose whole job is saying whether they are.
 */
function toutify_site_cards_for_member(array $u): array
{
    $d = member_domains($u);
    return toutify_site_cards_for($d ? $d[0]['url'] : null);
}

/**
 * Does Toutify own this account's web address?
 *
 * True only when the account is LINKED to Toutify and Toutify has actually
 * given an address. Both halves matter. Without the link there is nothing to
 * take the address from, and without an address there is nothing to take —
 * and in either case locking the field would leave a member unable to set a
 * website at all, which is worse than letting them set one Toutify will
 * later overwrite.
 *
 * Where this is true the address is read-only here and changed on Toutify.
 * It is one business across every site in the family, and two sites
 * disagreeing about where it lives is the thing being prevented.
 */
function toutify_owns_website(array $u): bool
{
    return trim((string)($u['toutify_sub'] ?? '')) !== ''
        && trim((string)($u['website'] ?? '')) !== '';
}

/**
 * Which address toutify_site_cards_for_member() answered about, or ''.
 *
 * It answers about ONE — the first, which member_domains() orders so that a
 * published listing's website comes before a sign-up or staff-added one, so
 * the member area and that listing's storefront agree.
 *
 * A member with two addresses can have genuinely different tools on each,
 * so saying which one is being reported is the difference between a status
 * and a guess. The admin page shows every address; this names the one.
 */
function toutify_member_domain(array $u): string
{
    $d = member_domains($u);
    return $d ? $d[0]['host'] : '';
}

/** How long one website's answer is reused before Toutify is asked again. */
const TOUTIFY_SITES_TTL = 300;

/**
 * Where a SearchMonster listing lives, given its external_id.
 *
 * SearchMonster is the one site that returns an external_id, and with it the
 * card can point at THIS business's page there instead of the site's front
 * door — which is the difference between "this exists somewhere" and a link
 * worth clicking.
 *
 * Written out rather than built from the site's own `url`, because that
 * field is not a stable base for a deep link: within one hour of testing,
 * Toutify changed it from members.searchmonster.org to searchmonster.org.
 * Deriving from it would have produced a different, probably dead, address
 * depending on the minute the cache was filled.
 */
const TOUTIFY_SEARCHMONSTER_STOREFRONT = 'https://searchmonster.org/storefront/';

/**
 * The cards for ONE listing — which sites, in which order, and which are on.
 *
 * Both halves come from the same answer, so they cannot disagree: the list is
 * every site in the main and promo groups, and "active" says whether this
 * particular website is on each. Toutify matches the address however it is
 * typed, so no normalising is done here; passing it through unchanged is what
 * lets Toutify decide that http://WWW.x.com/ and https://x.com are one site.
 *
 * Pass null or '' for a listing with no website: the call is made without a
 * url and every switch comes back off.
 *
 * [] means draw no box at all.
 */
function toutify_site_cards_for(?string $websiteUrl, bool $fresh = false): array
{
    static $memo = [];

    $url = trim((string)$websiteUrl);
    $key = 'toutify-sites|' . toutify_issuer() . '|' . strtolower($url);
    if (!$fresh && isset($memo[$key])) return $memo[$key];

    $q = toutify_issuer() . '/api/v1/sites?group=main,promo'
       . ($url !== '' ? '&url=' . rawurlencode($url) : '');

    // $fresh skips the five-minute window and asks Toutify now. It is what
    // makes "switch it on over there, check it here" a two-second loop
    // instead of a five-minute one, and it is for staff only — otherwise it
    // is a button any passer-by can hold down to make this site call
    // Toutify once per page load.
    $body     = $fresh ? null : cache_get($key, TOUTIFY_SITES_TTL);
    $forceOff = false;

    if ($body === null) {
        // No retries, six-second timeout: a storefront is being rendered and
        // somebody is waiting on it. The retry-twice-against-thirty-seconds
        // settings belong to sign-in, which is already stuck when it asks.
        [$code, $fetched] = toutify_http('GET', $q, null, [], 0, 6);
        if ($code === 200 && is_array($fetched) && isset($fetched['sites']) && is_array($fetched['sites'])) {
            $body = $fetched;
            cache_put($key, $body);
            // The most recent good answer for ANY address, kept as the last
            // resort below. Stored under its own key so one listing's answer
            // cannot be mistaken for another's.
            cache_put('toutify-sites-last|' . toutify_issuer(), $body);
            // Roughly one write in fifty also tidies up. There is no cron
            // here that this code can count on, and a cache nothing ever
            // deletes from is a disk that fills up quietly.
            if (random_int(1, 50) === 1) cache_sweep();
        }
    }

    // Toutify could not be reached. Fall back, in the order that keeps the
    // most truth: this address's own last answer, however old it is...
    if ($body === null) $body = cache_get($key, 0);

    // ...then the last answer for any address, which has the right cards in
    // the right order but says nothing about THIS website, so every switch
    // goes off rather than showing another business's state on this page.
    if ($body === null) {
        $body = cache_get('toutify-sites-last|' . toutify_issuer(), 0);
        $forceOff = true;
    }

    if ($body === null) return $memo[$key] = [];

    // found:false means Toutify does not know this website, and then every
    // active is already false — this is belt and braces, not a second rule.
    if (isset($body['website']['found']) && !$body['website']['found']) $forceOff = true;

    $out = [];
    foreach ((array)($body['sites'] ?? []) as $s) {
        if (!is_array($s)) continue;
        $k = strtolower(trim((string)($s['service'] ?? '')));
        if ($k === '') continue;
        // MonsterList gets a card like the rest. It is the one site whose
        // answer the reader can already see — they are standing on it — so
        // it carries 'here', and the storefront draws it without a link
        // rather than offering to take somebody to the page they are on.
        $u   = trim((string)($s['url'] ?? ''));      // null in the JSON becomes ''
        $ext = trim((string)($s['external_id'] ?? ''));

        // SearchMonster points at this business's own page there, not at
        // SearchMonster's front door. rawurlencode because external_id is
        // somebody else's identifier going into a path: it is digits today
        // and nothing promises it stays that way.
        if ($k === 'searchmonster' && $ext !== '') {
            $u = TOUTIFY_SEARCHMONSTER_STOREFRONT . rawurlencode($ext);
        }

        $out[] = [
            'key'     => $k,
            'name'    => trim((string)($s['name'] ?? '')) ?: ucfirst($k),
            'summary' => trim((string)($s['summary'] ?? '')),
            'url'     => $u,
            'active'  => !$forceOff && !empty($s['active']),
            'here'    => $k === TOUTIFY_HERE,
        ];
    }
    return $memo[$key] = $out;
}

/**
 * The icon for a Toutify service key.
 *
 * Known keys get the drawing they have always had; anything else gets a
 * globe, so a site Toutify adds tomorrow shows up with a sensible mark and no
 * code change — which is the condition for the list above being worth
 * fetching at all.
 */
function toutify_service_icon(string $key): string
{
    $map = [
        'searchmonster' => 'search',
        'contentvendor' => 'megaphone',
        'promomonster'  => 'star',
        'leadcrazy'     => 'form',
        'monsterlist'   => 'list',
        'directories'   => 'shield',
    ];
    return toutify_icon($map[strtolower($key)] ?? 'globe');
}

/**
 * The little line icon on a product card.
 *
 * Inline SVG rather than an image file or an emoji: it inherits colour from the
 * card, so one set works on the blue band without a second light-on-dark copy,
 * and it costs no extra request. Unknown names draw nothing rather than a
 * broken box.
 */
function toutify_icon(string $name): string
{
    $paths = [
        'form'      => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/>',
        'search'    => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>',
        'list'      => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
        'star'      => '<path d="M12 3l2.6 5.6 6.4.8-4.7 4.3 1.2 6.3L12 17l-5.5 3 1.2-6.3L3 9.4l6.4-.8z"/>',
        'megaphone' => '<path d="M3 11v2a1 1 0 001 1h3l6 4V6L7 10H4a1 1 0 00-1 1z"/><path d="M17 9a4 4 0 010 6"/>',
        'shield'    => '<path d="M12 3l8 3v6c0 4.4-3.2 7.9-8 9-4.8-1.1-8-4.6-8-9V6z"/>',
        // The stand-in for a Toutify site this build has never heard of.
        'globe'     => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/>'
                     . '<path d="M12 3a15 15 0 010 18a15 15 0 010-18z"/>',
        // Not a product — the member's own listing, on the dashboard steps.
        'home'      => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5.5 9.5V20h13V9.5"/>',
    ];
    if (!isset($paths[$name])) return '';
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" '
         . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths[$name] . '</svg>';
}

// ---------------------------------------------------------------------------
// Which Toutify tools are active.
//
// THERE ARE TWO ANSWERS, and they are not the same question.
//
//   businesses.toutify_sites  — the sites ONE WEBSITE is on, which is what
//                               Toutify now reports in website.sites on
//                               website.joined, website.updated, the
//                               "websites" claim and GET /api/v1/sites/
//                               websites. Per listing. Authoritative.
//
//   users.toutify_tools       — flags against the MEMBER, set by staff by
//                               hand. The older, coarser answer, kept because
//                               it is the only thing a listing that is not
//                               linked to a Toutify website has.
//
// A member can have one website on SearchMonster and another on nothing, so
// the per-listing answer is the true one and the storefront prefers it. The
// member-level flags are the fallback, and stay the whole story for a listing
// with no toutify_website_id.
// ---------------------------------------------------------------------------

/** The four sister tools a member can have active, in display order. */
function toutify_tool_keys(): array
{
    return ['searchmonster', 'contentvendor', 'promomonster', 'leadcrazy'];
}

function toutify_tools_ready(): bool
{
    static $ok = null;
    if ($ok === null) $ok = column_exists('users', 'toutify_tools');
    return $ok;
}

/** Does businesses.toutify_sites exist yet? Code deploys before the SQL runs. */
function toutify_sites_ready(): bool
{
    static $ok = null;
    if ($ok === null) $ok = column_exists('businesses', 'toutify_sites');
    return $ok;
}

/**
 * The service keys out of one website payload's "sites".
 *
 * Toutify sends [{"service": "searchmonster", "name": "SearchMonster"}, ...].
 * A bare list of strings is accepted too, because that is the other shape this
 * would plausibly be given and reading both costs one line.
 *
 * Returns NULL when the payload carries no "sites" at all — which is the case
 * on website.removed and website.deleted — and that null is the difference
 * between "on no sites" and "nobody said", so it must not be flattened to [].
 */
function toutify_sites_from_website(array $w): ?array
{
    if (!array_key_exists('sites', $w) || !is_array($w['sites'])) return null;
    $keys = [];
    foreach ($w['sites'] as $s) {
        $k = strtolower(trim(is_array($s) ? (string)($s['service'] ?? '') : (string)$s));
        if ($k !== '' && !in_array($k, $keys, true)) $keys[] = $k;
    }
    return $keys;
}

/**
 * The service keys stored on a listing, or null when none ever were.
 *
 * Null and [] mean different things here as well: null is a listing nothing
 * has been saved for yet (the column is new, or the backfill has not run),
 * and [] is a website Toutify says is on no sites at all.
 */
function toutify_sites_for(array $b): ?array
{
    $raw = $b['toutify_sites'] ?? null;
    if ($raw === null || trim((string)$raw) === '') return null;
    $v = json_decode((string)$raw, true);
    if (!is_array($v)) return null;
    $keys = [];
    foreach ($v as $k) {
        $k = strtolower(trim((string)$k));
        if ($k !== '' && !in_array($k, $keys, true)) $keys[] = $k;
    }
    return $keys;
}

/** The stored form: a JSON array of service keys. */
function toutify_sites_encode(array $keys): string
{
    return json_encode(array_values($keys));
}

/**
 * Fill in toutify_sites by asking about each listing's WEB ADDRESS.
 *
 * The other refresh below works from toutify_website_id, which only a
 * listing that has been pushed to Toutify by scripts/toutify-listings has.
 * This one needs nothing but a website column and no credentials at all —
 * /api/v1/sites is public — so it reaches every listing on the site.
 *
 * That matters because MonsterScore now reads this column. A score that is
 * only right for the handful of listings somebody remembered to link is
 * worse than no score, because it ranks the rest below them for no reason.
 *
 * Resumable by design. There are thousands of listings and one HTTPS call
 * each, which is far more than a page request or a shared host's patience
 * allows, so each run takes the next slice and leaves a cursor behind.
 * Running it repeatedly walks the whole directory and wraps round.
 */
function toutify_sites_refresh_by_url(int $maxSeconds = 20, int $maxListings = 0): array
{
    $r = ['asked' => 0, 'updated' => 0, 'unchanged' => 0, 'unreachable' => 0,
          'error' => '', 'stopped' => '', 'wrapped' => false, 'remaining' => 0];

    if (!column_exists('businesses', 'toutify_sites')) {
        $r['error'] = 'The database has no businesses.toutify_sites column yet.';
        return $r;
    }

    $started = time();
    $cursor  = (int)setting('toutify_sites_cursor', '0');

    while (true) {
        if ($maxSeconds  > 0 && time() - $started >= $maxSeconds) { $r['stopped'] = 'time budget reached'; break; }
        if ($maxListings > 0 && $r['asked'] >= $maxListings)      { $r['stopped'] = 'listing budget reached'; break; }

        $batch = rows("SELECT id, website, toutify_sites FROM businesses
                        WHERE id > ? AND website IS NOT NULL AND TRIM(website) <> ''
                     ORDER BY id LIMIT 25", [$cursor]);

        if (!$batch) {
            // Off the end: the pass is complete. The cursor goes back to the
            // top for NEXT time, and this run stops. Carrying on round from
            // here would re-ask Toutify about listings this same run has
            // just asked about — one wasted call per listing in the
            // directory, every time a run happened to reach the end.
            if ($cursor !== 0) { $cursor = 0; $r['wrapped'] = true; }
            break;
        }

        foreach ($batch as $row) {
            if ($maxSeconds  > 0 && time() - $started >= $maxSeconds) { $r['stopped'] = 'time budget reached'; break 2; }
            if ($maxListings > 0 && $r['asked'] >= $maxListings)      { $r['stopped'] = 'listing budget reached'; break 2; }

            $cursor = (int)$row['id'];
            setting_save('toutify_sites_cursor', (string)$cursor);
            $r['asked']++;

            $q = toutify_issuer() . '/api/v1/sites?group=main,promo&url='
               . rawurlencode(trim((string)$row['website']));
            [$code, $body] = toutify_http('GET', $q, null, [], 1, 10);

            // A failed call leaves the column exactly as it was. This is the
            // one place that must not treat "could not ask" as "the answer
            // is none": doing so would quietly strip points off every
            // listing in the batch the moment Toutify hiccuped.
            if ($code !== 200 || !is_array($body) || !isset($body['sites']) || !is_array($body['sites'])) {
                $r['unreachable']++;
                continue;
            }

            $on = [];
            foreach ($body['sites'] as $s) {
                if (!is_array($s) || empty($s['active'])) continue;
                $k = strtolower(trim((string)($s['service'] ?? '')));
                if ($k !== '' && !in_array($k, $on, true)) $on[] = $k;
            }

            // The catch-up carries the links too, on the same terms as the
            // webhook: present replaces, absent leaves alone.
            $sets = []; $args = [];
            $new  = toutify_sites_encode($on);
            if ($new !== (string)($row['toutify_sites'] ?? '')) { $sets[] = 'toutify_sites = ?'; $args[] = $new; }

            $social = toutify_links_from_snapshot($w, 'social');
            $revs   = toutify_links_from_snapshot($w, 'reviews');
            if ($social !== null) { $sets[] = 'social = ?';       $args[] = $social ? json_encode($social) : null; }
            if ($revs   !== null && column_exists('businesses', 'review_links')) {
                                    $sets[] = 'review_links = ?'; $args[] = $revs   ? json_encode($revs)   : null; }

            if (!$sets) { $r['unchanged']++; continue; }
            $args[] = (int)$row['id'];
            q('UPDATE businesses SET ' . implode(', ', $sets) . ' WHERE id = ?', $args);
            $r['updated']++;
        }
    }

    setting_save('toutify_sites_cursor', (string)$cursor);
    // A completed pass has nothing left even though the cursor is back at
    // zero; without this the caller would be told to press again forever.
    $r['remaining'] = $r['wrapped'] ? 0
        : (int)scalar("SELECT COUNT(*) FROM businesses
                        WHERE id > ? AND website IS NOT NULL AND TRIM(website) <> ''", [$cursor]);
    // When the pass finished, remember that it did. A cursor back at zero
    // looks exactly like one that has never moved, so without this the
    // Diagnostics page would go on inviting a run that has just been done.
    if ($r['wrapped']) setting_save('toutify_sites_pass_at', (string)time());
    return $r;
}

/**
 * Fill in toutify_sites for every listing already linked to a Toutify website.
 *
 * Pages GET /api/v1/sites/websites until next_cursor comes back empty and
 * saves each website's sites onto the listings carrying that website id. A
 * catch-up for listings linked before Toutify started reporting sites;
 * website.joined and website.updated keep it current from then on.
 *
 * Lives here rather than in the script because it is run from two places —
 * the command line and the Diagnostics page — and a backfill that behaves
 * differently depending on which one you reached it from is a trap.
 *
 * Returns counts plus 'error' (empty when it finished) and 'stopped' (set
 * when a budget ran out rather than the cursor ending).
 */
function toutify_sites_refresh(bool $dry = false, int $maxPages = 1000, int $maxSeconds = 0): array
{
    $r = ['pages' => 0, 'seen' => 0, 'with_sites' => 0, 'matched' => 0, 'updated' => 0,
          'unknown' => [], 'error' => '', 'stopped' => ''];

    if (toutify_client_secret() === '') {
        $r['error'] = 'No Toutify client secret is set.';
        return $r;
    }
    if (!column_exists('businesses', 'toutify_sites')) {
        $r['error'] = 'The database has no businesses.toutify_sites column yet.';
        return $r;
    }

    $started = time();
    $cursor  = '';

    while (true) {
        $url = toutify_issuer() . '/api/v1/sites/websites?limit=500'
             . ($cursor !== '' ? '&cursor=' . rawurlencode($cursor) : '');

        [$code, $body, $err] = toutify_http('GET', $url, null, [toutify_basic_header()], 3);
        if ($code !== 200 || !is_array($body)) {
            $r['error'] = "Toutify returned HTTP $code"
                        . ($err ? ' — ' . $err : (is_string($body) ? ' — ' . substr($body, 0, 200) : ''));
            return $r;
        }

        // The array's key is not documented, so the four plausible spellings
        // are all accepted. Guessing wrong would report a clean run of zero,
        // which is the one failure that looks like success.
        $list = null;
        foreach (['websites', 'data', 'results', 'items'] as $k) {
            if (isset($body[$k]) && is_array($body[$k])) { $list = $body[$k]; break; }
        }
        if ($list === null) {
            $r['error'] = 'No websites array in the response. Keys: ' . implode(', ', array_keys($body));
            return $r;
        }

        foreach ($list as $w) {
            if (!is_array($w)) continue;
            $r['seen']++;
            $wid = trim((string)($w['id'] ?? ''));
            if ($wid === '') continue;

            // Null is "this website came back without a sites array at all",
            // which must not blank what is stored.
            $sites = toutify_sites_from_website($w);
            if ($sites === null) continue;
            $r['with_sites']++;

            foreach ($sites as $k) {
                if (!in_array($k, toutify_tool_keys(), true) && $k !== TOUTIFY_HERE) $r['unknown'][$k] = true;
            }

            $n = (int)scalar('SELECT COUNT(*) FROM businesses WHERE toutify_website_id = ?', [$wid]);
            if ($n === 0) continue;
            $r['matched']++;
            if (!$dry) {
                q('UPDATE businesses SET toutify_sites = ? WHERE toutify_website_id = ?',
                  [toutify_sites_encode($sites), $wid]);
            }
            $r['updated'] += $n;
        }

        $r['pages']++;
        $next = trim((string)($body['next_cursor'] ?? ''));
        if ($next === '' || $next === $cursor) break;      // === guards a cursor that never moves
        if ($r['pages'] >= $maxPages) {
            $r['stopped'] = 'stopped after ' . $maxPages . ' pages';
            break;
        }
        if ($maxSeconds > 0 && time() - $started >= $maxSeconds) {
            $r['stopped'] = 'stopped after ' . $maxSeconds . 's — run it again to carry on';
            break;
        }
        $cursor = $next;
    }

    $r['unknown'] = array_keys($r['unknown']);
    return $r;
}

/** Decoded flags for a user row: ['searchmonster' => true, ...]. */
function toutify_tools_for(array $u): array
{
    $raw  = json_decode((string)($u['toutify_tools'] ?? ''), true);
    $out  = [];
    foreach (toutify_tool_keys() as $k) {
        $out[$k] = is_array($raw) && !empty($raw[$k]);
    }
    return $out;
}

function toutify_tool_set(int $userId, string $key, bool $on): void
{
    if (!toutify_tools_ready() || !in_array($key, toutify_tool_keys(), true)) return;
    $u = row('SELECT toutify_tools FROM users WHERE id = ?', [$userId]);
    if (!$u) return;
    $flags = toutify_tools_for($u);
    $flags[$key] = $on;
    q('UPDATE users SET toutify_tools = ? WHERE id = ?',
      [json_encode(array_map('intval', $flags)), $userId]);
}

/**
 * Read tool flags out of a claim set, if one ever carries them.
 *
 * Accepts the two shapes a provider is likely to use — a list of active
 * product keys, or an object of key => bool — under either of the two names
 * this would plausibly be given. Returns null when the claims say nothing,
 * which is the case today and must leave the stored flags alone rather than
 * blanking them.
 */
function toutify_tools_from_claims(array $claims): ?array
{
    foreach (['tools', 'products'] as $name) {
        if (!array_key_exists($name, $claims)) continue;
        $v = $claims[$name];
        if (!is_array($v)) continue;
        $flags = [];
        foreach (toutify_tool_keys() as $k) {
            $flags[$k] = array_is_list($v)
                ? in_array($k, array_map('strval', $v), true)
                : !empty($v[$k]);
        }
        return $flags;
    }
    return null;
}

// The storefront no longer reads businesses.toutify_sites — it asks Toutify
// about the listing's web address directly, and gets the cards and their
// state in one answer. The column, the webhook that fills it and the backfill
// are all still here and still current, because they are a local record of
// the same fact that costs nothing to keep and would be tedious to rebuild.
// Nothing on a page depends on them today.
