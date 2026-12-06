<?php
// ---------------------------------------------------------------------------
// scripts/toutify-links-export — hand MonsterList's existing social and review
// links to Toutify, once, before Toutify becomes the source of record for them.
//
//   php scripts/toutify-links-export.php --all --dry-run
//   php scripts/toutify-links-export.php --all
//   php scripts/toutify-links-export.php --emails=a@x.com [--dry-run]
//
// Run the dry run first and read the counts. Nothing is written on either side
// until you run it without --dry-run.
//
// This is a one-off. From here on the links travel the other way: Toutify sends
// them on website.joined / website.updated and MonsterList stores what it gets.
// So a listing with no links of its own is SKIPPED rather than sent with empty
// lists — sending "no links" would ask Toutify to clear whatever it holds, and
// on a second run this script would undo the very links it imported.
//
// Only listings whose owner is linked (users.toutify_sub) and that have a URL,
// same as scripts/toutify-listings.php: Toutify matches a website on its
// address, so a listing it already holds is updated rather than duplicated.
// ---------------------------------------------------------------------------

if (PHP_SAPI !== 'cli') { http_response_code(404); exit("Not found\n"); }

$ML_WEB_ROOT = dirname(__DIR__);
require $ML_WEB_ROOT . '/app/bootstrap.php';

const TLX_PAGE = 500;

$opts = ['emails' => null, 'all' => false, 'dry-run' => false];
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--all')                { $opts['all'] = true; continue; }
    if ($arg === '--dry-run')            { $opts['dry-run'] = true; continue; }
    if (strpos($arg, '--emails=') === 0) { $opts['emails'] = substr($arg, 9); continue; }
    fwrite(STDERR, "Unknown option: $arg\n"); exit(2);
}
if (!$opts['all'] && $opts['emails'] === null) {
    fwrite(STDERR, "Give --all or --emails=a@x.com,b@y.com. Add --dry-run to change nothing.\n");
    exit(2);
}
$dry = (bool)$opts['dry-run'];

if (toutify_client_secret() === '') { fwrite(STDERR, "No Toutify client secret in app/config.php.\n"); exit(1); }
if (!column_exists('businesses', 'toutify_website_id')) {
    fwrite(STDERR, "The database has no businesses.toutify_website_id yet. Run database/upgrade-hostinger.sql first.\n");
    exit(1);
}
$hasReviewLinks = column_exists('businesses', 'review_links');

// ---------- which listings ----------
$where  = ["u.toutify_sub IS NOT NULL", "b.website IS NOT NULL", "TRIM(b.website) <> ''"];
$params = [];
if ($opts['emails'] !== null) {
    $list = array_values(array_filter(array_map('trim', explode(',', $opts['emails'])), 'strlen'));
    if (!$list) { fwrite(STDERR, "--emails was empty.\n"); exit(2); }
    $where[] = 'LOWER(TRIM(u.email)) IN (' . implode(',', array_fill(0, count($list), '?')) . ')';
    foreach ($list as $e) $params[] = strtolower($e);
}
$sqlWhere = implode(' AND ', $where);
$joins = 'FROM businesses b
          JOIN users u      ON u.id = b.owner_id
          LEFT JOIN cities ci  ON ci.id = b.city_id
          LEFT JOIN regions r  ON r.id = ci.region_id';

$eligible = (int)scalar("SELECT COUNT(*) $joins WHERE $sqlWhere", $params);

// The two reasons a listing is not here at all, said out loud: the gap between
// this and what somebody expects is nearly always one of them.
$noSub = (int)scalar("SELECT COUNT(*) FROM businesses b JOIN users u ON u.id = b.owner_id
                       WHERE u.toutify_sub IS NULL", []);
$noUrl = (int)scalar("SELECT COUNT(*) FROM businesses b JOIN users u ON u.id = b.owner_id
                       WHERE u.toutify_sub IS NOT NULL AND (b.website IS NULL OR TRIM(b.website) = '')", []);

echo ($dry ? "DRY RUN — nothing will be written on either side.\n" : "")
   . "Toutify: " . toutify_issuer() . "  client: " . toutify_client_id() . "\n"
   . "Listings eligible (owner linked, has a URL): $eligible\n"
   . "  not sent, owner not linked yet: $noSub   (run scripts/toutify-link first)\n"
   . "  not sent, no website URL:       $noUrl\n"
   . ($hasReviewLinks ? '' : "  NOTE: businesses.review_links does not exist here, so only social links are sent.\n")
   . "\n";
if ($eligible === 0) exit(0);

$problems = [];
$counts = [
    'with_links' => 0, 'no_links' => 0, 'sent' => 0, 'social_links' => 0, 'review_links' => 0,
    'created' => 0, 'linked' => 0, 'unchanged' => 0, 'updated' => 0, 'error' => 0, 'saved' => 0,
];
$lastId = 0;

while (true) {
    // Keyset paging: this writes to businesses while reading it, and OFFSET over
    // a result set moving underneath you skips rows.
    $cols = 'b.id, b.owner_id, b.website, b.name, b.phone, b.address, b.postcode, b.created_at,
             b.social, ' . ($hasReviewLinks ? 'b.review_links,' : "NULL AS review_links,") . '
             ci.name AS city_name, r.name AS region_name, r.code AS region_code,
             ci.country_code, u.toutify_sub AS owner_sub';
    $page = rows("SELECT $cols $joins WHERE $sqlWhere AND b.id > ?
                  ORDER BY b.id LIMIT " . TLX_PAGE, array_merge($params, [$lastId]));
    if (!$page) break;
    $lastId = (int)end($page)['id'];

    $websites = [];
    foreach ($page as $b) {
        $social = toutify_links_for_export($b, 'social');
        $revs   = toutify_links_for_export($b, 'reviews');
        if (!$social && !$revs) { $counts['no_links']++; continue; }

        $counts['with_links']++;
        $counts['social_links'] += count($social);
        $counts['review_links'] += count($revs);

        // Empty is null, not "": an empty string is a value, and Toutify would
        // read it as "this business has no name" rather than "we do not know".
        $v = fn($x) => ($x !== null && trim((string)$x) !== '') ? trim((string)$x) : null;
        $item = [
            'external_id'   => (string)$b['id'],
            'owner'         => (string)$b['owner_id'],
            'owner_sub'     => (string)$b['owner_sub'],
            'url'           => $v($b['website']),
            'business_name' => $v($b['name']),
            'phone_number'  => $v($b['phone']),
            'street'        => $v($b['address']),
            'city'          => $v($b['city_name']),
            'state'         => $v($b['region_code']) ?? $v($b['region_name']),
            'zip'           => $v($b['postcode']),
            'country'       => $v($b['country_code']),
            'created_at'    => substr((string)$b['created_at'], 0, 10),
        ];
        // Only the set that has something in it. An empty list is an
        // instruction to clear, and that is not what this run is for.
        if ($social) $item['social']  = $social;
        if ($revs)   $item['reviews'] = $revs;
        $websites[] = $item;
    }
    if (!$websites) continue;
    $counts['sent'] += count($websites);

    [$code, $body, $err] = toutify_http('POST', toutify_issuer() . '/api/v1/import/websites',
        ['dry_run' => $dry, 'websites' => $websites], [toutify_basic_header()], 3);

    if ($code !== 200 || !is_array($body)) {
        fwrite(STDERR, "Request failed (HTTP $code) " . ($err ?: (is_string($body) ? substr($body, 0, 300) : '')) . "\n");
        foreach ($websites as $w) $problems[] = [$w['external_id'], $w['url'], 'request_failed', "HTTP $code"];
        $counts['error'] += count($websites);
        continue;
    }

    $byId = [];
    foreach ($websites as $w) $byId[(string)$w['external_id']] = $w;
    foreach (($body['results'] ?? []) as $r) {
        $ext    = (string)($r['external_id'] ?? '');
        $action = (string)($r['action'] ?? 'error');
        $wid    = (string)($r['website_id'] ?? '');
        if (isset($counts[$action])) $counts[$action]++;

        if ($action !== 'error' && $wid !== '') {
            // The id is what makes the links Toutify's from now on: it is what
            // toutify_owns_links() reads, and what the "Edit on Toutify" button
            // points at. Writing it is the switch being thrown for that listing.
            if (!$dry && $ext !== '') {
                q('UPDATE businesses SET toutify_website_id = ? WHERE id = ?', [$wid, (int)$ext]);
                $counts['saved']++;
            }
        } else {
            $problems[] = [$ext, $byId[$ext]['url'] ?? '',
                           $r['error'] ?? 'error', $r['error_description'] ?? ''];
        }
    }
    echo "  sent: {$counts['sent']}  created: {$counts['created']}  linked: {$counts['linked']}"
       . "  updated: {$counts['updated']}  unchanged: {$counts['unchanged']}  errors: {$counts['error']}\n";
}

if ($problems) {
    $csv = $ML_WEB_ROOT . '/toutify-link-problems.csv';
    $fh  = fopen($csv, 'w');
    fputcsv($fh, ['listing_id', 'url', 'error', 'error_description']);
    foreach ($problems as $p) fputcsv($fh, $p);
    fclose($fh);
}

echo "\n" . str_repeat('-', 60) . "\n";
foreach ([
    'with_links'   => 'listings with links to send',
    'no_links'     => 'listings skipped, no links of their own',
    'social_links' => 'social links in the payload',
    'review_links' => 'review links in the payload',
    'sent'         => 'sent',
    'created'      => 'created on Toutify',
    'linked'       => 'linked to an existing website',
    'updated'      => 'updated on Toutify',
    'unchanged'    => 'already as sent',
    'error'        => 'errors',
    'saved'        => 'toutify_website_id written here',
] as $k => $label) {
    printf("  %-40s %d\n", $label, $counts[$k]);
}
if ($problems) {
    echo "\n  Problems written to toutify-link-problems.csv (" . count($problems) . " rows)\n";
    echo "  url_owned_by_another_member is settled by staff on Toutify, not here.\n";
}
if ($dry) echo "\n  DRY RUN — nothing was written. Run again without --dry-run to send.\n";
