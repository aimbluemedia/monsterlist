<?php
// ---------------------------------------------------------------------------
// Social and review links, as Toutify sends them and as MonsterList stores
// them.
//
// Toutify is the source of record for both. A member edits them there; this
// site shows them. Every website snapshot — website.joined, website.updated,
// the "websites" claim and the catch-up from /api/v1/sites/websites — carries
// two objects, "social" and "reviews", holding only the links that are
// filled in, each a full http(s) address.
//
// The two sides already agree on nearly every name, which is why this file is
// mostly one exception rather than a table: MonsterList has always called
// Apple Maps `applemaps` and Toutify calls it `apple_maps`. Without a map
// that single link would silently never arrive, and the kind of bug that
// hides inside nineteen working ones is worth a file of its own.
// ---------------------------------------------------------------------------

/** Toutify's name => MonsterList's, for the names that differ. */
function toutify_link_aliases(): array
{
    return [
        'social'  => [],
        'reviews' => ['apple_maps' => 'applemaps'],
    ];
}

/**
 * Pull one side's links out of a website snapshot, keyed the way this site
 * stores them.
 *
 * Returns NULL when the snapshot has no such key at all — an older Toutify
 * that does not send them — which must leave whatever is stored alone. An
 * EMPTY ARRAY is a different answer: Toutify has them and there are none, so
 * the listing's links are cleared. Flattening those two together would mean
 * one old notice wiping every link on the site.
 *
 * $which is 'social' or 'reviews'.
 */
function toutify_links_from_snapshot(array $w, string $which): ?array
{
    if (!array_key_exists($which, $w) || !is_array($w[$which])) return null;

    $known = $which === 'social' ? array_keys(social_nets()) : array_keys(wizard_reviews());
    $alias = toutify_link_aliases()[$which] ?? [];

    $out = [];
    foreach ($w[$which] as $name => $url) {
        $key = strtolower(trim((string)$name));
        $key = $alias[$key] ?? $key;
        // A name this site has no field for is dropped rather than stored:
        // nothing would ever render it, and it would sit in the column
        // looking like data.
        if (!in_array($key, $known, true)) continue;
        $url = clean_url((string)$url);
        if ($url === '') continue;
        $out[$key] = mb_substr($url, 0, 255);
    }
    return $out;
}

/**
 * The links this site holds for a listing, keyed as TOUTIFY names them.
 *
 * The reverse of the above, for the one-off push that gives Toutify what
 * MonsterList already had.
 */
function toutify_links_for_export(array $b, string $which): array
{
    $stored = wizard_links($which === 'social' ? ($b['social'] ?? null) : ($b['review_links'] ?? null));
    $back   = array_flip(toutify_link_aliases()[$which] ?? []);

    $out = [];
    foreach ($stored as $key => $url) {
        $url = trim((string)$url);
        if ($url === '') continue;
        // Toutify takes full addresses only, and some of these were stored
        // before that was enforced here.
        if (!preg_match('#^https?://#i', $url)) $url = 'https://' . ltrim($url, '/');
        $out[$back[$key] ?? $key] = $url;
    }
    return $out;
}

/**
 * Is this listing's social/review set owned by Toutify?
 *
 * True once the listing is tied to a Toutify website, because that is the
 * thing Toutify keeps them against. A listing with no website id there has
 * nowhere for a member to edit them, so it keeps its own fields.
 */
function toutify_owns_links(array $b): bool
{
    return trim((string)($b['toutify_website_id'] ?? '')) !== '';
}

/** Where a member edits them. '' when the listing has no Toutify website. */
function toutify_website_edit_url(array $b): string
{
    $id = trim((string)($b['toutify_website_id'] ?? ''));
    return $id === '' ? '' : toutify_issuer() . '/members/website.php?id=' . rawurlencode($id);
}
