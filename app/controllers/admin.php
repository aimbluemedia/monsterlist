<?php
// Staff area: /superadmin[/listings|/members|/reviews|/categories|/admins|/settings]
// Roles: admin = moderation + members; superadmin = admins + site settings too.
$site = setting('site_name');
$sub  = $segments[1] ?? 'dashboard';
$meta = ['title' => "Admin — $site", 'robots' => 'noindex'];

/** Listings URL that keeps the active tab, search term and page together. */
function listings_url(string $status, ?string $term = '', int $page = 1, string $tier = 'all'): string
{
    $qs = ['status' => $status];
    if (($term = trim((string)$term)) !== '') $qs['q'] = $term;
    if ($tier !== '' && $tier !== 'all') $qs['tier'] = $tier;
    if ($page > 1) $qs['page'] = $page;
    return '/superadmin/listings?' . http_build_query($qs);
}

/** The tier asked for in the query string, or 'all'. Anything else is ignored. */
function listings_tier_param(?string $raw): string
{
    $tier = (string)($raw ?? 'all');
    return in_array($tier, array_merge(['all'], plan_ladder()), true) ? $tier : 'all';
}

// Dedicated staff entrance — the only /superadmin route that doesn't require auth.
if ($sub === 'login') {
    if (is_admin()) redirect('/superadmin');
    $errors = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        if (login_throttled()) {
            $errors[] = 'Too many failed attempts. Please wait 15 minutes and try again.';
        } else {
            $email = post('email');
            $pass  = (string)($_POST['password'] ?? '');
            $user  = row('SELECT * FROM users WHERE email = ?', [$email]);
            if ($user && $user['status'] === 'active'
                && in_array($user['role'], ['admin', 'superadmin'], true)
                && password_verify($pass, $user['password_hash'])) {
                login_user($user);
                $to = $_SESSION['after_login'] ?? '/superadmin';
                unset($_SESSION['after_login']);
                redirect($to);
            }
            record_failed_login($email);
            // Same message whether the account is wrong, not staff, or bad password.
            $errors[] = 'Invalid admin credentials.';
        }
    }
    $meta = ['title' => "Admin login — $site", 'robots' => 'noindex'];
    view_raw('admin/login', compact('meta', 'errors'));
    exit;
}

$u = require_admin();

if ($sub === 'dashboard') {
    $stats = [
        'pending'  => (int)scalar('SELECT COUNT(*) FROM businesses WHERE status = "pending"'),
        'live'     => (int)scalar('SELECT COUNT(*) FROM businesses WHERE status = "live"'),
        'members'  => (int)scalar('SELECT COUNT(*) FROM users WHERE role = "member"'),
        'paid'     => (int)scalar('SELECT COUNT(*) FROM users WHERE plan != "free" AND role = "member"'),
        'promos'   => (int)scalar('SELECT COUNT(*) FROM promotions WHERE status = "pending"'),
        'reviews'  => (int)scalar('SELECT COUNT(*) FROM reviews WHERE created_at > (NOW() - INTERVAL 7 DAY)'),
        'views7'   => (int)scalar('SELECT COALESCE(SUM(count),0) FROM listing_events WHERE event = "view" AND day > (CURDATE() - INTERVAL 7 DAY)'),
    ];
    $pending = rows(
        'SELECT b.*, u.email AS owner_email, ci.name AS city_name, c.label AS category_label
         FROM businesses b
         LEFT JOIN users u ON u.id = b.owner_id
         LEFT JOIN cities ci ON ci.id = b.city_id
         LEFT JOIN categories c ON c.id = b.category_id
         WHERE b.status = "pending" ORDER BY b.created_at ASC LIMIT 10');
    view_raw('admin/dashboard', compact('meta', 'u', 'stats', 'pending'));

} elseif ($sub === 'listings' && ($segments[2] ?? '') === 'edit') {
    // Staff editing of ANY listing, claimed or not. Unlike the member form this
    // never bumps the listing back into moderation — staff edits are trusted —
    // and status, tier and owner are editable here too.
    $biz = row('SELECT * FROM businesses WHERE id = ?', [(int)($_GET['id'] ?? 0)]);
    if (!$biz) not_found();

    // Read the default first: the old form tested the ?? expression but then
    // returned $_GET['back'], which is null when the parameter is absent —
    // opening this page without &back= threw a TypeError in listings_url().
    $back = (string)($_GET['back'] ?? 'pending');
    if (!in_array($back, ['pending', 'live', 'rejected', 'all'], true)) $back = 'pending';
    // The tier bubble the listing was reached from, carried the same way as the
    // status tab and the search term so that going back returns to the view
    // that was on screen rather than to an unfiltered one.
    $backTier = listings_tier_param($_GET['tier'] ?? null);
    $listQ    = trim((string)($_GET['q'] ?? ''));
    $errors = [];

    // Staff get the full field set regardless of what the owner is paying for.
    $staffPlan = ['enhanced' => true, 'max_listings' => 0, 'label' => 'Staff',
                  'analytics' => true, 'profile' => true, 'concierge' => true];

    $aiNotice = '';

    // "Write it with AI" posts the whole form, so nothing typed is lost, and
    // saves nothing: the researched text goes into the Profile box for a person
    // to read, cut about and then save like any other edit. A draft on screen
    // until somebody presses Save changes — which is why it is a branch of its
    // own rather than a step inside the save.
    $aiRun = $_SERVER['REQUEST_METHOD'] === 'POST' && post('ai_profile') !== '';

    // The bar at the top of this page: the decisions about a listing, and the
    // two things about its owner that used to be buried on the member page.
    // They live here because this is where somebody has actually looked at the
    // listing before deciding anything about it.
    $barAction = $_SERVER['REQUEST_METHOD'] === 'POST' ? post('bar') : '';
    if ($barAction !== '') {
        csrf_check();
        $owner = $biz['owner_id'] ? row('SELECT * FROM users WHERE id = ?', [(int)$biz['owner_id']]) : null;

        if ($barAction === 'approve') {
            q('UPDATE businesses SET status = "live", verified = IF(tier != "free", 1, verified) WHERE id = ?', [$biz['id']]);
            $lifted = listing_unblock($biz);
            notify_listing_decision($biz, true);
            if ($url = business_url_by_id((int)$biz['id'])) indexnow_ping([$url]);
            flash_set('success', '"' . $biz['name'] . '" is now live.'
                . ($lifted ? ' Unblocked ' . implode(', ', $lifted) . '.' : ''));

        } elseif ($barAction === 'reject') {
            q('UPDATE businesses SET status = "rejected" WHERE id = ?', [$biz['id']]);
            $blocked = listing_block($biz, (int)$u['id']);
            notify_listing_decision($biz, false);
            flash_set('success', '"' . $biz['name'] . '" rejected.'
                . ($blocked ? ' Blocked ' . implode(', ', $blocked) . ' — manage at /superadmin/blocked.'
                            : ' Nothing to block: no owner, contact email or website.'));

        } elseif ($barAction === 'verify') {
            q('UPDATE businesses SET verified = 1 - verified WHERE id = ?', [$biz['id']]);
            flash_set('success', $biz['verified'] ? 'Verified badge removed.' : 'Marked as verified.');

        } elseif ($barAction === 'feature') {
            // Its own column, never businesses.tier: the tier is a copy of the
            // owner's plan and the next plan change would wipe a mark written
            // there. See featured_sql() in app/lib/listings.php.
            if (!featured_manual_ready()) {
                flash_set('error', 'The database is missing businesses.featured_manual. '
                    . 'Run database/upgrade-featured-manual.sql, then try again.');
            } else {
                q('UPDATE businesses SET featured_manual = 1 - featured_manual WHERE id = ?', [$biz['id']]);
                flash_set('success', !empty($biz['featured_manual'])
                    ? 'Featured removed — placement goes back to the owner\'s plan.'
                    : 'Featured on. This listing now takes priority placement whatever plan its owner is on.');
            }

        } elseif ($barAction === 'delete') {
            q('DELETE FROM businesses WHERE id = ?', [$biz['id']]);
            if ($biz['city_id']) refresh_city_count((int)$biz['city_id']);
            flash_set('success', '"' . $biz['name'] . '" deleted.');
            redirect(listings_url($back, $listQ, 1, $backTier));   // its page is gone

        } elseif ($barAction === 'plan' && $owner && in_array(post('plan'), ['free','pro','featured'], true)) {
            // Comped, exactly as it was on the member page: a renewal date a
            // month out, this month's cycle opened, and Stripe cannot undo it.
            cycle_set_plan((int)$owner['id'], post('plan'), true);
            flash_set('success', 'Owner moved to ' . plan_public_label(post('plan')) . '.'
                . (post('plan') === 'free' ? ' Any open monthly task is closed.'
                    : ' Renews ' . date('j M Y', strtotime(cycle_add_month(date('Y-m-d')))) . '.'));

        } elseif ($barAction === 'tokens' && $owner) {
            $delta = (int)post('delta');
            if ($delta !== 0) {
                token_adjust((int)$owner['id'], $delta,
                    'Adjusted by ' . $u['name'] . (post('note') !== '' ? ': ' . mb_substr(post('note'), 0, 200) : ''));
                flash_set('success', ($delta > 0 ? '+' : '') . $delta . ' tokens for ' . $owner['email'] . '.');
            }
        }
        if ($biz['city_id']) refresh_city_count((int)$biz['city_id']);
        redirect('/superadmin/listings/edit?id=' . (int)$biz['id']
               . '&back=' . urlencode($back) . '&tier=' . urlencode($backTier)
               . ($listQ !== '' ? '&q=' . urlencode($listQ) : ''));
    }

    if ($aiRun) {
        csrf_check();
        // The button is only drawn on a paid listing, but the request is worth
        // checking rather than trusting: this one costs money to serve.
        $aiTier = tier_for_owner($biz['owner_id'] ? (int)$biz['owner_id'] : null);
    }

    // Nothing researched and nothing charged for. Falling into the save branch
    // would be wrong too — Save changes is not the button that was pressed.
    if ($aiRun && !tier_enhanced($aiTier)) {
        $errors[] = 'Profile is a Pro and Premium section. Move the owner to Pro or Premium with the Plan buttons above, then write one.';

    } elseif ($aiRun) {
        $research = array_merge($biz, [
            'name'          => post('name')          ?: $biz['name'],
            'website'       => post('website')       ?: $biz['website'],
            'tagline'       => post('tagline')       ?: $biz['tagline'],
            'description'   => post('description')   ?: $biz['description'],
            'address'       => post('address')       ?: $biz['address'],
            'founded'       => post('founded')       ?: $biz['founded'],
            'business_type' => post('business_type') ?: $biz['business_type'],
        ]);
        $cat = category_by_id((string)(post('category_id') ?: $biz['category_id']));
        $research['category_label'] = $cat['label'] ?? '';
        // The state and country come off the saved city, so they only belong
        // with the town they were read from. Staff who have typed a different
        // city and not saved it yet get the name alone rather than the old
        // city's state stitched onto the new town.
        $place = $biz['city_id'] ? city_full((int)$biz['city_id']) : null;
        $typedCity = post('city');
        $sameCity  = $place && ($typedCity === '' || strcasecmp($typedCity, (string)$place['name']) === 0);
        $research['city_name']    = $typedCity ?: ($place['name'] ?? '');
        $research['region_name']  = $sameCity ? ($place['region_name']  ?? '') : '';
        $research['country_name'] = $sameCity ? ($place['country_name'] ?? '') : '';

        $aiError = null;
        $profile = ai_write_profile($research, $aiError);
        if ($profile === null) {
            $errors[] = $aiError;
        } else {
            $_POST['profile'] = $profile;   // $v('profile') reads POST on a POST
            $aiNotice = number_format(preg_match_all('/\S+/u', $profile))
                      . ' words, researched just now. Read it before you save — nothing has been saved yet.';
        }

    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        // Staff bypass the blocklist and duplicate check — they curate both.
        [$data, $errors] = listing_form_data($u, $staffPlan, (int)$biz['id'], false);

        $newStatus = in_array(post('status'), ['pending','live','rejected'], true) ? post('status') : $biz['status'];
        $verified  = !empty($_POST['verified']) ? 1 : 0;

        // Reassign owner by email, or clear it to make the listing claimable.
        $ownerEmail = trim((string)post('owner_email'));
        $ownerId    = $biz['owner_id'];
        if ($ownerEmail === '') {
            $ownerId = null;
        } else {
            $owner = row('SELECT id FROM users WHERE email = ?', [$ownerEmail]);
            if ($owner) $ownerId = (int)$owner['id'];
            else $errors[] = 'No account found for "' . $ownerEmail . '". Leave the field empty to make the listing unclaimed.';
        }

        // After the owner, not before it: handing a listing to a Pro member is
        // what makes it a Pro listing, and taking its owner away makes it free.
        $newTier = tier_for_owner($ownerId ? (int)$ownerId : null);

        if (!$errors) {
            $slug = unique_business_slug($data['name'], (int)$data['city_id'], (int)$biz['id']);
            q('UPDATE businesses SET name=?, slug=?, category_id=?, business_type=?, city_id=?, tagline=?, description=?, profile=?, phone=?,
                      website=?, email=?, address=?, postcode=?, hours=?, founded=?, video_url=?, social=?, review_links=?,
                      status=?, tier=?, verified=?, owner_id=?
               WHERE id=?',
              [$data['name'], $slug, $data['category_id'], $data['business_type'], $data['city_id'], $data['tagline'], $data['description'],
               $data['profile'] ?? $biz['profile'],
               // $staffPlan is enhanced, so these are always present — the
               // fallback keeps this honest if that ever changes.
               $data['phone'] ?? $biz['phone'], $data['website'], $data['email'] ?? $biz['email'],
               $data['address'], $data['postcode'] ?? $biz['postcode'], $data['hours'] ?? $biz['hours'],
               $data['founded'],
               $data['video_url'] ?? $biz['video_url'], $data['social'] ?? $biz['social'],
               array_key_exists('review_links', $data) ? $data['review_links'] : $biz['review_links'],
               $newStatus, $newTier, $verified, $ownerId, $biz['id']]);

            $imgErrors = [];
            handle_listing_images((int)$biz['id'], $staffPlan, $imgErrors);
            foreach ($imgErrors as $ie) flash_set('error', $ie);

            if ($biz['city_id']) refresh_city_count((int)$biz['city_id']);
            if ((int)$data['city_id'] !== (int)$biz['city_id']) refresh_city_count((int)$data['city_id']);

            // Tell search engines about a listing that just became publicly visible.
            if ($newStatus === 'live' && $biz['status'] !== 'live') {
                $url = business_url_by_id((int)$biz['id']);
                if ($url) indexnow_ping([$url]);
            }
            flash_set('success', '"' . $data['name'] . '" updated.');
            redirect(listings_url($back, $listQ, 1, $backTier));
        }
    }

    $gallery   = rows('SELECT id, url FROM gallery WHERE business_id = ? ORDER BY sort', [$biz['id']]);
    $countries = all_countries();
    $regionGroups = regions_by_country();
    $cats      = categories_all();
    $cityRow   = $biz['city_id'] ? city_full((int)$biz['city_id']) : null;
    $owner     = $biz['owner_id'] ? row('SELECT * FROM users WHERE id = ?', [$biz['owner_id']]) : null;
    $ownerPlan = $owner ? plan_for($owner) : null;
    // How many listings they actually hold, which is the useful number next to
    // their email — the plan's allowance is already implied by the plan buttons.
    $ownerCount = $owner ? (int)scalar('SELECT COUNT(*) FROM businesses WHERE owner_id = ?', [(int)$owner['id']]) : 0;
    $meta      = ['title' => 'Edit listing — ' . $site, 'robots' => 'noindex'];
    view_raw('admin/listing-edit', compact('meta', 'u', 'biz', 'errors', 'aiNotice', 'countries', 'regionGroups', 'cats', 'gallery', 'cityRow', 'owner', 'ownerPlan', 'ownerCount', 'back', 'backTier', 'listQ'));

} elseif ($sub === 'listings') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $biz = row('SELECT * FROM businesses WHERE id = ?', [(int)post('id')]);
        $action = post('action');
        if ($biz) {
            if ($action === 'approve') {
                q('UPDATE businesses SET status = "live", verified = IF(tier != "free", 1, verified) WHERE id = ?', [$biz['id']]);
                // Approving reverses an earlier rejection, so lift the blocks it
                // put in place — otherwise the owner is live but locked out.
                $lifted = listing_unblock($biz);
                notify_listing_decision($biz, true);
                $url = business_url_by_id((int)$biz['id']);
                if ($url) indexnow_ping([$url]);
                flash_set('success', '"' . $biz['name'] . '" is now live.'
                    . ($lifted ? ' Unblocked ' . implode(', ', $lifted) . '.' : ''));
            } elseif ($action === 'reject') {
                q('UPDATE businesses SET status = "rejected" WHERE id = ?', [$biz['id']]);
                // Rejecting bars the submitter from signing up again and bars
                // the domain from being resubmitted under a different address.
                $blocked = listing_block($biz, (int)$u['id']);
                notify_listing_decision($biz, false);
                flash_set('success', '"' . $biz['name'] . '" rejected.'
                    . ($blocked
                        ? ' Blocked ' . implode(', ', $blocked) . ' — manage at /superadmin/blocked.'
                        : ' Nothing to block: the listing has no owner, contact email or website.'));
            } elseif ($action === 'delete') {
                q('DELETE FROM businesses WHERE id = ?', [$biz['id']]);
                flash_set('success', 'Listing deleted.');
            } elseif ($action === 'verify') {
                q('UPDATE businesses SET verified = 1 - verified WHERE id = ?', [$biz['id']]);
            }
            if ($biz['city_id']) refresh_city_count((int)$biz['city_id']);
        }
        redirect(listings_url(post('back') ?: 'pending', post('q'), 1, listings_tier_param(post('tier'))));
    }
    $status = in_array($_GET['status'] ?? 'pending', ['pending','live','rejected','all'], true) ? ($_GET['status'] ?? 'pending') : 'pending';
    $term   = trim((string)($_GET['q'] ?? ''));
    $tier   = listings_tier_param($_GET['tier'] ?? null);

    $where  = [];
    $params = [];
    if ($status !== 'all') { $where[] = 'b.status = ?'; $params[] = $status; }
    if ($term !== '') {
        // Matches the owner's account email, the listing's own contact email and
        // its website. A pasted URL is reduced to its host first, so both
        // "https://acme.com/about" and "acme.com" find the same listing.
        $needle = preg_replace('#^[a-z][a-z0-9+.-]*://#i', '', $term);
        $needle = explode('/', $needle)[0];
        $needle = preg_replace('#^www\.#i', '', $needle);
        // % and _ are LIKE wildcards; a typed one should match itself.
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $needle) . '%';
        $where[]  = '(u.email LIKE ? OR b.email LIKE ? OR b.website LIKE ?)';
        $params[] = $like; $params[] = $like; $params[] = $like;
    }
    $sqlWhere = $where ? implode(' AND ', $where) : '1=1';

    $page   = page_param();
    $joins  = 'FROM businesses b
               LEFT JOIN users u ON u.id = b.owner_id
               LEFT JOIN cities ci ON ci.id = b.city_id
               LEFT JOIN categories c ON c.id = b.category_id';
    // One grouped count rather than a COUNT per bubble, and deliberately taken
    // BEFORE the tier filter is applied: the numbers describe the view the tabs
    // and the search have already narrowed to, so each bubble says exactly how
    // many rows pressing it will show. A tier with nothing in it still gets a
    // bubble — "Premium 0" is information, and a bubble that vanishes when you
    // filter to it leaves no way back.
    $tierCounts = array_fill_keys(plan_ladder(), 0);
    foreach (rows("SELECT b.tier, COUNT(*) AS n $joins WHERE $sqlWhere GROUP BY b.tier", $params) as $tc) {
        $tierCounts[$tc['tier']] = (int)$tc['n'];
    }
    $tierAll = array_sum($tierCounts);

    if ($tier !== 'all') { $sqlWhere .= ' AND b.tier = ?'; $params[] = $tier; }
    $total = $tier === 'all' ? $tierAll : ($tierCounts[$tier] ?? 0);

    // A page number past the end shows an empty table and no way to tell why.
    // Land on the last page that has something on it instead.
    $page   = min($page, max(1, (int)ceil($total / 30)));
    $offset = ($page - 1) * 30;
    $list  = rows(
        "SELECT b.*, u.email AS owner_email, ci.name AS city_name, c.label AS category_label
         $joins WHERE $sqlWhere ORDER BY b.created_at DESC LIMIT 30 OFFSET $offset", $params);
    view_raw('admin/listings', compact('meta', 'u', 'list', 'status', 'page', 'term', 'total',
        'tier', 'tierCounts', 'tierAll'));

} elseif ($sub === 'intake') {
    // Accounts created by us rather than by somebody filling in the sign-up
    // form: paste in an email, a password and a domain, and press a button to
    // have AI read that domain and build the listing.
    require_superadmin();
    if (!intake_ready()) {
        flash_set('error', 'Member intake needs a database upgrade — run database/upgrade-all.sql, then reload this page.');
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = post('action');

        if ($action === 'add') {
            // One typed-in member, or a pasted block of them. Both go through
            // the same create call, so both validate identically.
            $lines = trim((string)($_POST['bulk'] ?? '')) !== ''
                ? intake_parse_bulk((string)$_POST['bulk'])
                : [['email' => post('email'), 'password' => (string)($_POST['password'] ?? ''), 'domain' => post('domain')]];

            $made = [];
            foreach ($lines as $line) {
                if (isset($line['error'])) { flash_set('error', $line['error']); continue; }
                [$newUser, $errs] = intake_create_member($line['email'], $line['password'], $line['domain']);
                foreach ($errs as $e) flash_set('error', $e);
                if ($newUser) $made[] = $newUser['email'] . '  ' . $newUser['plain_password'];
            }
            if ($made) {
                // The only time these passwords are ever readable. They are
                // hashed in the database and no page can show them again, so
                // this message is the one chance to copy them out.
                flash_set('success', 'Added ' . count($made) . ' member' . (count($made) === 1 ? '' : 's')
                    . '. Copy the passwords now — they cannot be shown again: ' . implode(' · ', $made));
            }
            redirect('/superadmin/intake');
        }

        if ($action === 'adddomain') {
            // Superadmin only, and only onto a member who already exists — this
            // adds a website to an account, it does not create one.
            [$rowId, $err] = intake_add_domain((int)post('member_id'), post('domain'), (int)$u['id']);
            if ($rowId) {
                $who  = row('SELECT email, plan FROM users WHERE id = ?', [(int)post('member_id')]);
                $mPlan = plans()[$who['plan']] ?? plans()['free'];
                $owned = user_listing_count((int)post('member_id'));
                flash_set('success', 'Queued for ' . $who['email'] . '. Build it below.'
                    // Say it now rather than at the moment the build fails: the
                    // limit is on the plan, and staff can lift it or leave it.
                    . (!plan_has_room($mPlan, $owned)
                        ? ' Note: their ' . $mPlan['label'] . ' plan covers '
                          . strtolower(plan_listings_label($mPlan)) . ' and they already have '
                          . $owned . '. Move them to Pro or Premium first.'
                        : ''));
            } else {
                flash_set('error', $err);
            }
            // Back to the same member, so a second and third domain go in
            // without hunting for them again.
            redirect('/superadmin/intake?member=' . (int)post('member_id'));
        }

        if ($action === 'build') {
            $d = intake_domain((int)post('id'));
            if (!$d) {
                flash_set('error', 'No such queued domain.');
            } else {
                [$bizId, $err] = intake_build_listing($d);
                if ($bizId) {
                    flash_set('success', 'Listing built for ' . $d['domain']
                        . ' and left pending — check it before it goes live.');
                    redirect('/superadmin/listings/edit?id=' . $bizId . '&back=pending');
                }
                flash_set('error', 'Could not build ' . $d['domain'] . ': ' . $err);
            }
            redirect('/superadmin/intake');
        }

        if ($action === 'manual') {
            // For a website nothing can read. Makes the empty listing and hands
            // you straight to the editor, which is where the work is anyway —
            // the alternative was a row stuck in the queue for good.
            $d = intake_domain((int)post('id'));
            if (!$d) {
                flash_set('error', 'No such queued domain.');
            } else {
                [$bizId, $err] = intake_create_manual($d);
                if ($bizId) {
                    flash_set('success', 'Empty listing created for ' . $d['domain']
                        . '. Fill it in here — it stays pending until you approve it.');
                    redirect('/superadmin/listings/edit?id=' . $bizId . '&back=pending');
                }
                flash_set('error', 'Could not create a listing for ' . $d['domain'] . ': ' . $err);
            }
            redirect('/superadmin/intake');
        }

        if ($action === 'approve') {
            // The same approval the Listings page performs, offered here so a
            // built listing that needs no correction can be waved through
            // without a detour — and once it is live the row leaves the queue.
            $d   = intake_domain((int)post('id'));
            $biz = $d && $d['business_id'] ? row('SELECT * FROM businesses WHERE id = ?', [(int)$d['business_id']]) : null;
            if (!$biz) {
                flash_set('error', 'Nothing to approve — that domain has no listing yet.');
            } elseif ($biz['status'] === 'live') {
                flash_set('error', '"' . $biz['name'] . '" is already live.');
            } else {
                q('UPDATE businesses SET status = "live", verified = IF(tier != "free", 1, verified) WHERE id = ?', [$biz['id']]);
                $lifted = listing_unblock($biz);
                notify_listing_decision($biz, true);
                if ($biz['city_id']) refresh_city_count((int)$biz['city_id']);
                $url = business_url_by_id((int)$biz['id']);
                if ($url) indexnow_ping([$url]);
                flash_set('success', '"' . $biz['name'] . '" is now live and has left the queue.'
                    . ($lifted ? ' Unblocked ' . implode(', ', $lifted) . '.' : ''));
            }
            redirect('/superadmin/intake');
        }

        if ($action === 'delete') {
            // Drops the queued domain, not the account: a member can own
            // several, and the account belongs to the Members page, where
            // deleting one has the rest of its consequences to think about.
            $d = intake_domain((int)post('id'));
            if ($d && intake_remove_domain((int)$d['id'])) {
                flash_set('success', 'Removed ' . $d['domain'] . ' from the queue.');
            } else {
                flash_set('error', 'That domain already has a listing — edit or reject it instead.');
            }
            redirect('/superadmin/intake');
        }

        if ($action === 'rotate_key') {
            intake_api_key_rotate();
            flash_set('success', 'New API key generated. Anything using the old one stops working now.');
            redirect('/superadmin/intake');
        }
    }

    $queue   = intake_queue();
    $members = intake_members();
    $apiKey  = intake_ready() ? intake_api_key() : '';

    // Picking a member: by id from the dropdown, or by a search that can be an
    // email, a name or any domain they hold. A search matching exactly one
    // member selects them outright — making somebody click their own single
    // result is a step that exists only because the code could not decide.
    $mq      = trim((string)($_GET['mq'] ?? ''));
    $matches = $mq !== '' ? intake_find_members($mq) : [];
    $picked  = null;
    if (($pid = (int)($_GET['member'] ?? 0)) > 0) {
        $picked = row('SELECT * FROM users WHERE id = ? AND role = "member"', [$pid]);
    } elseif (count($matches) === 1) {
        $picked = row('SELECT * FROM users WHERE id = ?', [(int)$matches[0]['id']]);
    }
    $pickedDomains = $picked ? intake_member_domains((int)$picked['id']) : [];
    $pickedPlan    = $picked ? plan_for($picked) : null;
    $meta['title'] = "Member intake — $site";
    view_raw('admin/intake', compact('meta', 'u', 'queue', 'members', 'apiKey',
                                     'mq', 'matches', 'picked', 'pickedDomains', 'pickedPlan'));

} elseif ($sub === 'pro' || $sub === 'premium') {
    // The monthly service queues. "Premium" is the Featured plan wearing the
    // name we use out loud; nothing in the data is called premium.
    require_superadmin();
    $planKey   = $sub === 'premium' ? 'featured' : 'pro';
    $planLabel = $sub === 'premium' ? 'Premium' : 'Pro';

    if (!cycles_ready()) {
        flash_set('error', 'Monthly service queues need a database upgrade — run database/upgrade-all.sql.');
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $task = row('SELECT * FROM member_tasks WHERE id = ?', [(int)post('id')]);
        if (!$task) {
            flash_set('error', 'No such task.');
        } elseif (post('action') === 'save') {
            cycle_save((int)$task['id'], (array)($_POST['items'] ?? []), post('note'));
            $after = row('SELECT done_at FROM member_tasks WHERE id = ?', [(int)$task['id']]);
            flash_set('success', !empty($after['done_at'])
                ? 'Everything ticked — this member is done until next month.'
                : 'Saved.');
        } elseif (post('action') === 'done') {
            cycle_mark((int)$task['id'], true);
            flash_set('success', 'Marked done. They come back on their next renewal date.');
        } elseif (post('action') === 'reopen') {
            cycle_mark((int)$task['id'], false);
            flash_set('success', 'Reopened.');
        }
        redirect('/superadmin/' . $sub);
    }

    // Opening the page is what rolls everybody forward — there is no cron.
    cycle_roll_all($planKey);
    $due    = cycle_due($planKey);
    $roster = cycle_roster($planKey);
    $items  = cycle_items($planKey);
    $meta['title'] = "$planLabel members — $site";
    view_raw('admin/member-tasks', compact('meta', 'u', 'due', 'roster', 'items', 'planKey', 'planLabel'));

} elseif ($sub === 'diagnostics') {
    // The Toutify database change, applied from here rather than from
    // phpMyAdmin. Pasting SQL into the right database with the right tab
    // selected turned out to be the single most reliable way for this
    // integration to look broken, and the site can do it itself.
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'toutify_migrate') {
        csrf_check();
        require_superadmin();
        [$tfDid, $tfErr] = toutify_migrate();
        if ($tfErr) {
            flash_set('error', 'Could not finish: ' . implode('; ', array_slice($tfErr, 0, 3)));
        } elseif (!$tfDid) {
            flash_set('success', 'Nothing to do — the database already has everything Toutify needs.');
        } else {
            flash_set('success', 'Added ' . count($tfDid) . ' item' . (count($tfDid) === 1 ? '' : 's')
                . ': ' . implode(', ', $tfDid) . '.');
        }
        redirect('/superadmin/diagnostics');
    }

    // The backfill, from the browser. It is also a command-line script, which
    // is no use at all on a host reached through git pull and phpMyAdmin — and
    // a one-off job that can only be run a way the owner cannot reach is a
    // feature that never switches on. Same function either way.
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'clear_api_log') {
        csrf_check();
        require_superadmin();
        setting_save('api_unknown_log', '');
        flash_set('success', 'Cleared.');
        redirect('/superadmin/diagnostics');
    }

    // Make every storefront address the business name in dashes, recording
    // the old address so it 301s afterwards.
    if ($_SERVER['REQUEST_METHOD'] === 'POST'
        && in_array(post('action'), ['fix_slugs', 'fix_slugs_dry'], true)) {
        csrf_check();
        require_superadmin();
        $sgDry = post('action') === 'fix_slugs_dry';
        $sg    = fix_listing_slugs($sgDry);

        if ($sg['error'] !== '') {
            flash_set('error', $sg['error']);
        } elseif ($sg['found'] === 0) {
            flash_set('success', 'Nothing to do — every address already matches its business name.');
        } else {
            // Show the actual renames, not just a count: this changes public
            // URLs, and a number alone is not something anybody can check.
            $sgShow = array_slice($sg['changes'], 0, 12);
            $sgList = implode('; ', array_map(fn($c) => $c['slug'] . ' → ' . $c['new_slug'], $sgShow));
            if (count($sg['changes']) > count($sgShow)) $sgList .= '; … and ' . (count($sg['changes']) - count($sgShow)) . ' more';
            flash_set('success', ($sgDry ? 'Would rename ' . $sg['found'] : 'Renamed ' . $sg['renamed'])
                . ' listing' . (($sgDry ? $sg['found'] : $sg['renamed']) === 1 ? '' : 's')
                . ($sgDry ? '' : ' (old addresses now redirect)') . ': ' . $sgList);
        }
        redirect('/superadmin/diagnostics');
    }

    // The by-address refresh: public endpoint, every listing with a website,
    // no credentials. This is the one that makes the MonsterScore bonus true
    // across the directory, so it gets its own button and its own message.
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'toutify_sites_by_url') {
        csrf_check();
        require_superadmin();
        $ts = toutify_sites_refresh_by_url(20);
        if ($ts['error'] !== '') {
            flash_set('error', $ts['error']);
        } else {
            $msg = 'Asked Toutify about ' . $ts['asked'] . ' listing' . ($ts['asked'] === 1 ? '' : 's') . ': '
                 . $ts['updated'] . ' changed, ' . $ts['unchanged'] . ' already right'
                 . ($ts['unreachable'] ? ', ' . $ts['unreachable'] . ' could not be reached (left alone)' : '')
                 . '. ' . ($ts['remaining'] > 0
                     ? $ts['remaining'] . ' still to do — press it again.'
                     : 'That is the whole directory.');
            flash_set($ts['unreachable'] && !$ts['updated'] ? 'error' : 'success', $msg);
        }
        redirect('/superadmin/diagnostics');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST'
        && in_array(post('action'), ['toutify_sites_refresh', 'toutify_sites_dry'], true)) {
        csrf_check();
        require_superadmin();
        $tsDry = post('action') === 'toutify_sites_dry';
        // A page request, not a terminal: stop before the host's own timeout
        // does, and say so, rather than dying mid-page with half the work done
        // and no report of which half.
        $ts = toutify_sites_refresh($tsDry, 1000, 20);

        if ($ts['error'] !== '') {
            flash_set('error', 'Could not fetch from Toutify: ' . $ts['error']);
        } else {
            $msg = ($tsDry ? 'Dry run: ' : '')
                 . $ts['seen'] . ' website' . ($ts['seen'] === 1 ? '' : 's') . ' from Toutify, '
                 . $ts['matched'] . ' matched a listing here, '
                 . $ts['updated'] . ' listing' . ($ts['updated'] === 1 ? '' : 's')
                 . ($tsDry ? ' would be updated' : ' updated') . '.';
            if ($ts['matched'] === 0) {
                $linked = (int)scalar("SELECT COUNT(*) FROM businesses
                                        WHERE toutify_website_id IS NOT NULL AND TRIM(toutify_website_id) <> ''");
                $msg .= $linked === 0
                    ? ' No listing here carries a Toutify website id, so there was nothing to match on.'
                    : " $linked listing(s) here are linked, but Toutify returned none of those ids —"
                      . ' check the client id and secret point at the same Toutify account.';
            }
            if ($ts['unknown'])        $msg .= ' Unknown service keys: ' . implode(', ', $ts['unknown']) . '.';
            if ($ts['stopped'] !== '') $msg .= ' ' . ucfirst($ts['stopped']) . '.';
            flash_set($ts['matched'] === 0 ? 'error' : 'success', $msg);
        }
        redirect('/superadmin/diagnostics');
    }

    // Answers the two questions that follow every upload: is this build live,
    // and has the database caught up with it? Plus a count of what listings
    // actually hold, so "the storefront isn't showing X" can be traced to
    // missing data rather than guessed at from the outside.
    $checks = [];
    $checks[] = [
        'label'  => 'Blocklist table',
        'ok'     => table_exists('blocklist'),
        'fix'    => 'Import database/upgrade-all.sql',
        'detail' => 'Rejected emails and domains. Without it, Reject cannot block a re-signup.',
    ];
    $checks[] = [
        'label'  => 'users.website',
        'ok'     => column_exists('users', 'website'),
        'fix'    => 'Import database/upgrade-all.sql',
        'detail' => 'The domain given at sign-up, used to pre-fill the listing and drive AI fill.',
    ];
    $checks[] = [
        'label'  => 'businesses.review_links',
        'ok'     => column_exists('businesses', 'review_links'),
        'fix'    => 'Import database/upgrade-all.sql',
        'detail' => 'Review-site profiles from the setup wizard. Without it the “Our Reviews” card can never appear, and saving a listing fails.',
    ];

    $checks[] = [
        'label'  => 'token_events + articles',
        'ok'     => table_exists('token_events') && table_exists('articles')
                    && table_exists('promotion_views') && column_exists('users', 'token_balance')
                    && column_exists('businesses', 'profile'),
        'fix'    => 'Import database/upgrade-all.sql',
        'detail' => 'Tokens, the long-form Profile section and the monthly article queue. Without it the member area fails on load.',
    ];

    $checks[] = [
        'label'  => 'intake_domains + users.intake_at',
        'ok'     => intake_ready(),
        'fix'    => 'Import database/upgrade-all.sql',
        'detail' => 'Member intake — accounts and domains added by staff or through the API, and the queue their listings are built from.',
    ];

    // The region tier, and the unique key that makes a city URL mean one place.
    // The key is held back by the upgrade if the table already holds duplicates,
    // so a failure here has to say which ones — "import the SQL again" is not
    // the fix when running it again would change nothing.
    $cityDupes = (int)scalar(
        'SELECT COUNT(*) FROM (SELECT 1 FROM cities GROUP BY country_code, IFNULL(region_id, 0), slug HAVING COUNT(*) > 1) d');
    $cityKey = (int)scalar(
        'SELECT COUNT(*) FROM information_schema.STATISTICS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?', ['cities', 'uq_city_place']) > 0;
    $checks[] = [
        'label'  => 'cities.region_key + uq_city_place',
        'ok'     => $cityKey && $cityDupes === 0,
        'fix'    => $cityDupes > 0
            ? 'Import database/upgrade-all.sql — it merges the identical copies itself, and lists anything left that needs a decision.'
            : 'Import database/upgrade-all.sql',
        'detail' => $cityDupes > 0
            ? "$cityDupes city slug" . ($cityDupes === 1 ? ' is' : 's are') . ' used more than once inside one country, so those URLs resolve to whichever row comes back first. Re-importing seed.sql created these: its "do nothing if it already exists" clause could never match a city with no region, so each import added another copy.'
            : 'States, provinces and regions outside the US, and the key that stops two cities sharing one URL.',
    ];

    // A listing's tier is a copy of its owner's plan. Nothing in the code writes
    // one without the other any more, but a database that predates that could
    // still be carrying rows set by the old Tier dropdown — and a listing on an
    // unpaid Pro wears a paid badge and takes paid placement.
    $tierDrift = (int)scalar(
        "SELECT COUNT(*) FROM businesses b LEFT JOIN users o ON o.id = b.owner_id
          WHERE b.tier <> IF(o.id IS NULL OR o.plan NOT IN ('free','pro','featured'), 'free', o.plan)");
    $checks[] = [
        'label'  => 'listing tiers match owner plans',
        'ok'     => $tierDrift === 0,
        'fix'    => 'Import database/upgrade-all.sql — it puts them back in step.',
        'detail' => $tierDrift > 0
            ? "$tierDrift listing" . ($tierDrift === 1 ? ' is' : 's are') . ' on a tier its owner is not paying for, so it carries a paid badge and paid placement it has not been sold.'
            : 'Every listing is on the tier its owner\'s plan gives it.',
    ];

    $schemaOk = true;
    foreach ($checks as $c) { if (!$c['ok']) $schemaOk = false; }

    // ---- Stripe ----
    // Payments fail in ways nobody reports: a member reaches the card form,
    // something is wrong, and they close the tab. Every part of the setup is
    // checked here instead, and the two price ids are checked against Stripe
    // itself — a syntactically fine id for a price that does not exist, or a
    // product id pasted where a price id goes, looks perfect in Settings and
    // breaks only at the moment someone tries to pay.
    $stripe = [
        'mode'    => stripe_mode(),
        'webhook' => stripe_config('webhook_secret') !== '',
        'url'     => site_url('/stripe/webhook'),
        'prices'  => [],
    ];
    foreach (['pro' => 'stripe_price_pro', 'featured' => 'stripe_price_featured'] as $planKey => $settingKey) {
        $id   = setting($settingKey);
        $info = $id !== '' ? stripe_price_info($id) : null;
        $stripe['prices'][$planKey] = [
            'id'        => $id,
            'label'     => $info ? stripe_price_label($info) : '',
            'ok'        => $info !== null,
            'recurring' => $info !== null && !empty($info['recurring']),
            'live'      => $info !== null && !empty($info['livemode']),
            'active'    => $info === null || !empty($info['active']),
        ];
    }
    // A live-mode price under a test key (or the reverse) is the mistake that
    // survives every other check: both halves are real, they just are not from
    // the same Stripe.
    $stripe['mismatch'] = false;
    foreach ($stripe['prices'] as $p) {
        if ($p['ok'] && $stripe['mode'] !== '' && $p['live'] !== ($stripe['mode'] === 'live')) $stripe['mismatch'] = true;
    }
    $stripe['ready'] = stripe_configured() && $stripe['webhook'] && !$stripe['mismatch']
                    && $stripe['prices']['pro']['ok'] && $stripe['prices']['featured']['ok'];

    // What listings actually hold. A zero here explains an absent card far
    // faster than reading the storefront template does.
    $stats = ['live' => (int)scalar("SELECT COUNT(*) FROM businesses WHERE status = 'live'")];
    $stats['social'] = (int)scalar("SELECT COUNT(*) FROM businesses WHERE social IS NOT NULL AND social NOT IN ('', '[]', '{}')");
    $stats['reviews'] = column_exists('businesses', 'review_links')
        ? (int)scalar("SELECT COUNT(*) FROM businesses WHERE review_links IS NOT NULL AND review_links NOT IN ('', '[]', '{}')")
        : null;
    $stats['logos']    = (int)scalar("SELECT COUNT(*) FROM businesses WHERE logo_url IS NOT NULL AND logo_url != ''");
    $stats['services'] = (int)scalar('SELECT COUNT(DISTINCT business_id) FROM services');

    // Listing inspector. "The storefront isn't showing X" has two very
    // different causes — nothing is stored, or something is stored and a rule
    // hides it — and they look identical from the public page. This says which,
    // per card, for one listing, with the stored value in view.
    $probe   = trim((string)($_GET['listing'] ?? ''));
    $found   = null;
    $matches = [];
    $cards   = [];
    if ($probe !== '') {
        // "#12" or a bare number is an exact id. Otherwise every match is
        // listed rather than one silently chosen — demo data alone has four
        // listings called "Granite Works", and inspecting the wrong one while
        // believing it is the right one is the exact mistake this page exists
        // to prevent.
        $byId = ltrim($probe, '#');
        if (ctype_digit($byId)) {
            $found = row('SELECT * FROM businesses WHERE id = ?', [(int)$byId]);
        } else {
            $like    = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $probe) . '%';
            $matches = rows('SELECT * FROM businesses WHERE name LIKE ? OR website LIKE ? OR slug LIKE ?
                             ORDER BY id LIMIT 25', [$like, $like, $like]);
            if (count($matches) === 1) { $found = $matches[0]; $matches = []; }
        }
    }
    if ($found) {
        $enh      = tier_enhanced($found['tier']);
        $paid     = 'the tier is ' . $found['tier'] . ' — phone, email, logo, photos and video are paid features';
        $socialJs = json_decode((string)$found['social'], true);
        $socialJs = is_array($socialJs) ? array_filter($socialJs) : [];
        $revJs    = column_exists('businesses', 'review_links')
            ? array_filter(wizard_links($found['review_links'] ?? null)) : [];
        $svc      = (int)scalar('SELECT COUNT(*) FROM services WHERE business_id = ?', [$found['id']]);
        $pics     = (int)scalar('SELECT COUNT(*) FROM gallery WHERE business_id = ?', [$found['id']]);
        $revs     = (int)scalar("SELECT COUNT(*) FROM reviews WHERE business_id = ? AND status = 'live'", [$found['id']]);

        $card = function (string $name, bool $shown, string $why, string $value = '') use (&$cards) {
            $cards[] = ['name' => $name, 'shown' => $shown, 'why' => $why, 'value' => $value];
        };
        $card('Social Media', (bool)$socialJs,
            $socialJs ? count($socialJs) . ' link(s) stored' : 'nothing stored in the social column',
            (string)$found['social']);
        $card('Our Reviews', (bool)$revJs,
            !column_exists('businesses', 'review_links') ? 'the review_links column does not exist — import upgrade-v6.sql'
                : ($revJs ? count($revJs) . ' link(s) stored' : 'nothing stored in the review_links column'),
            (string)($found['review_links'] ?? ''));
        $card('Services', $svc > 0, $svc > 0 ? "$svc service(s) stored" : 'no services stored');
        $card('Reviews', $revs > 0, $revs > 0 ? "$revs live review(s)" : 'no live reviews — the card is left out');
        $card('Logo', $enh && $found['logo_url'], !$found['logo_url'] ? 'no logo uploaded' : ($enh ? 'uploaded' : $paid), (string)$found['logo_url']);
        $card('Contact · phone', $enh && $found['phone'], !$found['phone'] ? 'no phone stored' : ($enh ? 'stored' : $paid), (string)$found['phone']);
        $card('Contact · email', $enh && $found['email'], !$found['email'] ? 'no public email stored' : ($enh ? 'stored' : $paid), (string)$found['email']);
        $card('Photos', $enh && $pics > 0, $pics === 0 ? 'no photos uploaded' : ($enh ? "$pics photo(s)" : $paid));
        $card('Video', $enh && $found['video_url'], !$found['video_url'] ? 'no video URL stored' : ($enh ? 'stored' : $paid), (string)$found['video_url']);
    }

    $meta = ['title' => "Diagnostics — $site", 'robots' => 'noindex'];
    view_raw('admin/diagnostics', compact('meta', 'u', 'checks', 'schemaOk', 'stats', 'probe', 'found', 'matches', 'cards', 'stripe'));

} elseif ($sub === 'blocked') {
    // Emails barred from signing up and domains barred from being listed.
    // Rejecting a listing fills this automatically; this page is the undo.
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        if (post('action') === 'remove') {
            blocklist_remove((int)post('id'));
            flash_set('success', 'Unblocked.');
        } else {
            $kind = post('kind') === 'domain' ? 'domain' : 'email';
            if (blocklist_add($kind, post('value'), post('reason') ?: 'Added by staff', (int)$u['id'])) {
                flash_set('success', 'Blocked ' . post('value') . '.');
            } else {
                flash_set('error', $kind === 'email'
                    ? 'That is not a valid email address.'
                    : 'That is not a valid domain — enter something like acme.com.');
            }
        }
        redirect('/superadmin/blocked');
    }
    $list = blocklist_all();
    $meta = ['title' => "Blocked — $site", 'robots' => 'noindex'];
    view_raw('admin/blocked', compact('meta', 'u', 'list'));

} elseif ($sub === 'promotions') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $promo  = row('SELECT * FROM promotions WHERE id = ?', [(int)post('id')]);
        $action = post('action');
        if ($promo) {
            if ($action === 'approve') {
                q('UPDATE promotions SET status = "live" WHERE id = ?', [$promo['id']]);
                flash_set('success', '"' . $promo['title'] . '" is live in the feed.');
            } elseif ($action === 'reject') {
                q('UPDATE promotions SET status = "rejected" WHERE id = ?', [$promo['id']]);
                flash_set('success', 'Promotion rejected.');
            } elseif ($action === 'delete') {
                q('DELETE FROM promotions WHERE id = ?', [$promo['id']]);
                flash_set('success', 'Promotion deleted.');
            }
        }
        redirect('/superadmin/promotions' . (post('back') ? '?status=' . post('back') : ''));
    }
    $status = in_array($_GET['status'] ?? 'pending', ['pending','live','rejected','all'], true) ? ($_GET['status'] ?? 'pending') : 'pending';
    $where  = $status === 'all' ? '1=1' : 'p.status = ' . db()->quote($status);
    $page   = page_param();
    $offset = ($page - 1) * 30;
    $list = rows(
        "SELECT p.*, b.name AS business_name, u.email AS owner_email
         FROM promotions p
         JOIN businesses b ON b.id = p.business_id
         JOIN users u ON u.id = p.user_id
         WHERE $where ORDER BY p.created_at DESC LIMIT 30 OFFSET $offset");
    view_raw('admin/promotions', compact('meta', 'u', 'list', 'status', 'page'));

} elseif ($sub === 'members' && ($segments[2] ?? '') === 'edit') {
    // One member, everything about them, and every listing they own. The list
    // page used to carry a plan dropdown per row; the plan belongs here with
    // the rest of the account, where changing it is a deliberate act rather
    // than a stray click while scrolling a table.
    $m = row('SELECT * FROM users WHERE id = ?', [(int)($_GET['id'] ?? 0)]);
    if (!$m) not_found();
    if ($m['role'] !== 'member' && !is_superadmin()) not_found();

    $listings = rows(
        'SELECT b.*, ci.name AS city_name, ci.slug AS city_slug, ci.country_code, r.slug AS region_slug,
                c.label AS category_label
           FROM businesses b
           LEFT JOIN cities ci ON ci.id = b.city_id
           LEFT JOIN regions r ON r.id = ci.region_id
           LEFT JOIN categories c ON c.id = b.category_id
          WHERE b.owner_id = ? ORDER BY b.created_at DESC', [(int)$m['id']]);

    // Domains. The member's own, from wherever they came, with what Toutify
    // says about each. Adding one is how staff give an account an address
    // before it has a listing — which is also the only way the tool states
    // below can be looked up for such a member.
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(post('action'), ['add_domain', 'drop_domain'], true)) {
        csrf_check();
        require_superadmin();
        if (post('action') === 'add_domain') {
            [$newId, $why] = intake_add_domain((int)$m['id'], (string)post('domain'), (int)$u['id']);
            flash_set($newId ? 'success' : 'error',
                      $newId ? 'Added ' . normalize_domain((string)post('domain')) . '.' : $why);
        } else {
            // Called once. Calling it again to pick the message would be
            // asking a question whose answer the first call already changed.
            $gone = intake_remove_domain((int)post('domain_id'));
            flash_set($gone ? 'success' : 'error',
                      $gone ? 'Removed.' : 'That one could not be removed — it already has a listing.');
        }
        redirect('/superadmin/members/edit?id=' . (int)$m['id']);
    }

    $mDomains = member_domains($m);
    // One live lookup per domain, each cached five minutes. A member has one
    // or two, so this is one or two calls, not a page full of them.
    foreach ($mDomains as $i => $d) {
        $mDomains[$i]['cards'] = toutify_site_cards_for($d['url']);
    }
    // Which intake rows can be removed again: staff added them and nothing
    // has been built from them yet. intake_member_domains() returns a LIST
    // (it array_values() its own map on the way out), so it is keyed by host
    // here rather than indexed into — which silently found nothing.
    $mQueued = [];
    if (function_exists('intake_member_domains')) {
        foreach (intake_member_domains((int)$m['id']) as $mq) {
            $mQueued[mb_strtolower((string)$mq['domain'])] = $mq;
        }
    }

    $mPlan   = plan_for($m);
    $history = cycles_ready()
        ? rows('SELECT * FROM member_tasks WHERE user_id = ? ORDER BY month DESC LIMIT 12', [(int)$m['id']])
        : [];
    $meta['title'] = $m['email'] . " — $site";
    view_raw('admin/member-edit',
        compact('meta', 'u', 'm', 'listings', 'mPlan', 'history', 'mDomains', 'mQueued'));

} elseif ($sub === 'member-tool') {
    // Flip one Toutify tool flag for one member. Its own tiny branch rather
    // than a field on the member form: it is a thing staff do on its own, and
    // it will stop being a thing at all once Toutify reports these itself.
    csrf_check();
    $mtId  = (int)post('id');
    $mtKey = (string)post('tool');
    if (!toutify_tools_ready()) {
        flash_set('error', 'The database is missing users.toutify_tools. Run database/upgrade-toutify-tools.sql.');
    } elseif ($mtId && in_array($mtKey, toutify_tool_keys(), true)) {
        $mtU = row('SELECT * FROM users WHERE id = ?', [$mtId]);
        if ($mtU) {
            $was = toutify_tools_for($mtU)[$mtKey];
            toutify_tool_set($mtId, $mtKey, !$was);
            // The product's own name, not ucfirst() of its key — that gave
            // "Contentvendor", which is not what the product is called.
            $mtName = $mtKey;
            foreach (toutify_products() as $mtP) if ($mtP['key'] === $mtKey) $mtName = $mtP['name'];
            flash_set('success', $mtName . ($was ? ' switched off.' : ' switched on.'));
        }
    }
    redirect('/superadmin/members/edit?id=' . $mtId);

} elseif ($sub === 'members') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $target = row('SELECT * FROM users WHERE id = ?', [(int)post('id')]);
        $action = post('action');
        // Admins cannot act on other admins/superadmins; only superadmin can.
        if ($target && ($target['role'] === 'member' || is_superadmin()) && (int)$target['id'] !== (int)$u['id']) {
            if ($action === 'suspend') {
                q('UPDATE users SET status = IF(status = "active", "suspended", "active") WHERE id = ?', [$target['id']]);
                flash_set('success', 'Member status toggled.');
            } elseif ($action === 'setplan' && in_array(post('plan'), ['free','pro','featured'], true)) {
                // Set by hand, so it is a comp: it gets a renewal date a month
                // out, opens its first service cycle today, and Stripe is not
                // allowed to take it away again.
                cycle_set_plan((int)$target['id'], post('plan'), true);
                flash_set('success', 'Plan set to ' . post('plan') . '.'
                    . (post('plan') === 'free'
                        ? ' Any open monthly task has been closed.'
                        : ' Renews ' . date('j M Y', strtotime(cycle_add_month(date('Y-m-d'))))
                          . ', and they are on this month\'s queue now.'));
            } elseif ($action === 'tokens') {
                $delta = (int)post('delta');
                if ($delta !== 0) {
                    token_adjust((int)$target['id'], $delta,
                        'Adjusted by ' . $u['name'] . (post('note') !== '' ? ': ' . mb_substr(post('note'), 0, 200) : ''));
                    flash_set('success', ($delta > 0 ? '+' : '') . $delta . ' tokens for ' . $target['email'] . '.');
                }
            } elseif ($action === 'delete') {
                q('DELETE FROM users WHERE id = ?', [$target['id']]);
                flash_set('success', 'Account deleted. Their listings remain, unclaimed.');
            }
        }
        // Back to wherever the button was: the member page for everything
        // except deleting the member, whose page no longer exists.
        $back = (int)post('back_to') === 1 && $action !== 'delete'
            ? '/superadmin/members/edit?id=' . (int)post('id')
            : '/superadmin/members';
        redirect($back);
    }
    $qstr = trim((string)($_GET['q'] ?? ''));
    $page = page_param();
    // One WHERE, used by the count and by the page of rows, so the two can
    // never disagree about how many members there are.
    $mWhere  = "u.role = 'member'";
    $mParams = [];
    if ($qstr !== '') {
        $like    = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $qstr) . '%';
        $mWhere .= ' AND (u.email LIKE ? OR u.name LIKE ?)';
        $mParams = [$like, $like];
    }
    $total  = (int)scalar("SELECT COUNT(*) FROM users u WHERE $mWhere", $mParams);
    $page   = min($page, max(1, (int)ceil($total / 30)));
    $offset = ($page - 1) * 30;
    $list   = rows("SELECT u.*, (SELECT COUNT(*) FROM businesses WHERE owner_id = u.id) AS listing_count
                      FROM users u WHERE $mWhere
                      ORDER BY u.created_at DESC LIMIT 30 OFFSET $offset", $mParams);
    $domains = member_domains_bulk(array_column($list, 'id'));
    view_raw('admin/members', compact('meta', 'u', 'list', 'qstr', 'page', 'domains', 'total'));

} elseif ($sub === 'reviews') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $rev = row('SELECT * FROM reviews WHERE id = ?', [(int)post('id')]);
        if ($rev) {
            if (post('action') === 'toggle') {
                q('UPDATE reviews SET status = IF(status = "live", "hidden", "live") WHERE id = ?', [$rev['id']]);
            } elseif (post('action') === 'delete') {
                q('DELETE FROM reviews WHERE id = ?', [$rev['id']]);
            }
            refresh_rating((int)$rev['business_id']);
            flash_set('success', 'Review updated.');
        }
        redirect('/superadmin/reviews');
    }
    $page = page_param();
    $offset = ($page - 1) * 30;
    $list = rows(
        "SELECT r.*, b.name AS business_name
         FROM reviews r JOIN businesses b ON b.id = r.business_id
         ORDER BY r.created_at DESC LIMIT 30 OFFSET $offset");
    view_raw('admin/reviews', compact('meta', 'u', 'list', 'page'));

} elseif ($sub === 'categories') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = post('action');
        if ($action === 'add') {
            $id = slugify(post('id') ?: post('label'));
            $label = mb_substr(post('label'), 0, 120);
            if ($id !== '' && $label !== '' && !category_by_id($id)) {
                q('INSERT INTO categories (id, label, icon) VALUES (?,?,?)', [$id, $label, mb_substr(post('icon'), 0, 16)]);
                flash_set('success', 'Category added.');
            } else {
                flash_set('error', 'Invalid or duplicate category.');
            }
        } elseif ($action === 'edit') {
            // The id is left alone on purpose. It is what businesses.category_id
            // holds and what every category URL is built from, so renaming it
            // would orphan the listings and break the links at once. The label
            // is the part anybody reads, and that is editable.
            $cat = category_by_id((string)post('id'));
            $label = mb_substr(post('label'), 0, 120);
            if (!$cat) {
                flash_set('error', 'No such category.');
            } elseif ($label === '') {
                flash_set('error', 'A category needs a label.');
            } else {
                // The type is checked against the catalogue rather than trusted:
                // it reaches @type on every listing under this category.
                $catType = (string)post('cat_schema_type');
                if ($catType !== '' && !schema_type_valid($catType)) $catType = (string)$cat['schema_type'];
                if (category_schema_ready()) {
                    q('UPDATE categories SET label = ?, icon = ?, schema_type = ? WHERE id = ?',
                      [$label, mb_substr(post('icon'), 0, 16), $catType, $cat['id']]);
                } else {
                    q('UPDATE categories SET label = ?, icon = ? WHERE id = ?',
                      [$label, mb_substr(post('icon'), 0, 16), $cat['id']]);
                }
                flash_set('success', 'Saved "' . $label . '".');
            }
        } elseif ($action === 'delete') {
            $inUse = (int)scalar('SELECT COUNT(*) FROM businesses WHERE category_id = ?', [post('id')]);
            $subs  = category_types_ready()
                ? (int)scalar('SELECT COUNT(*) FROM category_types WHERE category_id = ?', [post('id')]) : 0;
            if ($inUse > 0) {
                flash_set('error', "Can't delete — $inUse listing(s) use this category.");
            } else {
                // Its subcategories go with it. They are meaningless on their
                // own — a trade under no category is not browsable — and the
                // listing count above has already proved nothing points here.
                if ($subs) q('DELETE FROM category_types WHERE category_id = ?', [post('id')]);
                q('DELETE FROM categories WHERE id = ?', [post('id')]);
                flash_set('success', 'Category deleted.' . ($subs ? " Its $subs subcategory(ies) went with it." : ''));
            }

        } elseif ($action === 'type_save') {
            $note = null;
            [$id, $err] = category_type_save((int)post('type_id'), (string)post('category_id'),
                                             (string)post('schema_type'), (string)post('label'),
                                             (int)post('sort'), $note);
            // Say when the name chose the type, because it is the one thing on
            // this form that changed without being typed.
            flash_set($id ? 'success' : 'error',
                      $id ? 'Saved "' . post('label') . '".' . ($note ? ' ' . $note : '') : $err);

        } elseif ($action === 'type_delete') {
            [$done, $err] = category_type_delete((int)post('type_id'));
            flash_set($done ? 'success' : 'error', $done ? 'Subcategory removed.' : $err);

        } elseif ($action === 'type_seed') {
            $n = category_types_seed();
            flash_set($n ? 'success' : 'error', $n
                ? 'Planted ' . $n . ' subcategories from the built-in list.'
                : 'Nothing to plant — they are already there, or the table is missing.');
        }
        redirect('/superadmin/categories' . (post('open') !== '' ? '#cat-' . post('open') : ''));
    }

    // First visit after the upgrade SQL: the table is there and empty, so fill
    // it from the list that used to be compiled in. Doing it here rather than
    // in the SQL keeps one copy of those hundred and eight rows, in PHP, where
    // it is also the fallback for a site that has not upgraded yet.
    if (category_types_ready() && !(int)scalar('SELECT COUNT(*) FROM category_types')) category_types_seed();
    // Categories that have never been given a type get the sensible one for
    // their shelf. Only fills blanks, so a "None" chosen here stays chosen.
    if (category_schema_ready()) category_schema_seed();

    $list = rows('SELECT c.*, (SELECT COUNT(*) FROM businesses WHERE category_id = c.id) AS in_use FROM categories c ORDER BY c.label');
    $subs = category_types_grouped();
    $editing = (string)($_GET['edit'] ?? '');
    $editType = (int)($_GET['type'] ?? 0);
    view_raw('admin/categories', compact('meta', 'u', 'list', 'subs', 'editing', 'editType'));

} elseif ($sub === 'admins') {
    require_superadmin();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = post('action');
        if ($action === 'add') {
            $email = filter_var(post('email'), FILTER_VALIDATE_EMAIL);
            $name  = mb_substr(post('name'), 0, 140);
            $pass  = (string)($_POST['password'] ?? '');
            if ($email && $name !== '' && strlen($pass) >= 8 && !row('SELECT id FROM users WHERE email = ?', [$email])) {
                q('INSERT INTO users (email, password_hash, name, role) VALUES (?,?,?,"admin")',
                  [$email, password_hash($pass, PASSWORD_DEFAULT), $name]);
                flash_set('success', 'Admin account created.');
            } else {
                flash_set('error', 'Check the fields — email must be unused, password 8+ characters.');
            }
        } elseif ($action === 'edit') {
            $t = row('SELECT * FROM users WHERE id = ? AND role IN ("admin","superadmin")', [(int)post('id')]);
            $email = filter_var(post('email'), FILTER_VALIDATE_EMAIL);
            $name  = mb_substr(post('name'), 0, 140);
            $role  = post('role') === 'superadmin' ? 'superadmin' : 'admin';
            $pass  = (string)($_POST['password'] ?? '');
            $taken = $email ? row('SELECT id FROM users WHERE email = ? AND id <> ?', [$email, $t['id'] ?? 0]) : null;

            if (!$t) {
                flash_set('error', 'Staff account not found.');
            } elseif (!$email || $name === '') {
                flash_set('error', 'Name and a valid email are both required.');
            } elseif ($taken) {
                flash_set('error', 'That email is already used by another account.');
            } elseif ($pass !== '' && strlen($pass) < 8) {
                flash_set('error', 'New password must be at least 8 characters.');
            } elseif ($t['role'] === 'superadmin' && $role !== 'superadmin' && last_superadmin((int)$t['id'])) {
                flash_set('error', "Can't change the role of the only superadmin.");
            } else {
                q('UPDATE users SET name = ?, email = ?, role = ? WHERE id = ?', [$name, $email, $role, $t['id']]);
                if ($pass !== '') {
                    q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $t['id']]);
                }
                $note = $pass !== '' ? ' Password changed.' : '';
                flash_set('success', 'Account updated.' . $note);
            }
        } elseif ($action === 'demote') {
            $t = row('SELECT * FROM users WHERE id = ? AND role IN ("admin","superadmin")', [(int)post('id')]);
            if (!$t) {
                flash_set('error', 'Staff account not found.');
            } elseif ((int)$t['id'] === (int)$u['id']) {
                flash_set('error', "You can't demote your own account.");
            } elseif (last_superadmin((int)$t['id'])) {
                flash_set('error', "Can't demote the only superadmin.");
            } else {
                q('UPDATE users SET role = "member" WHERE id = ?', [$t['id']]);
                flash_set('success', 'Account demoted to member.');
            }
        } elseif ($action === 'delete') {
            $t = row('SELECT * FROM users WHERE id = ? AND role IN ("admin","superadmin")', [(int)post('id')]);
            if (!$t) {
                flash_set('error', 'Staff account not found.');
            } elseif ((int)$t['id'] === (int)$u['id']) {
                flash_set('error', "You can't delete your own account.");
            } elseif (last_superadmin((int)$t['id'])) {
                flash_set('error', "Can't delete the only superadmin.");
            } else {
                q('UPDATE users SET role = "member", status = "suspended" WHERE id = ?', [$t['id']]);
                flash_set('success', 'Staff access revoked and the account suspended.');
            }
        }
        redirect('/superadmin/admins');
    }
    $list = rows('SELECT * FROM users WHERE role IN ("admin","superadmin") ORDER BY role DESC, created_at');
    $editId = (int)($_GET['edit'] ?? 0);
    $edit   = $editId ? row('SELECT * FROM users WHERE id = ? AND role IN ("admin","superadmin")', [$editId]) : null;
    view_raw('admin/admins', compact('meta', 'u', 'list', 'edit'));

} elseif ($sub === 'articles') {
    // The Featured tier's monthly articles: what members have briefed, and
    // where we are with writing and posting each one.
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $a = row('SELECT * FROM articles WHERE id = ?', [(int)post('id')]);
        if ($a) {
            $status = in_array(post('status'), ['requested','writing','published'], true) ? post('status') : $a['status'];
            q('UPDATE articles SET status = ?, url = ?, staff_note = ? WHERE id = ?',
              [$status, clean_url(post('url')), mb_substr(post('staff_note'), 0, 500) ?: null, $a['id']]);
            flash_set('success', 'Article updated.');
        }
        redirect('/superadmin/articles');
    }
    $list = !articles_ready() ? [] : rows("SELECT a.*, u.email AS owner_email, u.name AS owner_name, b.name AS business_name
                  FROM articles a
                  JOIN users u ON u.id = a.user_id
                  LEFT JOIN businesses b ON b.id = a.business_id
                  ORDER BY FIELD(a.status,'requested','writing','published'), a.month DESC, a.id DESC
                  LIMIT 100");
    $meta = ['title' => "Articles — $site", 'robots' => 'noindex'];
    view_raw('admin/articles', compact('meta', 'u', 'list'));

} elseif ($sub === 'settings') {
    require_superadmin();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        // The API key is handled below, not in this loop: an empty box on this
        // page means "keep what is saved", and running it through here would
        // let any save of any other setting blank it.
        foreach (['site_name','site_tagline','site_byline','price_pro_monthly','price_featured_monthly','stripe_price_pro','stripe_price_featured','fetch_user_agent',
                  'tokens_cost_promo',
                  'tokens_grant_free','tokens_grant_pro','tokens_grant_featured',
                  'tokens_earn_free','tokens_earn_pro','tokens_earn_featured',
                  'tokens_daily_free','tokens_daily_pro','tokens_daily_featured',
                  'promos_max_free','promos_max_pro','promos_max_featured',
                  'feed_boost_pro','feed_boost_featured'] as $k) {
            if (isset($_POST[$k])) setting_save($k, trim((string)$_POST[$k]));
        }

        // A checkbox posts nothing when it is off, so it cannot go through the
        // loop above — that only saves keys that arrived.
        setting_save('google_analytics_skip_staff', empty($_POST['google_analytics_skip_staff']) ? '0' : '1');

        // ---- the Anthropic key: blank keeps, a tick removes ----------------
        //
        // The field on the form is always empty, so the only way a key is
        // written here is somebody deliberately typing one. Removing it takes
        // the checkbox, so neither a stray save nor a browser filling in a
        // password field can take the feature down.
        $aiMsg = '';
        if (!empty($_POST['anthropic_api_key_remove'])) {
            setting_save('anthropic_api_key', '');
            $aiMsg = ' The AI key was removed.';
        } elseif (isset($_POST['anthropic_api_key']) && trim((string)$_POST['anthropic_api_key']) !== '') {
            // Trimmed, because a key pasted from a web page arrives with a
            // trailing newline more often than not, and a newline in an HTTP
            // header is what "invalid x-api-key" looks like from the outside.
            setting_save('anthropic_api_key', trim((string)$_POST['anthropic_api_key']));
            $bad   = ai_key_shape();
            $aiMsg = $bad === '' ? ' The AI key was saved.' : ' The AI key was saved, but ' . lcfirst($bad);
        }

        // "Test this key now" — the button lives on the settings form, so the
        // save above has already stored anything just pasted. One token, so
        // the answer costs nothing worth counting.
        if (!empty($_POST['ai_test'])) {
            $fail   = ai_key_test();
            $aiMsg .= $fail === ''
                ? ' AI key test: the API accepted the key.'
                : ' AI key test FAILED — ' . $fail;
        }

        // The Measurement ID is checked rather than stored as typed. A wrong id
        // fails silently: the page loads Google's script, Google accepts the
        // request, and nothing ever appears in the reports — so the mistake
        // surfaces weeks later as "analytics is broken" with nothing to go on.
        $gaMsg = '';
        if (isset($_POST['google_analytics_id'])) {
            $gaRaw   = trim((string)$_POST['google_analytics_id']);
            $gaClean = ga_normalise_id($gaRaw);
            if ($gaRaw === '' || $gaClean !== '') {
                setting_save('google_analytics_id', $gaClean);
                $gaMsg = $gaRaw === '' ? ' Google Analytics is off.' : ' Google Analytics is on for ' . $gaClean . '.';
            } else {
                // Everything else on the form is saved; only this field is held
                // back, so the box goes back to whatever was working before
                // rather than keeping a value that would collect nothing. The
                // message says what to paste instead.
                flash_set('error', 'Measurement ID not saved — kept the previous one. ' . ga_id_problem($gaRaw));
            }
        }
        // A failed key test is not a failed save: say both, and say the bad
        // news loudly, because "Settings saved" over a dead key is how this
        // went unnoticed until a member hit it.
        if (strpos($aiMsg, 'FAILED') !== false || strpos($aiMsg, 'but ') !== false) {
            flash_set('error', 'Settings saved.' . $gaMsg . $aiMsg);
        } else {
            flash_set('success', 'Settings saved.' . $gaMsg . $aiMsg);
        }
        redirect('/superadmin/settings');
    }
    view_raw('admin/settings', compact('meta', 'u'));

} else {
    not_found();
}
