<?php
$social   = json_decode((string)$b['social'], true) ?: [];
$enhanced = tier_enhanced($b['tier']);
// Hours are a paid feature, so a free listing has none to show even when the
// column holds a week from a lapsed subscription — the same rule the markup
// follows, because the two have to agree.
$hours    = $enhanced ? hours_parse($b['hours'] ?? null) : [];
?>
<div class="wrap">
  <nav class="crumbs">
    <?php foreach ($crumbs as $i => $cr): ?>
      <?php if ($i): ?><span>›</span><?php endif; ?>
      <?php if ($i < count($crumbs) - 1): ?><a href="<?= e($cr['path']) ?>"><?= e($cr['name']) ?></a>
      <?php else: ?><?= e($cr['name']) ?><?php endif; ?>
    <?php endforeach; ?>
  </nav>

  <section class="store-hero">
    <div class="store-title">
      <span class="avatar" style="width:64px;height:64px;font-size:1.6rem;border-radius:14px;background:var(--accent-soft);color:var(--accent);display:flex;align-items:center;justify-content:center;font-weight:800;overflow:hidden"><?php if ($logo = listing_logo($b)): ?><img src="<?= e($logo) ?>" alt="<?= e($b['name']) ?> logo" style="width:100%;height:100%;object-fit:cover"><?php else: ?><?= e(mb_substr($b['name'], 0, 1)) ?><?php endif; ?></span>
      <div>
        <h1 style="margin:0"><?= e($b['name']) ?>
          <?php if ($b['tier'] === 'featured'): ?><span class="badge badge-featured">Featured</span><?php endif; ?>
          <?php if ($b['tier'] === 'pro'): ?><span class="badge badge-pro">Pro</span><?php endif; ?>
          <?php if ($b['verified']): ?><span class="badge badge-verified">Verified</span><?php endif; ?>
        </h1>
        <div class="mute">
          <?php // The specific type when there is one — "Plumber" says more than
                // "Home & Repair", and it is what the markup on this page claims.
                // The category is still one click away in Quick facts below. ?>
          <?= e(schema_type_label($b['business_type'] ?? null) ?: ($b['category_label'] ?? 'Local business')) ?>
          · <?= e($city['name']) ?><?= $region ? ', ' . e($region['name']) : '' ?>, <?= e($country['name']) ?>
          <?php if ((float)$b['rating'] > 0): ?>
            · <span class="stars">★</span> <?= fmt_rating($b['rating']) ?> (<?= (int)$b['review_count'] ?>)
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php if ($b['tagline']): ?><p class="mute" style="margin-top:10px"><?= e($b['tagline']) ?></p><?php endif; ?>
  </section>

  <?php
  // Same score, same maths and the same yellow bubble as the member cards on
  // the homepage — this is the listing's own copy of it, at full size.
  //
  // It sits first in the source so that on a phone, where the two columns
  // collapse into one, it lands directly above Quick facts. On a wide screen
  // the grid puts it back at the top of the sidebar, above Contact.
  $msScore = monster_score($b);
  ?>
  <div class="two-col store-col section" style="padding-top:0">
    <div class="card card-pad sf-score ms-card ms-<?= e(monster_score_band($msScore)) ?>">
      <h3>MonsterScore</h3>
      <div class="ms-bubble"><b><?= $msScore ?></b><small>out of 100</small></div>
      <p class="ms-note mute">How complete and trusted this listing is — profile detail,
        verification, reviews and linked channels.</p>
    </div>

    <div class="sf-main">
      <div class="card card-pad" style="margin-bottom:14px">
        <h3>Quick facts</h3>
        <div class="info-row"><span class="mute">Business</span><span><?= e($b['name']) ?></span></div>
        <div class="info-row"><span class="mute">Category</span><span><?= e($b['category_label'] ?? 'Local business') ?></span></div>
        <?php if (schema_type_label($b['business_type'] ?? null)): ?>
          <div class="info-row"><span class="mute">Type</span><span><?= e(schema_type_label($b['business_type'])) ?></span></div>
        <?php endif; ?>
        <div class="info-row"><span class="mute">Location</span><span><?= e($city['name']) ?><?= $region ? ', ' . e($region['name']) : '' ?>, <?= e($country['name']) ?></span></div>
        <?php if ((float)$b['rating'] > 0): ?>
          <div class="info-row"><span class="mute">Rating</span><span><?= fmt_rating($b['rating']) ?> out of 5 (<?= (int)$b['review_count'] ?> review<?= (int)$b['review_count'] === 1 ? '' : 's' ?>)</span></div>
        <?php endif; ?>
        <?php if ($b['founded']): ?><div class="info-row"><span class="mute">In business since</span><span><?= (int)$b['founded'] ?></span></div><?php endif; ?>
        <div class="info-row"><span class="mute">Verified</span><span><?= $b['verified'] ? 'Yes — identity confirmed by ' . e(setting('site_name')) : 'Not yet verified' ?></span></div>
        <div class="info-row"><span class="mute">Listed on <?= e(setting('site_name')) ?></span><span><?= e(date('F Y', strtotime($b['created_at']))) ?></span></div>
      </div>

      <?php if ($b['description']): ?>
        <div class="card card-pad" style="margin-bottom:14px">
          <h3>About</h3>
          <p style="white-space:pre-line"><?= e($b['description']) ?></p>
          <?php if ($b['founded']): ?><p class="mute">In business since <?= (int)$b['founded'] ?>.</p><?php endif; ?>
        </div>
      <?php endif; ?>

      <?php if ($services): ?>
        <?php
        // The setup wizard stores a bare name; the pro storefront editor can add
        // a description and price. Show the plain ones as tags and keep the
        // detailed ones as rows, rather than a list of half-empty rows.
        $svcTags = array_filter($services, fn($s) => !$s['description'] && !$s['price']);
        $svcRows = array_filter($services, fn($s) => $s['description'] || $s['price']);
        ?>
        <div class="card card-pad" style="margin-bottom:14px">
          <h3>Services</h3>
          <?php if ($svcTags): ?>
            <div class="svc-tags">
              <?php foreach ($svcTags as $s): ?><span class="svc-tag"><?= e($s['name']) ?></span><?php endforeach; ?>
            </div>
          <?php endif; ?>
          <?php foreach ($svcRows as $s): ?>
            <div class="info-row"><span><strong><?= e($s['name']) ?></strong><?php if ($s['description']): ?> <span class="mute">— <?= e($s['description']) ?></span><?php endif; ?></span><span class="mute"><?= e($s['price']) ?></span></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php
      // What this business has put out, directly under About: its own links in
      // the promotions feed, and the articles written for it.
      //
      // Both cards always render, on every tier, for the same reason the Social
      // and Our Reviews cards below do — the storefront should be the same
      // shape for every listing, and an empty card is a standing invitation to
      // the owner rather than a gap they never see.
      //
      // Promotion titles go through /promotions/go/, not straight out: that is
      // the route that counts the click, and a click from the business's own
      // storefront is as real as one from the feed.
      ?>
      <div class="card card-pad" style="margin-bottom:14px">
        <h3>My Promotions</h3>
        <?php if ($promos): ?>
          <ul class="sf-posts">
            <?php foreach ($promos as $pr): ?>
              <li>
                <div class="sf-post-head">
                  <span class="sf-post-chan"><?= e(promo_channel_label((string)$pr['channel'])) ?></span>
                  <span class="sf-post-when"><?= e(date('M j, Y', strtotime((string)$pr['created_at']))) ?></span>
                </div>
                <a class="sf-post-title" href="/promotions/go/<?= (int)$pr['id'] ?>"
                   target="_blank" rel="noopener nofollow"><?= e($pr['title']) ?> &#8599;</a>
                <?php if ($pr['blurb']): ?><p class="sf-post-blurb mute"><?= e($pr['blurb']) ?></p><?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ul>
          <p class="sf-posts-foot"><a href="/promotions">See the whole feed &rarr;</a></p>
        <?php else: ?>
          <p class="mute" style="margin:0">No promotions running right now.</p>
        <?php endif; ?>
      </div>

      <div class="card card-pad" style="margin-bottom:14px">
        <h3>Articles</h3>
        <?php if ($articles): ?>
          <ul class="sf-posts">
            <?php foreach ($articles as $ar): ?>
              <li>
                <div class="sf-post-head">
                  <span class="sf-post-chan"><?= e(date('F Y', strtotime($ar['month'] . '-01'))) ?></span>
                </div>
                <a class="sf-post-title" href="<?= e($ar['url']) ?>"
                   target="_blank" rel="noopener nofollow"><?= e($ar['topic']) ?> &#8599;</a>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php else: ?>
          <p class="mute" style="margin:0">No articles published yet.</p>
        <?php endif; ?>
      </div>

      <?php // The long-form Profile section — paid tiers only. Free listings
            // have the About paragraph and nothing more.
            if ($enhanced && !empty($b['profile'])): ?>
        <div class="card card-pad" style="margin-bottom:14px">
          <h3>Profile</h3>
          <div class="sf-profile"><?= nl2br(e($b['profile'])) ?></div>
        </div>
      <?php endif; ?>

      <?php
      // Social and review profiles sit under About and Services, in the main
      // column, because they are things to read about the business rather than
      // ways to contact it. Both cards are always rendered, on every tier: the
      // storefront should show the same shape for every listing, and an empty
      // one is a standing invitation to the owner to fill it in rather than a
      // gap they never see.
      $revLinks = array_filter(wizard_links($b['review_links'] ?? null));
        // The claim feature is gone, so the empty state states the fact and
        // stops there rather than offering a route that no longer exists.
        $addPrompt = '';
      ?>
      <div class="card card-pad" style="margin-bottom:14px">
        <h3>Social Media</h3>
        <?php if ($social): ?>
          <?php $netLabels = social_nets();
                foreach ($social as $net => $url): if (!$url) continue; ?>
            <div class="info-row"><span class="mute"><?= e($netLabels[$net] ?? ucfirst($net)) ?></span><a href="<?= e($url) ?>" target="_blank" rel="noopener nofollow" style="color:var(--accent);font-weight:700">Open ↗</a></div>
          <?php endforeach; ?>
        <?php else: ?>
          <p class="mute" style="margin:0">No social profiles linked yet.<?= $addPrompt ?></p>
        <?php endif; ?>
      </div>

      <?php // Links to the business's profiles elsewhere. We point at them; we
            // never copy the reviews themselves, which would misrepresent both sites. ?>
      <div class="card card-pad" style="margin-bottom:14px">
        <h3>Our Reviews</h3>
        <?php if ($revLinks): ?>
          <?php foreach (wizard_reviews() as $key => [$label, $_]): if (empty($revLinks[$key])) continue; ?>
            <div class="info-row"><span class="mute"><?= e($label) ?></span><a href="<?= e($revLinks[$key]) ?>" target="_blank" rel="noopener nofollow" style="color:var(--accent);font-weight:700">Read reviews ↗</a></div>
          <?php endforeach; ?>
        <?php else: ?>
          <p class="mute" style="margin:0">No review profiles linked yet.<?= $addPrompt ?></p>
        <?php endif; ?>
      </div>

      <?php
      // The lead form, directly under the reviews — the order a visitor makes
      // up their mind in. They read what the business does, then what other
      // people say about it, and the moment they are convinced is the moment
      // to put a form in front of them. Further down the page is after they
      // have decided to ring somebody else.
      //
      // It has its own card rather than taking its turn in the embed loop
      // below, and the loop skips it, so it cannot be rendered twice. Like
      // Social Media and Our Reviews above, the card is always here: the
      // storefront keeps one shape, and an owner who has not set one up sees
      // the gap on their own page.
      $sfLead = embed_slot('leadform');
      $sfLeadHtml = embed_render($b, 'leadform');
      ?>
      <div class="card card-pad sf-embed" id="sf-leadform" style="margin-bottom:14px">
        <h3><?= e($sfLead['heading'] ?? 'Request a quote') ?></h3>
        <?php if ($sfLeadHtml !== ''): ?>
          <?= $sfLeadHtml ?>
        <?php else: ?>
          <p class="mute" style="margin:0">No quote form added yet.<?= $addPrompt ?></p>
        <?php endif; ?>
      </div>

      <?php if ($enhanced && $gallery): ?>
        <div class="card card-pad" style="margin-bottom:14px">
          <h3>Photos</h3>
          <div class="gallery-grid">
            <?php foreach ($gallery as $g): ?>
              <img src="<?= e($g['url']) ?>" alt="<?= e($g['label'] ?: $b['name']) ?>" loading="lazy">
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($enhanced && $b['video_url']): ?>
        <div class="card card-pad" style="margin-bottom:14px">
          <h3>Video</h3>
          <p><a href="<?= e($b['video_url']) ?>" target="_blank" rel="noopener nofollow" style="color:var(--accent);font-weight:700">Watch video →</a></p>
        </div>
      <?php endif; ?>


      <?php if ($products): ?>
        <div class="card card-pad" style="margin-bottom:14px">
          <h3>Products</h3>
          <?php foreach ($products as $p): ?>
            <div class="info-row"><span><strong><?= e($p['name']) ?></strong><?php if ($p['note']): ?> <span class="mute">— <?= e($p['note']) ?></span><?php endif; ?></span><span class="mute"><?= e($p['price']) ?></span></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php // What the owner has brought over from the sister tools. The
            // markup is written by embed_render() from a stored address, not
            // from anything they pasted — see app/lib/embeds.php for why.
            // Each block is skipped silently when its slot is empty, so a
            // storefront never carries an empty heading. ?>
      <?php foreach (embed_slots() as $sfEk => $sfE): ?>
        <?php if ($sfEk === 'leadform') continue;   // has its own card, under the reviews ?>
        <?php $sfHtml = embed_render($b, $sfEk); ?>
        <?php if ($sfHtml !== ''): ?>
          <div class="card card-pad sf-embed" id="sf-<?= e($sfEk) ?>" style="margin-bottom:14px">
            <h3><?= e($sfE['heading']) ?></h3>
            <?= $sfHtml ?>
          </div>
        <?php endif; ?>
      <?php endforeach; ?>

      <?php // With no reviews there is nothing to show, so the card is left out
            // entirely rather than published as an empty "Reviews (0)". Anyone
            // logged in can still post the first one from a listing that has
            // reviews; a listing with none points at "Our Reviews".
            if ($reviews): ?>
      <div class="card card-pad" id="reviews">
        <h3>Reviews (<?= (int)$b['review_count'] ?>)</h3>
        <?php foreach ($reviews as $r): ?>
          <div class="review">
            <div class="review-head">
              <strong><?= e($r['author_name']) ?></strong>
              <span class="stars"><?= str_repeat('★', (int)$r['rating']) ?><span style="color:var(--border)"><?= str_repeat('★', 5 - (int)$r['rating']) ?></span></span>
            </div>
            <?php if ($r['body']): ?><p style="margin:6px 0 0"><?= e($r['body']) ?></p><?php endif; ?>
            <div class="faint" style="font-size:.8rem;margin-top:4px"><?= e(date('M j, Y', strtotime($r['created_at']))) ?></div>
          </div>
        <?php endforeach; ?>

        <?php if (is_logged_in()): ?>
          <form method="post" style="margin-top:16px">
            <?= csrf_field() ?>
            <h3>Write a review</h3>
            <label>Rating</label>
            <select name="review_rating">
              <?php for ($i = 5; $i >= 1; $i--): ?><option value="<?= $i ?>"><?= $i ?> star<?= $i > 1 ? 's' : '' ?></option><?php endfor; ?>
            </select>
            <label>Your review</label>
            <textarea name="review_body" rows="4" maxlength="2000" placeholder="Share your experience…"></textarea>
            <button class="btn btn-primary" style="margin-top:12px">Post review</button>
          </form>
        <?php else: ?>
          <p class="mute" style="margin-top:12px"><a href="<?= e(login_url()) ?>" style="color:var(--accent);font-weight:700">Log in</a> to write a review.</p>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </div>

    <aside>
      <?php
      // Live counters, straight from listing_events — the same numbers the owner
      // sees in their analytics, shown publicly as proof the listing is doing
      // something. Views count this page load; website visits count every time
      // someone took the link out through /out/{id}. A listing with no website
      // has no click-through to count, so that card is left out entirely.
      $sfViews  = (int)($eventTotals['view'] ?? 0);
      $sfClicks = (int)($eventTotals['click'] ?? 0);
      ?>
      <div class="card card-pad sf-stat-card">
        <b><?= number_format($sfViews) ?></b>
        <small>Storefront visit<?= $sfViews === 1 ? '' : 's' ?></small>
      </div>

      <?php // The website link lives here rather than in Contact: the count and
            // the thing being counted belong together, and this is the one action
            // the page most wants a visitor to take. ?>
      <?php if ($b['website']): ?>
        <div class="card card-pad sf-stat-card sf-stat-slim">
          <a class="btn btn-primary sf-stat-btn" href="/out/<?= (int)$b['id'] ?>"
             rel="nofollow" target="_blank">Visit Website</a>
          <p class="sf-slim-line"><b><?= number_format($sfClicks) ?></b> - View<?= $sfClicks === 1 ? '' : 's' ?></p>
        </div>
      <?php endif; ?>

      <div class="card card-pad" style="margin-bottom:14px">
        <h3>Contact</h3>
        <?php // Phone and public email are paid features. ?>
        <?php if ($enhanced && $b['phone']): ?><div class="info-row"><span class="mute">Phone</span><a href="tel:<?= e($b['phone']) ?>" style="font-weight:700"><?= e($b['phone']) ?></a></div><?php endif; ?>
        <?php if ($enhanced && $b['email']): ?><div class="info-row"><span class="mute">Email</span><a href="mailto:<?= e($b['email']) ?>" style="font-weight:700"><?= e($b['email']) ?></a></div><?php endif; ?>
        <?php // Location, largest first: the country a visitor is scanning for,
              // then the state, then the street. Non-US countries have no region
              // level, so that line is simply absent rather than blank. ?>
        <div class="sf-loc">
          <b><?= e($country['name']) ?></b>
          <?php if ($region): ?><span><?= e($region['name']) ?></span><?php endif; ?>
          <?php // Street and postcode are paid; schema publishes exactly this. ?>
          <?php $street = trim(($enhanced && $b['address'] ? $b['address'] : '')
                             . ($enhanced && !empty($b['postcode']) ? ', ' . $b['postcode'] : ''), ', '); ?>
          <?php if ($street !== ''): ?><small><?= e($street) ?></small><?php endif; ?>
        </div>
      </div>

      <?php if ($hours): ?>
        <div class="card card-pad" style="margin-bottom:14px">
          <h3>Hours</h3>
          <?php foreach ($hours as $h): ?>
            <div class="info-row"><span class="mute"><?= e($h['d']) ?></span><span<?= empty($h['open']) ? ' class="mute"' : '' ?>><?= e(hours_label($h)) ?></span></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php // The sister sites, in the slot the claim card used to hold.
            //
            // ONE CALL answers both halves: GET /api/v1/sites with this
            // listing's own web address returns every site in the main and
            // promo groups, in display order, each saying whether THIS
            // website is on it. Which cards and which are lit come from the
            // same answer, so the two cannot drift apart — and a site Toutify
            // adds appears here with nothing to deploy, the icon falling back
            // to a globe for a service key this build has never heard of.
            //
            // Public, no sign-in, cached five minutes per address. A listing
            // with no website is asked about without one and comes back with
            // every switch off.
            //
            // An empty list means Toutify has never once been reached, and
            // then there is no box at all. A storefront is where a customer
            // reads about a plumber; it is not the place to report that
            // another company's API is down.
            // ?toutify=refresh asks Toutify again right now instead of
            // waiting out the five minutes. Staff only: for anybody else it
            // would be a way to make this site call Toutify once per page
            // load, which is a free lever on somebody else's servers.
      $sfBy    = trim(setting('site_byline', 'Toutify')) ?: 'Toutify';
      $sfFresh = is_admin() && ($_GET['toutify'] ?? '') === 'refresh';
      $sfCards = toutify_site_cards_for($b['website'] ?? null, $sfFresh);
      ?>
      <?php if ($sfFresh): ?>
        <p class="mute" style="font-size:.8rem;margin:0 0 6px">Asked <?= e($sfBy) ?> just now (staff view).</p>
      <?php endif; ?>
      <?php if ($sfCards): ?>
      <div class="card card-pad sf-tools">
        <h3>Powered by <?= e($sfBy) ?></h3>
        <?php foreach ($sfCards as $sfD): ?>
          <?php
            // A link everywhere there is one, except the card for this site:
            // a link from a MonsterList page to monsterlist.org goes nowhere
            // the reader is not already standing.
            $sfTag = ($sfD['url'] !== '' && !$sfD['here']) ? 'a' : 'div';
            $sfOn  = $sfD['active'];
          ?>
          <<?= $sfTag ?> class="sf-tool<?= $sfOn ? ' sf-tool-on' : '' ?>"<?= $sfTag === 'a' ? ' href="' . e($sfD['url']) . '" rel="noopener"' : '' ?>>
            <span class="sf-tool-ico"><?= toutify_service_icon($sfD['key']) ?></span>
            <span class="sf-tool-txt">
              <b><?= e($sfD['name']) ?></b>
              <em><?= e($sfD['summary']) ?></em>
              <i class="sf-tool-state<?= $sfOn ? ' on' : '' ?>"><?= $sfOn ? 'Active' : 'Not active' ?></i>
            </span>
            <?php // A switch, drawn rather than interactive. This page is
                  // public and the state belongs to the listing, set on
                  // Toutify, so there is nothing here for a reader to switch.
                  // It is aria-hidden because the words beside it already say
                  // Active or Not active — a screen reader should hear that
                  // once, not twice. ?>
            <span class="sf-sw<?= $sfOn ? ' on' : '' ?>" aria-hidden="true"></span>
          </<?= $sfTag ?>>
        <?php endforeach; ?>
        <?php // Toutify's own front page, not ours: these are its sites, and
              // the issuer is where the rest of the integration already
              // points, so there is one address to change if it ever moves. ?>
        <a class="sf-tool-all" href="<?= e(toutify_issuer() . '/') ?>" rel="noopener">See what they do &rarr;</a>
      </div>
      <?php endif; ?>

    </aside>
  </div>
</div>
