<?php
// ---------------------------------------------------------------------------
// Applying what Toutify tells us about a member and their websites.
//
// These were in app/controllers/toutify.php, reachable only from
// /auth/toutify/*. They are not route handling — they are the rules for
// turning Toutify's view of an account into rows here — and the API needs
// exactly the same rules, so a second caller would otherwise have meant a
// second copy of them.
// ---------------------------------------------------------------------------

/**
 * Copy the member-level claims onto a user row.
 *
 * `updated_at` is a fence, not decoration: events and sign-ins arrive out of
 * order, and without it a retried webhook from ten minutes ago overwrites a
 * change made since. Anything older than what we already applied is dropped.
 */
function toutify_apply_member(array $user, array $c, bool $force = false): void
{
    $seen = (int)($user['toutify_updated_at'] ?? 0);
    $now  = (int)($c['updated_at'] ?? 0);
    if (!$force && $now > 0 && $seen > 0 && $now < $seen) return;

    $sets = [];
    $args = [];
    // claim => [column, the column's own width]. The widths were one
    // ternary — 40 for phone, 180 for everything else — which is wrong at
    // both ends: users.name is VARCHAR(140), so a long name was being
    // offered 180 characters and would fail outright on a strict server,
    // and users.website is VARCHAR(255), so long addresses were being cut
    // to 180 for no reason.
    $map  = [
        'name'          => ['name',          140],
        'email'         => ['email',         190],
        'business_name' => ['business_name', 180],
        'phone_number'  => ['phone',          40],
        // Toutify publishes `website` and has all along — it is in
        // claims_supported — and this map was quietly dropping it. That is
        // why accounts arrived here with no address, and with no address
        // there is nothing to ask Toutify about, so every tool read off.
        'website'       => ['website',       255],
    ];
    foreach ($map as $claim => [$col, $len]) {
        if (!array_key_exists($claim, $c)) continue;        // omitted means "unchanged"
        if (!column_exists('users', $col)) continue;
        $v = trim((string)$c[$claim]);
        if ($col === 'email' && $v === '') continue;         // never blank the login
        if ($col === 'name'  && $v === '') continue;
        $sets[] = "$col = ?";
        $args[] = $v !== '' ? mb_substr($v, 0, $len) : null;
    }
    if (isset($c['account_status'])) {
        $sets[] = 'toutify_status = ?';
        $args[] = mb_substr((string)$c['account_status'], 0, 20);
        // MonsterList has no 'closed'. Suspended is the nearest thing that
        // actually stops a login, which is the part that matters.
        $sets[] = 'status = ?';
        $args[] = $c['account_status'] === 'active' ? 'active' : 'suspended';
    }
    // Tool flags, if the claims ever carry them. null means the claims said
    // nothing, which is the case today — and must leave what is stored alone
    // rather than blanking flags staff have set by hand.
    if (toutify_tools_ready()) {
        $tools = toutify_tools_from_claims($c);
        if ($tools !== null) {
            $sets[] = 'toutify_tools = ?';
            $args[] = json_encode(array_map('intval', $tools));
        }
    }

    if ($now > 0) { $sets[] = 'toutify_updated_at = ?'; $args[] = $now; }
    if (!$sets) return;

    $args[] = (int)$user['id'];
    q('UPDATE users SET ' . implode(', ', $sets) . ' WHERE id = ?', $args);

    // ---- carry a changed address down onto the listings -----------------
    //
    // Updating users.website alone is half a change. The storefront shows
    // the LISTING's address and the live tool lookup is keyed on it, so an
    // account whose address moved at Toutify would go on publishing the old
    // one and asking about the old one. Tested before this existed: the
    // account updated and the listing did not.
    //
    // Only listings that were FOLLOWING the old address, or have none. One
    // pointed somewhere else deliberately is left alone — that is a
    // decision somebody took here, and this is a sync, not a reset.
    $newSite = isset($c['website']) ? trim((string)$c['website']) : '';
    $oldSite = trim((string)($user['website'] ?? ''));
    if ($newSite !== '' && toutify_url_key($newSite) !== toutify_url_key($oldSite)) {
        foreach (rows('SELECT id, website FROM businesses WHERE owner_id = ?', [(int)$user['id']]) as $b) {
            $cur = trim((string)$b['website']);
            if ($cur !== '' && toutify_url_key($cur) !== toutify_url_key($oldSite)) continue;
            q('UPDATE businesses SET website = ? WHERE id = ?',
              [mb_substr($newSite, 0, 255), (int)$b['id']]);
        }
    }
}

/** Toutify's country name or code → the two-letter code MonsterList stores. */
function toutify_country_code(?string $country): string
{
    $c = trim((string)$country);
    if ($c === '') return '';
    if (preg_match('/^[A-Za-z]{2}$/', $c)) return strtoupper($c);
    $r = row('SELECT code FROM countries WHERE LOWER(name) = ?', [strtolower($c)]);
    return $r ? (string)$r['code'] : '';
}

/**
 * A city_id for Toutify's city/state/country strings.
 *
 * MonsterList does not store a city on the listing — it stores city_id, and the
 * state and country hang off that. So the strings have to be turned back into
 * a row. The state is matched on its name or its short code; when it matches
 * nothing the city is filed directly under the country, which is a shape the
 * routing already handles.
 */
function toutify_city_id(?string $city, ?string $state, ?string $country): ?int
{
    $cc = toutify_country_code($country);
    if ($cc === '' || trim((string)$city) === '') return null;

    $regionSlug = '';
    $st = trim((string)$state);
    if ($st !== '') {
        $r = row('SELECT slug FROM regions WHERE country_code = ? AND (LOWER(name) = ? OR LOWER(code) = ?)',
                 [$cc, strtolower($st), strtolower($st)]);
        if ($r) $regionSlug = (string)$r['slug'];
    }
    return resolve_city($cc, $regionSlug, (string)$city);
}

/**
 * Create or update the listing(s) for one Toutify website.
 *
 * Matched first on the website id, then on a URL the member already has — so a
 * listing somebody added here by hand is adopted rather than duplicated. Only
 * if neither matches is a listing created.
 */
function toutify_apply_website(array $user, array $w): void
{
    $wid = trim((string)($w['id'] ?? ''));
    if ($wid === '') return;
    $when = (int)($w['updated_at'] ?? 0);

    $listings = rows('SELECT * FROM businesses WHERE toutify_website_id = ?', [$wid]);
    if (!$listings) {
        $key = toutify_url_key($w['url'] ?? '');
        if ($key !== '') {
            foreach (rows('SELECT * FROM businesses WHERE owner_id = ?', [(int)$user['id']]) as $b) {
                if (toutify_url_key($b['website']) === $key) { $listings[] = $b; break; }
            }
        }
    }

    $url   = trim((string)($w['url'] ?? ''));
    $phone = trim((string)($w['phone_number'] ?? ''));
    $tier  = trim((string)($w['tier'] ?? ''));

    // ---- the listing's name, which must never be a person's -------------
    //
    // Toutify holds two names against a member: Business name ("Top Hat
    // Chauffeurs") and Contact name ("Darko B"). A storefront headed with
    // the contact name reads as a listing for a man rather than a firm,
    // which is what was happening.
    //
    // $fromSite is what this website says it is called, and is normally
    // right — except when it IS the contact name, which happens when a name
    // was copied from the member record somewhere upstream. That case is
    // treated as "no name given" rather than trusted.
    $contact  = trim((string)($user['name'] ?? ''));
    $ownerBiz = trim((string)($user['business_name'] ?? ''));
    $fromSite = trim((string)($w['business_name'] ?? ''));
    $isPerson = fn(string $s): bool => $contact !== '' && strcasecmp($s, $contact) === 0;

    $name = ($fromSite !== '' && !$isPerson($fromSite)) ? $fromSite : '';

    // The Toutify sites this website is on. Null means the payload said
    // nothing — website.removed and website.deleted never carry it — and must
    // leave whatever is stored alone rather than emptying it.
    $sites = toutify_sites_ready() ? toutify_sites_from_website($w) : null;

    // Likewise for the two link sets: null is "this snapshot does not carry
    // them", [] is "it carries them and there are none".
    $social = toutify_links_from_snapshot($w, 'social');
    $revs   = toutify_links_from_snapshot($w, 'reviews');

    if (!$listings) {
        if ($url === '') return;                      // nothing to build a listing from
        $cityId = toutify_city_id($w['city'] ?? null, $w['state'] ?? null, $w['country'] ?? null);
        if ($cityId === null) {
            // A listing with no city cannot have a URL on this site — uq_biz is
            // (city_id, slug) and every public path goes through the city. Park
            // the id on nothing rather than inserting a row that cannot be
            // reached; the next event with an address will create it properly.
            error_log('MonsterList: Toutify website ' . $wid . ' has no usable city, listing not created');
            return;
        }
        // The website's own name, then the member's business name, then the
        // domain. The contact name is nowhere in that list on purpose.
        $title = $name !== '' ? $name : ($ownerBiz !== '' ? $ownerBiz : (display_host($url) ?: 'New listing'));
        $slug  = unique_business_slug($title, $cityId);
        q('INSERT INTO businesses (owner_id, name, slug, city_id, status, website, phone, address, postcode,
                                   toutify_website_id, toutify_tier, toutify_updated_at)
           VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
          [(int)$user['id'], mb_substr($title, 0, 180), $slug, $cityId,
           // Pending, not live: a listing that arrived from another system has
           // not been through this site's moderation, and that is the one
           // promise the directory makes about every page on it.
           'pending',
           mb_substr($url, 0, 255), $phone !== '' ? mb_substr($phone, 0, 40) : null,
           trim((string)($w['street'] ?? '')) !== '' ? mb_substr(trim((string)$w['street']), 0, 255) : null,
           trim((string)($w['zip'] ?? '')) !== '' ? mb_substr(trim((string)$w['zip']), 0, 20) : null,
           $wid, $tier !== '' ? mb_substr($tier, 0, 20) : null, $when ?: null]);
        // Written straight after rather than as a twelfth column in the INSERT
        // above: the column may not exist yet on a site that has deployed the
        // code and not run the SQL, and one conditional UPDATE is cheaper to
        // read than a dynamically built column list.
        $newId = (int)db()->lastInsertId();
        if ($sites !== null) {
            q('UPDATE businesses SET toutify_sites = ? WHERE id = ?',
              [toutify_sites_encode($sites), $newId]);
        }
        // The links too, on a listing this snapshot has just created.
        if ($social !== null) {
            q('UPDATE businesses SET social = ? WHERE id = ?',
              [$social ? json_encode($social) : null, $newId]);
        }
        if ($revs !== null && column_exists('businesses', 'review_links')) {
            q('UPDATE businesses SET review_links = ? WHERE id = ?',
              [$revs ? json_encode($revs) : null, $newId]);
        }
        refresh_city_count($cityId);
        return;
    }

    foreach ($listings as $b) {
        $seen = (int)($b['toutify_updated_at'] ?? 0);
        if ($when > 0 && $seen > 0 && $when < $seen) continue;
        $sets = ['toutify_website_id = ?', 'toutify_removed = 0'];
        $args = [$wid];

        // The name is handled apart from the plain field copies because it
        // has a rule the others do not.
        $current = trim((string)$b['name']);
        $useName = $name;
        if ($useName === '' && $ownerBiz !== '' && $isPerson($current)) {
            // REPAIR, not overwrite. A listing already wearing the member's
            // contact name is wrong however it got that way, and the
            // member's business name is what it should have said. A name
            // that is neither is left alone — the member may have chosen it
            // here deliberately, and Toutify has not offered a better one.
            $useName = $ownerBiz;
        }
        if ($useName !== '' && $useName !== $current) {
            $sets[] = 'name = ?';
            $args[] = mb_substr($useName, 0, 180);
        }

        foreach ([['url', 'website', 255], ['phone_number', 'phone', 40],
                  ['street', 'address', 255], ['zip', 'postcode', 20]] as [$claim, $col, $len]) {
            if (!array_key_exists($claim, $w)) continue;
            $v = trim((string)$w[$claim]);
            if ($v === '' && in_array($col, ['website', 'name'], true)) continue;
            $sets[] = "$col = ?";
            $args[] = $v !== '' ? mb_substr($v, 0, $len) : null;
        }
        if ($tier !== '')   { $sets[] = 'toutify_tier = ?';  $args[] = mb_substr($tier, 0, 20); }
        if ($sites !== null){ $sets[] = 'toutify_sites = ?'; $args[] = toutify_sites_encode($sites); }

        // Social and review links. Toutify keeps them, so what it sends
        // REPLACES what is stored — a name it leaves out is a link the
        // member has cleared there, and a sync that only ever added would
        // make removing one impossible from the place that owns them.
        //
        // null means the snapshot carries no such key at all: an older
        // Toutify that does not send them. That leaves the column alone.
        // Clearing on null would have one old notice wipe every link.
        if ($social !== null) {
            $sets[] = 'social = ?';
            $args[] = $social ? json_encode($social) : null;
        }
        if ($revs !== null && column_exists('businesses', 'review_links')) {
            $sets[] = 'review_links = ?';
            $args[] = $revs ? json_encode($revs) : null;
        }
        if ($when > 0)      { $sets[] = 'toutify_updated_at = ?'; $args[] = $when; }
        $args[] = (int)$b['id'];
        q('UPDATE businesses SET ' . implode(', ', $sets) . ' WHERE id = ?', $args);
    }
}

/** The member row for a set of claims: by sub, then by email, then created. */
function toutify_member_for(array $c): ?array
{
    $sub   = trim((string)($c['sub'] ?? ''));
    $email = strtolower(trim((string)($c['email'] ?? '')));
    if ($sub === '') return null;

    $u = row('SELECT * FROM users WHERE toutify_sub = ?', [$sub]);
    if ($u) return $u;

    if ($email !== '') {
        // Only a member nobody has claimed yet: a row that already carries a
        // different sub belongs to a different Toutify account, and quietly
        // taking it over would hand one person another person's listings.
        $u = row('SELECT * FROM users WHERE LOWER(TRIM(email)) = ? AND toutify_sub IS NULL', [$email]);
        if ($u) {
            q('UPDATE users SET toutify_sub = ? WHERE id = ? AND toutify_sub IS NULL', [$sub, (int)$u['id']]);
            $u['toutify_sub'] = $sub;
            return $u;
        }
    }

    if ($email === '') return null;
    // Created the way sign-up creates one, minus the password: the column is
    // NOT NULL, so it gets a value no password can ever produce rather than an
    // empty string, which password_verify() would still be asked about.
    $name = trim((string)($c['name'] ?? '')) ?: ($email !== '' ? explode('@', $email)[0] : 'Member');
    q('INSERT INTO users (email, password_hash, name, toutify_sub) VALUES (?,?,?,?)',
      [$email, '!toutify-no-local-password', mb_substr($name, 0, 140), $sub]);
    return row('SELECT * FROM users WHERE id = ?', [(int)db()->lastInsertId()]);
}
