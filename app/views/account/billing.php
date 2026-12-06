<?php
// Plan & billing, from the member's side.
//
// Two things were missing here. The page named the plan but never its price,
// so "Current plan: Pro" told a member nothing about what leaves their account
// each month, and the only way to find out was the public pricing page. And
// upgrading went straight to Stripe from inside a member area whose every
// other account action now happens on Toutify.
//
// So: the prices are on the page, drawn from the same plans() the site
// enforces — change one in Settings and this changes with it — and the upgrade
// buttons go to Toutify, which owns the account the plan hangs off.
//
// Stripe is NOT gone. A member who subscribed here before keeps that
// subscription and the portal that manages it, which is why the portal button
// below appears only for someone who actually has one. Taking it away would
// leave them no way to change their card or cancel.
$bpNow   = (string)$u['plan'];
$bpTk    = token_rules($bpNow);
$bpBy    = trim(setting('site_byline', 'Toutify')) ?: 'Toutify';
$bpPrice = function (array $p): string {
    return $p['price'] > 0 ? '$' . number_format($p['price'], 0) : '$0';
};
?>
<div class="wrap dash">
  <?php require __DIR__ . '/_nav.php'; ?>
  <div>
    <h1>Plan &amp; billing</h1>

    <div class="card card-pad bp-now">
      <div class="bp-now-main">
        <span class="bp-now-label">Your plan</span>
        <b class="bp-now-name"><?= e(plan_public_label($bpNow)) ?></b>
        <span class="bp-now-price">
          <?= $plan['price'] > 0
                ? '$' . number_format($plan['price'], 0) . ' <small>a month</small>'
                : 'Free <small>forever</small>' ?>
        </span>
      </div>
      <p class="mute bp-now-blurb"><?= e($plan['blurb']) ?></p>
      <div class="bp-now-facts">
        <span><b><?= number_format((int)$bpTk['grant']) ?></b> tokens a month</span>
        <span><b><?= (int)$bpTk['promos_max'] ?></b> promotions a month</span>
        <?php if ($subRow): ?>
          <span>Status <b><?= e(ucfirst((string)$subRow['status'])) ?></b></span>
          <?php if ($subRow['current_period_end']): ?>
            <span>Renews <b><?= e(date('M j, Y', strtotime((string)$subRow['current_period_end']))) ?></b></span>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>

    <h2 class="bp-head">All plans</h2>
    <p class="mute bp-sub">
      One listing per account on every plan — what you pay for is how much that listing can do.
      Your membership is billed on your <?= e($bpBy) ?> account, so upgrading happens there.
    </p>

    <div class="bp-plans">
      <?php foreach (plan_ladder() as $bpKey): ?>
        <?php
        $bpP     = plans()[$bpKey];
        $bpIsNow = $bpKey === $bpNow;
        $bpUp    = plan_rank($bpKey) > plan_rank($bpNow);
        // The same bullets as the public pricing page, from the same
        // function: a member comparing the two should not find them
        // describing different products.
        $bpFeat  = plan_card_features($bpKey);
        ?>
        <div class="card bp-card<?= $bpIsNow ? ' bp-card-now' : '' ?><?= $bpKey === 'pro' ? ' bp-card-pop' : '' ?>">
          <?php if ($bpIsNow): ?>
            <span class="bp-ribbon bp-ribbon-now">Your plan</span>
          <?php elseif ($bpKey === 'pro'): ?>
            <span class="bp-ribbon">Most popular</span>
          <?php endif; ?>

          <h3 class="bp-name"><?= e(plan_public_label($bpKey)) ?></h3>
          <div class="bp-price">
            <?= e($bpPrice($bpP)) ?><small><?= $bpP['price'] > 0 ? '/month' : ' forever' ?></small>
          </div>
          <p class="mute bp-lead"><?= e([
            'free'     => 'Be findable. Your business, in the directory.',
            'pro'      => 'The same listing, turned into a full storefront.',
            'featured' => 'Top of the page — and we write the marketing.',
          ][$bpKey] ?? $bpP['blurb']) ?></p>

          <ul class="bp-feat">
            <?php foreach ($bpFeat as [$bpOn, $bpTxt]): ?>
              <li<?= $bpOn ? '' : ' class="bp-off"' ?>><?= e($bpTxt) ?></li>
            <?php endforeach; ?>
          </ul>

          <?php if ($bpIsNow): ?>
            <span class="btn btn-block bp-btn bp-btn-now" aria-disabled="true">You are on this plan</span>
          <?php elseif ($bpUp): ?>
            <a class="btn btn-primary btn-block bp-btn" href="<?= e(toutify_upgrade_url($bpKey)) ?>" rel="noopener">
              Upgrade on <?= e($bpBy) ?> &#8599;
            </a>
          <?php else: ?>
            <span class="btn btn-block bp-btn bp-btn-had">Included in your plan</span>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>

    <p class="bp-foot">
      Prices are per month and include tax where it applies. Nothing you have written is lost
      when you change plan. <a href="/pricing">See the full comparison &rarr;</a>
    </p>

    <div class="card card-pad bp-manage">
      <h3>Manage your membership</h3>
      <p class="mute">
        Your plan, card and invoices sit on your <?= e($bpBy) ?> account — one login for
        MonsterList and every other tool that comes with it.
      </p>
      <p class="bp-manage-btns">
        <a class="btn btn-ghost" href="<?= e(toutify_members_url()) ?>" rel="noopener">
          Open <?= e($bpBy) ?> &#8599;
        </a>
      </p>
      <?php if ($subRow): ?>
        <?php // Subscribed through MonsterList before billing moved. Their card
              // and cancellation still live in Stripe, so the door stays open. ?>
        <div class="bp-stripe">
          <p class="mute">
            You have an older subscription billed by MonsterList through Stripe. Change your
            card or cancel it here.
          </p>
          <form method="post" action="/stripe/portal"><?= csrf_field() ?>
            <button class="btn btn-ghost btn-sm">Open billing portal</button>
          </form>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
