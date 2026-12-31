# Ike's Fast Site Search for SEO

Your SEO plugin knows which pages to hide and which words matter. Now your search does too. For Yoast, Rank Math, AIOSEO, SEOPress, The SEO Framework.

This is an add-on for Ike's Fast Site Search. It works with Yoast SEO, Rank Math, All in One SEO, SEOPress and The SEO Framework.

`readme.txt` is the wordpress.org listing. This file is for GitHub only.

## Develop

```bash
composer install   # coding standards and tests
composer lint      # WordPress standards, and compatibility with PHP 8.3 and up
composer fix       # fix what can be fixed automatically
composer test      # unit tests, without WordPress
bin/build          # dist/ikes-fast-site-search-for-seo.zip, holding exactly what wordpress.org gets
```

`.distignore` lists what stays out of the release.

### Tests in a real WordPress

Most tests need a site with Fast Site Search and an SEO plugin. Fast Site Search has to be a clone of its repository, because that
has the script that makes the site, and because these tests load its `tests/WordPress/helpers.php`. The database has to be empty and
have "test" in its name, because the tests empty it. With WP-CLI, and with both clones next to each other:

```bash
export DB_HOST=127.0.0.1 DB_USER=root DB_PASSWORD=root DB_NAME=wp_test
../ikes-fast-site-search/bin/test-site ../test-site
ln -s "$PWD" ../test-site/wp-content/plugins/
wp plugin install wordpress-seo --activate --path=../test-site
wp plugin activate ikes-fast-site-search-for-seo --path=../test-site
WP_TESTS_PATH=../test-site composer test:wordpress
```

The same tests run with each SEO plugin, so make a site for each of them: with `wordpress-seo`, `seo-by-rank-math`,
`all-in-one-seo-pack`, `wp-seopress` and `autodescription`. A sixth one with the first two of them runs the tests about two SEO plugins
at once. Tests about another SEO plugin than the active one are skipped. CI doesn't run these tests, only the others, the coding standards
and Plugin Check.

## Architecture

There is one bounded context, in the usual layers:

```text
src/
  Plugin.php          all hooks
  Seo/
    Domain/           what people enter for a post, and what has to be known of an SEO plugin; pure PHP
    Infrastructure/   one class for each SEO plugin, which knows how that one keeps it
    WordPress/        what the hooks do
```

**A page without a search loads two files and asks the database for nothing.** The same goes for a search that the index answers. That
is why the hooks are in `Plugin.php`, and not in a module of the context: everything else is loaded when there is something to do.
`tests/WordPress/LeanTest.php` opens pages with and without this plugin, and fails when there is any other difference.

All hooks are registered in every request, because any request may work on the index.

`tests/ArchitectureTest.php` fails when Domain uses WordPress or an outer layer.

### What is read from the SEO plugins

| | Hidden | Keyphrases | Title and description | Tested with |
|---|---|---|---|---|
| Yoast SEO | `_yoast_wpseo_meta-robots-noindex` is `1` | `_yoast_wpseo_focuskw`, and `_yoast_wpseo_focuskeywords` of Premium | `_yoast_wpseo_title`, `_yoast_wpseo_metadesc` | 29.1, 24.5 |
| Rank Math | `rank_math_robots` has `noindex`, unless that is usual for the type of post | `rank_math_focus_keyword` | `rank_math_title`, `rank_math_description` | 1.0.285, 1.0.272, 1.0.236 |
| All in One SEO | `robots_noindex` is 1 and `robots_default` is 0, in the table `aioseo_posts` | `focus_keyword`, `additional_keywords`, and `keyphrases` of version 4 | `title`, `description` | 5.0.7, 4.9.9 |
| SEOPress | `_seopress_robots_index` is `yes` | `_seopress_analysis_target_kw` | `_seopress_titles_title`, `_seopress_titles_desc` | 10.5.2, 8.0 |
| The SEO Framework | `exclude_local_search` is `1`, as long as the settings let that count | It has none | `_genesis_title`, `_genesis_description` | 5.2.3, 5.1.4 |

The older versions are tested on WordPress 6.5, where the newest Yoast SEO, Rank Math and The SEO Framework don't run. All in One SEO 4.9.9
is tested by hand, because the tests use REST routes that only version 5 has.

Only what somebody has chosen or typed for that very post counts. So noindex for a whole type of posts, or for the whole site, hides
nothing, and placeholders such as `%%title%%` are taken out of the texts.

- **Rank Math** copies noindex for a type into its posts as soon as something else is ticked there. Then nobody can tell whether it was
  chosen for this post, and it doesn't count.
- **SEOPress** before version 10.5 stored noindex in a post when somebody saved its tab "Advanced" while the whole type was on noindex. It looks
  like a choice, and SEOPress goes on treating it as one when the type isn't on noindex any more. So it counts here, too.
- **The SEO Framework** has a box of its own for the site's search. That one counts, and its noindex doesn't. It also takes these posts out of
  a search itself, before or after the database is asked. Both go on working. The second way alone has wrong totals and pages with gaps,
  and they are right when the index answers or this plugin has left the posts out already. The keyphrases of its extension Focus aren't read.
- **Two SEO plugins** can be active while a site moves from one to the other. Then both count: a post is hidden if one of them hides it, and
  it is found by the texts of both.

### Hidden posts

They aren't in the index, but the index doesn't answer every search. WordPress still answers a phrase in quotation marks, an -excluded word,
a search for nothing, which shows everything, the feed of the comments on what is found, a form that goes to `admin-post.php`, a search that
another plugin has changed, and all of them until there is an index. WooCommerce's Store API looks for the words itself. This plugin takes the
hidden posts out of all these searches, too. If it can't look up which posts are hidden, such a search finds nothing.

A list is no search, so it shows them: the blog, a category, and what REST gives without words.

People who may edit posts still find them in the admin and in the editor, and with an app that also asks for drafts or says that it edits, but
not on the site itself, nor with `wp post list --s=…`. Code that searches with `suppress_filters` finds them, too, which is usual for
`get_posts()`: it often looks for something that visitors never see, such as the page with a certain shortcode. And so does a search that goes
past `WP_Query`.

On a network, a page can search another site with `switch_to_blog()`. If that site uses another SEO plugin than the page's own site, WordPress
finds what is hidden there, for example when it answers a phrase. The index doesn't have it.

### Changes

What is saved in custom fields is followed with WordPress's own hooks, whoever saves it. For the rest there are hooks of the SEO plugins:
for the table of All in One SEO, for imports that go straight into the database, and for the settings of Rank Math and The SEO Framework
that change what counts. Some REST routes of All in One SEO have no hook, so they are known by their address. A post is only read again when
something has changed that is in the index, and not for a new score or the like.

Nobody hears of what a script writes straight into the database, nor of what is saved while this plugin or the SEO plugin is off for a moment.
So with Fast Site Search's hourly check all hidden posts are read again, which takes them out of the index if they are in it. Its daily check
looks again at the posts that aren't in the index, so it finds those that are no longer hidden. Only other texts go unnoticed then, because
the post itself is the same. Save such posts, call `do_action( 'ikes_fast_site_search_reindex', $post_ids )`, or make a new index.

Another SEO plugin is another version of the fields, so the index is made anew in the background.

## Hook

| Filter | What it changes | From when |
|---|---|---|
| `ikes_fast_site_search_for_seo_hidden_posts` | Which posts visitors don't find | when a post is read next; at once where WordPress answers |

It gets the IDs of posts that are hidden in the SEO plugin. This lets visitors find one of them, and hides another one:

```php
add_filter( 'ikes_fast_site_search_for_seo_hidden_posts', fn ( $post_ids ) => array( ...array_diff( $post_ids, array( 42 ) ), 108 ) );
```

After that, `do_action( 'ikes_fast_site_search_reindex', array( 42, 108 ) )` has these posts read again. Once is enough. The SEO Framework hides its
posts itself as well, whatever this filter says.

## What it costs

Measured on a desktop computer with WordPress 7.2, PHP 8.5 and MariaDB 10.11. The site had 10,000 posts of about 250 words, each with a
title and a description in the SEO plugin, and a keyphrase where the plugin has them, and 100 of them were hidden. These are medians, without
and with this plugin, measured in turns:

| | A new index | A search by the index | A phrase by WordPress |
|---|---|---|---|
| Yoast SEO | 5.0 → 5.7 s | 5.3 → 5.8 ms | 96 → 96 ms |
| Rank Math | 5.0 → 5.5 s | 6.6 → 7.1 ms | 93 → 111 ms |
| All in One SEO | 5.1 → 5.4 s | 5.3 → 5.8 ms | 95 → 93 ms |
| SEOPress | 5.2 → 5.6 s | 4.9 → 5.3 ms | 87 → 91 ms |
| The SEO Framework | 5.1 → 5.7 s | 6.9 → 6.8 ms | 92 → 95 ms |

- **A new index** takes longer because there is more text to read. When nobody has entered anything in the SEO plugin, it takes no longer.
- **A search by the index** needs no query more. It finds more posts, by the words in these texts.
- **A phrase** needs one query more, for the hidden posts. With 5,000 of them, in Yoast SEO, it took 91 ms instead of 83. With Rank Math it
  needs two, and the first one reads a list of choices that nearly every post has.
- **A phrase on a site with 100,000 posts**, 1,000 of them hidden, took 0.8 s. With this plugin it took as long with Yoast SEO, 0.96 s with
  Rank Math, and 1.1 s with All in One SEO, whose table has no database index for what is hidden.
- **A page without a search** takes less than 0.1 ms longer, of 24 ms.
- **The hourly look at all hidden posts** took 0.1 s for 1,000 of them, and 3.3 s for 50,000, with Yoast SEO. No visitor waits for it.
- **The SEO Framework's two ways** to leave posts out of a search are both faster beside the index: 13 and 17 ms instead of 33 and 42. A phrase,
  which WordPress still answers, took 95 to 99 ms instead of 92 to 96. Of these 3 ms, 0.8 are for this plugin.

## Release

1. Set the new version in `ikes-fast-site-search-for-seo.php` (the header and `VERSION`) and in the `Stable tag` of `readme.txt`, and add
   the version to the changelog there.
2. Commit, then tag the commit with the bare version and push both:

   ```bash
   git tag 1.0.0 && git push origin main 1.0.0
   ```

The release workflow builds the zip, runs Plugin Check, and attaches the zip to a GitHub release. Once the
`WPORG_APPROVED` variable is `true`, it also commits the release to the wordpress.org SVN repository.

Fast Site Search has to be on wordpress.org before the first release of this plugin, because Plugin Check gets it from there.

## Publish on wordpress.org

1. Submit the zip from a release at <https://wordpress.org/plugins/developers/add/>. The account needs two-factor
   authentication, and the plugin directory reviews one new plugin per author at a time.
2. After approval, create an SVN password in the wordpress.org account settings and store the credentials here:

   ```bash
   gh secret set SVN_USERNAME
   gh secret set SVN_PASSWORD
   gh variable set WPORG_APPROVED --body true
   ```

3. Run the release workflow again for the approved tag, or push the next one.

Put the listing's images in `.wordpress-org/`: `icon-256x256.png`, `banner-1544x500.png`, `screenshot-1.png`. They go
to the SVN `assets` directory with the next release, not into the plugin.
