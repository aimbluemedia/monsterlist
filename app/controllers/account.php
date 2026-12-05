<?php
// Member area: /members[/listings|/listings/new|/listings/edit|/listings/delete
//                        |/analytics|/billing|/settings]
$u    = require_login();
$site = setting('site_name');
$plan = plan_for($u);

$sub = $path === '/members' ? 'dashboard' : ($segments[1] ?? 'dashboard');
$act = $segments[2] ?? '';

// ---------- helpers ----------

function own_business(int $id, int $userId): ?array
{
    return row('SELECT * FROM businesses WHERE id = ? AND owner_id = ?', [$id, $userId]);
}

// This month's token allowance, handed out on first sight rather than by a
// scheduled job — shared-hosting cron is the least dependable part of this
// stack, and the ledger's unique key makes repeating the attempt free.
token_grant_monthly($u);
$u['token_balance'] = token_balance((int)$u['id']);

// ---------- routes ----------

$meta = ['title' => "My account — $site", 'robots' => 'noindex'];

if ($sub === 'dashboard') {
    $listings = rows('SELECT b.*, ci.name AS city_name FROM businesses b LEFT JOIN cities ci ON ci.id = b.city_id WHERE b.owner_id = ? ORDER BY b.created_at DESC', [$u['id']]);
    $stats = row(
        'SELECT COALESCE(SUM(CASE WHEN event = "view" THEN count END),0) views,
                COALESCE(SUM(CASE WHEN event = "click" THEN count END),0) clicks
         FROM listing_events le JOIN businesses b ON b.id = le.business_id
         WHERE b.owner_id = ? AND le.day > (CURDATE() - INTERVAL 30 DAY)', [$u['id']]
    );
    view('account/dashboard', compact('meta', 'u', 'plan', 'listings', 'stats'));

} elseif ($sub === 'listings' && $act === '') {
    $listings = rows(
        'SELECT b.*, ci.name AS city_name, ci.slug AS city_slug, ci.country_code, ci.region_id, r.slug AS region_slug,
                c.label AS category_label
         FROM businesses b
         LEFT JOIN cities ci ON ci.id = b.city_id
         LEFT JOIN regions r ON r.id = ci.region_id
         LEFT JOIN categories c ON c.id = b.category_id
         WHERE b.owner_id = ? ORDER BY b.created_at DESC', [$u['id']]);
    view('account/listings', compact('meta', 'u', 'plan', 'listings'));

} elseif ($sub === 'listings' && $act === 'autofill' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // AJAX: fetch the member's website and let Claude pre-fill the listing form.
    header('Content-Type: application/json; charset=UTF-8');
    csrf_check();

    // ---- make sure something JSON-shaped always comes back ---------------
    //
    // The browser does JSON.parse() on whatever arrives and shows "Network
    // error" when that throws, which is the least informative thing it could
    // say and covers two very different failures: nothing arrived, or
    // something arrived that was not JSON. A PHP fatal or a hit on
    // max_execution_time produces the second, and the member is told their
    // network is at fault.
    $aiDone = false;
    register_shutdown_function(function () use (&$aiDone) {
        if ($aiDone) return;
        $e     = error_get_last();
        $fatal = $e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true);
        $timed = $fatal && stripos((string)$e['message'], 'maximum execution time') !== false;

        if ($timed) {
            $why = 'Reading your website took longer than this server allows. '
                 . 'Please fill the form in below.';
        } elseif ($fatal) {
            $why = 'Something went wrong reading your website. Please fill the form in below.';
            error_log('MonsterList: AI autofill died — ' . $e['message']);
        } else {
            $why = 'Reading your website did not finish. Please fill the form in below.';
        }
        if (!headers_sent()) header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['ok' => false, 'error' => $why]);
    });

    // Fetching somebody else's site and asking an AI about it is slow, and a
    // host that cuts scripts off at 30 seconds would kill this one mid-call.
    // Ask for more, then spend only what we actually got: shared hosts are
    // free to ignore set_time_limit(), so the AI timeout is derived from what
    // the limit says afterwards rather than from what was requested.
    @set_time_limit(180);
    $aiLimit  = (int)ini_get('max_execution_time');          // 0 means no limit
    $aiBudget = $aiLimit > 0 ? max(15, $aiLimit - 25) : 120; // 25s for the fetch and the rest

    // simple per-session throttle: 10 autofills per hour
    $_SESSION['ai_fills'] = array_filter($_SESSION['ai_fills'] ?? [], fn($t) => $t > time() - 3600);
    if (count($_SESSION['ai_fills']) >= 10) {
        $aiDone = true;
        echo json_encode(['ok' => false, 'error' => 'AI fill limit reached — try again in a little while.']);
        exit;
    }

    // The field is read-only in the browser, which is presentation, not
    // enforcement. When the account has a registered domain that is the only
    // site we will read, whatever the request body says.
    $url = !empty($u['website']) ? (string)$u['website'] : trim((string)post('url'));
    if ($url === '') { $aiDone = true; echo json_encode(['ok' => false, 'error' => 'Please enter your website address.']); exit; }

    $fields = ai_extract_listing($url, $aiError, $aiBudget);
    if ($fields === null) {
        $aiDone = true;
        echo json_encode(['ok' => false, 'error' => $aiError ?: 'Something went wrong — please fill the form manually.']);
        exit;
    }
    $_SESSION['ai_fills'][] = time();
    // Hold the suggested services for the wizard's next step. They are not form
    // fields, so they would otherwise be thrown away on submit.
    $_SESSION['ai_services'] = $fields['services'] ?? [];
    $aiDone = true;
    echo json_encode(['ok' => true, 'fields' => $fields], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;

} elseif ($sub === 'listings' && $act === 'new') {
    if (!user_can_add_listing($u)) {
        // Only point at the pricing page when a higher plan actually allows
        // more, rather than selling an upgrade that changes nothing.
        $more = plan_more_listings_exist($plan);
        flash_set('error', 'Your ' . $plan['label'] . ' plan covers '
            . strtolower(plan_listings_label($plan))
            . ($more ? '. Pro and Premium carry as many as you like.' : ' — contact us if you run several businesses.'));
        redirect($more ? '/pricing' : '/members/listings');
    }
    $errors = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        [$data, $errors] = listing_form_data($u, $plan);
        if (!$errors) {
            $slug = unique_business_slug($data['name'], (int)$data['city_id']);
            q('INSERT INTO businesses (owner_id, name, slug, category_id, business_type, city_id, tier, status, tagline, description, profile, phone, website, email, address, postcode, hours, founded, video_url, social, review_links)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
              [$u['id'], $data['name'], $slug, $data['category_id'], $data['business_type'], $data['city_id'], $u['plan'], 'pending',
               $data['tagline'], $data['description'], $data['profile'] ?? null,
               $data['phone'] ?? null, $data['website'], $data['email'] ?? null,
               $data['address'], $data['postcode'] ?? null, $data['hours'] ?? null,
               $data['founded'], $data['video_url'] ?? null, $data['social'] ?? null,
               $data['review_links'] ?? null]);
            $bizId = (int)db()->lastInsertId();
            $imgErrors = [];
            handle_listing_images($bizId, $plan, $imgErrors);
            foreach ($imgErrors as $ie) flash_set('error', $ie);
            flash_set('success', 'Listing saved. Three quick steps to finish your profile — skip any of them.');
            redirect(wizard_url('services', $bizId));
        }
    }
    // Prefill the website with the domain given at signup — it is the whole
    // reason we asked for it, and retyping it is friction for no gain. This is
    // NOT $biz: a non-null $biz flips the shared form into edit mode.
    $biz     = null;
    $prefill = !empty($u['website']) ? ['website' => $u['website']] : [];
    $countries = all_countries();
    $regionGroups = regions_by_country();
    $cats      = categories_all();
    view('account/listing-form', compact('meta', 'u', 'plan', 'errors', 'biz', 'prefill', 'countries', 'regionGroups', 'cats'));

} elseif ($sub === 'listings' && $act === 'upgrade') {
    // Upgrading is sold per listing, not per account: this is the listing the
    // member pressed the button on, and it is the one they are thinking about.
    // The plan itself sits on the account and covers everything they own — Pro
    // and Premium carry as many listings as they like — which the page says
    // rather than leaving them to find out.
    $biz = own_business((int)($_GET['id'] ?? 0), (int)$u['id']);
    if (!$biz) not_found();
    $offers  = plans_above((string)$u['plan']);
    $cityRow = $biz['city_id'] ? city_full((int)$biz['city_id']) : null;
    $meta['title'] = 'Upgrade ' . $biz['name'] . " — $site";
    view('account/listing-upgrade', compact('meta', 'u', 'plan', 'biz', 'offers', 'cityRow'));

} elseif ($sub === 'listings' && $act === 'edit') {
    $biz = own_business((int)($_GET['id'] ?? 0), (int)$u['id']);
    if (!$biz) not_found();
    // Stripe sends the member back here rather than to a general billing page,
    // so the listing they paid to upgrade is what they are looking at when they
    // land — and the plan is granted right now from the session id it sends
    // with them, rather than waiting on a webhook that may never have been set
    // up. Re-read everything afterwards: the form about to render decides which
    // fields exist from the plan, and it must be the plan just bought.
    if (isset($_GET['upgraded'])) {
        $bought = stripe_fulfill_session((string)($_GET['session_id'] ?? ''), (int)$u['id']);
        if ($bought !== '') {
            // Straight from the table, not current_user(): that memoises the row
            // it read at the top of this request, which still says "free".
            $u    = row('SELECT * FROM users WHERE id = ?', [(int)$u['id']]) ?? $u;
            $plan = plan_for($u);
            $biz  = own_business((int)$biz['id'], (int)$u['id']) ?? $biz;
            flash_set('success', 'Payment received — thank you! ' . $biz['name']
                . ' is now on the ' . $plan['label'] . ' plan. The new fields are below.');
        } else {
            flash_set('success', 'Payment received — thank you! ' . $biz['name']
                . ' moves onto your new plan within a few seconds of Stripe confirming. '
                . 'Reload this page if the new fields are not here yet.');
        }
    }
    $errors = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        [$data, $errors] = listing_form_data($u, $plan, (int)$biz['id']);
        if (!$errors) {
            $slug = unique_business_slug($data['name'], (int)$data['city_id'], (int)$biz['id']);
            // Edits go back to moderation only if core public fields changed
            $needsReview = $data['name'] !== $biz['name'] || $data['description'] !== (string)$biz['description'];
            q('UPDATE businesses SET name=?, slug=?, category_id=?, business_type=?, city_id=?, tagline=?, description=?, profile=?, phone=?, website=?, email=?, address=?, postcode=?, hours=?, founded=?, video_url=?, social=?, review_links=?, status=?
               WHERE id=? AND owner_id=?',
              [$data['name'], $slug, $data['category_id'], $data['business_type'], $data['city_id'], $data['tagline'], $data['description'],
               $data['profile'] ?? $biz['profile'],
               // Paid-only fields are absent from $data on a free plan — keep
               // whatever is stored rather than blanking it, so an upgrade
               // brings the old phone and email back instead of nothing.
               $data['phone'] ?? $biz['phone'], $data['website'], $data['email'] ?? $biz['email'],
               $data['address'],
               // Paid-only, like phone above: absent from $data on a free
               // plan, so keep what is stored rather than blanking it.
               $data['postcode'] ?? $biz['postcode'], $data['hours'] ?? $biz['hours'],
               $data['founded'],
               $data['video_url'] ?? $biz['video_url'], $data['social'] ?? $biz['social'],
               $data['review_links'] ?? $biz['review_links'],
               $needsReview && $biz['status'] === 'live' ? 'pending' : $biz['status'],
               $biz['id'], $u['id']]);
            $imgErrors = [];
            handle_listing_images((int)$biz['id'], $plan, $imgErrors);
            foreach ($imgErrors as $ie) flash_set('error', $ie);
            refresh_city_count((int)$biz['city_id']);
            if ((int)$data['city_id'] !== (int)$biz['city_id']) refresh_city_count((int)$data['city_id']);
            flash_set('success', 'Listing updated.' . ($needsReview ? ' Changes will be re-reviewed before going live.' : ''));
            redirect('/members/listings');
        }
    }
    $gallery   = rows('SELECT id, url FROM gallery WHERE business_id = ? ORDER BY sort', [$biz['id']]);
    $countries = all_countries();
    $regionGroups = regions_by_country();
    $cats      = categories_all();
    $cityRow   = $biz['city_id'] ? city_full((int)$biz['city_id']) : null;
    view('account/listing-form', compact('meta', 'u', 'plan', 'errors', 'biz', 'countries', 'regionGroups', 'cats', 'gallery', 'cityRow'));

} elseif ($sub === 'listings' && in_array($act, ['services', 'social', 'reviews'], true)) {
    // Setup wizard, run once after a listing is created and reachable again
    // later from "My listings". Every step can be skipped.
    $biz = own_business((int)($_GET['id'] ?? 0), (int)$u['id']);
    if (!$biz) not_found();
    $step = $act;
    $next = wizard_next($step);
    $done = $next === null ? '/members/listings' : wizard_url($next, (int)$biz['id']);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        // Build one message for the whole step. Two flash_set calls on the last
        // step stacked "Saved 2 links." above "Profile complete!", which reads
        // as the page repeating itself.
        $said = '';
        if (post('action') !== 'skip') {
            if ($step === 'services') {
                // Selected bubbles and typed-in boxes are the same list.
                $picked = array_merge((array)($_POST['services'] ?? []), (array)($_POST['custom'] ?? []));
                $n = wizard_save_services((int)$biz['id'], $picked);
                $said = $n ? "Saved $n service" . ($n === 1 ? '' : 's') . '.' : 'No services saved.';
            } else {
                $isSocial = $step === 'social';
                $n = wizard_save_links(
                    (int)$biz['id'],
                    $isSocial ? 'social' : 'review_links',
                    $isSocial ? wizard_socials() : wizard_reviews(),
                    (array)($_POST['links'] ?? [])
                );
                $said = $n
                    ? "Saved $n link" . ($n === 1 ? '' : 's') . '.'
                    : ($isSocial ? 'No social links saved.' : 'No review links saved.');
            }
        }
        if ($next === null) {
            $said = trim($said . ' Profile complete! Your listing appears publicly once approved — usually within 24 hours.');
        }
        if ($said !== '') flash_set('success', $said);
        redirect($done);
    }

    $suggestions = $step === 'services' ? wizard_take_suggestions((int)$biz['id']) : [];
    $existing    = $step === 'services'
        ? array_column(rows('SELECT name FROM services WHERE business_id = ? ORDER BY id', [$biz['id']]), 'name')
        : wizard_links($biz[$step === 'social' ? 'social' : 'review_links'] ?? null);
    $meta = ['title' => ucfirst($step) . " — $site", 'robots' => 'noindex'];
    view('account/wizard-' . $step, compact('meta', 'u', 'plan', 'biz', 'step', 'suggestions', 'existing', 'done'));

} elseif ($sub === 'listings' && $act === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $biz = own_business((int)post('id'), (int)$u['id']);
    if ($biz) {
        q('DELETE FROM businesses WHERE id = ? AND owner_id = ?', [$biz['id'], $u['id']]);
        if ($biz['city_id']) refresh_city_count((int)$biz['city_id']);
        flash_set('success', 'Listing deleted.');
    }
    redirect('/members/listings');

} elseif ($sub === 'promotions') {
    // The promotion engine: submit a link you've already published elsewhere.
    $mine   = rows('SELECT id, name FROM businesses WHERE owner_id = ? ORDER BY name', [$u['id']]);
    $errors = [];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = post('action');

        if ($action === 'delete') {
            $promo = promotion_owned((int)post('id'), (int)$u['id']);
            if ($promo) {
                q('DELETE FROM promotions WHERE id = ? AND user_id = ?', [$promo['id'], $u['id']]);
                flash_set('success', 'Promotion removed.');
            }
            redirect('/members/promotions');
        }

        $bizId = (int)post('business_id');
        $biz   = $bizId ? own_business($bizId, (int)$u['id']) : null;
        $url   = clean_url(post('url'));
        $title = mb_substr(post('title'), 0, 200);
        $blurb = mb_substr(post('blurb'), 0, 400);
        $chan  = post('channel');
        if (!isset(promo_channels()[$chan])) $chan = $url ? promo_guess_channel($url) : 'other';

        if (!$biz)                 $errors[] = 'Choose which of your listings this belongs to.';
        if (!$url)                 $errors[] = 'Enter the full web address of the post, starting with https://';
        if ($title === '')         $errors[] = 'Give it a title so members know what they are opening.';
        if ($biz && $url && !$errors) {
            $dupe = row('SELECT id FROM promotions WHERE user_id = ? AND url = ?', [$u['id'], $url]);
            if ($dupe) $errors[] = 'You have already submitted that link.';
        }

        // The plan's monthly ceiling comes first. Tokens buy a promotion; the
        // plan decides how many you may run — which is the part effort cannot
        // lift, and the reason a paid membership is worth paying for.
        $promoMax  = promos_monthly_max((string)$u['plan']);
        $promoUsed = promos_used_this_month((int)$u['id']);
        if (!$errors && $promoMax > 0 && $promoUsed >= $promoMax) {
            $errors[] = 'Your ' . $plan['label'] . ' plan runs ' . $promoMax
                . ' promotion' . ($promoMax === 1 ? '' : 's') . ' a month and you have used them all. '
                . 'They reset on the 1st — or upgrade to run more.';
        }

        // Running a promotion costs tokens. Charge second: token_spend() checks
        // the balance and deducts in one statement, so two submissions racing
        // each other cannot both spend the same tokens.
        $cost = token_rules((string)$u['plan'])['cost_promo'];
        if (!$errors && $cost > 0 && !token_spend((int)$u['id'], $cost, 'Promotion: ' . $title)) {
            $errors[] = 'That costs ' . $cost . ' tokens and you have ' . token_balance((int)$u['id'])
                . '. Open a few member promotions to earn more, or upgrade for a bigger monthly allowance.';
        }

        if (!$errors) {
            q('INSERT INTO promotions (business_id, user_id, channel, url, title, blurb, status)
               VALUES (?,?,?,?,?,?,"pending")',
              [$biz['id'], $u['id'], $chan, $url, $title, $blurb ?: null]);
            flash_set('success', 'Submitted' . ($cost > 0 ? " for $cost tokens" : '')
                . '. It goes live in the member feed once our team approves it — usually within 24 hours.');
            redirect('/members/promotions');
        }
    }

    $list      = promotions_for_user((int)$u['id']);
    $promoMax  = promos_monthly_max((string)$u['plan']);
    $promoUsed = promos_used_this_month((int)$u['id']);
    $meta = ['title' => "Promotion engine — $site", 'robots' => 'noindex'];
    view('account/promotions', compact('meta', 'u', 'plan', 'errors', 'mine', 'list', 'promoMax', 'promoUsed'));

} elseif ($sub === 'tokens') {
    $rules     = token_rules((string)$u['plan']);
    $history   = token_history((int)$u['id']);
    $promoMax  = promos_monthly_max((string)$u['plan']);
    $promoUsed = promos_used_this_month((int)$u['id']);
    $meta      = ['title' => "Tokens — $site", 'robots' => 'noindex'];
    view('account/tokens', compact('meta', 'u', 'plan', 'rules', 'history', 'promoMax', 'promoUsed'));

} elseif (embed_slot_for_path($path)) {
    // Customer Reviews, Lead Form and Content Studio. One page, three
    // configurations: the same shape of description, Toutify link and
    // snippet field, differing only in which sister site they are about.
    $slot = embed_slot_for_path($path);

    // One listing per account, and the snippet goes on a storefront, so the
    // page is about that listing. Without one there is nothing to put a
    // review block on, and the page says so instead of showing a dead field.
    // The city joins come along because the page links to the storefront,
    // and business_path() is built from them rather than from the id.
    $biz = row(
        'SELECT b.*, ci.slug AS city_slug, ci.country_code, ci.region_id, r.slug AS region_slug
           FROM businesses b
           LEFT JOIN cities ci ON ci.id = b.city_id
           LEFT JOIN regions r ON r.id = ci.region_id
          WHERE b.owner_id = ? ORDER BY b.id LIMIT 1', [(int)$u['id']]);

    // Saving does not need a listing. The snippet is the member's, and it
    // waits on the account until there is a storefront to show it on.
    $saved = '';
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        [$ok, $msg] = embed_save((int)$u['id'], $slot['key'], (string)post('snippet'));
        if ($ok) { flash_set('success', $msg); redirect($slot['path']); }
        $error = $msg;
        $saved = (string)post('snippet');
    }

    // Whether the member has this site switched on at Toutify, from the same
    // live answer the dashboard and the storefront read.
    // By member: the page is reachable before a listing exists, and the
    // member's sign-up or intake domain is what Toutify knows them by.
    $cards  = toutify_site_cards_for_member($u);
    $card   = null;
    foreach ($cards as $c) if ($c['key'] === $slot['service']) { $card = $c; break; }
    $active = $card !== null && $card['active'];

    $current = embeds_for($u)[$slot['key']]['url'] ?? '';
    $meta    = ['title' => $slot['label'] . " — $site", 'robots' => 'noindex'];
    view('account/tool', compact('meta', 'u', 'plan', 'slot', 'biz', 'card', 'active', 'current', 'saved', 'error'));

} elseif ($sub === 'article') {
    // The Featured tier's monthly article: the member briefs it, our team
    // writes it, publishes it and posts it out across the network's channels.
    if (empty($plan['concierge']) || !articles_ready()) {
        view('account/article-upsell', compact('meta', 'u', 'plan'));
    } else {
        $month  = date('Y-m');
        $errors = [];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            csrf_check();
            $topic = mb_substr(post('topic'), 0, 200);
            $brief = mb_substr(post('brief'), 0, 4000);
            $bizId = (int)post('business_id');
            $biz   = $bizId ? own_business($bizId, (int)$u['id']) : null;
            if ($topic === '') $errors[] = 'Give the article a topic — one line is enough.';
            if (!$errors) {
                // One per member per month, enforced by the unique key: a second
                // submission updates the brief rather than queueing another.
                q('INSERT INTO articles (user_id, business_id, month, topic, brief)
                   VALUES (?,?,?,?,?)
                   ON DUPLICATE KEY UPDATE business_id = VALUES(business_id),
                       topic = VALUES(topic), brief = VALUES(brief)',
                  [$u['id'], $biz['id'] ?? null, $month, $topic, $brief ?: null]);
                flash_set('success', 'Brief received. Our team writes it, publishes it, and posts it out across our channels and yours.');
                redirect('/members/article');
            }
        }
        $current = article_for_month((int)$u['id'], $month);
        $past    = rows('SELECT * FROM articles WHERE user_id = ? AND month != ? ORDER BY month DESC LIMIT 12',
                        [$u['id'], $month]);
        $mine    = rows('SELECT id, name FROM businesses WHERE owner_id = ? ORDER BY name', [$u['id']]);
        $meta    = ['title' => "Monthly article — $site", 'robots' => 'noindex'];
        view('account/article', compact('meta', 'u', 'plan', 'errors', 'current', 'past', 'mine', 'month'));
    }

} elseif ($sub === 'analytics') {
    if (!$plan['analytics']) {
        view('account/analytics-upsell', compact('meta', 'u', 'plan'));
    } else {
        $rows30 = rows(
            'SELECT b.id, b.name, le.event, SUM(le.count) total
             FROM businesses b
             LEFT JOIN listing_events le ON le.business_id = b.id AND le.day > (CURDATE() - INTERVAL 30 DAY)
             WHERE b.owner_id = ?
             GROUP BY b.id, b.name, le.event
             ORDER BY b.name', [$u['id']]);
        $byBiz = [];
        foreach ($rows30 as $r) {
            $byBiz[$r['id']]['name'] = $r['name'];
            if ($r['event']) $byBiz[$r['id']][$r['event']] = (int)$r['total'];
        }
        view('account/analytics', compact('meta', 'u', 'plan', 'byBiz'));
    }

} elseif ($sub === 'billing') {
    if (isset($_GET['upgraded'])) {
        // Same as the listing return: settle the payment here rather than hope
        // the webhook already has.
        if (stripe_fulfill_session((string)($_GET['session_id'] ?? ''), (int)$u['id']) !== '') {
            $u    = row('SELECT * FROM users WHERE id = ?', [(int)$u['id']]) ?? $u;
            $plan = plan_for($u);
            flash_set('success', 'Payment received — welcome aboard! You are now on the ' . $plan['label'] . ' plan.');
        } else {
            flash_set('success', 'Payment received — welcome aboard! Your plan updates within a few seconds of Stripe confirming.');
        }
    }
    $subRow = row('SELECT * FROM subscriptions WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$u['id']]);
    view('account/billing', compact('meta', 'u', 'plan', 'subRow'));

} elseif ($sub === 'settings') {
    $errors = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $name = mb_substr(post('name'), 0, 140);
        if ($name !== '') q('UPDATE users SET name = ? WHERE id = ?', [$name, $u['id']]);
        $new = (string)($_POST['new_password'] ?? '');
        if ($new !== '') {
            if (!password_verify((string)($_POST['current_password'] ?? ''), $u['password_hash'])) {
                $errors[] = 'Current password is incorrect.';
            } elseif (strlen($new) < 8) {
                $errors[] = 'New password must be at least 8 characters.';
            } else {
                q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
            }
        }
        if (!$errors) { flash_set('success', 'Settings saved.'); redirect('/members/settings'); }
    }
    view('account/settings', compact('meta', 'u', 'plan', 'errors'));

} else {
    not_found();
}
