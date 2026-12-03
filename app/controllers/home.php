<?php
// Homepage: hero search, categories, featured, a rotating category spotlight,
// the strongest profiles, new members, top locations.

$cats      = categories_all();
$featured  = featured_businesses(6);
$newest    = newest_businesses(6);
$topScored = best_scored_businesses(6);
// Twelve, from a category that has at least twelve live listings, so the
// block is four full rows of three. Falling back to six keeps the section on
// a directory where nothing has reached twelve yet — a ragged last row is
// worth more than a homepage block that quietly disappears.
$spotlight = spotlight_category(12, 12) ?: spotlight_category(12, 6);
$popCities = popular_cities(12);
$popStates = popular_states();
$popCtries = popular_countries();

$stats = [
    'listings'  => (int)scalar('SELECT COUNT(*) FROM businesses WHERE status = "live"'),
    'countries' => (int)scalar('SELECT COUNT(*) FROM countries'),
    'categories'=> count($cats),
];

$site = setting('site_name');
$meta = [
    'title'       => "$site — free AI-powered promotion for your small business",
    'description' => "Join $site free and let AI build your business page in seconds. Get found on Google, ChatGPT, Claude and Perplexity — plus reviews, photos, social links and analytics. 100% free to join.",
    'canonical'   => site_url('/'),
    'jsonld'      => [jsonld_website(), jsonld_organization()],
];

view('home', compact('meta', 'cats', 'featured', 'newest', 'topScored', 'spotlight',
                     'popCities', 'popStates', 'popCtries', 'stats'));
