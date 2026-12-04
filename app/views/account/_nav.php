<?php
// ---------------------------------------------------------------------------
// The member area's chrome: the Toutify welcome banner and the sidebar.
//
// Both live here, in the one file every member page already includes, so the
// fourteen views did not each have to be edited. The banner is the FIRST
// child of .dash and spans both grid columns, which puts it in a full-width
// row above the sidebar and the content without any of them knowing.
//
// Set $navBanner = false before requiring this to leave the banner out — the
// setup wizard does, because a step-by-step flow should not open with a
// welcome.
// ---------------------------------------------------------------------------

$cur = $_SERVER['REQUEST_URI'];
$is  = fn($p) => str_starts_with($cur, $p) ? 'active' : '';

// The balance rides along with the nav so it is on every page of the member
// area, not just the Tokens page. It is the number that decides whether a
// member can do the thing they came here to do, so it should never be a click
// away. current_user() is memoised, so this costs nothing extra.
$navU    = current_user();
$navPlan = $navU ? (string)$navU['plan'] : 'free';
$navBal  = $navU ? (int)$navU['token_balance'] : 0;
$navMax  = $navU ? promos_monthly_max($navPlan) : 0;
$navUsed = $navU ? promos_used_this_month((int)$navU['id']) : 0;
$navBy   = trim(setting('site_byline', 'Toutify')) ?: 'Toutify';
$navSite = setting('site_name');

// Icons as inline SVG: they inherit colour from the link, so the active and
// resting states need one copy rather than two, and there is no extra request.
$navIcon = function (string $n): string {
    $p = [
        'home'   => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5.5 9.5V20h13V9.5"/>',
        'list'   => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
        'rocket' => '<path d="M5 15l-2 6 6-2"/><path d="M9 19c6-1 11-6 12-16C11 4 6 9 5 15z"/>',
        'coin'   => '<circle cx="12" cy="12" r="9"/><path d="M12 7v10M9.5 9.5h4a1.5 1.5 0 010 3h-3a1.5 1.5 0 000 3h4"/>',
        'doc'    => '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4M9 13h6M9 17h6"/>',
        'chart'  => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'card'   => '<rect x="2.5" y="5" width="19" height="14" rx="2"/><path d="M2.5 10h19"/>',
        'cog'    => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M19.1 4.9L17 7M7 17l-2.1 2.1"/>',
        'out'    => '<path d="M15 4h4a1 1 0 011 1v14a1 1 0 01-1 1h-4"/><path d="M10 8l-4 4 4 4M6 12h10"/>',
    ];
    return isset($p[$n])
        ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" '
          . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p[$n] . '</svg>'
        : '';
};
?>

<?php if ($navU && ($navBanner ?? true)): ?>
  <?php
    // "Welcome back, Jim" — the first name only. The full name on a greeting
    // reads like a letter from a bank.
    $navFirst = trim(explode(' ', trim((string)$navU['name']))[0]);
    $navBiz   = trim((string)($navU['business_name'] ?? ''));
    $navCount = (int)scalar('SELECT COUNT(*) FROM businesses WHERE owner_id = ?', [(int)$navU['id']]);
    $navLive  = (int)scalar("SELECT COUNT(*) FROM businesses WHERE owner_id = ? AND status = 'live'", [(int)$navU['id']]);
    // One listing per account, so the status of "the" listing is a real thing
    // to report. None at all is the state the banner most needs to name.
    $navState = $navCount === 0 ? 'Not started yet' : ($navLive > 0 ? 'Live' : 'In review');
  ?>
  <section class="mb-hero">
    <div class="mb-hero-main">
      <p class="mb-eyebrow"><span aria-hidden="true"></span><?= e(strtoupper($navBy)) ?> MEMBER</p>
      <h1>Welcome back<?= $navFirst !== '' ? ', ' . e($navFirst) : '' ?></h1>
      <p class="mb-hero-sub">
        <?php if ($navBiz !== ''): ?><strong><?= e($navBiz) ?></strong> &middot; <?php endif; ?>
        <?= e($navSite) ?> is included with your <?= e($navBy) ?> membership.
      </p>
      <div class="mb-pills">
        <span class="mb-pill"><i>Plan</i><b><?= e(plan_public_label($navPlan)) ?></b></span>
        <?php if (tokens_ready()): ?>
          <span class="mb-pill"><i>Promotions left</i><b><?= max(0, $navMax - $navUsed) ?> of <?= (int)$navMax ?></b></span>
        <?php endif; ?>
        <span class="mb-pill"><i>Listing</i><b><?= e($navState) ?></b></span>
      </div>
    </div>
    <div class="mb-hero-side">
      <?php if ($navPlan !== 'featured'): ?>
        <a class="mb-btn mb-btn-solid" href="/members/billing">Upgrade my plan &rarr;</a>
      <?php endif; ?>
      <?php // Back to Toutify, through the issuer, so this follows the same
            // address the rest of the integration uses. ?>
      <a class="mb-btn mb-btn-ghost" href="<?= e(toutify_issuer() . '/') ?>" rel="noopener">
        <?= e($navBy) ?> dashboard &#8599;</a>
    </div>
  </section>
<?php endif; ?>

<div class="mb-side">
  <?php // The one thing a member is most likely to have come to do. It changes
        // with what they have: no listing means create one, a listing that is
        // not live yet means finish it. ?>
  <?php if ($navU): ?>
    <?php
      // website comes along for the tool links below, which ask Toutify
      // about this member's own address.
      $navBiz1 = row("SELECT id, status, website FROM businesses WHERE owner_id = ? ORDER BY id LIMIT 1",
                     [(int)$navU['id']]);
      [$navCtaTxt, $navCtaUrl] = !$navBiz1
          ? ['Add my business', '/members/listings/new']
          : (($navBiz1['status'] ?? '') !== 'live'
              ? ['Finish my listing', '/members/listings/edit?id=' . (int)$navBiz1['id']]
              : ['Promote my listing', '/members/promotions']);
    ?>
    <a class="mb-cta" href="<?= e($navCtaUrl) ?>"><span aria-hidden="true">+</span> <?= e($navCtaTxt) ?></a>
  <?php endif; ?>

  <?php
    // The three sister tools that get their own nav rows. Addresses come from
    // the same live list the dashboard and the storefront read, so a tool
    // that moves does not leave a dead link here; toutify_products() is the
    // fallback for the one case that list cannot cover, which is Toutify
    // never having been reachable and nothing cached.
    $navTools = [
      ['promomonster',  'Customer Reviews', 'star'],
      ['leadcrazy',     'Lead Form',        'form'],
      ['contentvendor', 'Content Studio',   'megaphone'],
    ];
    $navUrls = [];
    foreach (toutify_site_cards_for($navBiz1['website'] ?? null) as $navC) {
      if ($navC['url'] !== '') $navUrls[$navC['key']] = $navC['url'];
    }
    foreach (toutify_products() as $navP) {
      if (empty($navUrls[$navP['key']]) && $navP['url'] !== '') $navUrls[$navP['key']] = $navP['url'];
    }
  ?>

  <nav class="side-nav">
    <p class="mb-sec">Workspace</p>
    <a class="<?= $cur === '/members' ? 'active' : '' ?>" href="/members"><?= $navIcon('home') ?>Dashboard</a>
    <a class="<?= $is('/members/listings') ?>" href="/members/listings"><?= $navIcon('list') ?>My listings</a>
    <a class="<?= $is('/members/promotions') ?>" href="/members/promotions"><?= $navIcon('rocket') ?>Promotion engine</a>
    <a class="<?= $is('/members/tokens') ?>" href="/members/tokens"><?= $navIcon('coin') ?>Tokens</a>
    <a class="<?= $is('/members/analytics') ?>" href="/members/analytics"><?= $navIcon('chart') ?>Analytics</a>

    <?php // Their own heading, because every row under it leaves this site.
          // Mixed into Workspace they would look like pages here, and a nav
          // item that silently hands you to another domain is the kind of
          // thing people only notice after it has happened. ?>
    <?php if ($navUrls): ?>
      <p class="mb-sec"><?= e($navBy) ?> tools</p>
      <?php foreach ($navTools as [$navK, $navLabel, $navIc]): ?>
        <?php if (empty($navUrls[$navK])) continue; ?>
        <a class="mb-out" href="<?= e($navUrls[$navK]) ?>" rel="noopener">
          <?= toutify_service_icon($navK) ?><?= e($navLabel) ?>
          <span class="mb-out-mark" aria-hidden="true">&#8599;</span>
        </a>
      <?php endforeach; ?>
    <?php endif; ?>

    <p class="mb-sec">Account</p>
    <a class="<?= $is('/members/billing') ?>" href="/members/billing"><?= $navIcon('card') ?>Plan &amp; billing</a>
    <a class="<?= $is('/members/settings') ?>" href="/members/settings"><?= $navIcon('cog') ?>Settings</a>
    <a href="/logout"><?= $navIcon('out') ?>Log out</a>
  </nav>

  <?php if ($navU && tokens_ready()): ?>
    <a class="card card-pad tk-side" href="/members/tokens">
      <b><?= number_format($navBal) ?></b>
      <small>Token<?= $navBal === 1 ? '' : 's' ?></small>
      <span class="tk-side-note">
        <?= max(0, $navMax - $navUsed) ?> of <?= (int)$navMax ?> promotions left this month
      </span>
    </a>
  <?php endif; ?>

  <?php
    // What the one account actually covers. Written out rather than taken
    // from the live site list, because two of the six — the directories —
    // are not sites that list returns, and half a list from one source with
    // the rest bolted on would drift the first time either changed.
    $navCovers = ['SearchMonster', 'LeadCrazy', 'ContentVendor', 'PromoMonster',
                  'Free State Directories', 'Powerful Niche Directories'];
  ?>
  <a class="mb-promo" href="<?= e(toutify_issuer() . '/') ?>" rel="noopener">
    <?php // The emblem and the glow are decoration and say nothing a screen
          // reader needs; everything they imply is in the words below. ?>
    <span class="mb-promo-glow" aria-hidden="true"></span>

    <span class="mb-promo-top">
      <span class="mb-promo-seal" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
             stroke-linecap="round" stroke-linejoin="round"><path d="M13 2L4.5 13.5H11l-1 8.5 8.5-11.5H12z"/></svg>
      </span>
      <span class="mb-promo-brand"><?= e($navSite) ?><i>powered by <?= e($navBy) ?></i></span>
    </span>

    <b class="mb-promo-h">Activate<br>your account</b>
    <span class="mb-promo-sub"><i>Free</i> access to all of it</span>

    <ul>
      <?php foreach ($navCovers as $navCv): ?>
        <li><?= e($navCv) ?></li>
      <?php endforeach; ?>
    </ul>

    <span class="mb-promo-go">Activate on <?= e($navBy) ?> <i aria-hidden="true">&rarr;</i></span>
  </a>
</div>
