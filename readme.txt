=== InternetData – Country Blocker & Geo Redirect ===
Contributors: internetdata
Tags: block countries, geo redirect, geolocation, vpn, woocommerce
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.7.0
License: MIT
License URI: https://opensource.org/licenses/MIT

Country blocker and geo redirect: block or allow countries, send visitors to their own site, and catch sign-ups and orders from VPNs, Tor and hosting.

== Description ==

Where is that visitor really connecting from, and through what? InternetData looks up each visitor's address and lets you decide what happens next, area by area: block or allow whole countries, send visitors on to the site for their country, and hold orders that don't add up.

= 🌍 Countries =

* Block the countries you list, or allow only those and refuse everyone else. It reads where the visitor's address is, not what their browser claims.
* Geo redirects: send visitors from the countries you choose to another address, such as your German store or a page in their language, one rule per line.
* A refused visitor is told the site isn't available in their country.
* All of it works without an account.

= 🛒 WooCommerce fraud signals =

* Hold an order for review when its buyer connects through a VPN, a proxy, Tor or a hosting network, or refuse it at checkout.
* Skip proxy checks at checkout on carrier networks, where many phones can share an IP address with a proxy. This can include the carrier's home connections too.
* Catch an order whose billing country isn't the country its buyer connects from.
* A held order is paid as usual and then waits On hold instead of going to Processing, with a note on the order saying what was found.
* Geolocation: a store set to Geolocate without a MaxMind license key can add InternetData to the services WooCommerce asks for a visitor's country. It's off until you tick it.

= 🚪 Where it checks =

* Sign-in: the login page, front-end login forms such as WooCommerce's, and XML-RPC. Administrators can always sign in, so you can't lock yourself out.
* New accounts: WordPress's registration page, a network's sign-up and WooCommerce's My Account.
* Password resets, on WordPress and WooCommerce.
* Comments: block them, hold them for moderation or mark them as spam.
* Contact forms: Contact Form 7, WPForms, Fluent Forms, Forminator, Ninja Forms and Formidable Forms. A buyer you block hears it before PayPal opens.
* WooCommerce checkout, classic and block.
* Pages: the whole site, or the post types and paths you choose, with a message, a redirect or a geo redirect.

= 👀 Watch before it blocks =

Start each area on Log only and the Activity tab lists who it would have caught, or sent on, before it acts on anyone. One click there puts an address on the allowlist, which also takes blocks and whole networks by their AS number.

= 🎯 What it can tell apart =

Countries, VPNs, Tor, public proxies, residential proxies, mobile proxies, datacenter proxies, hosting and cloud servers, privacy relays such as iCloud Private Relay, and forged crawlers. Every area uses the same list unless you give it one of its own, so comments can catch hosting servers while sign-in leaves them alone. A privacy relay counts as a relay alone, even where it runs on a hosting network or proxies have been seen through it, so iCloud Private Relay and Cloudflare WARP visitors aren't refused as hosting or as proxies.

= 🎁 Free to start =

* No account: try it as it is. It runs your country rules, geo redirects and the billing country check, and checks for Tor and privacy relays.
* Free account: the same checks, on your organization's quota rather than this server's.
* Paid plan: more signals, at the volume you need: VPNs and hosting, then public, residential, mobile and datacenter proxies, then how often each proxy was seen.

Connecting takes one click: sign in on internetdata.io in the tab that opens and pick a key. The plans are at [internetdata.io/pricing](https://internetdata.io/pricing?utm_source=wordpress-org&utm_medium=referral&utm_campaign=listing).

= 🚀 Built to stay out of the way =

* It checks only the areas you turn on, and asks about each address at most once every six hours.
* If InternetData can't be reached within 2.5 seconds, the visitor is let through. You can choose to refuse them instead.
* It works with page caches. A cached page is checked, and sent on, from the visitor's browser, or you can keep protected pages out of the cache so the server checks every visit. A refusal is never cached.
* Google's, Bing's, Apple's and DuckDuckGo's crawlers are never refused from your pages or sent anywhere by a geo redirect. On a paid plan that includes it, neither is any other search engine's crawler whose operator vouches for its address.
* It finds the visitor's real address behind Cloudflare, a load balancer or another proxy, and believes a forwarding header only from the proxy that writes it.
* It sends its requests through WordPress's own HTTP API, so your proxy settings and debugging tools see them.

= 🔧 For developers =

`internetdata_visitor()` returns the API's answer for the current visitor as an array. The `internetdata_condition` filter changes the rule an area blocks on, in the PHP SDK's condition format, `internetdata_verdict` can let a caught visitor through or keep one where they are, and the `internetdata_flagged` action fires for every visitor an area catches or sends on. Set `INTERNETDATA_API_KEY` in wp-config.php to keep the key out of the database. The source is at https://github.com/internetdata/wordpress-plugin.

== Installation ==

1. Install InternetData from Plugins > Add New, and activate it.
2. Open Settings > InternetData and click Connect with InternetData, or paste an API key from [app.internetdata.io](https://app.internetdata.io/?utm_source=wordpress-org&utm_medium=referral&utm_campaign=listing). You can skip this: country rules, geo redirects and the billing country check need no account.
3. Tick what to block, list your countries, set each area you want checked to Log only, and watch the Activity tab for a few days.
4. Switch the areas you're happy with to Block, Hold or Spam.

== Frequently Asked Questions ==

= Will I lock myself out? =

Not through the sign-in area while "Administrators can always sign in" is ticked, as it is by default. The settings page also checks your own connection when you ask, so you can add your address to the allowlist before you turn anything on. If you ever need to, deleting the plugin's folder from wp-content/plugins turns it off.

= How do I block or allow countries? =

Tick Countries under What to block, choose Block these countries or Allow only these countries, and list them by their two-letter codes, such as DE, AT, CH. It reads where the visitor's address is rather than where their browser says they are. VPNs and proxies are how visitors get round a country rule, so it works best beside them: VPNs need a paid plan, and proxies one that includes them.

= How do geo redirects work? =

Turn Pages on, choose which pages it covers, and add a rule per line under Geo redirects: the two-letter codes, then the address, such as `FR, BE https://example.fr/`. A visitor from a listed country who opens a covered page is sent there, unless they're already on it. Visitors the area refuses are refused first, and on Log only the Activity tab lists who would have been sent without sending anyone.

= What does the billing country check catch? =

An order whose billing address is in another country than the one its buyer connects from, which is common in card fraud. Travelers and people living abroad trip it too, so it suits holding orders for a look better than refusing them.

= My whole site sits behind Cloudflare or a load balancer. Does that matter? =

Cloudflare and a proxy on your server's private network are recognized automatically. For anything else, set Visitor address under Advanced to the proxy in front of you, or every visitor looks like the proxy. The "Your connection" box on the settings page shows which address the plugin sees.

= How many checks will my site use? =

One per address per six hours, only in the areas you turn on. Sign-in, sign-up and comments use few; protecting every page, or redirecting by country, uses one for each new visitor.

= Does it slow pages down? =

An address already looked up costs no request at all, and a new one waits at most 2.5 seconds for InternetData before the visitor is let through. Areas you leave off cost nothing.

= Is it GDPR friendly? =

It sends visitors' IP addresses to InternetData for the areas you turn on, and a user agent naming a crawler where an area blocks forged crawlers, keeps the answers for six hours, and records the visitors it acts on, with their address, for 30 days by default. It adds a suggested paragraph to your privacy policy under Settings > Privacy.

== Screenshots ==

1. What to block, and where.
2. The Activity tab.
3. A held WooCommerce order and its note.

== Changelog ==

= 1.7.0 =

* Turn on Skip proxy checks on carrier networks under Checkout when shoppers share an IP address with a proxy. This also skips proxies on a carrier’s home connections. The setting starts off.
* The hosting rule no longer catches orders from a VPN. Select the VPN rule to keep checking those orders.

= 1.6.3 =
* More crawlers are recognized by name.

= 1.6.2 =
* A PayPal subscription that staff make in a Formidable Forms form is kept. If their login ended before the form was sent, their entry could be refused after PayPal had billed them.
* More crawlers are recognized by name.

= 1.6.1 =
* A buyer's PayPal request is answered where another plugin holds an output buffer that can't be closed. Since 1.6.0 such a request never ended.
* Administrators are left alone in the free edition of Formidable Forms.

= 1.6.0 =
* A form that takes PayPal, in WPForms or Formidable Forms, checks the buyer when they press the button. Until now somebody you block could approve a subscription, be billed for it, and only then be refused.
* Contact forms covers Forminator, Ninja Forms and Formidable Forms too. If that area is on, their forms are checked as soon as you update.
* When a check fails and you chose to refuse those visitors, they're asked to try again in a minute, whatever message you wrote.
* Three more crawlers are recognized by name, and one with a link joined to its name no longer gets past a rule on that name.

= 1.5.20 =
* A forged archive.org_bot or GPTBot with extra dots in its name no longer gets past a rule on that name.

= 1.5.19 =
* Five more crawlers are recognized by name.

= 1.5.18 =
* If your own code refuses a forged crawler by its name, four more ways of writing that name are now read rightly, such as GPTBot_1.4.

= 1.5.17 =
* Four more crawlers are recognized by name.

= 1.5.16 =
* If your own code refuses a forged crawler by its name, it now catches any crawler, such as GPTBot. Past the first four from an address, only the search engines' names were known.
* The warning that your proxy names visitors in X-Real-IP stays when you choose X-Forwarded-For by hand, because a visitor can write that header.

= 1.5.15 =
* Takes the InternetData PHP SDK 3.9.0, which keeps your API key out of what an error prints.

= 1.5.14 =
* Forged crawlers now refuses two more ways of hiding a crawler's name in a very long user agent.
* Where your own code replaces an area's rule, forged crawlers are refused however that rule asks for them, by the crawler's name too.
* Your own code that tells the plugin who the visitor is can read the visitor's user agent again. 1.5.13 had left it out.

= 1.5.13 =
* If your own proxy, such as an nginx, sets X-Real-IP and no X-Forwarded-For, the dashboard and the settings now say so. Until you choose X-Real-IP under Advanced, a visitor can send the other header and pick the address that is checked.
* The warning about Cloudflare's header no longer shows where your own code tells the plugin who the visitor is.
* Forged crawlers now refuses each of several that arrive at once, one that hides its name in the user agent, and one that says Googlebot, Bingbot, Applebot or DuckDuckBot from an address those companies don't publish. Some of them got in.
* Where your own code replaces an area's rule, forged crawlers are refused only if that rule asks for it.
* Takes the InternetData PHP SDK 3.8.0.

= 1.5.12 =
* IPv6 visitors are checked where your Cloudflare zone has Pseudo IPv4 set to overwrite headers. They all went through unchecked.
* Where a load balancer behind Cloudflare connects to your server itself, the dashboard and the settings now name the setting that works. They asked for one that doesn't.
* That warning no longer shows where your own code already tells the plugin who the visitor is.
* A site whose code sets the answers to be kept for 0 seconds is checked again.
* A forged crawler that keeps changing its name is refused past its fourth one where your code keeps answers for less than an hour.

= 1.5.11 =
* The listing is now named InternetData – Country Blocker & Geo Redirect, so searches for either find it. Nothing in the plugin changed.

= 1.5.10 =
* Blocking forged crawlers now checks a visitor claiming to be any of 8 more named crawlers. Takes the InternetData PHP SDK 3.7.1.

= 1.5.9 =
* Security: on a site behind a proxy of its own, such as a local nginx, a visitor could send a CF-Connecting-IP header and choose which address was checked. The plugin now believes that header only when the request came through Cloudflare.
* If your site is behind Cloudflare and then a load balancer that adds its own public address, as Google Cloud's does, set Visitor address under Advanced, or every visitor looks like the load balancer. The dashboard and the settings tell you when your own request looks like this.
* Visitors whose address runs a web server, as an office's or a home router's can, no longer get WordPress's critical error page. On a paid plan that says which addresses run one, every area that was on showed it to them, Log only included.
* A check that breaks inside the plugin is now a failed check like any other: the visitor goes through, or is refused where you set that, and PHP's error log names what broke.

= 1.5.7 =
* Blocking forged crawlers now checks a visitor claiming to be any of 15 more named crawlers. Takes the InternetData PHP SDK 3.6.3.
* A site behind a proxy on a link-local IPv6 address, such as `fe80::1%eth0`, checks its visitors again.
* Blocking forged crawlers no longer keeps a record for private addresses.

= 1.5.6 =
* Blocking forged crawlers now checks a visitor claiming to be any of 12 more named crawlers. Takes the InternetData PHP SDK 3.6.2.

= 1.5.5 =
* Blocking forged crawlers now checks a visitor claiming to be any of 13 more named crawlers. Takes the InternetData PHP SDK 3.6.1.

= 1.5.4 =
* Tested with WooCommerce 11.4.

= 1.5.3 =
* Takes Guzzle 8.8.1, the HTTP client the plugin ships, which fixes a security advisory about proxy settings.

= 1.5.2 =
* Signals are badged against your plan: a paid plan answers VPNs and hosting first, then the proxies, mail servers and forged crawlers, then each proxy's sightings. A signal your plan doesn't answer reads "Not on your plan", and the settings warn when a sightings count above 1 can't be counted on it.

= 1.5.1 =
* A visitor refused because a check couldn't be made, on a site set to refuse them then, now reads that the check failed and to try again in a minute, rather than that their connection is a VPN.
* A privacy relay such as Cloudflare WARP is judged as a relay alone even where proxies have been seen through it, so its visitors aren't refused as proxies.

= 1.5.0 =
* WooCommerce geolocation: a store set to Geolocate without a MaxMind license key can add InternetData to the services WooCommerce asks for a visitor's country, under Settings > InternetData. It's off until you tick it.

= 1.4.1 =
* Takes Guzzle 8.6.4, the HTTP client the plugin ships, which fixes five security advisories.

= 1.4.0 =
* Contact forms now include Fluent Forms: a submission the plugin refuses gets the form's own error with your message, before Fluent Forms stores the entry or sends its notification.

= 1.3.5 =
* Blocking forged crawlers now checks a visitor claiming to be any of 14 more named crawlers. Takes the InternetData PHP SDK 3.5.0.

= 1.3.4 =
* If the activity table cannot be created on activation, the plugin tries again on the next request.
* The settings page sends your own address to InternetData only when you click Check my address.
* The notice for a PHP older than 8.2 shows on the Dashboard and Plugins screens, to whoever manages plugins.

= 1.3.3 =
* Tested up to WordPress 7.2.

= 1.3.2 =
* Blocking forged crawlers now checks a visitor claiming to be any of 36 more named crawlers. Takes the InternetData PHP SDK 3.4.1.

= 1.3.1 =
* A site whose organization's quota ran out now hears of it in its PHP error log as well as in the settings, at most once a minute. Takes the InternetData PHP SDK 3.4.0.

= 1.3.0 =
* Each area can act on ISP proxies, proxy servers in datacenters on address space an internet service provider registers or announces, on a paid plan. It is off until you tick it. Takes the InternetData PHP SDK 3.3.0, which reads them.

= 1.2.8 =
* A free key checks what a site with no key does, on your organization's quota, and VPNs, proxies, hosting and forged crawlers need a paid plan. The account card counts the free plan's quota as it counts a paid plan's.

= 1.2.7 =
* Takes the InternetData PHP SDK 3.2.0, which reads the API's newest fields. Visitors are checked as before.

= 1.2.6 =
* Takes the InternetData PHP SDK 3.1.0. A plan the API adds later shows on the account card instead of failing it.

= 1.2.5 =
* Takes the InternetData PHP SDK 3.0.0. Once your organization's checks with every signal are used up, on a free key's day or past a paid plan's overage cap, visitors are let through unchecked, or refused if you chose to refuse on failure, and an error notice says so until they reset or the cap is raised in Billing.

= 1.2.4 =
* When your organization's checks with every signal are used up, on a free key's day or past a paid plan's overage cap, the notice says so and names no plan, where it named the overage cap alone.

= 1.2.3 =
* Checks without an API key work again: the InternetData PHP SDK 2.21.0 reads an answer with no company or abuse contact.
* The account card counts the day's checks with every signal, and says when they reset.
* When checks without an API key are used up for the day, the notice says until when, and that connecting a free account keeps checking.

= 1.2.2 =
* Hosting networks are checked on a paid plan or a free key's full answers, with a warning in the settings otherwise. The signal's badge reads Paid plan or free key.
* Bundles the InternetData PHP SDK 2.20.0. Forged crawlers sends a user agent only when the SDK names it a crawler.

= 1.2.1 =
* Bundles the InternetData PHP SDK 2.19.0, which reads the free plan's answer as the API now serves it. With 2.17.0, checks made without a paid plan or the trial failed.

= 1.2.0 =
* New signal, Forged crawlers, on a paid plan or the trial: refuse a client whose user agent claims a crawler, such as Googlebot, from an address that crawler doesn't use. While an area blocks it, a check sends the visitor's user agent when it names a crawler, never a browser's, for at most four crawler user agents per address every six hours. It's off until you tick it.

= 1.1.3 =
* Bundles the InternetData PHP SDK 2.17.0. What the plugin checks and shows is unchanged.

= 1.1.2 =
* The settings page says a paid plan checks every signal on every visit, and answers a signal marked Paid plan or trial: InternetData sells one, at the quota you pick.

= 1.1.1 =
* On a free key, the account card counts the trial's checks with every signal until the day it ends, and says when it has ended, since the trial now runs once rather than by the month.

= 1.1.0 =
* On a paid plan or the trial, any search engine's crawler whose operator vouches for its address is never refused from your pages or sent anywhere by a geo redirect.
* Built on the newest InternetData PHP library.

= 1.0.8 =
* On a free key, the account card counts this month's checks with every signal, and the day the count resets.
* Built on the newest InternetData PHP library.

= 1.0.7 =
* Built on the newest InternetData PHP library.

= 1.0.6 =
* When your organization reaches the overage cap it set, the admin screens say so, and that ticked signals block nobody until the billing period ends or the cap is raised.

= 1.0.5 =
* The settings screen and its signal badges say a connected free account tries every signal during its trial.
* Built on the newest InternetData PHP library.

= 1.0.4 =
* Built on the newest InternetData PHP library.

= 1.0.3 =
* Built on the newest InternetData PHP library.

= 1.0.2 =
* The account card names your plan as InternetData does, so a renamed plan reads right without an update.

= 1.0.1 =
* A visitor on iCloud Private Relay or another privacy relay is no longer refused as hosting where an area blocks hosting networks: a relay counts as a relay alone.

= 1.0.0 =
* First release.

== External services ==

This plugin uses the InternetData API, run by InternetData ([internetdata.io](https://internetdata.io/?utm_source=wordpress-org&utm_medium=referral&utm_campaign=listing)), to tell where an IP address is and what kind of network it belongs to.

* When a visitor uses an area you turned on (signs in, creates an account, asks for a password reset, comments, sends a contact form, places an order or opens a protected page), the plugin sends the visitor's IP address, with your API key if you added one, to https://api.internetdata.io. The answer is kept on your site for six hours, so the same address is not sent again within that time. While an area blocks forged crawlers, a user agent naming a crawler is sent with the address, for at most four such user agents per address in six hours, and the answer is kept for that address and user agent.
* When you tick "Add InternetData to the services WooCommerce asks for a visitor's country", WooCommerce itself sends a new visitor's IP address, with your API key if you added one, to https://api.internetdata.io whenever it picks InternetData from its list of geolocation services. WooCommerce keeps the country it gets for a day.
* When you click Check my address on the plugin's settings page, it sends your own IP address the same way. Opening that page reads your plan and usage with your API key.
* When you click Connect with InternetData, the plugin asks https://internetdata.io for a sign-in code and opens [app.internetdata.io](https://app.internetdata.io/?utm_source=wordpress-org&utm_medium=referral&utm_campaign=listing) in your browser, where you sign in and pick an API key, which is then sent back to your site.

InternetData's terms of service: [internetdata.io/terms](https://internetdata.io/terms?utm_source=wordpress-org&utm_medium=referral&utm_campaign=listing). Its privacy policy: [internetdata.io/privacy](https://internetdata.io/privacy?utm_source=wordpress-org&utm_medium=referral&utm_campaign=listing).
