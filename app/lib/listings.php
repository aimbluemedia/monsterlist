<?php
// Business listing queries + analytics counters.

const TIER_ORDER = "FIELD(b.tier, 'featured', 'pro', 'free')";

function listings_for_city(int $cityId, int $page = 1, int $perPage = 20): array
{
    $offset = ($page - 1) * $perPage;
    return rows(
        "SELECT b.*, c.label AS category_label, c.icon AS category_icon
         FROM businesses b
         LEFT JOIN categories c ON c.id = b.category_id
         WHERE b.city_id = ? AND b.status = 'live'
         ORDER BY " . TIER_ORDER . ", b.rating DESC, b.review_count DESC
         LIMIT $perPage OFFSET $offset",
        [$cityId]
    );
}

function listings_count_city(int $cityId): int
{
    return (int)scalar("SELECT COUNT(*) FROM businesses WHERE city_id = ? AND status = 'live'", [$cityId]);
}

function listings_for_category(string $catId, int $page = 1, int $perPage = 20): array
{
    $offset = ($page - 1) * $perPage;
    return rows(
        "SELECT b.*, c.label AS category_label, c.icon AS category_icon,
                ci.name AS city_name, ci.slug AS city_slug, ci.country_code, ci.region_id,
                r.slug AS region_slug, r.name AS region_name, co.name AS country_name
         FROM businesses b
         LEFT JOIN categories c ON c.id = b.category_id
         JOIN cities ci ON ci.id = b.city_id
         JOIN countries co ON co.code = ci.country_code
         LEFT JOIN regions r ON r.id = ci.region_id
         WHERE b.category_id = ? AND b.status = 'live'
         ORDER BY " . TIER_ORDER . ", b.rating DESC
         LIMIT $perPage OFFSET $offset",
        [$catId]
    );
}

function listings_count_category(string $catId): int
{
    return (int)scalar("SELECT COUNT(*) FROM businesses WHERE category_id = ? AND status = 'live'", [$catId]);
}

function business_in_city(int $cityId, string $slug): ?array
{
    // The owner's embed snippets ride along on the join rather than costing
    // a second query on every storefront view. An unclaimed listing has no
    // owner and so no snippets, which is the correct answer for it anyway.
    // Named only once the column exists: this code deploys before the SQL
    // is run, and selecting a column that is not there would 500 every
    // storefront on the site rather than quietly showing one fewer block.
    $embedCol = embeds_ready() ? ', u.toutify_embeds' : '';
    return row(
        "SELECT b.*, c.label AS category_label, c.icon AS category_icon$embedCol
         FROM businesses b
         LEFT JOIN categories c ON c.id = b.category_id
         LEFT JOIN users u      ON u.id = b.owner_id
         WHERE b.city_id = ? AND b.slug = ? AND b.status = 'live'",
        [$cityId, $slug]
    );
}

function featured_businesses(int $limit = 6): array
{
    return rows(
        "SELECT b.*, c.label AS category_label, c.icon AS category_icon,
                ci.name AS city_name, ci.slug AS city_slug, ci.country_code, ci.region_id,
                r.slug AS region_slug
         FROM businesses b
         LEFT JOIN categories c ON c.id = b.category_id
         JOIN cities ci ON ci.id = b.city_id
         LEFT JOIN regions r ON r.id = ci.region_id
         WHERE b.status = 'live' AND " . featured_sql('b') . "
         ORDER BY b.rating DESC, b.review_count DESC
         LIMIT " . (int)$limit
    );
}

function newest_businesses(int $limit = 6): array
{
    return rows(
        "SELECT b.*, c.label AS category_label, c.icon AS category_icon,
                ci.name AS city_name, ci.slug AS city_slug, ci.country_code, ci.region_id,
                r.slug AS region_slug
         FROM businesses b
         LEFT JOIN categories c ON c.id = b.category_id
         JOIN cities ci ON ci.id = b.city_id
         LEFT JOIN regions r ON r.id = ci.region_id
         WHERE b.status = 'live'
         ORDER BY b.created_at DESC
         LIMIT " . (int)$limit
    );
}

/**
 * A category worth putting on the homepage, and the listings in it.
 *
 * Only categories with at least $min live listings are eligible — a spotlight
 * on a category with two entries in it advertises an empty directory.
 *
 * Which one rotates by the day rather than at random: a visitor who reloads
 * sees the same page twice, which is what they expect, while somebody coming
 * back next week sees something else. The day number picks the offset, so the
 * rotation moves through every eligible category in turn instead of landing on
 * the same one repeatedly the way rand() does.
 *
 * Returns [] when nothing qualifies, and the caller renders nothing — better
 * than a heading over four cards.
 */
function spotlight_category(int $limit = 6, int $min = 6): array
{
    $eligible = rows(
        "SELECT b.category_id AS id, c.label, c.icon, COUNT(*) AS n
           FROM businesses b
           JOIN categories c ON c.id = b.category_id
          WHERE b.status = 'live' AND b.category_id IS NOT NULL
       GROUP BY b.category_id
         HAVING n >= " . (int)$min . "
       ORDER BY b.category_id"
    );
    if (!$eligible) return [];

    $pick = $eligible[(int)floor(time() / 86400) % count($eligible)];

    return [
        'category' => $pick,
        'listings' => rows(
            "SELECT b.*, c.label AS category_label, c.icon AS category_icon,
                    ci.name AS city_name, ci.slug AS city_slug, ci.country_code, ci.region_id,
                    r.slug AS region_slug
               FROM businesses b
               LEFT JOIN categories c ON c.id = b.category_id
               JOIN cities ci ON ci.id = b.city_id
               LEFT JOIN regions r ON r.id = ci.region_id
              WHERE b.status = 'live' AND b.category_id = ?
           ORDER BY " . featured_sql('b') . " DESC, b.rating DESC, b.review_count DESC
              LIMIT " . (int)$limit,
            [$pick['id']]
        ),
    ];
}

/**
 * The strongest listings by MonsterScore, for the slot the Featured section
 * leaves empty while nobody is on Premium.
 *
 * Ranked by score rather than by rating, because rating only separates
 * listings that have reviews and most here have none — a review-ranked
 * section would be empty on exactly the directory that needs it most.
 * monster_score() is PHP, not a column, so the ranking happens here: take a
 * wider slice, score it, keep the top $limit.
 *
 * Deliberately NOT named or labelled "featured". These are not featured
 * listings and the homepage must not imply they are.
 */
function best_scored_businesses(int $limit = 6, int $pool = 60): array
{
    // $pool is kept for callers that still pass it; it is no longer used.
    // It named the old approach's central mistake, which was to pick sixty
    // listings by ONE ordering and then sort those by a different one.
    unset($pool);

    $ids = best_scored_ids($limit);
    if (!$ids) return [];

    $in   = implode(',', array_fill(0, count($ids), '?'));
    $rows = rows(
        "SELECT b.*, c.label AS category_label, c.icon AS category_icon,
                ci.name AS city_name, ci.slug AS city_slug, ci.country_code, ci.region_id,
                r.slug AS region_slug
           FROM businesses b
           LEFT JOIN categories c ON c.id = b.category_id
           JOIN cities ci ON ci.id = b.city_id
           LEFT JOIN regions r ON r.id = ci.region_id
          WHERE b.id IN ($in)", $ids);

    // SQL returns them in whatever order it likes; the ranking is the point.
    $byId = [];
    foreach ($rows as $r) $byId[(int)$r['id']] = $r;
    $out = [];
    foreach ($ids as $id) if (isset($byId[$id])) $out[] = $byId[$id];
    return $out;
}

/**
 * The ids of the highest-scoring live listings, best first.
 *
 * ===========================================================================
 * WHY THIS IS NOT A SQL ORDER BY
 *
 * monster_score() is PHP — it weighs a dozen columns and decodes two JSON
 * ones — so the database cannot sort by it. What this used to do was take
 * sixty listings ordered by featured, then paid, then review count, and sort
 * THOSE by score. Which is not the same question: a complete free listing
 * with no reviews never entered the sixty, so the section headed "the most
 * complete listings in the directory, by MonsterScore" could not show it.
 * Measured on a test set, it was showing listings scoring 35 while three
 * scoring 68 sat outside the pool.
 *
 * So every live listing is scored. The read is narrow — only the columns the
 * score is made of — and the answer is cached, because this runs on the
 * busiest page on the site and the ranking does not change by the second.
 * ===========================================================================
 */
function best_scored_ids(int $limit = 6): array
{
    $key    = 'best-scored|' . $limit;
    $cached = cache_get($key, 600);
    if (is_array($cached['ids'] ?? null)) return array_map('intval', $cached['ids']);

    // Only what monster_score() actually reads. On a directory of a few
    // thousand this is a narrow scan, not the full joined rows the section
    // ends up showing.
    $cols = 'id, logo_url, description, tagline, phone, website, email, address,
             verified, review_count, rating, tier, social';
    if (toutify_sites_ready()) $cols .= ', toutify_sites';

    $scored = [];
    foreach (rows("SELECT $cols FROM businesses WHERE status = 'live'") as $b) {
        $scored[] = [(int)$b['id'], monster_score($b)];
    }
    if (!$scored) return [];

    usort($scored, function (array $x, array $y) {
        // Score first; the id breaks a tie so the order is stable between
        // runs rather than depending on what the database felt like.
        return $y[1] <=> $x[1] ?: $y[0] <=> $x[0];
    });

    $ids = array_map(fn($r) => $r[0], array_slice($scored, 0, $limit));
    cache_put($key, ['ids' => $ids]);
    return $ids;
}

function search_businesses(string $qstr, int $page = 1, int $perPage = 20): array
{
    $offset = ($page - 1) * $perPage;
    // FULLTEXT natural language; fall back to LIKE for very short queries.
    if (mb_strlen($qstr) >= 3) {
        return rows(
            "SELECT b.*, c.label AS category_label, c.icon AS category_icon,
                    ci.name AS city_name, ci.slug AS city_slug, ci.country_code, ci.region_id,
                    r.slug AS region_slug, r.name AS region_name, co.name AS country_name,
                    MATCH(b.name, b.tagline, b.description) AGAINST (?) AS score
             FROM businesses b
             LEFT JOIN categories c ON c.id = b.category_id
             JOIN cities ci ON ci.id = b.city_id
             JOIN countries co ON co.code = ci.country_code
             LEFT JOIN regions r ON r.id = ci.region_id
             WHERE b.status = 'live' AND MATCH(b.name, b.tagline, b.description) AGAINST (?)
             ORDER BY " . TIER_ORDER . ", score DESC
             LIMIT $perPage OFFSET $offset",
            [$qstr, $qstr]
        );
    }
    $like = '%' . $qstr . '%';
    return rows(
        "SELECT b.*, c.label AS category_label, c.icon AS category_icon,
                ci.name AS city_name, ci.slug AS city_slug, ci.country_code, ci.region_id,
                r.slug AS region_slug, r.name AS region_name, co.name AS country_name
         FROM businesses b
         LEFT JOIN categories c ON c.id = b.category_id
         JOIN cities ci ON ci.id = b.city_id
         JOIN countries co ON co.code = ci.country_code
         LEFT JOIN regions r ON r.id = ci.region_id
         WHERE b.status = 'live' AND b.name LIKE ?
         ORDER BY " . TIER_ORDER . ", b.rating DESC
         LIMIT $perPage OFFSET $offset",
        [$like]
    );
}

/**
 * Does this tier include the premium storefront? Phone, public email, logo,
 * photo gallery, video and social links are all paid features — free listings
 * carry the name, description, category, location and website only.
 */
function tier_enhanced(?string $tier): bool
{
    return in_array((string)$tier, ['pro', 'featured'], true);
}

/**
 * A listing's logo, or null when its tier does not include one.
 *
 * Every card and avatar goes through this rather than reading logo_url direct,
 * so a listing that was uploaded a logo on Pro and then downgraded stops
 * showing it everywhere at once instead of in the places someone remembered.
 */
function listing_logo(array $b): ?string
{
    return tier_enhanced($b['tier'] ?? 'free') && !empty($b['logo_url']) ? (string)$b['logo_url'] : null;
}

/** How many words the Profile section holds on a paid plan. */
const PROFILE_MAX_WORDS = 1500;

/**
 * Trim the Profile section to PROFILE_MAX_WORDS, keeping paragraph breaks.
 *
 * Word-counted rather than character-counted because that is how the limit is
 * sold ("1,500 words"), and cut at the end of the sentence that crosses the
 * limit so it never stops mid-thought.
 */
function profile_cap(string $text): string
{
    $text = trim(str_replace("\r\n", "\n", $text));
    if ($text === '') return '';
    $count = preg_match_all('/\S+/u', $text);
    if ($count <= PROFILE_MAX_WORDS) return $text;

    // Character position of the word limit, then round up to a sentence end.
    if (preg_match('/^(?:\s*\S+){' . PROFILE_MAX_WORDS . '}/u', $text, $m)) {
        return sentence_cap($text, mb_strlen($m[0]), mb_strlen($m[0]) + 400);
    }
    return $text;
}

/** Canonical storefront path. Accepts a row that includes city fields. */
function business_path(array $b): string
{
    $cc = strtolower($b['country_code']);
    if (!empty($b['region_id']) && !empty($b['region_slug'])) {
        return "/$cc/{$b['region_slug']}/{$b['city_slug']}/{$b['slug']}";
    }
    return "/$cc/{$b['city_slug']}/{$b['slug']}";
}

// ---------------------------------------------------------------------------
// Old storefront addresses.
//
// Renaming a listing moves its URL, and every link, bookmark, sitemap entry
// and search result pointing at the old one stops working. A directory's
// whole job is being findable, so a rename records where the page used to
// live and the storefront 301s from there — which is also how a search
// engine is told to move what the old address had earned, rather than
// holding two pages and trusting neither.
// ---------------------------------------------------------------------------

/**
 * Is the history table there?
 *
 * Memoised, because the answer is the same for every read in a request —
 * but $recheck exists because one request CAN change it: the rename tool
 * creates the table and then immediately writes to it. Without the recheck
 * the memo still says "no table", every write is skipped, and the renames
 * go through with no redirects behind them. Which is exactly what happened
 * the first time this ran.
 */
function slug_history_ready(bool $recheck = false): bool
{
    static $ok = null;
    if ($recheck) $ok = null;
    if ($ok === null) $ok = table_exists('business_slug_history');
    return $ok;
}

/**
 * Make the table if it is missing. Called by the rename tool, not on reads.
 *
 * Self-installing because this site is deployed by pulling from GitHub and
 * pasting SQL into phpMyAdmin by hand: a redirect table that needs a
 * migration first would mean renaming slugs with the redirects not yet
 * working, which is the one order these two things must not happen in.
 */
function slug_history_install(): bool
{
    if (slug_history_ready()) return true;
    try {
        q("CREATE TABLE IF NOT EXISTS business_slug_history (
             id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
             business_id INT UNSIGNED NOT NULL,
             city_id     INT UNSIGNED NOT NULL,
             old_slug    VARCHAR(200) NOT NULL,
             created_at  INT UNSIGNED NOT NULL,
             PRIMARY KEY (id),
             UNIQUE KEY uq_slug_hist (city_id, old_slug),
             KEY idx_slug_hist_biz (business_id)
           ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) {
        error_log('MonsterList: could not create business_slug_history — ' . $e->getMessage());
        return false;
    }
    db_schema_forget();
    return slug_history_ready(true);
}

/**
 * Remember that a listing used to answer on $oldSlug in $cityId.
 *
 * The unique key is (city_id, old_slug), so a slug reused later by a
 * different listing in the same city replaces the older claim rather than
 * leaving two rows and a coin toss over which one a visitor gets.
 */
function slug_history_record(int $businessId, int $cityId, string $oldSlug, string $newSlug = ''): void
{
    if ($oldSlug === '' || $oldSlug === $newSlug || !slug_history_ready()) return;

    // The slug being moved ONTO must not also be recorded as one this
    // listing moved off, or the new address would redirect to itself. This
    // takes $newSlug as an argument rather than reading the row, because at
    // this point the row still holds the OLD slug — reading it deleted the
    // record that had just been written, and every rename went out with no
    // redirect behind it.
    if ($newSlug !== '') {
        q('DELETE FROM business_slug_history WHERE city_id = ? AND old_slug = ?', [$cityId, $newSlug]);
    }

    q('INSERT INTO business_slug_history (business_id, city_id, old_slug, created_at)
       VALUES (?,?,?,?)
       ON DUPLICATE KEY UPDATE business_id = VALUES(business_id), created_at = VALUES(created_at)',
      [$businessId, $cityId, mb_substr($oldSlug, 0, 200), time()]);
}

/** Where a retired slug points now, or null. Returns a live listing only. */
function slug_history_lookup(int $cityId, string $slug): ?array
{
    if (!slug_history_ready() || $slug === '') return null;
    return row(
        "SELECT b.slug, b.status
           FROM business_slug_history h
           JOIN businesses b ON b.id = h.business_id
          WHERE h.city_id = ? AND h.old_slug = ? AND b.status = 'live' AND b.slug <> h.old_slug",
        [$cityId, $slug]
    );
}

/**
 * Listings whose address does not match their name.
 *
 * The rule is simply the business name in dashes. A slug that already is
 * that, or is that plus the -2 a collision adds, counts as correct — those
 * are the same address, and renaming "x-2" to "x-2" or shuffling collision
 * numbers about would churn URLs for nothing.
 *
 * Returns [['id','city_id','name','slug','new_slug'], ...], worst first in
 * the sense that it only ever contains genuine mismatches.
 */
function listings_with_stale_slugs(int $limit = 0): array
{
    $out = [];
    foreach (rows('SELECT id, name, slug, city_id FROM businesses ORDER BY id') as $b) {
        $base = slugify((string)$b['name']) ?: 'business';
        $slug = (string)$b['slug'];
        // Already right, or right with a collision number on the end.
        if ($slug === $base || preg_match('/^' . preg_quote($base, '/') . '-\d+$/', $slug)) continue;

        // Only now is a query per row worth it: this asks the database what
        // the name is free to become, and the list above is nearly all rows.
        $new = unique_business_slug((string)$b['name'], (int)$b['city_id'], (int)$b['id']);
        if ($new === $slug) continue;
        $out[] = ['id' => (int)$b['id'], 'city_id' => (int)$b['city_id'],
                  'name' => (string)$b['name'], 'slug' => $slug, 'new_slug' => $new];
        if ($limit > 0 && count($out) >= $limit) break;
    }
    return $out;
}

/**
 * Rename listings so their address is their business name in dashes.
 *
 * Every old address is recorded first, so the storefront 301s from it
 * afterwards. If the history table cannot be made, NOTHING is renamed:
 * moving pages while the forwarding is broken is strictly worse than
 * leaving the addresses untidy.
 */
function fix_listing_slugs(bool $dry = false, int $limit = 0): array
{
    $r = ['found' => 0, 'renamed' => 0, 'changes' => [], 'error' => ''];

    $rowsToFix = listings_with_stale_slugs($limit);
    $r['found'] = count($rowsToFix);
    if (!$rowsToFix) return $r;

    if (!$dry && !slug_history_install()) {
        $r['error'] = 'The redirect table could not be created, so nothing was renamed — '
                    . 'moving a page with no forwarding address is worse than an untidy one.';
        return $r;
    }

    foreach ($rowsToFix as $c) {
        $r['changes'][] = $c;
        if ($dry) continue;
        // History BEFORE the rename: if the update fails, a redirect that
        // points at an unchanged page is harmless, where a rename with no
        // redirect is a dead link.
        slug_history_record($c['id'], $c['city_id'], $c['slug'], $c['new_slug']);
        q('UPDATE businesses SET slug = ? WHERE id = ?', [$c['new_slug'], $c['id']]);
        $r['renamed']++;
    }
    return $r;
}

/** Unique slug for a new/renamed business within its city. */
function unique_business_slug(string $name, int $cityId, int $excludeId = 0): string
{
    $base = slugify($name) ?: 'business';
    $slug = $base;
    $n = 2;
    while (row('SELECT id FROM businesses WHERE city_id = ? AND slug = ? AND id != ?', [$cityId, $slug, $excludeId])) {
        $slug = $base . '-' . $n++;
    }
    return $slug;
}

/** Increment a daily analytics counter (view / click / call). */
function track_event(int $businessId, string $event): void
{
    if (!in_array($event, ['view', 'click', 'call'], true)) return;
    q('INSERT INTO listing_events (business_id, event, day, count) VALUES (?, ?, CURDATE(), 1)
       ON DUPLICATE KEY UPDATE count = count + 1', [$businessId, $event]);
}

/**
 * Lifetime totals per event for one listing: ['view' => n, 'click' => n, 'call' => n].
 *
 * listing_events stores a row per business/event/day, so this is a rollup of
 * every day the listing has existed. Missing events read as 0 rather than being
 * absent, so callers never have to guard the key.
 */
function listing_event_totals(int $businessId): array
{
    $totals = ['view' => 0, 'click' => 0, 'call' => 0];
    foreach (rows('SELECT event, SUM(count) AS n FROM listing_events
                   WHERE business_id = ? GROUP BY event', [$businessId]) as $r) {
        if (isset($totals[$r['event']])) $totals[$r['event']] = (int)$r['n'];
    }
    return $totals;
}

/** Recompute a business's cached rating after a review change. */
function refresh_rating(int $businessId): void
{
    q('UPDATE businesses b SET
         b.review_count = (SELECT COUNT(*) FROM reviews WHERE business_id = b.id AND status = "live"),
         b.rating = COALESCE((SELECT ROUND(AVG(rating),1) FROM reviews WHERE business_id = b.id AND status = "live"), 0)
       WHERE b.id = ?', [$businessId]);
}

/** Keep cities.listing_count fresh (called on status changes). */
function refresh_city_count(int $cityId): void
{
    q('UPDATE cities SET listing_count =
         (SELECT COUNT(*) FROM businesses WHERE city_id = ? AND status = "live")
       WHERE id = ?', [$cityId, $cityId]);
}

// ---------------------------------------------------------------------------
// Listing form handling. Shared by the member area (/members/listings) and the
// staff control panel (/superadmin/listings), so both write the same fields
// through the same validation.
// ---------------------------------------------------------------------------

/** Find-or-create the city for a submitted location. Returns city id or null. */
// ---------------------------------------------------------------------------
// Opening hours.
//
// Stored as JSON on businesses.hours: one entry per day, always seven, always
// in this order. Times are 24-hour "HH:MM" because that is what <input
// type="time"> gives back and what Schema.org's opens/closes want — the
// storefront turns them into something readable at the point of display, which
// is the only place the format is a matter of taste.
//
// A closed day is kept rather than dropped. "Closed on Sunday" is information a
// visitor came for, and a missing Sunday only tells them nobody filled it in.
// ---------------------------------------------------------------------------

function hours_days(): array
{
    return ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
}

/**
 * Read stored hours into a predictable seven-day array.
 *
 * Returns [] when nothing usable is stored, so callers can test it as a
 * boolean. Anything malformed — a hand-edited row, an older shape — is treated
 * as absent rather than half-rendered.
 */
function hours_parse(?string $json): array
{
    $raw = json_decode((string)$json, true);
    if (!is_array($raw)) return [];

    $byDay = [];
    foreach ($raw as $entry) {
        if (!is_array($entry)) continue;
        $day = (string)($entry['d'] ?? '');
        if (!in_array($day, hours_days(), true)) continue;
        $byDay[$day] = $entry;
    }
    if (!$byDay) return [];

    $out = [];
    $any = false;
    foreach (hours_days() as $day) {
        $e    = $byDay[$day] ?? [];
        $open = !empty($e['open']);
        $from = hours_clean((string)($e['from'] ?? ''));
        $to   = hours_clean((string)($e['to'] ?? ''));
        // Open with no times is not a statement anybody can act on, so it is
        // recorded as closed rather than published as an empty promise.
        if ($open && ($from === '' || $to === '')) $open = false;
        if ($open) $any = true;
        $out[] = ['d' => $day, 'open' => $open, 'from' => $from, 'to' => $to];
    }
    // Seven closed days is what an untouched form posts. Nobody means it.
    return $any ? $out : [];
}

/** "HH:MM" or '' — anything else is not a time this will publish. */
function hours_clean(string $t): string
{
    $t = trim($t);
    return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t) ? $t : '';
}

/** Read the seven day rows off a posted form. Returns JSON, or null. */
function hours_from_post(): ?string
{
    $out = [];
    foreach (hours_days() as $day) {
        $key  = strtolower($day);
        $out[] = [
            'd'    => $day,
            'open' => !empty($_POST['hours_open'][$key]),
            'from' => hours_clean((string)($_POST['hours_from'][$key] ?? '')),
            'to'   => hours_clean((string)($_POST['hours_to'][$key] ?? '')),
        ];
    }
    $parsed = hours_parse(json_encode($out));
    return $parsed ? json_encode($parsed, JSON_UNESCAPED_SLASHES) : null;
}

/** "9:00 am – 5:30 pm", for a person reading the storefront. */
function hours_label(array $day): string
{
    if (empty($day['open'])) return 'Closed';
    // Open all day is worth saying in words rather than as 00:00 – 23:59.
    if ($day['from'] === '00:00' && in_array($day['to'], ['23:59', '00:00'], true)) return 'Open 24 hours';
    return hours_time($day['from']) . ' – ' . hours_time($day['to']);
}

function hours_time(string $hhmm): string
{
    [$h, $m] = array_pad(explode(':', $hhmm), 2, '00');
    $h  = (int)$h;
    $ap = $h < 12 ? 'am' : 'pm';
    $h12 = $h % 12 === 0 ? 12 : $h % 12;
    return $m === '00' ? "$h12$ap" : "$h12:$m$ap";
}

function resolve_city(string $countryCode, string $regionSlug, string $cityName): ?int
{
    $country = row('SELECT * FROM countries WHERE code = ?', [$countryCode]);
    if (!$country || $cityName === '') return null;

    // The state is required in the US and optional everywhere else. That is a
    // fact about the data, not about the URL shape: every US city we hold sits
    // under one of the 51 seeded states, so a listing with no state is an
    // incomplete address rather than a legitimately region-less one. Elsewhere
    // the region tier exists only where it earns its place, so blank is valid.
    $regionId = null;
    if ($regionSlug !== '') {
        $region = region_by_slug($country['code'], $regionSlug);
        // A region belonging to some other country is a mismatched form, not a
        // reason to file the city under the wrong place.
        if (!$region) return null;
        $regionId = (int)$region['id'];
    } elseif ($country['code'] === 'US') {
        return null;
    }
    $slug = slugify($cityName);
    if ($slug === '') return null;

    $existing = $regionId
        ? city_in_region($regionId, $slug)
        // No region given: an existing city of that name in this country is the
        // one meant, wherever it sits. Creating a region-less twin of a city
        // that already has a region would split one place across two URLs.
        : city_by_slug_any($country['code'], $slug);
    if ($existing) return (int)$existing['id'];

    q('INSERT INTO cities (country_code, region_id, name, slug) VALUES (?,?,?,?)',
      [$country['code'], $regionId, mb_substr(trim($cityName), 0, 140), $slug]);
    return (int)db()->lastInsertId();
}

/**
 * Read + validate the listing form. Returns [data, errors].
 *
 * $exceptId is the listing being edited, so its own website does not read as a
 * duplicate of itself. $enforce is false for staff forms — admins curate the
 * blocklist and must be able to edit a listing that trips it.
 */
function listing_form_data(array $user, array $plan, int $exceptId = 0, bool $enforce = true): array
{
    $errors = [];
    $name = mb_substr(post('name'), 0, 180);
    if ($name === '') $errors[] = 'Business name is required.';

    $catId = post('category_id');
    if ($catId === '' || !category_by_id($catId)) $errors[] = 'Please choose a category.';

    $cityId = resolve_city(strtoupper(post('country')), post('region'), post('city'));
    if (!$cityId) $errors[] = strtoupper(post('country')) === 'US'
        ? 'Please choose a valid country, state and city.'
        : 'Please choose a valid country and city, and make sure any state or province you picked belongs to that country.';

    // A length guide, not a guillotine: the description is cut at the end of the
    // sentence that crosses the limit, so what is stored always reads as
    // finished prose. See sentence_cap().
    $maxDesc = $plan['enhanced'] ? 5000 : 300;
    // What the business actually is, as Schema.org names it. Optional — a
    // listing with no type is marked up as a plain LocalBusiness, which is
    // true of all of them. An unrecognised value is dropped rather than
    // stored: it would go straight into @type, and a type search engines
    // cannot resolve is worse than the general one they can.
    $bizType = post('business_type');
    $data = [
        'name'          => $name,
        'category_id'   => $catId,
        // Checked against what the dropdown offered, not against Schema.org:
        // a subcategory with no Schema.org type is a real choice on this form,
        // and schema_type_valid() was quietly discarding it.
        'business_type' => listing_type_selectable($bizType) ? $bizType : null,
        'city_id'       => $cityId,
        'tagline'     => mb_substr(post('tagline'), 0, 255),
        'description' => sentence_cap(post('description'), $maxDesc),
        // Toutify's where Toutify owns it. The field is read-only in the
        // form, but a read-only input still posts, so the lock has to be
        // here — in the one place both the create and the edit paths go
        // through — or it is decoration a curl request walks straight past.
        'website'     => toutify_owns_website($user)
                             ? clean_url((string)$user['website'])
                             : clean_url(post('website')),
        'address'     => mb_substr(post('address'), 0, 255),
        'founded'     => (int)post('founded') ?: null,
    ];
    // Everything below is a paid feature. The keys are left out entirely rather
    // than set to null, so callers can tell "the form did not offer this" from
    // "the member cleared it" and leave existing values alone on a downgrade.
    if ($plan['enhanced']) {
        $data['phone']     = mb_substr(post('phone'), 0, 40);
        $data['email']     = filter_var(post('email'), FILTER_VALIDATE_EMAIL) ?: null;
        $data['video_url'] = clean_url(post('video_url'));
        // Postcodes vary too much between countries to validate beyond a length
        // and a character set — "SW1A 1AA", "83702" and "75008" are all correct
        // and none of them looks like the others.
        $data['postcode']  = mb_substr(preg_replace('/[^A-Za-z0-9 \-]/', '', post('postcode')), 0, 20) ?: null;
        // Hours are written only when the form rendered the rows, so a form
        // without them cannot wipe a week somebody typed in.
        if (isset($_POST['hours_open']) || isset($_POST['hours_from'])) {
            $data['hours'] = hours_from_post();
        }
    }

    // The long-form Profile section, paid tiers only. Like the review links it
    // is written only when the form rendered the field, so a form without it
    // cannot wipe 1,500 words.
    if (!empty($plan['profile']) && array_key_exists('profile', $_POST)) {
        $data['profile'] = profile_cap(post('profile')) ?: null;
    }

    // Social and review links belong to every tier — the setup wizard collects
    // them from everyone. They are only written when the form actually rendered
    // the fields, though: writing them unconditionally would let a form that
    // omits them silently wipe what the wizard collected.
    $posted_any = function (array $keys, string $prefix): bool {
        foreach ($keys as $k) {
            if (array_key_exists($prefix . $k, $_POST)) return true;
        }
        return false;
    };
    $collect = function (array $keys, string $prefix): ?string {
        $out = [];
        foreach ($keys as $k) {
            $v = clean_url(post($prefix . $k));
            if ($v) $out[$k] = mb_substr($v, 0, 255);
        }
        return $out ? json_encode($out) : null;
    };

    // Toutify keeps these for a listing tied to one of its websites, so a
    // posted value is ignored there. The form shows them read-only, but a
    // read-only field is presentation — the decision has to be taken here,
    // where both the create and the edit path pass through, or a crafted
    // POST walks straight past it.
    //
    // $exceptId is the listing being edited; a create has none, and a brand
    // new listing has no Toutify website to be owned by yet.
    $ownedByToutify = false;
    if ($exceptId > 0) {
        $existing = row('SELECT toutify_website_id FROM businesses WHERE id = ?', [$exceptId]);
        $ownedByToutify = $existing && toutify_owns_links($existing);
    }

    if (!$ownedByToutify) {
        $netKeys = array_keys(social_nets());
        if ($posted_any($netKeys, 'social_')) {
            $data['social'] = $collect($netKeys, 'social_');
        }
        $reviewKeys = array_keys(wizard_reviews());
        if ($posted_any($reviewKeys, 'review_')) {
            $data['review_links'] = $collect($reviewKeys, 'review_');
        }
    }

    if ($enforce) {
        if (is_blocked_domain($data['website'])) {
            $errors[] = 'That website cannot be listed on this directory. If you believe this is a mistake, contact us.';
        } elseif ($dupe = listing_with_domain($data['website'], $exceptId)) {
            // Naming the existing listing turns a dead end into a claim, which
            // is what an owner whose business is already listed actually needs.
            $errors[] = domain_taken_message($dupe, (string)normalize_domain($data['website']));
        }
        if (is_blocked_email($data['email'] ?? null)) {
            $errors[] = 'That contact email cannot be used on this directory.';
        }
    }

    return [$data, $errors];
}

/**
 * Handle logo + gallery uploads and removals for a saved listing.
 *
 * Images are a paid feature — a free plan gets neither a logo nor a gallery, so
 * there is nothing here to do and an upload posted by hand is ignored.
 */
function handle_listing_images(int $bizId, array $plan, array &$errors): void
{
    if (!$plan['enhanced']) return;
    $biz = row('SELECT logo_url FROM businesses WHERE id = ?', [$bizId]);

    // logo
    if (!empty($_POST['remove_logo']) && $biz['logo_url']) {
        delete_upload($biz['logo_url']);
        q('UPDATE businesses SET logo_url = NULL WHERE id = ?', [$bizId]);
    }
    if (!empty($_FILES['logo']['name'])) {
        $url = save_image($_FILES['logo'], $bizId, 'logo', 400, $errors);
        if ($url) {
            delete_upload($biz['logo_url']);
            q('UPDATE businesses SET logo_url = ? WHERE id = ?', [$url, $bizId]);
        }
    }

    // gallery
    foreach ((array)($_POST['remove_gallery'] ?? []) as $gid) {
        $g = row('SELECT * FROM gallery WHERE id = ? AND business_id = ?', [(int)$gid, $bizId]);
        if ($g) { delete_upload($g['url']); q('DELETE FROM gallery WHERE id = ?', [$g['id']]); }
    }
    $have = (int)scalar('SELECT COUNT(*) FROM gallery WHERE business_id = ?', [$bizId]);
    $slots = max(0, 6 - $have);
    $files = array_slice(files_list('gallery'), 0, $slots);
    if (count(files_list('gallery')) > $slots) $errors[] = 'Gallery is limited to 6 photos — extra files were skipped.';
    foreach ($files as $i => $f) {
        $url = save_image($f, $bizId, 'gallery', 1600, $errors);
        if ($url) q('INSERT INTO gallery (business_id, url, sort) VALUES (?,?,?)', [$bizId, $url, $have + $i]);
    }
}

// ---------------------------------------------------------------------------
// MonsterScore — how well a listing is set up to be found, 0 to 100.
//
// Computed from the listing row itself so it is deterministic and explainable:
// a complete profile scores higher than a bare one, verification and real
// reviews count for trust, and a paid tier plus linked socials widen reach.
// Nothing here is random — the same listing always scores the same.
// ---------------------------------------------------------------------------
/**
 * Does this listing take Featured placement?
 *
 * Two ways in: the owner pays for Premium (tier), or staff marked it by hand
 * (featured_manual). They are separate on purpose — the tier is a copy of
 * users.plan and gets rewritten by every plan change, so a manual mark stored
 * there would quietly disappear.
 *
 * Returns false for the manual half until the column exists, so the site runs
 * normally between deploying this code and running the migration.
 */
function featured_manual_ready(): bool
{
    static $ok = null;
    if ($ok === null) $ok = column_exists('businesses', 'featured_manual');
    return $ok;
}

function is_featured_listing(array $b): bool
{
    return ($b['tier'] ?? '') === 'featured' || !empty($b['featured_manual']);
}

/** The SQL half of the same question, for ORDER BY and WHERE. */
function featured_sql(string $alias = 'b'): string
{
    return featured_manual_ready()
        ? "($alias.tier = 'featured' OR $alias.featured_manual = 1)"
        : "($alias.tier = 'featured')";
}

function monster_score(array $b): int
{
    // Completeness — is there enough on the page to rank and to convince? (45)
    $score = 0;
    if (!empty($b['logo_url']))  $score += 7;
    $desc = mb_strlen(trim((string)($b['description'] ?? '')));
    $score += $desc >= 140 ? 12 : ($desc >= 60 ? 7 : ($desc > 0 ? 3 : 0));
    if (!empty($b['tagline']))   $score += 5;
    if (!empty($b['phone']))     $score += 5;
    if (!empty($b['website']))   $score += 6;
    if (!empty($b['email']))     $score += 4;
    if (!empty($b['address']))   $score += 6;

    // Trust — verification and what customers have actually said. (35)
    if (!empty($b['verified']))  $score += 15;
    $reviews = (int)($b['review_count'] ?? 0);
    $score += min(10, $reviews);
    if ($reviews > 0) $score += (int)round((float)($b['rating'] ?? 0) / 5 * 10);

    // Reach — placement and linked channels. (20)
    $tier = $b['tier'] ?? 'free';
    $score += $tier === 'featured' ? 12 : ($tier === 'pro' ? 8 : 0);
    $social = json_decode((string)($b['social'] ?? ''), true);
    if (is_array($social) && array_filter($social)) $score += 8;

    // Toutify — the sister sites this business is actually on. Five each.
    //
    // Read from the STORED column, never from Toutify's API. This function
    // runs once per listing over a pool of sixty to rank one homepage
    // section, and sixty HTTPS calls to another company to draw six cards is
    // not a trade anybody would make. scripts/toutify-sites-refresh keeps
    // the column current.
    //
    // MonsterList itself does not count. Every listing here is on
    // MonsterList, so counting it would hand every row the same five points
    // — a constant, which is the one thing a ranking signal must not be.
    $tfSites = toutify_sites_for($b);
    if ($tfSites) {
        $score += 5 * count(array_diff($tfSites, [TOUTIFY_HERE]));
    }

    // Still out of 100, so every band, badge and comparison on the site goes
    // on meaning what it did. A listing already near the top therefore sees
    // only part of the Toutify bonus — which is the usual behaviour of a
    // bounded score, not a bug in this bit.
    return max(0, min(100, $score));
}

/** Band for colouring a score: strong | good | fair. */
function monster_score_band(int $score): string
{
    return $score >= 75 ? 'strong' : ($score >= 45 ? 'good' : 'fair');
}
