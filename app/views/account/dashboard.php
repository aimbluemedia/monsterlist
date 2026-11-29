<div class="wrap dash">
  <?php require __DIR__ . '/_nav.php'; ?>
  <div>
    <?php // No second greeting here. The banner above already says who is
          // logged in, which plan they are on and what their listing is
          // doing, and repeating all three in the first two lines of the
          // page made the screen open by telling you the same thing twice. ?>
    <div class="stat-row">
      <div class="card stat"><div class="n"><?= count($listings) ?></div><div class="l">Listings</div></div>
      <div class="card stat"><div class="n"><?= count(array_filter($listings, fn($l) => $l['status'] === 'live')) ?></div><div class="l">Live</div></div>
      <div class="card stat"><div class="n"><?= $plan['analytics'] ? (int)$stats['views'] : '—' ?></div><div class="l">Views (30d)</div></div>
      <div class="card stat"><div class="n"><?= $plan['analytics'] ? (int)$stats['clicks'] : '—' ?></div><div class="l">Website clicks (30d)</div></div>
    </div>
      <?php // The sister tools and whether this member has them active.
            //
            // The state is read here, not set: Toutify owns it. What Toutify
            // does not yet do is tell us — no claim and no webhook event
            // carries it — so until that changes the flags are set by staff,
            // and a card that is off links out to go and activate it.
            //
            // Shown whether or not users.toutify_tools exists. Without the
            // column every card reads Not active, which is true and still
            // useful — the member sees what the account covers and can click
            // through. toutify_tools_for() returns all-false for a row with no
            // such field, so nothing below needs to know either way.
            $dtTools = toutify_tools_for($u);
            $dtAll   = [];
            foreach (toutify_products() as $dtP) $dtAll[$dtP['key']] = $dtP;
            $dtBy    = trim(setting('site_byline', 'Toutify')) ?: 'Toutify';
      ?>
      <div class="card card-pad dt-card">
        <div class="dt-head">
          <h3>Your <?= e($dtBy) ?> tools</h3>
          <span>One account covers all of them. Switching one on happens on <?= e($dtBy) ?>.</span>
        </div>
        <div class="dt-grid">
          <?php foreach (toutify_tool_keys() as $dtKey): ?>
            <?php
              $dtD  = $dtAll[$dtKey] ?? null;
              if (!$dtD) continue;
              $dtOn = !empty($dtTools[$dtKey]);
            ?>
            <div class="dt-tool<?= $dtOn ? ' dt-on' : '' ?>">
              <span class="dt-ico"><?= toutify_icon($dtD['icon']) ?></span>
              <b><?= e($dtD['name']) ?></b>
              <em><?= e($dtD['short'] ?? '') ?></em>
              <span class="dt-state"><i></i><?= $dtOn ? 'Active' : 'Not active' ?></span>
              <?php if (!$dtOn && $dtD['url'] !== ''): ?>
                <a class="dt-go" href="<?= e($dtD['url']) ?>" rel="noopener">Activate &rarr;</a>
              <?php elseif (!$dtOn): ?>
                <span class="dt-go dt-go-off">Ask us to switch it on</span>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

    <div class="card card-pad">
      <h3>Recent listings</h3>
      <?php if (!$listings): ?>
        <p class="mute">No listings yet.</p>
        <a class="btn btn-primary" href="/members/listings/new">Create your first listing</a>
      <?php else: ?>
        <table class="table">
          <tr><th>Business</th><th>City</th><th>Status</th><th></th></tr>
          <?php foreach (array_slice($listings, 0, 5) as $l): ?>
            <tr>
              <td><strong><?= e($l['name']) ?></strong></td>
              <td><?= e($l['city_name'] ?? '—') ?></td>
              <td><span class="badge badge-<?= e($l['status']) ?>"><?= e($l['status']) ?></span></td>
              <td><a href="/members/listings/edit?id=<?= (int)$l['id'] ?>" style="color:var(--accent);font-weight:700">Edit</a></td>
            </tr>
          <?php endforeach; ?>
        </table>
      <?php endif; ?>
    </div>
  </div>
</div>
