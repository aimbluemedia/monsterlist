<?php require __DIR__ . '/_top.php'; ?>
<div class="section-head">
  <h1><?= e($m['name'] ?: $m['email']) ?></h1>
  <a class="btn btn-ghost" href="/superadmin/members">← All members</a>
</div>

<?php // What this page is for now: who the account is, what they have listed,
      // and getting rid of it. Plan and tokens moved to the listing editor —
      // they are decisions taken while looking at the listing they affect, and
      // they were two clicks away from anything that showed you why. ?>
<div class="card card-pad ed-card">
  <h3>Login</h3>
  <div class="info-row"><span class="mute">Email</span><span><?= e($m['email']) ?></span></div>
  <?php if (!empty($m['website'])): ?>
    <div class="info-row"><span class="mute">Domain at sign-up</span><span><?= e((string)$m['website']) ?></span></div>
  <?php endif; ?>
  <div class="info-row"><span class="mute">Joined</span><span><?= e(date('j M Y', strtotime((string)$m['created_at']))) ?></span></div>
  <div class="info-row"><span class="mute">Status</span>
    <span><span class="badge badge-<?= $m['status'] === 'active' ? 'live' : 'rejected' ?>"><?= e($m['status']) ?></span></span></div>
  <?php if (tokens_ready()): ?>
    <div class="info-row"><span class="mute">Tokens</span><span><strong><?= number_format((int)$m['token_balance']) ?></strong></span></div>
  <?php endif; ?>
</div>

<?php // ---------------------------------------------------------------
      // Domains, and what Toutify says about each.
      //
      // These used to be four buttons staff clicked by hand, captioned
      // "Toutify does not report these yet". It does now: the same live
      // lookup the storefront and the member area use, keyed on a web
      // address. Which is why the addresses are on this page at all — a
      // member with no listing has none, and without one there is nothing
      // to look up and every tool reads off for no reason.
      $mdBy = trim(setting('site_byline', 'Toutify')) ?: 'Toutify';
?>
<div class="card card-pad ed-card">
  <div class="md-head">
    <h3>Websites &amp; <?= e($mdBy) ?> tools</h3>
    <span class="mute">Live from <?= e($mdBy) ?>, by web address. Not set here.</span>
  </div>

  <?php if (!$mDomains): ?>
    <p class="mute md-empty">No web address on this account yet, so there is nothing to ask
      <?= e($mdBy) ?> about. Add one below and the tools fill themselves in.</p>
  <?php endif; ?>

  <?php foreach ($mDomains as $md): ?>
    <div class="md-dom">
      <div class="md-dom-head">
        <a class="md-host" href="https://<?= e($md['host']) ?>" rel="noopener"><?= e($md['host']) ?> &#8599;</a>
        <span class="md-from"><?= e($md['from']) ?></span>
        <?php
          // Dropped only where intake owns the row and nothing was built
          // from it. A domain that came off a listing is removed by editing
          // that listing, not from here.
          $mdQ = $mQueued[mb_strtolower($md['host'])] ?? null;
        ?>
        <?php // queue_id, not id — intake_member_domains() renames it,
              // because it also reports domains that never went through the
              // queue and those have no intake row to point at. It is 0 for
              // those, which is also the right answer to "can this be
              // removed from here": no. ?>
        <?php if ($mdQ && empty($mdQ['biz_id']) && !empty($mdQ['queue_id'])): ?>
          <form method="post" class="md-drop"><?= csrf_field() ?>
            <input type="hidden" name="action" value="drop_domain">
            <input type="hidden" name="domain_id" value="<?= (int)$mdQ['queue_id'] ?>">
            <button class="btn btn-sm btn-ghost">Remove</button>
          </form>
        <?php endif; ?>
      </div>

      <?php if (!$md['cards']): ?>
        <p class="mute md-none"><?= e($mdBy) ?> could not be reached, and nothing was cached
          for this address.</p>
      <?php else: ?>
        <div class="md-tools">
          <?php foreach ($md['cards'] as $mdC): ?>
            <span class="md-tool<?= $mdC['active'] ? ' on' : '' ?>">
              <span class="md-tool-ico"><?= toutify_service_icon($mdC['key']) ?></span>
              <span class="md-tool-txt">
                <b><?= e($mdC['name']) ?></b>
                <i><?= $mdC['active'] ? 'Active' : 'Not active' ?></i>
              </span>
            </span>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>

  <?php if (toutify_owns_website($m)): ?>
    <?php // Linked to Toutify and Toutify has given an address, so that is
          // the address — the same one on every site in the family. Adding
          // another here would not change the listing's, which is read from
          // Toutify, so the form would be a lever connected to nothing. ?>
    <p class="md-locked">
      <b><?= e(normalize_domain((string)$m['website']) ?: (string)$m['website']) ?></b>
      comes from <?= e($mdBy) ?> and is used on every site in the family.
      It is changed on <?= e($mdBy) ?>, not here.
    </p>
  <?php elseif (is_superadmin()): ?>
    <form method="post" class="md-add"><?= csrf_field() ?>
      <input type="hidden" name="action" value="add_domain">
      <label class="lbl" for="md-new">Add a website</label>
      <div class="md-add-row">
        <input id="md-new" type="text" name="domain" placeholder="acme.com" autocomplete="off" required>
        <button class="btn btn-primary">Add</button>
      </div>
      <p class="faint md-add-note">One account can have several. A domain already listed, queued
        for somebody else, or registered to another account is refused with the reason.</p>
    </form>
  <?php endif; ?>
</div>

<div class="card card-pad ed-card">
  <h3>Listings <span class="mute" style="font-weight:400">(<?= count($listings) ?>)</span></h3>
  <p class="mute ed-note">Plan and tokens are set on a listing's own page — open one below.
    They belong to the account rather than the listing, so changing them there changes them
    for all of these.</p>
  <?php if (!$listings): ?>
    <p class="mute" style="margin:0">This member has no listings yet.
      Plan and tokens are set from a listing's page, so there is nowhere to set them until
      they have one.</p>
  <?php else: ?>
    <div class="table-wrap table-narrow">
      <table class="table">
        <tr><th>Business</th><th>Website</th><th>Status</th><th>Tier</th><th></th></tr>
        <?php foreach ($listings as $l): ?>
          <tr>
            <td>
              <strong><?= e($l['name']) ?></strong>
              <br><small class="mute"><?= e($l['category_label'] ?? '—') ?><?= $l['city_name'] ? ' · ' . e($l['city_name']) : '' ?></small>
            </td>
            <td class="intake-domain"><?= e((string)$l['website']) ?></td>
            <td><span class="badge badge-<?= e($l['status']) ?>"><?= e($l['status']) ?></span></td>
            <td><?= e(ucfirst((string)$l['tier'])) ?></td>
            <td style="white-space:nowrap">
              <?php if ($l['status'] === 'live' && $l['city_id']): ?>
                <a class="btn btn-sm btn-ghost" href="<?= e(business_path($l)) ?>">View</a>
              <?php endif; ?>
              <a class="btn btn-sm btn-primary" href="/superadmin/listings/edit?id=<?= (int)$l['id'] ?>&back=all">Edit</a>
            </td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php if ($history): ?>
  <div class="card card-pad ed-card">
    <h3>Monthly service</h3>
    <div class="table-wrap table-narrow">
      <table class="table">
        <tr><th>Month</th><th>Plan</th><th>Due</th><th>Status</th></tr>
        <?php foreach ($history as $h): ?>
          <tr>
            <td><?= e(date('F Y', strtotime($h['month'] . '-01'))) ?></td>
            <td><?= e(plan_public_label((string)$h['plan'])) ?></td>
            <td><?= e(date('j M', strtotime((string)$h['due_on']))) ?></td>
            <td><?= $h['done_at']
                  ? '<span class="badge badge-live">done ' . e(date('j M', strtotime((string)$h['done_at']))) . '</span>'
                  : '<span class="badge badge-pending">open</span>' ?></td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
  </div>
<?php endif; ?>

<div class="card card-pad ed-card">
  <h3>Danger</h3>
  <form method="post" action="/superadmin/members" style="display:inline"><?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
    <input type="hidden" name="action" value="suspend">
    <input type="hidden" name="back_to" value="1">
    <button class="btn btn-sm btn-ghost" data-confirm="<?= $m['status'] === 'active' ? 'Suspend' : 'Reactivate' ?> <?= e($m['email']) ?>?">
      <?= $m['status'] === 'active' ? 'Suspend account' : 'Reactivate account' ?>
    </button>
  </form>
  <form method="post" action="/superadmin/members" style="display:inline"><?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
    <input type="hidden" name="action" value="delete">
    <button class="btn btn-sm ls-del" data-confirm="Delete <?= e($m['email']) ?>? Their listings stay, unclaimed.">Delete account</button>
  </form>
</div>
<?php require __DIR__ . '/_bottom.php'; ?>
