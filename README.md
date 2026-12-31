# Ike's Fast Site Search for SEO

Your SEO plugin knows which pages to hide and which words matter. Now your search does too. For Yoast, Rank Math, AIOSEO, SEOPress, The SEO Framework.

This is a free add-on for [Ike's Fast Site Search](https://github.com/MFFunmaker/ikes-fast-site-search). You need both, and one of those SEO plugins.

## The problem

You've told your SEO plugin to keep the thank-you page out of Google. Then somebody searches on your own site, and there it is.

You've also written down which words people use when they look for a page. Your own search has never heard of them.

This add-on fixes both. There's nothing to set up, because it sees which SEO plugin you use.

## What you get

- **What you hide from search engines is hidden from your site's search too.** That's handy for thank-you pages, landing pages and tests. You still find them in the admin, so you can edit them.
- **Your keyphrases are searched.** So are the title and the description that you wrote for search engines.
- **It keeps up.** When you change something in your SEO plugin, the search follows by itself.
- **You decide what counts.** Under Settings > Fast Site Search you choose how much a word counts in these texts, or that they aren't searched.

It sends nothing anywhere, and it doesn't change anything in your SEO plugin.

## What counts as hidden

Only what you choose for a single post or page. If a whole type of content or the whole site is hidden from search engines, your own search goes on finding it.

The SEO Framework has a box for exactly this, "Exclude this page from all search queries on this site". With that plugin, only that box counts.

**Hidden doesn't mean secret.** Anybody with the address can still open the page, and it still shows up in menus, lists and categories. If nobody should see it, make it private or give it a password.

## Does it slow anything down?

Hardly. With 10,000 posts on a desktop computer, a search took 5 to 7 ms with the add-on and without it. On a page without a search, it doesn't ask the database for anything. A new index takes about a tenth longer, because there's more text to read.

[All the measurements](docs/DEVELOPING.md#what-it-costs) are in the docs.

## Can it replace another plugin?

Not your SEO plugin. It needs that one, and only reads what you've entered there.

If you have a plugin just to keep some pages out of your site's search, you may not need it anymore. That's true if they're the same pages that you hide from search engines.

## Install

You need WordPress 6.5 or newer and PHP 8.3 or newer. The plugin isn't on WordPress.org yet, so for now you install it by hand:

1. Install [Ike's Fast Site Search](https://github.com/MFFunmaker/ikes-fast-site-search#install) first. Its folder has to be called `ikes-fast-site-search`, or WordPress won't let you activate this one.
2. [Download the ZIP](https://github.com/MFFunmaker/ikes-fast-site-search-for-seo/archive/refs/heads/main.zip) of this add-on and unzip it.
3. Rename the folder from `ikes-fast-site-search-for-seo-main` to `ikes-fast-site-search-for-seo`.
4. Put it in `wp-content/plugins` and activate it in WordPress.

A new index is made in the background. Until it's ready, your visitors may still find what you've hidden. Settings > Fast Site Search shows how far it is.

This is version 0.1.0. It's new, so try it on a copy of your site first. When you turn it off, your visitors find all posts again.

## If a page is found and shouldn't be, or the other way around

Rank Math and older versions of SEOPress sometimes save "noindex" in a post when you didn't choose it for that post. [readme.txt](readme.txt) explains when that happens and what to do.

## For developers

[DEVELOPING.md](docs/DEVELOPING.md) tells how to run the tests, what is read from each SEO plugin, and how to hide or show a post with the add-on's filter.

## Questions and bugs

[Open an issue](https://github.com/MFFunmaker/ikes-fast-site-search-for-seo/issues). It helps to know which SEO plugin you use, its version, and what you've chosen there for the post.

## License

[GPL 2.0 or later](LICENSE), like WordPress.

Yoast SEO, Rank Math, All in One SEO, SEOPress and The SEO Framework belong to their owners. This add-on isn't connected to them or endorsed by them.
