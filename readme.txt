=== Ike's Fast Site Search for SEO ===
Contributors: isaacborup
Tags: search, site search, seo, noindex, keyphrases
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Your SEO plugin knows which pages to hide and which words matter. Now your search does too. For Yoast, Rank Math, AIOSEO, SEOPress, The SEO Framework.

== Description ==

You tell your SEO plugin to keep your thank-you page out of search engines, but the search on your own site still finds it. And you write down which words people look for, but the search on your own site doesn't know them.

This add-on for Ike's Fast Site Search changes both:

* **What you hide stays hidden.** When you hide a post, a page or a product from search engines, visitors don't find it with your site's search either. That is what you want for thank-you pages, landing pages and tests.
* **What you write for search engines helps your visitors too.** They also find a post by its focus keyphrases, and by the title and the description that you wrote for search engines.

It works with Yoast SEO, Rank Math, All in One SEO, SEOPress and The SEO Framework. It sees which one you use, so there is nothing to set up. When you change something there, your site's search follows by itself.

= What counts as hidden =

Only what you choose for a single post or page. If you hide a whole type of content or your whole site from search engines, your site's own search goes on finding it.

The SEO Framework has a box just for this: "Exclude this page from all search queries on this site". With that plugin, this box is what counts.

In the admin you still find all posts, to edit them or to link to them.

= What is searched =

Only what somebody has typed for that very post. What an SEO plugin fills in by itself, such as the name of your site, is left out. Otherwise the name of your site would find all of your posts.

Under Settings > Fast Site Search you find "SEO keyphrases" and "SEO titles and descriptions". There you choose how much a word counts in them, or that they are not searched at all. As long as you change nothing, a word counts for more in a keyphrase than in a text, and for less than in a title. The SEO Framework has no keyphrases, and those of its extension Focus are not searched, so with it you only find the second one.

= It stays fast =

On a page without a search, the add-on loads two small files and asks the database for nothing.

A search takes about as long as before. For 10,000 posts on a desktop computer that was 5 to 7 milliseconds, with and without the add-on. A new index takes about a tenth longer, because there is more text to read: 5.4 to 5.7 seconds for these posts instead of 5.0 to 5.2.

WordPress still answers a search for a "quoted phrase" itself, which took about 90 milliseconds. With the add-on it took up to 6 milliseconds longer, and up to 18 with Rank Math. For 100,000 posts it took 0.8 seconds. With the add-on that stayed the same with Yoast SEO, and it was 1 second with Rank Math and 1.1 with All in One SEO.

Everything stays in your own database. The add-on sends nothing anywhere, and adds no scripts or styles to your pages.

= For developers =

`ikes_fast_site_search_for_seo_hidden_posts` filters the IDs of the posts that visitors don't find because they are hidden in the SEO plugin. Take one out, and visitors find it. Add one, and they don't:

`add_filter( 'ikes_fast_site_search_for_seo_hidden_posts', fn ( $post_ids ) => array_diff( $post_ids, array( 42 ) ) );`

After that, save the post, or have it read again once with `do_action( 'ikes_fast_site_search_reindex', 42 )`.

= Who is Ike? =

Ike builds WordPress plugins. He looks grumpy because he has seen what slow, bloated plugins do to good websites. He's actually a nice guy, and he builds the plugins he always wanted to have himself.

* **Fast.** The heavy work runs in the background, so your visitors don't have to wait for it.
* **Secure.** Ike has spent years writing secure PHP software. He checks every release for security holes before it goes out, and if somebody finds one anyway, fixing it comes first.
* **Private.** Ike doesn't want your data. If a plugin has to send something to another service, its page tells you what and why.
* **Complete.** You get all the features. It isn't a trial, and nothing is locked.
* **Easy.** Turn it on and it works. You can change the settings later if you want to.

== Installation ==

1. Install and activate Ike's Fast Site Search and your SEO plugin.
2. Install this add-on from the Plugins screen and activate it.
3. A new index is made in the background. Until it is ready, the old one answers searches, and visitors may still find what you have hidden. Settings > Fast Site Search shows how far it is.

It is tested with Yoast SEO 29.1, Rank Math 1.0.285, All in One SEO 5.0.7, SEOPress 10.5.2 and The SEO Framework 5.2.3, also in a shop with WooCommerce 11.4.2. On WordPress 6.5 it is also tested with the last versions that run there: Yoast SEO 24.5, Rank Math 1.0.272 and The SEO Framework 5.1.4.

== Frequently Asked Questions ==

= Does it change anything in my SEO plugin or in search engines? =

No. It only reads what you have saved there.

= Is a hidden post secret? =

No. It is only left out of your site's search. Whoever has its address can open it, and it is still shown in lists, menus and categories. To keep a post from people, make it private or give it a password.

= I have hidden a post, and it is still found. Why? =

* Only a choice for this very post counts, and not one for all posts of its type.
* Rank Math copies noindex into the posts of a type when the whole type is on noindex. Nobody can tell then whether you chose it for this post, so it doesn't count.
* With The SEO Framework only its box "Exclude this page from all search queries on this site" counts.
* Your theme or another plugin may show posts with a search of its own, which doesn't ask Fast Site Search.
* It was hidden by a tool that writes straight into the database, or it was saved while this add-on or your SEO plugin was off. Then it can take an hour.

= I have not hidden a post, and it is not found. Why? =

Look at what your SEO plugin says about the post itself. While all posts of a type are on noindex, Rank Math, and SEOPress before version 10.5, can store noindex in a single post too when you save it, and it stays there afterwards. When you change that for the post, visitors find it again.

= What happens when I change to another SEO plugin? =

While both are active, both count: a post is hidden if one of them hides it, and it is found by the texts of both. When you turn one of them off, a new index is made in the background from what the other one has.

= What happens when I turn the add-on off or delete it? =

Visitors find all posts again, as soon as the new index is ready. The same happens when you turn off your SEO plugin, until you turn it on again. When you delete the add-on, its own data is deleted too. Only what you have set for its texts under Settings > Fast Site Search stays there, in case you come back.

= Does it work with a network of sites? =

Yes. Each site goes by its own SEO settings.

== Changelog ==

= 0.1.0 =
* First version.
