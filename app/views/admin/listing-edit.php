<?php
require __DIR__ . '/_top.php';
$posted = $_SERVER['REQUEST_METHOD'] === 'POST';
$v = fn(string $field, $default = '') => $posted ? post($field) : (string)($biz[$field] ?? $default);
$social     = json_decode((string)$biz['social'], true) ?: [];
$revLinks   = wizard_links($biz['review_links'] ?? null);
$selCountry = $posted ? strtoupper(post('country')) : (!empty($cityRow) ? $cityRow['country_code'] : 'US');
$selRegion  = $posted ? post('region') : (!empty($cityRow['region_slug']) ? $cityRow['region_slug'] : '');
$selCity    = $posted ? post('city') : (!empty($cityRow) ? $cityRow['name'] : '');
$selOwner   = $posted ? post('owner_email') : (string)($owner['email'] ?? '');
// The tier this listing should be on: its owner's plan, or free when it has no
// owner. Not a field on the form — see tier_for_owner() in app/lib/plans.php.
// Read live rather than from $biz so that pressing a Plan button and landing
// back here shows the new tier immediately, and so that a listing whose stored
// tier has drifted from its owner's plan shows the truth rather than the drift.
$vTier      = tier_for_owner($biz['owner_id'] ? (int)$biz['owner_id'] : null);
$tierDrift  = $vTier !== (string)$biz['tier'];
// Carry the search term back so "Back to listings" returns to the filtered view.
$listUrl    = e(listings_url($back, $listQ, 1, $backTier));
?>
<div class="section-head">
  <h1>Edit listing</h1>
  <a class="mute" href="<?= $listUrl ?>">← Back to listings</a>
</div>
<?php foreach ($errors as $er): ?><div class="flash flash-error"><?= e($er) ?></div><?php endforeach; ?>

<?php // Everything that used to be a button in the listings table, plus the two
      // owner controls that used to be on the member page. It sits above the
      // form and outside it: these are separate decisions, taken with one press,
      // and none of them should be able to ride along with Save changes.
      $storefront = $biz['status'] === 'live' && $biz['city_id'] ? business_url_by_id((int)$biz['id']) : null;
      $ownerTokens = ($owner && tokens_ready()) ? (int)$owner['token_balance'] : null;
?>
<div class="lbar">
  <div class="lbar-top">
    <?php // The domain, not the trading name. Two listings called "BluePeake"
          // are told apart by their website and by nothing else, and the name
          // is in the first field of the form ten lines below anyway. Falls
          // back to the name when there is no website to show. ?>
    <?php $barTitle = display_host($biz['website']) ?: $biz['name']; ?>
    <div class="lbar-id">
      <strong class="lbar-name" title="<?= e($biz['name']) ?>"><?= e($barTitle) ?></strong>
      <span class="badge badge-<?= e($biz['status']) ?>"><?= e($biz['status']) ?></span>
      <span class="badge badge-<?= $vTier === 'free' ? 'pending' : ($vTier === 'pro' ? 'pro' : 'featured') ?>"><?= e(plan_public_label($vTier)) ?></span>
      <?php if ($tierDrift): ?>
        <span class="badge badge-rejected" title="Stored as &quot;<?= e($biz['tier']) ?>&quot; but the owner is on <?= e(plan_public_label($vTier)) ?>. Saving this listing corrects it.">stored: <?= e($biz['tier']) ?></span>
      <?php endif; ?>
    </div>
    <div class="lbar-acts">
      <?php if ($storefront): ?>
        <a class="btn btn-sm btn-primary" href="<?= e($storefront) ?>" target="_blank" rel="noopener noreferrer">View storefront</a>
      <?php else: ?>
        <span class="btn btn-sm btn-ghost lbar-off" title="<?= $biz['city_id'] ? 'Not live yet' : 'No city set yet' ?>">View storefront</span>
      <?php endif; ?>
      <?php if ($biz['status'] !== 'live'): ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="bar" value="approve">
          <button class="btn btn-sm intake-approve" data-confirm="Put &quot;<?= e($biz['name']) ?>&quot; live?">Approve</button></form>
      <?php endif; ?>
      <?php // A toggle that shows the state rather than the action: green and
            // ticked when the badge is on, grey and "UnVerified" when it is
            // off. You read it to find out, and click it to change it. ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="bar" value="verify">
        <button class="btn btn-sm <?= $biz['verified'] ? 'lbar-ver-on' : 'lbar-ver-off' ?>"
                title="<?= $biz['verified'] ? 'Verified — click to remove the badge' : 'Not verified — click to add the badge' ?>">
          <?= $biz['verified'] ? '✓ Verified' : 'UnVerified' ?>
        </button></form>
        <?php // Featured by hand. Reads its own state the way the button
              // beside it does. Hidden altogether until the column exists,
              // rather than offered and then failing on click.
              $lbFeat   = !empty($biz['featured_manual']);
              $lbByPlan = ($biz['tier'] ?? '') === 'featured';
        ?>
        <?php if (featured_manual_ready()): ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="bar" value="feature">
            <button class="btn btn-sm <?= $lbFeat ? 'lbar-feat-on' : 'lbar-feat-off' ?>"
                    title="<?= $lbFeat
                        ? 'Featured by hand. Click to remove; placement then follows the owner\'s plan.'
                        : ($lbByPlan
                            ? 'Already Featured through the owner\'s Premium plan. Clicking pins it whatever the plan.'
                            : 'Not featured. Click to give this listing priority placement.') ?>">
              <?= $lbFeat ? '★ Featured' : 'Not featured' ?>
            </button></form>
          <?php if ($lbByPlan && !$lbFeat): ?>
            <span class="lbar-note" title="Placement comes from the owner's Premium plan, not a manual mark.">via plan</span>
          <?php endif; ?>
        <?php endif; ?>
    </div>
  </div>

  <?php if ($owner): ?>
    <?php // Two groups, one at each end. The tokens sit together — the count
          // and the box that changes it are the same subject, and reading a
          // balance three inches from the field that moves it was the awkward
          // part. Who the member is, and which plan they are on, is the other
          // subject, and it goes right. ?>
    <div class="lbar-owner">
      <?php if ($ownerTokens !== null): ?>
        <div class="lbar-tokgroup">
          <?php // Big, because it is the number staff come here to read. It
                // belongs to the owner rather than this listing — a member with
                // three listings has one balance, not three. ?>
          <div class="lbar-tok">
            <div class="lbar-tok-n"><?= number_format($ownerTokens) ?></div>
            <div class="lbar-tok-l">tokens</div>
          </div>
          <form method="post" class="lbar-tokform"><?= csrf_field() ?>
            <input type="hidden" name="bar" value="tokens">
            <input type="number" name="delta" value="0" step="1" aria-label="Tokens to add or take away">
            <input type="text" name="note" maxlength="200" placeholder="Why" aria-label="Why">
            <button class="btn btn-sm btn-ghost">Apply</button>
          </form>
        </div>
      <?php endif; ?>

      <div class="lbar-ownergroup">
        <div class="lbar-owner-who">
          <a href="/superadmin/members/edit?id=<?= (int)$owner['id'] ?>"><?= e($owner['email']) ?></a>
          <span class="mute">· <?= (int)$ownerCount ?> listing<?= $ownerCount === 1 ? '' : 's' ?></span>
          <?php if (!empty($owner['plan_comped'])): ?><span class="badge badge-pro">Comped</span><?php endif; ?>
          <?php if (!empty($owner['plan_renews_on'])): ?>
            <span class="mute">· renews <?= e(date('j M Y', strtotime((string)$owner['plan_renews_on']))) ?></span>
          <?php endif; ?>
        </div>
        <form method="post" class="lbar-plan"><?= csrf_field() ?>
          <input type="hidden" name="bar" value="plan">
          <span class="lbar-lab">Plan</span>
          <?php foreach (['free' => 'Free', 'pro' => 'Pro', 'featured' => 'Premium'] as $k => $lbl): ?>
            <button class="btn btn-sm <?= $owner['plan'] === $k ? 'btn-primary' : 'btn-ghost' ?>"
                    name="plan" value="<?= e($k) ?>" <?= $owner['plan'] === $k ? 'disabled' : '' ?>
                    data-confirm="Move <?= e($owner['email']) ?> to <?= e($lbl) ?>? This comps the plan — Stripe cannot take it away."><?= e($lbl) ?></button>
          <?php endforeach; ?>
        </form>
      </div>
    </div>
  <?php else: ?>
    <p class="lbar-none">Unclaimed — no owner account, so no plan or tokens. Set an owner email below to attach one.</p>
  <?php endif; ?>
</div>

<form method="post" enctype="multipart/form-data"><?= csrf_field() ?>

  <div class="card card-pad ed-card">
    <h3>Moderation</h3>
    <p class="mute ed-note">Staff edits save straight through — the listing is not sent back for review.</p>
    <div class="form-grid">
      <div>
        <label>Status</label>
        <select name="status">
          <?php foreach (['pending' => 'Pending review', 'live' => 'Live', 'rejected' => 'Rejected'] as $k => $lbl): ?>
            <option value="<?= $k ?>" <?= ($posted ? post('status') : $biz['status']) === $k ? 'selected' : '' ?>><?= $lbl ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <?php // Was a dropdown. It set businesses.tier on its own, which is a
              // copy of the owner's plan — so a listing could sit on Pro while
              // its owner was on Free, wearing a paid badge and taking paid
              // placement, until the next payment, cancellation or plan change
              // silently overwrote it. The tier is shown here and changed with
              // the Plan buttons in the bar above, which move the account and
              // every listing on it together. ?>
        <label>Tier</label>
        <p class="ed-derived">
          <span class="badge badge-<?= $vTier === 'free' ? 'pending' : ($vTier === 'pro' ? 'pro' : 'featured') ?>"><?= e(plan_public_label($vTier)) ?></span>
          <span class="mute"><?= $owner ? 'from the owner’s plan' : 'unclaimed, so free' ?></span>
        </p>
        <p class="form-note">
          <?php if ($owner): ?>Set by the <strong>Plan</strong> buttons at the top of this page, which move the account and every listing on it together.
          <?php else: ?>A listing with no owner has no plan. Set an owner email below to give it one.<?php endif; ?>
        </p>
      </div>
    </div>
    <label>Owner email</label>
    <input type="text" name="owner_email" value="<?= e($selOwner) ?>" placeholder="Leave empty to make this listing unclaimed">
    <p class="form-note">Must match an existing member account. Empty means unclaimed, so anyone can claim it.</p>
    <label style="font-weight:500"><input type="checkbox" name="verified" value="1" style="width:auto" <?= ($posted ? !empty($_POST['verified']) : $biz['verified']) ? 'checked' : '' ?>> Verified business</label>
  </div>

  <div class="card card-pad ed-card">
    <h3>Basics</h3>
    <div class="form-grid">
      <div>
        <label>Business name *</label>
        <input type="text" name="name" value="<?= e($v('name')) ?>" required maxlength="180">
      </div>
      <div>
        <label>Category *</label>
        <select name="category_id" required>
          <option value="">Choose…</option>
          <?php foreach ($cats as $c): ?>
            <option value="<?= e($c['id']) ?>" <?= $v('category_id') === $c['id'] ? 'selected' : '' ?>><?= e($c['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
      <?php // The Schema.org type, grouped by our own category so the list is
            // navigable. Optional: a listing with no type is still marked up,
            // just as a general LocalBusiness. Every option is a real type in
            // the LocalBusiness branch — see schema_types(). ?>
      <label>Business type <span class="mute" style="font-weight:400">— what Google reads you as</span></label>
      <select name="business_type">
        <option value="">Not specified — treated as a general local business</option>
        <?php foreach (schema_types() as $catId => $types): ?>
          <optgroup label="<?= e(category_by_id((string)$catId)['label'] ?? ucfirst((string)$catId)) ?>">
            <?php foreach ($types as $type => $label): ?>
              <option value="<?= e($type) ?>" <?= $v('business_type') === $type ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </optgroup>
        <?php endforeach; ?>
      </select>
      <p class="form-note">Pick the closest match. "Plumber" or "Dentist" tells a search engine
        far more than "business", and it is what puts you in the running for the richer result
        listings that name a trade.</p>
    <label>Tagline</label>
    <input type="text" name="tagline" value="<?= e($v('tagline')) ?>" maxlength="255">
    <label>Description</label>
    <textarea name="description" rows="5" maxlength="5000"><?= e($v('description')) ?></textarea>
    <div class="form-grid">
      <?php // Staff can still type here — somebody has to be able to fix a
            // wrong address — but it is worth knowing it will not stick:
            // the next member event from Toutify writes its own value back. ?>
      <div><label>Website</label><input type="text" name="website" value="<?= e($v('website')) ?>" placeholder="https://…">
        <?php if (!empty($owner) && toutify_owns_website($owner)): ?>
          <small class="lf-locked-note">Toutify owns this address for
            <?= e((string)$owner['email']) ?> and will write it back on their next sign-in.</small>
        <?php endif; ?>
      </div>
      <div><label>Year founded</label><input type="number" name="founded" value="<?= e($v('founded')) ?>" min="1800" max="<?= date('Y') ?>"></div>
    </div>
  </div>

  <?php // Profile gets a card of its own, and the accent treatment the member
        // form gives its AI panel — this is the one box on the page that gets
        // written for you, and it reads as an aside when it is buried in Basics
        // between Description and Website.
        //
        // Paid tiers only, and so is the cost of writing one. The tier is read
        // off the form rather than the database, so switching the dropdown above
        // and saving is all it takes to open the section — and switching it back
        // closes it again.
        //
        // Leaving the field out is safe for a listing that already has a
        // profile: listing_form_data() only touches the column when the field
        // was actually posted, so text written while a listing was Pro survives
        // a spell on Free and comes back when it goes up again. ?>
  <div class="card card-pad ed-card prof-card">
    <h3>Profile <span class="badge badge-pro">Pro</span> <span class="badge badge-featured">Premium</span></h3>
    <?php if (tier_enhanced($vTier)): ?>
      <p class="mute ed-note">Long-form section, up to <?= number_format(PROFILE_MAX_WORDS) ?> words, shown as
        its own block on the storefront. Blank lines make paragraphs.</p>
      <?php if ($aiNotice): ?><p class="aiprof-note"><?= e($aiNotice) ?></p><?php endif; ?>
      <textarea name="profile" rows="12"><?= e($v('profile')) ?></textarea>
      <?php if (ai_configured()): ?>
        <?php // Posts this same form, so anything typed elsewhere survives the
              // round trip. The answer lands in the box; saving is separate. ?>
        <div class="aiprof-row">
          <button class="btn btn-sm btn-primary" name="ai_profile" value="1"
                  data-confirm="Research <?= e($v('name') ?: 'this business') ?> and write a new Profile? This replaces what is in the box, and takes a minute or two.">
            <?= trim($v('profile')) === '' ? 'Write it with AI' : 'Rewrite it with AI' ?>
          </button>
          <span class="form-note">Reads the website, searches for what else is public, and writes
            1,000–1,500 words. It lands in the box above for you to check — nothing saves until you
            press Save changes.</span>
        </div>
      <?php endif; ?>
    <?php else: ?>
      <p class="mute ed-note" style="margin:0">Only on the paid tiers. Set <strong>Tier</strong> at the top of
        this page to Pro or Featured and save, and the box — and the AI writer — appear here.<?php
        if (trim((string)$biz['profile']) !== ''): ?> This listing already has a profile written; it is
        kept, and comes back when the tier does.<?php endif; ?></p>
    <?php endif; ?>
  </div>

  <div class="card card-pad ed-card">
    <h3>Location</h3>
    <div class="form-grid">
      <div>
        <label>Country *</label>
        <select name="country" required>
          <?php foreach ($countries as $co): ?>
            <option value="<?= e($co['code']) ?>" <?= $selCountry === $co['code'] ? 'selected' : '' ?>><?= e($co['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label>State / province / region<?= $selCountry === 'US' ? ' *' : '' ?></label>
        <select name="region">
          <option value="">— none —</option>
          <?php foreach ($countries as $co): if (empty($regionGroups[$co['code']])) continue; ?>
            <optgroup label="<?= e($co['name']) ?>">
              <?php foreach ($regionGroups[$co['code']] as $s): ?>
                <option value="<?= e($s['slug']) ?>" <?= ($selCountry === $co['code'] && $selRegion === $s['slug']) ? 'selected' : '' ?>><?= e($s['name']) ?></option>
              <?php endforeach; ?>
            </optgroup>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="form-grid">
      <div>
        <label>City *</label>
        <input type="text" name="city" value="<?= e($selCity) ?>" required maxlength="140">
      </div>
      <div>
        <label>Street address</label>
        <input type="text" name="address" value="<?= e($v('address')) ?>" maxlength="255">
      </div>
    </div>
    <div class="form-grid">
      <div>
        <label>Postcode / ZIP</label>
        <input type="text" name="postcode" value="<?= e($v('postcode')) ?>" maxlength="20">
      </div>
      <div></div>
    </div>
  </div>

  <?php // Staff get every field whatever the owner pays for, and these two have
        // to be here for a second reason: the save path treats staff as an
        // enhanced plan, so a form without them would read them as cleared and
        // wipe what the owner entered. ?>
  <div class="card card-pad ed-card">
    <h3>Opening hours</h3>
    <div class="hrs">
      <?php $hoursVal = hours_parse($biz['hours'] ?? null); ?>
      <?php foreach (hours_days() as $i => $day): ?>
        <?php
        $key = strtolower($day);
        $row = $hoursVal[$i] ?? ['open' => false, 'from' => '09:00', 'to' => '17:00'];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $row = ['open' => !empty($_POST['hours_open'][$key]),
                    'from' => (string)($_POST['hours_from'][$key] ?? ''),
                    'to'   => (string)($_POST['hours_to'][$key] ?? '')];
        }
        ?>
        <div class="hrs-row">
          <label class="hrs-day">
            <input type="checkbox" name="hours_open[<?= e($key) ?>]" value="1" <?= !empty($row['open']) ? 'checked' : '' ?>>
            <span><?= e($day) ?></span>
          </label>
          <input type="time" name="hours_from[<?= e($key) ?>]" value="<?= e((string)($row['from'] ?: '09:00')) ?>" aria-label="<?= e($day) ?> opens">
          <span class="hrs-to">to</span>
          <input type="time" name="hours_to[<?= e($key) ?>]" value="<?= e((string)($row['to'] ?: '17:00')) ?>" aria-label="<?= e($day) ?> closes">
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="card card-pad ed-card">
    <h3>Social media</h3>
    <p class="mute ed-note">Ten channels, two columns of five. Leave any blank.</p>
    <div class="form-grid">
      <?php foreach (social_nets() as $net => $label): ?>
        <div>
          <label><?= e($label) ?></label>
          <input type="text" name="social_<?= e($net) ?>"
                 value="<?= e($posted ? post('social_' . $net) : ($social[$net] ?? '')) ?>" placeholder="https://…">
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="card card-pad ed-card">
    <h3>Reviews</h3>
    <p class="mute ed-note">Links to this business's profiles on review sites. Shown on the storefront as
      “Our Reviews” — we link out, we never copy the reviews.</p>
    <div class="form-grid">
      <?php foreach (wizard_reviews() as $site => [$label, $placeholder]): ?>
        <div>
          <label><?= e($label) ?></label>
          <input type="text" name="review_<?= e($site) ?>"
                 value="<?= e($posted ? post('review_' . $site) : ($revLinks[$site] ?? '')) ?>"
                 placeholder="<?= e($placeholder) ?>">
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="card card-pad ed-card ed-premium">
    <h3>Premium <span class="badge badge-pro">Pro</span></h3>
    <p class="mute ed-note">Only shown on the storefront for listings on a paid tier.
      Set the tier at the top of this page.</p>

    <h4 class="ed-sub">Contact</h4>
    <div class="form-grid">
      <div><label>Phone</label><input type="text" name="phone" value="<?= e($v('phone')) ?>" maxlength="40"></div>
      <div><label>Public email</label><input type="email" name="email" value="<?= e($v('email')) ?>"></div>
    </div>

    <h4 class="ed-sub">Logo</h4>
    <?php if ($biz['logo_url']): ?>
      <p><img src="<?= e($biz['logo_url']) ?>" alt="Current logo" style="width:72px;height:72px;object-fit:cover;border-radius:12px;border:1px solid var(--border)">
      <label style="display:inline;font-weight:500;margin-left:10px"><input type="checkbox" name="remove_logo" value="1" style="width:auto"> Remove current logo</label></p>
    <?php endif; ?>
    <input type="file" name="logo" accept="image/jpeg,image/png,image/webp,image/gif">
    <p class="form-note">JPG, PNG, WebP or GIF up to 5 MB.</p>

    <h4 class="ed-sub">Storefront extras</h4>
    <label>Photo gallery (up to 6 photos)</label>
    <?php if (!empty($gallery)): ?>
      <div class="gallery-grid" style="margin-bottom:10px">
        <?php foreach ($gallery as $g): ?>
          <div>
            <img src="<?= e($g['url']) ?>" alt="">
            <label style="font-weight:500;margin-top:4px"><input type="checkbox" name="remove_gallery[]" value="<?= (int)$g['id'] ?>" style="width:auto"> Remove</label>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <input type="file" name="gallery[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple>
    <p class="form-note">Add up to <?= max(0, 6 - count($gallery ?? [])) ?> more photos, 5 MB each.</p>
  </div>

  <div class="ed-actions">
    <button class="btn btn-primary">Save changes</button>
    <a class="btn btn-ghost" href="<?= $listUrl ?>">Cancel</a>
  </div>
</form>

<?php // The two that are hard to walk back, at the bottom and on their own.
      // Rejecting blocks the owner and the domain; deleting cannot be undone
      // at all. Neither belongs a mouse-slip away from Approve. Outside the
      // form above, like the rest of the bar actions. ?>
<div class="card card-pad ed-card dz">
  <h3 class="dz-h">Danger Zone</h3>
  <div class="dz-rows">
    <?php if ($biz['status'] !== 'rejected'): ?>
      <div class="dz-row">
        <div class="dz-what">
          <strong>Reject this listing</strong>
          <span class="mute">Takes it off the site and blocks the owner's email and its domain from
            being submitted again. Approving later lifts those blocks.</span>
        </div>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="bar" value="reject">
          <button class="btn btn-sm btn-danger"
                  data-confirm="Reject &quot;<?= e($biz['name']) ?>&quot;? This also blocks the owner's email and domain.">Reject</button>
        </form>
      </div>
    <?php endif; ?>
    <div class="dz-row">
      <div class="dz-what">
        <strong>Delete this listing</strong>
        <span class="mute">Removes it and everything attached to it — services, products, photos,
          reviews. There is no undo and no copy kept.</span>
      </div>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="bar" value="delete">
        <button class="btn btn-sm btn-danger"
                data-confirm="Delete &quot;<?= e($biz['name']) ?>&quot; permanently? This cannot be undone.">Delete</button>
      </form>
    </div>
  </div>
</div>
<?php require __DIR__ . '/_bottom.php'; ?>
