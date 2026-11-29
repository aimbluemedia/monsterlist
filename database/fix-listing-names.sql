-- ---------------------------------------------------------------------------
-- MonsterList — listings named after a person instead of the business.
--
-- Toutify holds two names against a member: Business name ("Top Hat
-- Chauffeurs") and Contact name ("Darko B"). Somewhere upstream the contact
-- name reached the listing, so storefronts are headed with a person's name.
--
-- app/controllers/toutify.php repairs these by itself the next time Toutify
-- sends a website.updated for them. This is for the ones that are wrong now
-- and may not get another event for a while.
--
-- SAFE TO RUN TWICE. The second run matches nothing, because by then no
-- listing is named after its owner any more.
--
-- IT DOES NOT TOUCH THE SLUG, so every existing link, sitemap entry and
-- search result still works. The page will be headed "Top Hat Chauffeurs" at
-- a URL ending /darko-b. If you want the URLs renamed too, say so — that is
-- a redirect job, not an UPDATE, or the old links start 404ing.
-- ---------------------------------------------------------------------------

-- 1. LOOK FIRST. Every listing whose name is its owner's contact name, and
--    what it would be renamed to. Run this on its own and read it.
SELECT b.id,
       b.slug,
       b.name          AS called_now,
       u.business_name AS would_become,
       u.id            AS owner_id
FROM businesses b
JOIN users u ON u.id = b.owner_id
WHERE u.business_name IS NOT NULL
  AND TRIM(u.business_name) <> ''
  AND TRIM(b.name) = TRIM(u.name)
  AND TRIM(u.name) <> TRIM(u.business_name);


-- 2. THEN RENAME. Same conditions exactly, so it changes the rows above and
--    no others. Nothing else on the listing is touched.
UPDATE businesses b
JOIN users u ON u.id = b.owner_id
SET b.name = TRIM(u.business_name)
WHERE u.business_name IS NOT NULL
  AND TRIM(u.business_name) <> ''
  AND TRIM(b.name) = TRIM(u.name)
  AND TRIM(u.name) <> TRIM(u.business_name);


-- 3. CHECK. Should return no rows.
SELECT b.id, b.name, u.name AS contact_name
FROM businesses b
JOIN users u ON u.id = b.owner_id
WHERE TRIM(b.name) = TRIM(u.name)
  AND u.business_name IS NOT NULL
  AND TRIM(u.business_name) <> ''
  AND TRIM(u.name) <> TRIM(u.business_name);
