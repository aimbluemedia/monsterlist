<?php require __DIR__ . '/_top.php'; ?>
<h1>Site settings <span class="badge badge-featured">Superadmin</span></h1>
<form method="post" class="card card-pad" style="max-width:560px"><?= csrf_field() ?>
  <h3>Branding</h3>
  <label>Site name</label>
  <input type="text" name="site_name" value="<?= e(setting('site_name')) ?>">
  <label>Tagline</label>
  <input type="text" name="site_tagline" value="<?= e(setting('site_tagline')) ?>">
  <?php // Shown under the site name in the logo, in the header and the footer,
        // as "by <whoever>". The word "by" is added for you. ?>
  <label>Byline — who the site is by</label>
  <input type="text" name="site_byline" value="<?= e(setting('site_byline', 'Toutify')) ?>" maxlength="60" placeholder="Toutify">
  <p class="form-note">Appears under the site name in the logo as
    <strong><?= e(trim(setting('site_byline', 'Toutify')) !== '' ? 'by ' . trim(setting('site_byline', 'Toutify')) : 'nothing — the name stands alone') ?></strong>.
    Leave empty to show the name on its own.</p>

  <h3 style="margin-top:24px">Membership pricing (USD/month)</h3>
  <div class="form-grid">
    <div><label>Pro price</label><input type="number" name="price_pro_monthly" value="<?= e(setting('price_pro_monthly')) ?>" min="1"></div>
    <div><label>Featured price</label><input type="number" name="price_featured_monthly" value="<?= e(setting('price_featured_monthly')) ?>" min="1"></div>
  </div>

  <h3 style="margin-top:24px">Tokens &amp; the promotion engine</h3>
  <p class="mute" style="font-size:.85rem">Members spend tokens to put a link in the member feed and earn them by
    opening other members' promotions. Everything except the cost varies by plan — that is what makes a paid
    membership worth paying for when effort alone can earn tokens.</p>

  <label>Cost to run one promotion</label>
  <input type="number" name="tokens_cost_promo" min="0" value="<?= e(setting('tokens_cost_promo', '10')) ?>">

  <div class="table-wrap" style="margin-top:14px">
    <table class="table table-narrow">
      <tr>
        <th>Plan</th>
        <th title="Tokens added on the member's first visit each month">Monthly tokens</th>
        <th title="Tokens earned for opening another member's promotion">Earn / view</th>
        <th title="Most a member can earn in one day">Daily cap</th>
        <th title="Promotions this plan may submit per calendar month">Promos / month</th>
        <th title="Extra days of freshness in the feed">Feed boost</th>
      </tr>
      <?php foreach (['free' => 'Free', 'pro' => 'Pro', 'featured' => 'Featured'] as $pk => $pl):
            $pr = token_rules($pk); ?>
        <tr>
          <td><strong><?= $pl ?></strong><br><span class="faint" style="font-size:.78rem">
            <?= token_views_per_promo($pk) ? token_views_per_promo($pk) . ' views = 1 promo' : 'earning off' ?></span></td>
          <td><input type="number" min="0" name="tokens_grant_<?= $pk ?>" value="<?= (int)$pr['grant'] ?>" style="width:90px;padding:6px 8px"></td>
          <td><input type="number" min="0" name="tokens_earn_<?= $pk ?>" value="<?= (int)$pr['earn_view'] ?>" style="width:80px;padding:6px 8px"></td>
          <td><input type="number" min="0" name="tokens_daily_<?= $pk ?>" value="<?= (int)$pr['daily_earn_cap'] ?>" style="width:80px;padding:6px 8px"></td>
          <td><input type="number" min="0" name="promos_max_<?= $pk ?>" value="<?= (int)$pr['promos_max'] ?>" style="width:90px;padding:6px 8px"></td>
          <td><?php if ($pk === 'free'): ?><span class="faint">none</span>
              <?php else: ?><input type="number" min="0" name="feed_boost_<?= $pk ?>" value="<?= e(setting('feed_boost_' . $pk, $pk === 'pro' ? '7' : '14')) ?>" style="width:70px;padding:6px 8px"> days<?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
  <p class="form-note">
    <strong>Promos / month</strong> is the ceiling effort cannot lift — tokens buy a promotion, the plan decides
    how many. <strong>Feed boost</strong> makes a paid promotion sort as though it were published that many days
    later, so it sits higher for longer without burying free members permanently. 0 in any daily cap means no ceiling.
  </p>

  <h3 style="margin-top:24px">AI fill (Anthropic API)</h3>
  <p class="mute" style="font-size:.85rem">Lets members auto-fill the New Listing form from their website.
  Get an API key at <a href="https://platform.claude.com" target="_blank" rel="noopener" style="color:var(--accent)">platform.claude.com</a> → API keys.
  Each fill costs a few cents; members are limited to 10 per hour.</p>
  <?php // The key is NEVER written back into this page. It used to be, inside a
        // password field, which put a live secret in the HTML of every visit to
        // this page — and invited the browser's password manager to overwrite
        // the field with the admin's own site password, which then got saved
        // over the key on the next save of any setting on this page. That is
        // the shape of a key that was working on Tuesday and is "invalid" on
        // Wednesday with nobody having touched it.
        //
        // So: blank field, blank means keep, and a deliberate tick to remove.
        $aiSet    = setting('anthropic_api_key') !== '';
        $aiShape  = ai_key_shape();
        $aiFrom   = ai_key_source();
        $aiLen    = ai_key_length();
  ?>

  <?php if ($aiFrom === 'config'): ?>
    <?php // config.php wins over this box, silently. Say so here, or the next
          // hour goes on pasting keys into a field that is not being read. ?>
    <p class="form-note" style="color:var(--red);font-weight:700">
      ⚠ A key is set in <code>app/config.php</code>, and that one wins. The box below is
      not being used — editing it changes nothing until the <code>api_key</code> line in
      <code>app/config.php</code> is emptied (<code>'api_key' =&gt; '',</code>).
    </p>
  <?php endif; ?>
  <label>Anthropic API key <?= $aiSet ? '<span class="badge badge-live">configured</span>' : '<span class="badge badge-pending">not set</span>' ?></label>
  <input type="password" name="anthropic_api_key" value="" placeholder="<?= $aiSet ? 'Saved — leave blank to keep it' : 'sk-ant-...' ?>" autocomplete="new-password">
  <p class="form-note">
    <?= $aiSet
        ? 'A key is saved. Leave this blank to keep it; type a new one to replace it.'
        : 'Paste a key to switch on AI fill for members. Leave empty to hide the feature.' ?>
  </p>
  <?php if ($aiSet || $aiFrom === 'config'): ?>
    <?php // What is wrong with it, without showing it. The length is a count,
          // which is the one fact that separates a whole key from half of one. ?>
    <p class="form-note">
      In use: the key from <b><?= $aiFrom === 'config' ? 'app/config.php' : 'this page' ?></b>,
      <?= (int)$aiLen ?> characters long<?= $aiLen > 0 && $aiLen < 80 ? ' — a real one is about 100' : '' ?>.
    </p>
    <?php if ($aiShape !== ''): ?>
      <p class="form-note" style="color:var(--red);font-weight:700">⚠ <?= e($aiShape) ?> Paste it again above.</p>
    <?php endif; ?>
    <p class="form-note">
      <button type="submit" name="ai_test" value="1" class="btn btn-ghost btn-sm">Test this key now</button>
      <span class="mute">Asks the API one short question and reports what it says.</span>
    </p>
    <label style="font-weight:500;margin-top:6px">
      <input type="checkbox" name="anthropic_api_key_remove" value="1" style="width:auto"> Remove the saved key
    </label>
  <?php endif; ?>

  <?php // Some sites answer 403 to anything that does not look like a browser.
        // What satisfies them changes, so the string is editable rather than
        // compiled in — and the default is shown so it can be pasted back. ?>
  <label style="margin-top:14px">How we identify ourselves to websites</label>
  <input type="text" name="fetch_user_agent" value="<?= e(setting('fetch_user_agent')) ?>"
         placeholder="<?= e(fetch_user_agent()) ?>">
  <p class="form-note">The User-Agent sent when reading a member's website. Leave empty for the
    default, which says we are a browser and names us as the bot doing it. If a site keeps
    answering <strong>HTTP 403</strong>, the firewall in front of it is refusing that string —
    changing it here is the thing to try. Currently sending:
    <br><code style="font-size:.78rem;word-break:break-all"><?= e(fetch_user_agent()) ?></code></p>

  <?php $gaSet = ga_measurement_id(); ?>
  <h3 style="margin-top:24px">Google Analytics</h3>
  <p class="mute" style="font-size:.85rem">Counts visits to the public site. In
    <a href="https://analytics.google.com" target="_blank" rel="noopener" style="color:var(--accent)">Google Analytics</a>
    open <strong>Admin → Data streams</strong>, pick your web stream, and copy the
    <strong>Measurement ID</strong> shown at the top right.</p>

  <label>Measurement ID
    <?= $gaSet !== ''
        ? '<span class="badge badge-live">tracking</span>'
        : '<span class="badge badge-pending">not set</span>' ?></label>
  <input type="text" name="google_analytics_id" value="<?= e(setting('google_analytics_id')) ?>"
         placeholder="G-ABCD123456" autocomplete="off" spellcheck="false">
  <p class="form-note">Leave empty to switch it off. While it is empty the page loads nothing from
    Google at all — no script, no cookie, no request.</p>

  <?php // Default on. Staff open far more listing pages than any visitor does,
        // and counting them turns every per-page figure into a mixture of
        // interest and housekeeping. ?>
  <label style="font-weight:500;margin-top:12px">
    <input type="checkbox" name="google_analytics_skip_staff" value="1" style="width:auto"
           <?= setting('google_analytics_skip_staff', '1') === '1' ? 'checked' : '' ?>>
    Don’t count visits from logged-in staff
  </label>
  <p class="form-note">Recommended. Your own moderation traffic would otherwise show up as interest in
    the listings you were checking. Members are still counted — they are real visitors.</p>
  <p class="form-note">Analytics sets cookies in the visitor's browser. If you take visitors from the EU
    or the UK, that needs consent before it loads, which this does not ask for — worth a word with
    whoever handles your privacy policy.</p>

  <h3 style="margin-top:24px">Stripe price IDs</h3>
  <p class="mute" style="font-size:.85rem">Create two recurring monthly Prices in your Stripe dashboard and paste their IDs (price_…). API keys live in <code>app/config.php</code>.</p>
  <div class="form-grid">
    <div><label>Pro price ID</label><input type="text" name="stripe_price_pro" value="<?= e(setting('stripe_price_pro')) ?>" placeholder="price_…"></div>
    <div><label>Featured price ID</label><input type="text" name="stripe_price_featured" value="<?= e(setting('stripe_price_featured')) ?>" placeholder="price_…"></div>
  </div>
  <button class="btn btn-primary" style="margin-top:18px">Save settings</button>
</form>
<?php require __DIR__ . '/_bottom.php'; ?>
