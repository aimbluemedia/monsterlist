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
      <?php // The sister sites and whether this member's website is on them.
            //
            // Read from the SAME live call the storefront makes — one listing
            // per account, so one call, cached five minutes. It used to read
            // the staff-set member flags, which now disagree with the
            // storefront and with the steps below. Two different answers to
            // one question on one screen is worse than either answer.
            $dtBiz   = $listings[0] ?? null;
            // By member, not by listing: somebody who has not published a
            // listing yet still has a domain from sign-up or from intake, and
            // without it every tool here reads off for no reason.
            $dtCards = toutify_site_cards_for_member($u);
            // Whether we are in a position to know. With no web address on
            // the account there is nothing to ask Toutify about, and five
            // cards reading "Not active" state as fact something nobody has
            // checked — the member's own tools may well be on.
            $dtKnown = (bool)member_domains($u);
            $dtBy    = trim(setting('site_byline', 'Toutify')) ?: 'Toutify';

            $dtOn = $dtMeta = [];
            foreach ($dtCards as $dtC) { $dtOn[$dtC['key']] = $dtC['active']; $dtMeta[$dtC['key']] = $dtC; }

            // MonsterList is dropped from the member's own tool cards. The
            // storefront shows it because a visitor there is being told where
            // else this business appears; a member reading their MonsterList
            // dashboard already knows they are on MonsterList, and the row is
            // built for four.
            $dtTools = array_values(array_filter($dtCards, fn($c) => $c['key'] !== TOUTIFY_HERE));
      ?>

      <?php // -----------------------------------------------------------
            // What to do next, in order. Steps two to four are the sister
            // sites, so they tick themselves the moment Toutify says the
            // website is on one — nothing here to mark complete by hand,
            // and nothing that can claim done when it is not.
            //
            // Step one is this site's own: a listing is never finished, so
            // "done" is a MonsterScore worth having rather than a box.
            $dsTarget = 70;
            $dsScore  = $dtBiz ? monster_score($dtBiz) : 0;

            $dsSteps = [
              ['icon' => 'home', 'title' => 'Optimize your listing',
               'text' => 'Logo, photos, services, opening hours and a description that sells — '
                       . 'the fuller the page, the higher it ranks and the more of it an AI assistant can quote.',
               'done' => $dtBiz !== null && $dsScore >= $dsTarget,
               'note' => $dtBiz ? 'MonsterScore ' . $dsScore . ' of 100 — ' . $dsTarget . ' is the mark' : null,
               'cta'  => $dtBiz ? 'Improve my listing' : 'Add my business',
               'url'  => $dtBiz ? '/members/listings/edit?id=' . (int)$dtBiz['id'] : '/members/listings/new',
               'ext'  => false],

              ['icon' => 'star', 'title' => 'Add customer reviews', 'key' => 'promomonster',
               'text' => 'Ask every customer for a review and show what comes back. Reviews are the single '
                       . 'biggest thing a stranger reads before they call.'],

              ['icon' => 'form', 'title' => 'Add lead form', 'key' => 'leadcrazy',
               'text' => 'Turn the people already reading your page into quote requests, instead of hoping '
                       . 'they remember to ring.'],

              ['icon' => 'megaphone', 'title' => 'Add new content', 'key' => 'contentvendor',
               'text' => 'Posts and pages written for you on a schedule, so there is always something new '
                       . 'for search engines and customers to find.'],
            ];

            // Fill the three site-backed steps from the live answer.
            foreach ($dsSteps as $dsI => $dsS) {
              if (empty($dsS['key'])) continue;
              $dsC = $dtMeta[$dsS['key']] ?? null;
              $dsSteps[$dsI]['done'] = $dsC !== null && $dsC['active'];
              // Not done and not known are different, and only the first is
              // the member's to act on.
              if (!$dtKnown) $dsSteps[$dsI]['unknown'] = true;
              $dsSteps[$dsI]['note'] = null;
              $dsSteps[$dsI]['cta']  = 'Switch on ' . ($dsC['name'] ?? $dsS['title']);
              // The switch lives in Toutify's member area, not on the
              // product's front page, so that is where the step sends them.
              $dsSteps[$dsI]['url']  = toutify_members_url();
              $dsSteps[$dsI]['ext']  = true;
            }

            $dsDone = count(array_filter($dsSteps, fn($s) => !empty($s['done'])));
            $dsNext = null;
            foreach ($dsSteps as $dsI => $dsS) { if (empty($dsS['done'])) { $dsNext = $dsI; break; } }
      ?>
      <section class="ds">
        <span class="ds-flag">Start here first</span>
        <div class="ds-head">
          <div>
            <h2>Finish these <?= count($dsSteps) ?> steps to get found</h2>
            <p>Each one puts your business in front of more people — and they are all included
              in your <?= e($dtBy) ?> membership.</p>
          </div>
          <div class="ds-prog">
            <b><?= $dsDone ?> of <?= count($dsSteps) ?> done</b>
            <?php // aria-hidden: the bar is a picture of the number beside it,
                  // and a screen reader should hear "2 of 4 done" once. ?>
            <span class="ds-bar" aria-hidden="true">
              <i style="width:<?= (int)round($dsDone / count($dsSteps) * 100) ?>%"></i>
            </span>
          </div>
        </div>
        <div class="ds-grid">
          <?php foreach ($dsSteps as $dsI => $dsS): ?>
            <div class="ds-card<?= !empty($dsS['done']) ? ' ds-done' : '' ?><?= $dsI === $dsNext ? ' ds-next' : '' ?>">
              <?php if ($dsI === $dsNext): ?><span class="ds-badge">Do this next</span><?php endif; ?>
              <span class="ds-ico"><?= empty($dsS['key']) ? toutify_icon($dsS['icon']) : toutify_service_icon($dsS['key']) ?></span>
              <span class="ds-n">Step <?= $dsI + 1 ?></span>
              <h3><?= e($dsS['title']) ?></h3>
              <p><?= e($dsS['text']) ?></p>
              <?php if (!empty($dsS['done'])): ?>
                <span class="ds-chip ds-chip-done">&#10003; Done</span>
              <?php elseif (!empty($dsS['url'])): ?>
                <a class="ds-chip ds-chip-go" href="<?= e($dsS['url']) ?>"<?= !empty($dsS['ext']) ? ' rel="noopener"' : '' ?>>
                  <?= e($dsS['cta']) ?> &rarr;</a>
              <?php else: ?>
                <span class="ds-chip ds-chip-off">Ask us to switch it on</span>
              <?php endif; ?>
              <?php if (!empty($dsS['note'])): ?>
                <span class="ds-note"><?= e($dsS['note']) ?></span>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      </section>

      <div class="card card-pad dt-card">
        <div class="dt-head">
          <h3>Your <?= e($dtBy) ?> tools</h3>
          <?php if ($dtKnown): ?>
            <?php // Named, because a member with two addresses can have
                  // different tools on each and these are one address's. ?>
            <span>For <b><?= e(toutify_member_domain($u)) ?></b>. One account covers all of
              them; switching one on happens on <?= e($dtBy) ?>.</span>
          <?php else: ?>
            <span>Add your website and these fill themselves in &mdash; we ask
              <?= e($dtBy) ?> about your address, and there is not one on this account yet.</span>
          <?php endif; ?>
        </div>
        <div class="dt-grid">
          <?php foreach ($dtTools as $dtD): ?>
            <?php $dtIsOn = $dtD['active']; ?>
            <div class="dt-tool<?= $dtIsOn ? ' dt-on' : '' ?>">
              <span class="dt-ico"><?= toutify_service_icon($dtD['key']) ?></span>
              <b><?= e($dtD['name']) ?></b>
              <em><?= e($dtD['summary']) ?></em>
              <span class="dt-state<?= $dtKnown ? '' : ' dt-unknown' ?>"><i></i><?php
                echo $dtIsOn ? 'Active' : ($dtKnown ? 'Not active' : 'Not checked'); ?></span>
              <?php // One destination now, so no second branch: the member
                    // area is always there whether or not the product's own
                    // address came back in the live list. ?>
              <?php if (!$dtIsOn): ?>
                <a class="dt-go" href="<?= e(toutify_members_url()) ?>" rel="noopener">Activate &rarr;</a>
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
