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
      <?php // The page's heading only on the dashboard, which has no other
            // one. Everywhere else the page supplies its own h1 and this
            // greeting is a banner, not a title — two h1s on one page leaves
            // a screen reader with no answer to "what is this page". ?>
      <?php $navH = $cur === '/members' ? 'h1' : 'p'; ?>
      <<?= $navH ?> class="mb-hero-h">Welcome back<?= $navFirst !== '' ? ', ' . e($navFirst) : '' ?></<?= $navH ?>>
      <p class="mb-hero-sub">
        <?php if ($navBiz !== ''): ?><strong><?= e($navBiz) ?></strong> &middot; <?php endif; ?>
        <?= e($navSite) ?> is included with your <?= e($navBy) ?> membership.
      </p>
      <div class="mb-pills">
        <?php // The price alongside the name. "Plan: Pro" on every page of the
              // member area never said what Pro costs, and the only place that
              // did was the public pricing page — which a member has to log out
              // of their own account to read as a stranger. ?>
        <?php $navPrice = (float)(plans()[$navPlan]['price'] ?? 0); ?>
        <span class="mb-pill"><i>Plan</i><b><?= e(plan_public_label($navPlan)) ?><?=
          $navPrice > 0 ? ' &middot; $' . number_format($navPrice, 0) . '/mo' : '' ?></b></span>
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
      <a class="mb-btn mb-btn-ghost" href="<?= e(toutify_members_url()) ?>" rel="noopener">
        <?= e($navBy) ?> dashboard &#8599;</a>
    </div>
  </section>
<?php endif; ?>

<div class="mb-side">
  <?php // The one thing a member is most likely to have come to do. Once
        // there is a live storefront, that is going and looking at it —
        // which is also the only state in which a storefront exists to go
        // to, so the two earlier states still have to make one first.
        //
        // The city columns come along because business_path() is built from
        // them, and the website because the tool links ask Toutify about it. ?>
  <?php if ($navU): ?>
    <?php
      $navBiz1 = row(
          "SELECT b.id, b.status, b.website, b.slug,
                  ci.slug AS city_slug, ci.country_code, ci.region_id, r.slug AS region_slug
             FROM businesses b
             LEFT JOIN cities ci ON ci.id = b.city_id
             LEFT JOIN regions r ON r.id = ci.region_id
            WHERE b.owner_id = ? ORDER BY b.id LIMIT 1", [(int)$navU['id']]);

      // A live listing still needs a city before it has a public address at
      // all — business_path() is built from one — so that is checked too
      // rather than assumed from the status.
      $navLive = $navBiz1 && ($navBiz1['status'] ?? '') === 'live' && !empty($navBiz1['city_slug']);

      // The mark changes with the action: a plus makes something, an arrow
          // goes somewhere. A plus on "View my storefront" would promise the
          // wrong thing.
      [$navCtaTxt, $navCtaUrl, $navCtaIco] = !$navBiz1
          ? ['Add my business',   '/members/listings/new', '+']
          : ($navLive
              ? ['View my storefront', business_path($navBiz1), '&rarr;']
              : ['Finish my listing',  '/members/listings/edit?id=' . (int)$navBiz1['id'], '&rarr;']);
    ?>
    <a class="mb-cta" href="<?= e($navCtaUrl) ?>"><span aria-hidden="true"><?= $navCtaIco ?></span> <?= e($navCtaTxt) ?></a>
  <?php endif; ?>

  <nav class="side-nav">
    <p class="mb-sec">Workspace</p>
    <a class="<?= $cur === '/members' ? 'active' : '' ?>" href="/members"><?= $navIcon('home') ?>Dashboard</a>
    <a class="<?= $is('/members/listings') ?>" href="/members/listings"><?= $navIcon('list') ?>My listings</a>
    <a class="<?= $is('/members/promotions') ?>" href="/members/promotions"><?= $navIcon('rocket') ?>Promotion engine</a>
    <a class="<?= $is('/members/tokens') ?>" href="/members/tokens"><?= $navIcon('coin') ?>Tokens</a>
    <a class="<?= $is('/members/analytics') ?>" href="/members/analytics"><?= $navIcon('chart') ?>Analytics</a>

    <?php // These three are pages here now, not links off the site. Each one
          // explains its tool, links out to it, and takes the snippet that
          // puts it on the storefront — so the row stays inside the site
          // and the trip to Toutify is a decision, not a side effect. ?>
    <p class="mb-sec"><?= e($navBy) ?> tools</p>
    <?php foreach (embed_slots() as $navS): ?>
      <a class="<?= $cur === $navS['path'] ? 'active' : '' ?>" href="<?= e($navS['path']) ?>">
        <?= toutify_service_icon($navS['service']) ?><?= e($navS['label']) ?></a>
    <?php endforeach; ?>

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
  <a class="mb-promo" href="<?= e(toutify_members_url()) ?>" rel="noopener">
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
