<?php
// One of the three sister-tool pages: Customer Reviews, Lead Form, Content
// Studio. Everything that differs between them is in $slot, from
// embed_slots() — so the three are one page and cannot drift apart.
$tlBy    = trim(setting('site_byline', 'Toutify')) ?: 'Toutify';
// Is there an address to ask Toutify about at all?
$tlKnown = (bool)member_domains($u);
?>
<div class="wrap dash">
  <?php require __DIR__ . '/_nav.php'; ?>
  <div>

    <div class="card card-pad tl-head">
      <span class="tl-ico"><?= toutify_service_icon($slot['service']) ?></span>
      <div>
        <h1><?= e($slot['label']) ?></h1>
        <p class="tl-blurb"><?= e($slot['blurb']) ?></p>
        <div class="tl-actions">
          <?php // Toutify's member area, not the product's own site: the
                // member is already paying for it and wants the switch. Not
                // guarded on the product's address being known, because this
                // one is built from the issuer and is always there. ?>
          <a class="btn btn-primary" href="<?= e(toutify_members_url()) ?>" rel="noopener">
            <?= $active ? 'Open' : 'Get' ?> <?= e($slot['product']) ?> &#8599;</a>
          <?php // Three states, not two. Without a web address on the
                // account nobody has asked Toutify anything, and "Not active
                // yet" would be asserting a fact that has not been checked. ?>
          <span class="tl-state<?= $active ? ' on' : ($tlKnown ? '' : ' tl-unknown') ?>">
            <i aria-hidden="true"></i><?php
              $tlDom = toutify_member_domain($u);
              echo $active ? 'Active on ' . e($tlDom)
                 : ($tlKnown ? 'Not active on ' . e($tlDom) : 'No website on your account yet'); ?>
          </span>
        </div>
      </div>
    </div>

    <?php if (!$active): ?>
      <?php // Not switched on. The field below still works — somebody may
            // have a snippet before this site has heard about it — but the
            // page leads with how to get one rather than with an empty box. ?>
      <div class="card card-pad tl-join">
        <h2>Get <?= e($slot['product']) ?> free</h2>
        <p>It is included with your <?= e($tlBy) ?> membership — the same account you already
          use here. Switch it on, set it up, then come back and paste the code in below.</p>
        <ol class="tl-steps">
          <li>Open <?= e($slot['product']) ?> and switch it on for
            <?= $biz && trim((string)$biz['website']) !== '' ? '<b>' . e(display_host($biz['website'])) . '</b>' : 'your website' ?>.</li>
          <li>Set it up there until it is doing what you want.</li>
          <li>Copy the embed code it gives you.</li>
          <li>Paste it into the box below. It appears on your storefront straight away.</li>
        </ol>
        <a class="btn btn-primary" href="<?= e(toutify_members_url()) ?>" rel="noopener">
          Go to <?= e($slot['product']) ?> &#8599;</a>
      </div>
    <?php endif; ?>

    <div class="card card-pad">
      <h2><?= e($slot['field']) ?></h2>
      <p class="mute" style="margin-top:0"><?= e($slot['help']) ?></p>

      <?php // No listing is not a reason to withhold the box. The snippet
            // belongs to the account; it simply has nowhere to appear until
            // there is a storefront, and the line below says so rather than
            // sending somebody away and losing what they came to paste. ?>
      <?php if (!$biz): ?>
        <p class="flash flash-info" style="margin:0 0 14px">You can paste this in now. It will
          appear once you have added your business and the listing is live &mdash;
          <a href="/members/listings/new" style="font-weight:700">add it here</a>.</p>
      <?php endif; ?>

      <?php if (!embeds_ready()): ?>
        <?php // Code deployed, SQL not run. Say which, rather than failing on
              // save with a database error the member cannot act on. ?>
        <p class="flash flash-error" style="margin:0">This is not switched on yet — the site owner
          needs to run the latest database update. Nothing you paste here would be saved.</p>

      <?php else: ?>
        <?php if ($error !== ''): ?>
          <p class="flash flash-error"><?= e($error) ?></p>
        <?php endif; ?>

        <form method="post">
          <?= csrf_field() ?>
          <label class="lbl" for="snippet"><?= e($slot['field']) ?></label>
          <textarea id="snippet" name="snippet" rows="4" class="tl-code"
            placeholder="&lt;script src=&quot;https://&hellip;&quot;&gt;&lt;/script&gt;"><?= e($saved !== '' ? $saved : $current) ?></textarea>
          <p class="faint tl-note">
            Only code from the <?= e($tlBy) ?> tools is accepted
            (<?= e(implode(', ', embed_allowed_hosts())) ?>), and it must be an https address.
            We store the address out of your snippet and build the tag ourselves — so nothing
            pasted here can run anything else on your page. Leave the box empty and save to
            take it off your storefront.
          </p>
          <div class="tl-save">
            <button class="btn btn-primary">Save</button>
            <?php if ($current !== ''): ?>
              <?php // Only once the listing is live and placed; business_path()
                    // needs the city, and a listing still waiting on one has
                    // no public address to send anybody to. ?>
              <?php if (!empty($biz['city_slug']) && ($biz['status'] ?? '') === 'live'): ?>
                <a class="btn btn-ghost" href="<?= e(business_path($biz)) ?>">See it on my storefront &rarr;</a>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        </form>
      <?php endif; ?>
    </div>

  </div>
</div>
