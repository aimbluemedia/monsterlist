<?php
$editing = $biz !== null;
// $prefill seeds a NEW listing (e.g. the domain given at signup) without making
// the form think it is editing — $biz stays null so the heading, button, AI-fill
// block and image sections all keep their new-listing behaviour.
$prefill = $prefill ?? [];
$v = fn(string $field, $default = '') => post($field) !== '' && $_SERVER['REQUEST_METHOD'] === 'POST'
    ? post($field)
    : ($editing ? (string)($biz[$field] ?? $default) : (string)($prefill[$field] ?? $default));
$social = $editing ? (json_decode((string)$biz['social'], true) ?: []) : [];
$selCountry = $_SERVER['REQUEST_METHOD'] === 'POST' ? strtoupper(post('country')) : (!empty($cityRow) ? $cityRow['country_code'] : 'US');
$selRegion  = $_SERVER['REQUEST_METHOD'] === 'POST' ? post('region') : (!empty($cityRow['region_slug']) ? $cityRow['region_slug'] : '');
$selCity    = $_SERVER['REQUEST_METHOD'] === 'POST' ? post('city') : (!empty($cityRow) ? $cityRow['name'] : '');

// Social and review profiles are on every plan — the setup wizard asks every
// member for them, so every member has to be able to change them afterwards.
// social_nets() and wizard_reviews() are the shared lists: a form that renders
// fewer fields than the save path writes drops the rest.
$revLinks = $editing ? wizard_links($biz['review_links'] ?? null) : [];
?>
<div class="wrap dash">
  <?php require __DIR__ . '/_nav.php'; ?>
  <div>
    <h1><?= $editing ? 'Edit listing' : 'New listing' ?></h1>

    <?php // The balance belongs at the top of the page a member spends it from. ?>
    <?php if (tokens_ready()): ?>
      <?php
      $lfMax  = promos_monthly_max((string)$u['plan']);
      $lfUsed = promos_used_this_month((int)$u['id']);
      // The upgrade button is only shown to someone who has somewhere to go —
      // offering "upgrade" to a Featured member is an insult and a dead link.
      $canUpgrade = (string)$u['plan'] !== 'featured';
      ?>
      <div class="tk-strip">
        <span class="tk-strip-num"><?= number_format((int)$u['token_balance']) ?></span>
        <span class="tk-strip-txt">
          <b>Token<?= (int)$u['token_balance'] === 1 ? '' : 's' ?> available</b>
          <small><?= max(0, $lfMax - $lfUsed) ?> of <?= (int)$lfMax ?> promotions left this month · <?= e($plan['label']) ?> plan</small>
        </span>
        <span class="tk-strip-actions">
          <?php if ($canUpgrade): ?>
            <?php // On an existing listing the button goes to that listing's own
                  // upgrade page, so what is being bought is never in doubt. A
                  // listing being created has no id yet — the price list is the
                  // only honest destination until it is saved. ?>
            <a class="btn btn-sm tk-strip-up" href="<?= $editing ? '/members/listings/upgrade?id=' . (int)$biz['id'] : '/pricing' ?>">Upgrade your listing</a>
          <?php endif; ?>
          <a class="tk-strip-go" href="/members/tokens">Tokens &amp; history →</a>
        </span>
      </div>
    <?php endif; ?>

    <?php foreach ($errors as $er): ?><div class="flash flash-error"><?= e($er) ?></div><?php endforeach; ?>

    <?php
    // The website is fixed to the domain the account was registered with, so
    // there is nothing to type and nothing to point somewhere else.
    $aiUrl  = (string)($prefill['website'] ?? '');
    $aiLock = $aiUrl !== '';
    // Collapse the long form until AI has filled it — but never when the member
    // is already correcting a rejected submission, and never without JS.
    $aiCollapse = !$errors && $_SERVER['REQUEST_METHOD'] !== 'POST';
    ?>
    <?php if (!$editing && ai_configured()): ?>
      <div class="card card-pad aifill-card" id="ai-fill-card" data-collapse="<?= $aiCollapse ? '1' : '0' ?>">
        <h3>Create your profile with AI</h3>
        <p class="mute" style="margin:4px 0 14px">We'll read <?= $aiLock ? '<strong>' . e($aiUrl) . '</strong>' : 'your website' ?> and write your listing for you. You review everything before it's submitted.</p>
        <div class="aifill-row">
          <input type="text" id="ai-url" value="<?= e($aiUrl) ?>"
                 placeholder="https://yourbusiness.com"
                 <?= $aiLock ? 'readonly aria-readonly="true" title="This is the website your account was registered with"' : '' ?>
                 data-csrf="<?= e(csrf_token()) ?>">
          <button type="button" class="btn btn-primary btn-xl" id="ai-fill-btn">Create Profile with AI</button>
        </div>
        <p class="form-note" id="ai-status" style="min-height:1.2em"></p>
        <?php if ($aiCollapse): ?>
          <p class="form-note" id="ai-manual-wrap" hidden>
            Prefer to type it yourself? <a href="#" id="ai-manual">Fill in the form manually</a>.
          </p>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php // One card per section, the same shape as the staff editor. The form
          // wraps them all so it still posts as one thing. ?>
    <form method="post" enctype="multipart/form-data" id="listing-form"><?= csrf_field() ?>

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
        <input type="text" name="tagline" value="<?= e($v('tagline')) ?>" maxlength="255" placeholder="One line that sells your business">
        <?php // maxlength is the ceiling, not the guide: a browser-enforced 300
              // stops the member mid-sentence, and the server rounds up to the end
              // of the sentence anyway. The guide is in the label instead. ?>
        <label>Description <?= $plan['enhanced'] ? '' : '(around 300 characters on the Free plan — we keep whole sentences)' ?></label>
        <textarea name="description" rows="5" maxlength="<?= $plan['enhanced'] ? 10000 : 600 ?>"><?= e($v('description')) ?></textarea>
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
            <?php // Grouped by country and offered for every country that has
                  // one, not just the US. Required in the US, where every city
                  // belongs to a state; optional elsewhere, where plenty of
                  // cities sit directly under the country. Only a region in the
                  // country picked above is accepted on save. ?>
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
            <input type="text" name="city" value="<?= e($selCity) ?>" required maxlength="140" placeholder="e.g. Phoenix">
          </div>
          <div>
            <label>Street address</label>
            <input type="text" name="address" value="<?= e($v('address')) ?>" maxlength="255">
          </div>
        </div>
        <?php // Postcode is paid, like the phone below it: kept out of the free
              // form entirely rather than shown and ignored. Its own field, not
              // part of the street line, because PostalAddress has a slot for it
              // and nothing can read one buried in free text. ?>
        <?php if ($plan['enhanced']): ?>
          <div class="form-grid">
            <div>
              <label>Postcode / ZIP</label>
              <input type="text" name="postcode" value="<?= e($v('postcode')) ?>" maxlength="20" placeholder="e.g. 83702">
              <p class="form-note">Published in your listing's structured data, where search engines
                read it as part of your address.</p>
            </div>
            <div></div>
          </div>
        <?php endif; ?>
      </div>

      <div class="card card-pad ed-card">
        <h3>Contact</h3>
        <div class="form-grid">
          <?php // Locked to Toutify where Toutify has one. Shown rather than
                // hidden, because a member looking for their website wants to
                // see it — and told where to change it, because a disabled
                // field with no explanation is just a broken field. ?>
          <?php $lfLock = toutify_owns_website($u); ?>
          <div><label>Website</label>
            <?php if ($lfLock): ?>
              <input type="text" value="<?= e((string)$u['website']) ?>" readonly class="lf-locked">
              <small class="lf-locked-note">Set on <?= e(trim(setting('site_byline','Toutify')) ?: 'Toutify') ?>,
                so it is the same everywhere &mdash;
                <a href="<?= e(toutify_members_url()) ?>" rel="noopener">change it there &#8599;</a></small>
            <?php else: ?>
              <input type="text" name="website" value="<?= e($v('website')) ?>" placeholder="https://…">
            <?php endif; ?>
          </div>
          <div><label>Year founded</label><input type="number" name="founded" value="<?= e($v('founded')) ?>" min="1800" max="<?= date('Y') ?>"></div>
        </div>
        <?php // Phone and public email are paid features. The fields are not
              // rendered at all on the Free plan — the save path ignores them
              // too, so this is the honest view rather than a disabled tease. ?>
        <?php if ($plan['enhanced']): ?>
          <div class="form-grid">
            <div><label>Phone</label><input type="text" name="phone" value="<?= e($v('phone')) ?>" maxlength="40"></div>
            <div><label>Public email</label><input type="email" name="email" value="<?= e($v('email')) ?>"></div>
          </div>
        <?php endif; ?>
      </div>

      <?php if (!empty($plan['profile'])): ?>
        <div class="card card-pad ed-card">
          <h3>Profile <span class="badge badge-pro">Pro</span></h3>
          <p class="mute ed-note">Up to <?= number_format(PROFILE_MAX_WORDS) ?> words — the long version of your
            story, shown as its own section on your listing. Blank lines make paragraphs.</p>
          <textarea name="profile" rows="12"><?= e($editing ? (string)($biz['profile'] ?? '') : '') ?></textarea>
        </div>
      <?php endif; ?>

      <?php if ($plan['enhanced']): ?>
        <div class="card card-pad ed-card">
          <h3>Logo <span class="badge badge-pro">Pro</span></h3>
          <?php if ($editing && $biz['logo_url']): ?>
            <p><img src="<?= e($biz['logo_url']) ?>" alt="Current logo" style="width:72px;height:72px;object-fit:cover;border-radius:12px;border:1px solid var(--border)">
            <label style="display:inline;font-weight:500;margin-left:10px"><input type="checkbox" name="remove_logo" value="1" style="width:auto"> Remove current logo</label></p>
          <?php endif; ?>
          <input type="file" name="logo" accept="image/jpeg,image/png,image/webp,image/gif">
          <p class="form-note">JPG, PNG, WebP or GIF up to 5 MB. Shown on your listing card and storefront.</p>
        </div>

        <div class="card card-pad ed-card">
          <h3>Storefront extras <span class="badge badge-pro">Pro</span></h3>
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
          <p class="form-note">Add up to <?= max(0, 6 - count($gallery ?? [])) ?> more photos, 5 MB each. They're resized automatically.</p>
          <label>Video URL (YouTube, Vimeo…)</label>
          <input type="text" name="video_url" value="<?= e($v('video_url')) ?>">
        </div>
      <?php endif; ?>

      <?php // Opening hours, paid. Seven rows, each a tick and two times —
            // structured because openingHoursSpecification needs real times,
            // and because "Mon-Fri 9-5ish, weekends sometimes" is not something
            // a search engine or a visitor in a hurry can act on. ?>
      <?php if ($plan['enhanced']): ?>
        <?php $hoursVal = hours_parse($editing ? ($biz['hours'] ?? null) : null); ?>
        <div class="card card-pad ed-card">
          <h3>Opening hours</h3>
          <p class="mute ed-note">Leave a day unticked to show it as closed. Filled in here, your
            hours appear on your listing and in the structured data search engines read.</p>
          <div class="hrs">
            <?php foreach (hours_days() as $i => $day): ?>
              <?php
              $key = strtolower($day);
              $row = $hoursVal[$i] ?? ['open' => false, 'from' => '09:00', 'to' => '17:00'];
              // A posted form wins, so a failed save does not throw the week away.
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
      <?php endif; ?>

      <?php // Social media and Our Reviews are Toutify's once the listing is
            // tied to one of its websites: the member edits them there and
            // this page shows them. A listing with no Toutify website has
            // nowhere else to edit them and keeps its own fields.
            $lkOwned = $editing && toutify_owns_links($biz);
            $lkEdit  = $lkOwned ? toutify_website_edit_url($biz) : '';
            $lkBy    = trim(setting('site_byline', 'Toutify')) ?: 'Toutify';
      ?>

      <div class="card card-pad ed-card">
        <div class="lk-head">
          <h3>Social media</h3>
          <?php if ($lkOwned && $lkEdit !== ''): ?>
            <a class="btn btn-sm btn-ghost" href="<?= e($lkEdit) ?>" rel="noopener">Edit on <?= e($lkBy) ?> &#8599;</a>
          <?php endif; ?>
        </div>
        <?php if ($lkOwned): ?>
          <p class="mute ed-note">Kept on <?= e($lkBy) ?>, so every site in the family shows the same ones.</p>
          <?php // Only the ones that are filled in. Ten rows of "—" is a
                // longer way of saying nothing. ?>
          <?php $lkAny = array_filter($social); ?>
          <?php if (!$lkAny): ?>
            <p class="mute lk-none">None yet.</p>
          <?php else: ?>
            <ul class="lk-list">
              <?php foreach (social_nets() as $net => $netLabel): ?>
                <?php if (empty($social[$net])) continue; ?>
                <li><span><?= e($netLabel) ?></span>
                  <a href="<?= e($social[$net]) ?>" rel="noopener nofollow"><?= e($social[$net]) ?></a></li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        <?php else: ?>
          <p class="mute ed-note">Paste the address of each profile you have. Leave the rest blank.</p>
          <div class="form-grid">
            <?php foreach (social_nets() as $net => $netLabel): ?>
              <div>
                <label><?= e($netLabel) ?></label>
                <input type="text" name="social_<?= e($net) ?>" value="<?= e($_SERVER['REQUEST_METHOD'] === 'POST' ? post('social_' . $net) : ($social[$net] ?? '')) ?>" placeholder="https://…">
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="card card-pad ed-card">
        <div class="lk-head">
          <h3>Our Reviews</h3>
          <?php if ($lkOwned && $lkEdit !== ''): ?>
            <a class="btn btn-sm btn-ghost" href="<?= e($lkEdit) ?>" rel="noopener">Edit on <?= e($lkBy) ?> &#8599;</a>
          <?php endif; ?>
        </div>
        <?php if ($lkOwned): ?>
          <p class="mute ed-note">Kept on <?= e($lkBy) ?>. We link out &mdash; we never copy the reviews.</p>
          <?php $lkAnyR = array_filter($revLinks); ?>
          <?php if (!$lkAnyR): ?>
            <p class="mute lk-none">None yet.</p>
          <?php else: ?>
            <ul class="lk-list">
              <?php foreach (wizard_reviews() as $site => [$revLabel, $revPlaceholder]): ?>
                <?php if (empty($revLinks[$site])) continue; ?>
                <li><span><?= e($revLabel) ?></span>
                  <a href="<?= e($revLinks[$site]) ?>" rel="noopener nofollow"><?= e($revLinks[$site]) ?></a></li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        <?php else: ?>
          <p class="mute ed-note">Shown on your listing as &ldquo;Our Reviews&rdquo;. We link out &mdash; we never copy the reviews.</p>
          <div class="form-grid">
            <?php foreach (wizard_reviews() as $site => [$revLabel, $revPlaceholder]): ?>
              <div>
                <label><?= e($revLabel) ?></label>
                <input type="text" name="review_<?= e($site) ?>" value="<?= e($_SERVER['REQUEST_METHOD'] === 'POST' ? post('review_' . $site) : ($revLinks[$site] ?? '')) ?>" placeholder="<?= e($revPlaceholder) ?>">
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="ed-actions">
        <button class="btn btn-primary btn-xl"><?= $editing ? 'Save changes' : 'Submit listing for review' ?></button>
        <?php if ($editing): ?><a class="btn btn-ghost" href="/members/listings">Cancel</a><?php endif; ?>
      </div>
      <?php if (!$editing): ?><p class="form-note">New listings are reviewed by our team before going live — usually within 24 hours.</p><?php endif; ?>
    </form>
  </div>
</div>
