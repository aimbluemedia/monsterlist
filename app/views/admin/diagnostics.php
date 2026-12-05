<?php require __DIR__ . '/_top.php'; ?>
<div class="section-head">
  <h1>Diagnostics</h1>
</div>

<div class="card card-pad ed-card">
  <h3>This build</h3>
  <p class="mute ed-note">If a change you uploaded isn't showing, check this first — an old
    number here means the upload didn't land where the site is reading from.</p>
  <div class="info-row"><span class="mute">Build</span><span><strong><?= e(defined('ML_BUILD') ? ML_BUILD : 'unknown') ?></strong></span></div>
  <div class="info-row"><span class="mute">PHP</span><span><?= e(PHP_VERSION) ?></span></div>
  <div class="info-row"><span class="mute">Site URL</span><span><?= e(site_url()) ?></span></div>
</div>

<div class="card card-pad ed-card">
  <h3>Database upgrades</h3>
  <p class="mute ed-note">Uploading a release does not change the database. If anything below is
    missing, open phpMyAdmin → your database → SQL tab and run
    <code>database/upgrade-all.sql</code> from the release zip. It skips whatever is already
    there, so it is safe to run at any time, and it never drops anything.</p>

  <?php if ($schemaOk): ?>
    <p class="flash flash-success" style="margin:0">Every upgrade has been applied. The database matches this build.</p>
  <?php else: ?>
    <p class="flash flash-error" style="margin:0 0 12px">Something is missing below. Until it is imported,
      the feature it belongs to cannot work no matter what the files say.</p>
  <?php endif; ?>

  <div class="table-wrap">
    <table class="table">
      <tr><th></th><th>Needs</th><th>What it is for</th><th>Fix</th></tr>
      <?php foreach ($checks as $c): ?>
        <tr>
          <td style="font-size:1.1rem"><?= $c['ok'] ? '✅' : '❌' ?></td>
          <td><code><?= e($c['label']) ?></code></td>
          <td class="mute"><?= e($c['detail']) ?></td>
          <td><?= $c['ok'] ? '<span class="mute">—</span>' : '<strong>' . e($c['fix']) . '</strong>' ?></td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
</div>

<div class="card card-pad ed-card">
  <h3>Toutify sign-in</h3>
  <?php $tfB = toutify_blockers(); $tfBad = array_values(array_filter($tfB, fn($b) => !$b[1])); ?>
  <?php if (toutify_mode() === 'off'): ?>
    <p class="mute ed-note">Switched off. This site's own login, sign-up and password reset are in
      charge, and <code>/auth/toutify/*</code> answers 404. Set <code>'mode'</code> in the
      <code>toutify</code> block of <code>app/config.php</code> to turn it on.</p>
  <?php elseif (!$tfBad): ?>
    <p class="flash flash-success" style="margin:0 0 12px">Working.
      Mode <strong><?= e(toutify_mode()) ?></strong>.
      <?= toutify_mode() === 'live' ? 'The login page sends people to Toutify.'
          : 'Only allow-listed emails can sign in through Toutify; everyone else uses the normal login.' ?></p>
  <?php else: ?>
    <?php // The whole point of this card. The switch fails quietly on purpose —
          // the local login keeps working — which from outside looks exactly
          // like the switch not working. This says which it is. ?>
    <p class="flash flash-error" style="margin:0 0 12px">Mode is
      <strong><?= e(toutify_mode()) ?></strong>, but <?= count($tfBad) ?> thing<?= count($tfBad) === 1 ? ' is' : 's are' ?>
      missing, so this site's own login is still being used. Nobody is locked out.</p>
  <?php endif; ?>
  <?php $tfDbReady = column_exists('users', 'toutify_sub') && table_exists('toutify_sessions'); ?>
  <?php if (!$tfDbReady): ?>
    <?php // One button instead of "paste this into phpMyAdmin, having first
          // clicked the right database in the left-hand panel". ?>
    <form method="post" style="margin:0 0 14px">
      <?= csrf_field() ?><input type="hidden" name="action" value="toutify_migrate">
      <button class="btn btn-primary">Add the Toutify columns and tables</button>
      <span class="mute" style="margin-left:10px;font-size:.88rem">Adds columns and two tables.
        Touches no passwords, deletes nothing, and does nothing the second time.</span>
    </form>
  <?php endif; ?>

  <?php // What other systems asked this site for and did not find.
        //
        // Toutify reports a failed import as a network error, which says
        // nothing about which address it called. Every miss on /api/* is
        // recorded with its path and method, so the next attempt answers
        // the question instead of raising it.
        $auLog = json_decode(setting('api_unknown_log'), true);
        $auLog = is_array($auLog) ? $auLog : [];
  ?>
  <?php if ($auLog): ?>
  <div class="card card-pad" style="margin:0 0 14px">
    <h3 style="margin-top:0">API calls that found nothing</h3>
    <p class="mute" style="font-size:.9rem;margin:.2rem 0 .8rem">
      This site serves <code>POST /api/members</code> and <code>POST /api/websites</code>.
      Something called these instead &mdash; most recent first.
    </p>
    <div class="table-wrap table-narrow">
      <table class="table">
        <tr><th>Asked for</th><th>Method</th><th>When</th></tr>
        <?php foreach (array_slice($auLog, 0, 10) as $auR): ?>
          <tr><td><code><?= e((string)($auR['path'] ?? '?')) ?></code></td>
              <td class="mute"><?= e((string)($auR['method'] ?? '?')) ?></td>
              <td class="mute"><?= e(date('j M, H:i', (int)($auR['at'] ?? 0))) ?></td></tr>
        <?php endforeach; ?>
      </table>
    </div>
    <form method="post" style="margin:10px 0 0">
      <?= csrf_field() ?><input type="hidden" name="action" value="clear_api_log">
      <button class="btn btn-sm btn-ghost">Clear</button>
    </form>
  </div>
  <?php endif; ?>

  <?php // Storefront addresses that no longer match the business name.
        // Counted here rather than only after pressing, because this changes
        // public URLs and nobody should have to press a button to find out
        // whether it was going to do anything.
        $sgStale = listings_with_stale_slugs(200);
  ?>
  <div class="card card-pad" style="margin:0 0 14px">
    <h3 style="margin-top:0">Storefront addresses</h3>
    <p class="mute" style="font-size:.9rem;margin:.2rem 0 .8rem">
      Every address should be the business name in dashes — <code>Top Hat Chauffeurs</code> →
      <code>/top-hat-chauffeurs</code>. A listing renamed after it was created keeps its old address
      until this is run. The old address is recorded and redirects (301) afterwards, so existing
      links, bookmarks and search results keep working.
    </p>
    <?php if (!$sgStale): ?>
      <p class="mute" style="font-size:.9rem;margin:0">✅ Every address already matches its business name.</p>
    <?php else: ?>
      <div class="table-wrap table-narrow" style="margin-bottom:10px">
        <table class="table">
          <tr><th>Business</th><th>Address now</th><th>Would become</th></tr>
          <?php foreach (array_slice($sgStale, 0, 10) as $sgC): ?>
            <tr><td><?= e($sgC['name']) ?></td>
                <td class="mute"><code>/<?= e($sgC['slug']) ?></code></td>
                <td><code>/<?= e($sgC['new_slug']) ?></code></td></tr>
          <?php endforeach; ?>
        </table>
      </div>
      <?php if (count($sgStale) > 10): ?>
        <p class="mute" style="font-size:.86rem;margin:0 0 8px">…and <?= count($sgStale) - 10 ?> more.</p>
      <?php endif; ?>
      <form method="post" style="margin:0">
        <?= csrf_field() ?>
        <button class="btn btn-ghost" name="action" value="fix_slugs_dry">Dry run</button>
        <button class="btn btn-primary" name="action" value="fix_slugs">Rename <?= count($sgStale) ?> address<?= count($sgStale) === 1 ? '' : 'es' ?></button>
        <span class="mute" style="margin-left:10px;font-size:.88rem">Changes public URLs. The old ones
          redirect, so nothing breaks — but it is worth a dry run first.</span>
      </form>
    <?php endif; ?>
  </div>

  <?php // Which Toutify sites each listing's website is on.
        //
        // NOT what the storefront cards read any more: those ask Toutify
        // about the listing's own web address when the page is built, and get
        // the cards and their state in one answer. This column is a local
        // record of the same fact, kept current by the website webhooks. No
        // page depends on it — which is said out loud below, because a button
        // whose effect you cannot see anywhere is worse than no button.
        $tsCol    = column_exists('businesses', 'toutify_sites');
        $tsLinked = (int)scalar("SELECT COUNT(*) FROM businesses
                                  WHERE toutify_website_id IS NOT NULL AND TRIM(toutify_website_id) <> ''");
        $tsSaved  = $tsCol ? (int)scalar('SELECT COUNT(toutify_sites) FROM businesses') : 0;
        $tsWeb    = (int)scalar("SELECT COUNT(*) FROM businesses WHERE website IS NOT NULL AND TRIM(website) <> ''");
        $tsCur    = (int)setting('toutify_sites_cursor', '0');
        $tsLeft   = $tsCol ? (int)scalar("SELECT COUNT(*) FROM businesses
                                           WHERE id > ? AND website IS NOT NULL AND TRIM(website) <> ''", [$tsCur]) : 0;
  ?>
  <div class="card card-pad" style="margin:0 0 14px">
    <h3 style="margin-top:0">Toutify sites on listings</h3>
    <p class="mute" style="font-size:.9rem;margin:.2rem 0 .6rem">
      <b>MonsterScore reads this</b> — five points per active Toutify site, MonsterList itself
      not counted. Storefront cards do not: they ask Toutify about each listing's web address as
      the page is built. Keep this column current or the scores are wrong.
    </p>
    <p class="mute" style="font-size:.9rem;margin:.2rem 0 .8rem">
      <?= $tsCol ? '✅' : '❌' ?> businesses.toutify_sites &nbsp;·&nbsp;
      <b><?= number_format($tsLinked) ?></b> listing<?= $tsLinked === 1 ? '' : 's' ?> linked to a Toutify website
      &nbsp;·&nbsp; <b><?= number_format($tsSaved) ?></b> with sites saved
    </p>
    <?php if (!$tsCol): ?>
      <p class="mute" style="font-size:.9rem">Add the column first — the button above, or
        <code>database/upgrade-hostinger.sql</code>.</p>
    <?php elseif ($tsLinked === 0): ?>
      <p class="mute" style="font-size:.9rem">No listing carries a Toutify website id yet, so there is
        nothing to match on. <code>scripts/toutify-listings.php</code> is what sets them.</p>
    <?php else: ?>
      <?php // By web address first: it is the one that reaches every listing
            // rather than only the ones pushed to Toutify, so it is the one
            // that makes the score right, and it needs no credentials. ?>
      <form method="post" style="margin:0 0 10px">
        <?= csrf_field() ?>
        <?php // "to go" only while a pass is part-way through. A cursor back
              // at zero is a finished pass, not an untouched one, and the
              // difference is the timestamp. ?>
        <?php $tsPass = (int)setting('toutify_sites_pass_at', '0'); ?>
        <button class="btn btn-primary" name="action" value="toutify_sites_by_url">
          Refresh by web address<?= $tsCur > 0 && $tsLeft > 0 ? ' (' . number_format($tsLeft) . ' to go)' : '' ?>
        </button>
        <?php if ($tsCur === 0 && $tsPass > 0): ?>
          <span class="mute" style="margin-left:8px;font-size:.84rem">last full pass
            <?= e(date('j M Y, H:i', $tsPass)) ?></span>
        <?php endif; ?>
        <span class="mute" style="margin-left:10px;font-size:.88rem">
          Asks Toutify about each of the <?= number_format($tsWeb) ?> listing<?= $tsWeb === 1 ? '' : 's' ?>
          with a web address. Runs for 20 seconds at a time and remembers where it got to — press it again
          until it says the whole directory is done. A listing Toutify cannot be reached about is left alone.
        </span>
      </form>
      <?php if ($tsLinked > 0): ?>
      <form method="post" style="margin:0">
        <?= csrf_field() ?>
        <button class="btn btn-ghost" name="action" value="toutify_sites_refresh">Refresh by Toutify website id</button>
        <button class="btn btn-ghost" name="action" value="toutify_sites_dry">Dry run</button>
        <span class="mute" style="margin-left:10px;font-size:.88rem">Only the
          <?= number_format($tsLinked) ?> listing<?= $tsLinked === 1 ? '' : 's' ?> already pushed to Toutify.
          Needs the client secret.</span>
      </form>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <?php if (toutify_mode() !== 'off'): ?>
    <div class="table-wrap table-narrow">
      <table class="table">
        <?php foreach ($tfB as [$what, $ok, $note]): ?>
          <tr><td style="white-space:nowrap"><?= $ok ? '✅' : '❌' ?> <?= e($what) ?></td>
              <td class="mute" style="font-size:.86rem"><?= e($note) ?></td></tr>
        <?php endforeach; ?>
      </table>
    </div>
    <p class="mute ed-note">Redirect URI to register with Toutify, exactly:
      <code><?= e(site_url('/auth/toutify/callback')) ?></code> ·
      <a href="/auth/toutify/test" style="color:var(--accent)">open the test page</a></p>
  <?php endif; ?>
</div>

<div class="card card-pad ed-card">
  <h3>Google Analytics</h3>
  <?php $gaId = ga_measurement_id(); $gaSkip = setting('google_analytics_skip_staff', '1') === '1'; ?>
  <?php if ($gaId === ''): ?>
    <p class="mute ed-note">Not set up. The public pages load nothing from Google — no script, no cookie,
      no request. Add a Measurement ID in <a href="/superadmin/settings" style="color:var(--accent)">Settings</a>
      to start counting visits.</p>
  <?php else: ?>
    <p class="flash flash-success" style="margin:0 0 12px">Tracking as <code><?= e($gaId) ?></code> on the public site.</p>
    <?php // The question this exists to answer. Somebody sets analytics up,
          // clicks round their own site to check, sees nothing in Realtime, and
          // concludes it is broken — when it is doing exactly what they asked. ?>
    <?php if ($gaSkip): ?>
      <p class="mute ed-note"><strong>Your own visits are not being counted.</strong> Staff are excluded, which is
        the recommended setting — so checking Google's Realtime report while logged in here shows nothing.
        Open the site in a private window, or while logged out, to see yourself arrive.</p>
    <?php else: ?>
      <p class="mute ed-note">Staff visits <strong>are</strong> being counted. Your own moderation traffic is mixed
        into the figures for every listing you open; you can turn that off in
        <a href="/superadmin/settings" style="color:var(--accent)">Settings</a>.</p>
    <?php endif; ?>
    <p class="mute ed-note">The control panel is never counted — it has its own page head and no tag on it.</p>
  <?php endif; ?>
</div>

<div class="card card-pad ed-card">
  <h3>Stripe payments</h3>
  <p class="mute ed-note">Nobody reports a broken checkout — they close the tab. Everything the
    Upgrade buttons need is checked here, including the two price IDs, which are looked up in
    Stripe rather than just read back from Settings.</p>

  <?php if ($stripe['ready']): ?>
    <p class="flash flash-success" style="margin:0 0 12px">Stripe is set up and
      <?= $stripe['mode'] === 'live' ? 'taking real payments' : 'in test mode — cards are not charged' ?>.</p>
  <?php elseif ($stripe['mode'] === ''): ?>
    <p class="flash flash-error" style="margin:0 0 12px">No secret key, so every Upgrade button
      shows “Payments are not configured yet”. Add your keys to <code>app/config.php</code>.</p>
  <?php else: ?>
    <p class="flash flash-error" style="margin:0 0 12px">Something below is not finished. Until it is,
      a member who presses Upgrade will not be able to pay.</p>
  <?php endif; ?>

  <div class="table-wrap table-narrow">
    <table class="table">
      <tr><th></th><th>Needs</th><th>What is there</th><th>Fix</th></tr>
      <tr>
        <td style="font-size:1.1rem"><?= $stripe['mode'] !== '' ? '✅' : '❌' ?></td>
        <td><code>secret_key</code></td>
        <td class="mute"><?= $stripe['mode'] === '' ? 'not set'
              : ($stripe['mode'] === 'live' ? 'live key — real money' : 'test key — no money moves') ?></td>
        <td><?= $stripe['mode'] !== '' ? '<span class="mute">—</span>'
              : '<strong>Paste sk_… into app/config.php</strong>' ?></td>
      </tr>
      <?php foreach (['pro' => 'Pro', 'featured' => 'Featured'] as $k => $label): ?>
        <?php $p = $stripe['prices'][$k]; ?>
        <tr>
          <td style="font-size:1.1rem"><?= $p['ok'] && $p['recurring'] && $p['active'] ? '✅' : '❌' ?></td>
          <td><code><?= e($label) ?> price</code></td>
          <td class="mute">
            <?php if ($p['id'] === ''): ?>not set
            <?php elseif (!$p['ok']): ?>
              <code><?= e($p['id']) ?></code> — Stripe does not recognise this
            <?php else: ?>
              <?= e($p['label']) ?>
              <?php if (!$p['recurring']): ?> — one-off, not a subscription<?php endif; ?>
              <?php if (!$p['active']): ?> — archived in Stripe<?php endif; ?>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($p['id'] === ''): ?><strong>Settings → <?= e($label) ?> price ID</strong>
            <?php elseif (!$p['ok']): ?><strong>Copy the ID that starts <code>price_</code>, not <code>prod_</code></strong>
            <?php elseif (!$p['recurring']): ?><strong>Create it as a recurring monthly price</strong>
            <?php else: ?><span class="mute">—</span><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <tr>
        <td style="font-size:1.1rem"><?= $stripe['webhook'] ? '✅' : '❌' ?></td>
        <td><code>webhook_secret</code></td>
        <td class="mute"><?= $stripe['webhook'] ? 'set — renewals and cancellations will be recorded'
              : 'not set — upgrades still work, but a cancellation will never reach the site' ?></td>
        <td><?= $stripe['webhook'] ? '<span class="mute">—</span>'
              : '<strong>Add whsec_… to app/config.php</strong>' ?></td>
      </tr>
      <?php if ($stripe['mismatch']): ?>
        <tr>
          <td style="font-size:1.1rem">❌</td>
          <td><code>key vs price</code></td>
          <td class="mute">A <?= $stripe['mode'] === 'live' ? 'test' : 'live' ?>-mode price is configured
            under a <?= e($stripe['mode']) ?> key. Both halves are real; they are from different Stripes.</td>
          <td><strong>Copy the price IDs again with the same Test/Live toggle as your key</strong></td>
        </tr>
      <?php endif; ?>
    </table>
  </div>

  <p class="mute ed-note" style="margin-top:12px">
    Webhook endpoint to paste into Stripe → Developers → Webhooks:<br>
    <code><?= e($stripe['url']) ?></code><br>
    Send it <code>checkout.session.completed</code>, <code>customer.subscription.updated</code>
    and <code>customer.subscription.deleted</code>.
  </p>
</div>

<div class="card card-pad ed-card">
  <h3>Listing inspector</h3>
  <p class="mute ed-note">Type a business name or domain. This shows, card by card, whether the
    storefront will render it — and when it won't, whether that is because nothing is stored or
    because a rule hides it.</p>
  <form method="get" class="admin-search" style="margin-bottom:6px">
    <input type="text" name="listing" value="<?= e($probe) ?>" placeholder="e.g. ibzzz or ibzzz.com">
    <button class="btn btn-primary">Inspect</button>
  </form>

  <?php if ($probe !== '' && !$found && !$matches): ?>
    <p class="flash flash-error" style="margin:10px 0 0">No listing matches “<?= e($probe) ?>”.</p>
  <?php elseif ($matches): ?>
    <p class="mute" style="margin:10px 0 6px"><?= count($matches) ?> listings match “<?= e($probe) ?>”. Pick the one you mean —
      several can share a name, and inspecting the wrong one tells you nothing.</p>
    <div class="table-wrap">
      <table class="table">
        <tr><th>id</th><th>Name</th><th>Website</th><th>Tier</th><th>Status</th><th></th></tr>
        <?php foreach ($matches as $m): ?>
          <tr>
            <td class="faint"><?= (int)$m['id'] ?></td>
            <td><strong><?= e($m['name']) ?></strong></td>
            <td class="mute" style="word-break:break-all"><?= e($m['website']) ?></td>
            <td><?= e($m['tier']) ?></td>
            <td><?= e($m['status']) ?></td>
            <td><a class="btn btn-ghost btn-sm" href="/superadmin/diagnostics?listing=<?= (int)$m['id'] ?>">Inspect</a></td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
  <?php elseif ($found): ?>
    <div class="info-row"><span class="mute">Listing</span><span><strong><?= e($found['name']) ?></strong> (id <?= (int)$found['id'] ?>)</span></div>
    <div class="info-row"><span class="mute">Tier / status</span><span><?= e($found['tier']) ?> · <?= e($found['status']) ?></span></div>
    <div class="table-wrap" style="margin-top:10px">
      <table class="table">
        <tr><th></th><th>Storefront card</th><th>Why</th><th>Stored value</th></tr>
        <?php foreach ($cards as $c): ?>
          <tr>
            <td style="font-size:1.1rem"><?= $c['shown'] ? '✅' : '—' ?></td>
            <td><strong><?= e($c['name']) ?></strong></td>
            <td class="mute"><?= e($c['why']) ?></td>
            <td class="faint" style="word-break:break-all;font-size:.8rem"><?= $c['value'] === '' ? '' : e(mb_substr($c['value'], 0, 300)) ?></td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
  <?php endif; ?>
</div>

<div class="card card-pad ed-card">
  <h3>What listings actually hold</h3>
  <p class="mute ed-note">A storefront card only appears when there is something to put in it.
    A zero here means no listing has ever saved that, which is a data question, not a layout one.</p>
  <div class="info-row"><span class="mute">Live listings</span><span><?= (int)$stats['live'] ?></span></div>
  <div class="info-row"><span class="mute">With social profiles</span><span><?= (int)$stats['social'] ?></span></div>
  <div class="info-row"><span class="mute">With review-site links</span><span><?= $stats['reviews'] === null ? '<em class="mute">column missing — see above</em>' : (int)$stats['reviews'] ?></span></div>
  <div class="info-row"><span class="mute">With a logo</span><span><?= (int)$stats['logos'] ?></span></div>
  <div class="info-row"><span class="mute">With services</span><span><?= (int)$stats['services'] ?></span></div>
</div>
<?php require __DIR__ . '/_bottom.php'; ?>
