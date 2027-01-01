# Changelog

What each release changed for you, newest first. Each line is a commit's summary, linked to its full description and diff.

## 1.7.0 - 2027-01-01

### Features

- Turn on **Skip proxy checks on carrier networks** under **Checkout** when shoppers share an IP address with a proxy. This also skips proxies on a carrier’s home connections. The setting starts off. ([`b8555ed`](https://github.com/internetdata/wordpress-plugin/commit/b8555ed362e3940dfc60fbcedab296b047160c94))

### Fixes

- The hosting rule no longer catches orders from a VPN. Select the VPN rule to keep checking those orders. ([`b8555ed`](https://github.com/internetdata/wordpress-plugin/commit/b8555ed362e3940dfc60fbcedab296b047160c94))

## 1.6.3 - 2027-01-01

### Fixes

- Take the PHP SDK 3.10.3, which recognizes more crawlers, and reads a wait longer than PHP can count as a used-up quota ([`fa7c48e`](https://github.com/internetdata/wordpress-plugin/commit/fa7c48ef88c90a359be878aaf8f48c1ee6493fa7))

## 1.6.2 - 2026-12-30

### Fixes

- Keep the PayPal subscription that an administrator or an editor of entries makes in Formidable Forms. If their login ended before the form was sent, their entry could be refused after PayPal had billed them ([`b3e9023`](https://github.com/internetdata/wordpress-plugin/commit/b3e902308a10482d54bc0778f219d8c9ce2aa0e5))
- Take the PHP SDK 3.10.2, which recognizes more crawlers ([`b3e9023`](https://github.com/internetdata/wordpress-plugin/commit/b3e902308a10482d54bc0778f219d8c9ce2aa0e5))

## 1.6.1 - 2026-12-29

### Fixes

- Answer a buyer's PayPal request where another plugin holds an output buffer that can't be closed. Since 1.6.0 such a request never ended, in WPForms and Formidable Forms ([`198e7e3`](https://github.com/internetdata/wordpress-plugin/commit/198e7e350584e21947492855b950f7b3976315f3))
- Leave administrators alone in Formidable Forms. Its free edition gives nobody the permission that 1.6.0 went by, so an administrator could be refused on their own site ([`198e7e3`](https://github.com/internetdata/wordpress-plugin/commit/198e7e350584e21947492855b950f7b3976315f3), [`ecb4be6`](https://github.com/internetdata/wordpress-plugin/commit/ecb4be6b8d6b570be8e04af5bd1c1be9c0686765))

## 1.6.0 - 2026-12-29

### Features

- Check entries in Forminator, Ninja Forms and Formidable Forms. If Contact forms is on, theirs are checked as soon as you update ([`e93ccf5`](https://github.com/internetdata/wordpress-plugin/commit/e93ccf5f960e87f0ade47d06c3aadc120693275d))

### Fixes

- Check a PayPal buyer when they press the button, in WPForms and Formidable Forms. Somebody you block could approve a subscription, be billed for it, and only then be refused, in WPForms since 1.0.0 ([`e93ccf5`](https://github.com/internetdata/wordpress-plugin/commit/e93ccf5f960e87f0ade47d06c3aadc120693275d), [`65c1adf`](https://github.com/internetdata/wordpress-plugin/commit/65c1adf9c6dd115653ef1c1427fb13e02d7076fe))
- Give an `internetdata_condition` rule the name `GPTBot` for a forged `GPTBot-http://x.example`, which got past a rule on the name since 1.5.20 ([`14b42a3`](https://github.com/internetdata/wordpress-plugin/commit/14b42a3e92688401505f0d612a0e4a16cd8f0f87))
- Ask a visitor who couldn't be looked up to try again in a minute, whatever message you wrote for the people you refuse ([`8a610e7`](https://github.com/internetdata/wordpress-plugin/commit/8a610e786c372427a2e3cc43b79e400d81be197c))
- Take the PHP SDK 3.10.1, which recognizes three more crawlers ([`09bba26`](https://github.com/internetdata/wordpress-plugin/commit/09bba26295cd2dc500a7e4eb73f54358b406955b))

## 1.5.20 - 2026-12-28

### Fixes

- Name `archive.org_bot` with a dot in front of it too, and `GPTBot` in `GPTBot.x_bot`. A rule on either name missed a forged copy written that way ([`d7c0a59`](https://github.com/internetdata/wordpress-plugin/commit/d7c0a598298c6b3c08ab828143d07b2154d8b866), [`43327c9`](https://github.com/internetdata/wordpress-plugin/commit/43327c9d3b754f3e0dbd410b03d633c481a09391))
- Name SpecificFeeds without the link after it, and wherever it stands in the user agent ([`d7c0a59`](https://github.com/internetdata/wordpress-plugin/commit/d7c0a598298c6b3c08ab828143d07b2154d8b866), [`43327c9`](https://github.com/internetdata/wordpress-plugin/commit/43327c9d3b754f3e0dbd410b03d633c481a09391))

## 1.5.19 - 2026-12-28

### Fixes

- Take the PHP SDK 3.10.0, which recognizes five more crawlers ([`abe1a02`](https://github.com/internetdata/wordpress-plugin/commit/abe1a028845d41449f2835b069629eeed3f2cdf2))

## 1.5.18 - 2026-12-28

### Fixes

- Read a crawler's name rightly in four more spellings when a rule of your own, on `internetdata_condition`, names one: `GPTBot!`, `GPTBot_1.4` and `GPTBot.1.4`, a name in front of another that has a slash, and a name or a link where a very long user agent is cut ([`8071260`](https://github.com/internetdata/wordpress-plugin/commit/807126035da0bf363c1ee9fb8f4cc0fcf9bc07f3))

## 1.5.17 - 2026-12-27

### Fixes

- Take the PHP SDK 3.9.1, which recognizes four more crawlers ([`4cd4ef4`](https://github.com/internetdata/wordpress-plugin/commit/4cd4ef45c74884e906c10a2a6dadc27f8257545b))

## 1.5.16 - 2026-12-26

### Fixes

- Refuse a forged crawler by your own `internetdata_condition` rule on its name whichever crawler it is, `GPTBot` say, and not the search engines' alone ([`3968759`](https://github.com/internetdata/wordpress-plugin/commit/3968759e81d3111864681c3ee628f7be6a3c35c0)), ([`82aa68e`](https://github.com/internetdata/wordpress-plugin/commit/82aa68e56e816dff2b2327d9722365409c3b2d0c))
- Behind a proxy that sets only `X-Real-IP`, go on saying so where `X-Forwarded-For` is chosen by hand, since a visitor can write that header ([`3968759`](https://github.com/internetdata/wordpress-plugin/commit/3968759e81d3111864681c3ee628f7be6a3c35c0))

## 1.5.15 - 2026-12-26

### Fixes

- Take the PHP SDK 3.9.0, which keeps the API key out of dumps and errors ([`3bb2983`](https://github.com/internetdata/wordpress-plugin/commit/3bb298397c83a6e7fc28523372fcbe7fea9c95c6))

## 1.5.14 - 2026-12-26

### Fixes

- With Forged crawlers on, refuse a crawler's name that starts before the 1,024th character of a user agent and ends after it ([`c5fd70d`](https://github.com/internetdata/wordpress-plugin/commit/c5fd70d4eb9caf23083fcd51e47a6135bd416413))
- Refuse a client that opens with Googlebot's name and gives another after 1,024 other characters, from another operator's crawler too ([`c5fd70d`](https://github.com/internetdata/wordpress-plugin/commit/c5fd70d4eb9caf23083fcd51e47a6135bd416413))
- Refuse forged crawlers by your own `internetdata_condition` rule whatever form it takes, a list or a crawler's name included ([`c5fd70d`](https://github.com/internetdata/wordpress-plugin/commit/c5fd70d4eb9caf23083fcd51e47a6135bd416413)), ([`6c41bd2`](https://github.com/internetdata/wordpress-plugin/commit/6c41bd213feb9f1d3df43abf740bbb4b69e7f325))
- Give your `internetdata_client_ip` filter the visitor's user agent again, which 1.5.13 left out ([`c5fd70d`](https://github.com/internetdata/wordpress-plugin/commit/c5fd70d4eb9caf23083fcd51e47a6135bd416413))

## 1.5.13 - 2026-12-25

### Fixes

- Say on the dashboard and in the settings when your own proxy sets `X-Real-IP` and no `X-Forwarded-For`. Until you name `X-Real-IP` under Advanced, a visitor can send the other header and choose the address checked ([`fad2549`](https://github.com/internetdata/wordpress-plugin/commit/fad25498747993984c2d09f82b63b61d7d90fa91))
- Stop the warning about Cloudflare's header on any site whose `internetdata_client_ip` filter names the visitor ([`fad2549`](https://github.com/internetdata/wordpress-plugin/commit/fad25498747993984c2d09f82b63b61d7d90fa91))
- With Forged crawlers on, refuse a client that says Googlebot, Bingbot, Applebot or DuckDuckBot from an address their owners don't publish, once its address has used its four lookups with a crawler's name ([`fad2549`](https://github.com/internetdata/wordpress-plugin/commit/fad25498747993984c2d09f82b63b61d7d90fa91)), ([`c181453`](https://github.com/internetdata/wordpress-plugin/commit/c181453979949870879e6f58546aafa200f3b79e))
- Refuse each of several forged crawlers that arrive at once from one address: some passed without a verdict ([`fad2549`](https://github.com/internetdata/wordpress-plugin/commit/fad25498747993984c2d09f82b63b61d7d90fa91))
- See a forged crawler that hides its name after 1,024 other characters, behind a stray byte or in angle brackets ([`fad2549`](https://github.com/internetdata/wordpress-plugin/commit/fad25498747993984c2d09f82b63b61d7d90fa91)), ([`d9db362`](https://github.com/internetdata/wordpress-plugin/commit/d9db362b0469e2b6892c3b67cd92d406565dbdd2))
- Leave forged crawlers alone where your own `internetdata_condition` rule doesn't ask for them ([`d9db362`](https://github.com/internetdata/wordpress-plugin/commit/d9db362b0469e2b6892c3b67cd92d406565dbdd2))
- Bundle `internetdata/internetdata` 3.8.0 ([`fad2549`](https://github.com/internetdata/wordpress-plugin/commit/fad25498747993984c2d09f82b63b61d7d90fa91))

## 1.5.12 - 2026-12-24

### Fixes

- Check IPv6 visitors where Cloudflare's Pseudo IPv4 overwrites their address, which let them all through unchecked ([`a49978e`](https://github.com/internetdata/wordpress-plugin/commit/a49978e59bd4163362c94e1603b69ede13a854ca))
- Name the setting that works where a load balancer behind Cloudflare connects to your server itself: the dashboard asked for one that doesn't ([`a49978e`](https://github.com/internetdata/wordpress-plugin/commit/a49978e59bd4163362c94e1603b69ede13a854ca)), ([`c13658c`](https://github.com/internetdata/wordpress-plugin/commit/c13658cd2e5bb0cbcc43dba90f7d4c9962bdf152))
- Stop that warning where the `internetdata_client_ip` filter already names the visitor ([`a49978e`](https://github.com/internetdata/wordpress-plugin/commit/a49978e59bd4163362c94e1603b69ede13a854ca)), ([`c13658c`](https://github.com/internetdata/wordpress-plugin/commit/c13658cd2e5bb0cbcc43dba90f7d4c9962bdf152))
- Refuse a forged crawler past its fourth user agent where the `internetdata_cache_ttl` filter keeps answers for less than an hour ([`c13658c`](https://github.com/internetdata/wordpress-plugin/commit/c13658cd2e5bb0cbcc43dba90f7d4c9962bdf152))
- Go on checking where the `internetdata_cache_ttl` filter returns 0 ([`a49978e`](https://github.com/internetdata/wordpress-plugin/commit/a49978e59bd4163362c94e1603b69ede13a854ca))

## 1.5.11 - 2026-12-24

### Fixes

- Name it a country blocker and geo redirect in the plugin directory, so searching for either finds it ([`2c0f478`](https://github.com/internetdata/wordpress-plugin/commit/2c0f4784c29598636d9c2171a538a38369c78006))

## 1.5.10 - 2026-12-24

### Fixes

- Bundle `internetdata/internetdata` 3.7.1: blocking forged crawlers now checks 8 more named crawlers ([`3aaa917`](https://github.com/internetdata/wordpress-plugin/commit/3aaa917442ec3f035f8fc6b9b445477e91e9b35d))

## 1.5.9 - 2026-12-23

### Fixes

- Believe `CF-Connecting-IP` only from Cloudflare: behind a site's own proxy, a visitor could write it and choose the address checked ([`7ea156b`](https://github.com/internetdata/wordpress-plugin/commit/7ea156bff5553cb6b6cece02562aad1087df939d))
- Say on the dashboard, and beside your own address in the settings, when that header came through something else. If your site is behind Cloudflare and then a load balancer that adds its own public address, set Visitor address under Advanced ([`7ea156b`](https://github.com/internetdata/wordpress-plugin/commit/7ea156bff5553cb6b6cece02562aad1087df939d), [`05d45ca`](https://github.com/internetdata/wordpress-plugin/commit/05d45cad690197bec56552369b2e8c73fc706966))
- Stop the critical error where a visitor's address runs a web server, on a paid plan that says which do ([`5833b29`](https://github.com/internetdata/wordpress-plugin/commit/5833b29d3a2e5c14a890efa5b4ac4211a9a61f49))
- Treat any fault inside a check as a failed check: the visitor goes through, or is refused where you set that ([`46792f0`](https://github.com/internetdata/wordpress-plugin/commit/46792f0de809258b1d609365fd218ce29aecfc25), [`71d788c`](https://github.com/internetdata/wordpress-plugin/commit/71d788c05e0b2c32b67de4d1bd7228090022a8d6), [`b539341`](https://github.com/internetdata/wordpress-plugin/commit/b53934141425d33a740f0d3653cf6252c17e4f7d))
- Name an address the plugin couldn't read as unknown, in Activity and in order notes ([`4039e75`](https://github.com/internetdata/wordpress-plugin/commit/4039e752e5672a73389df7d5915411eb6e30788e))

## 1.5.7 - 2026-12-23

### Fixes

- Take SDK 3.6.3: forged crawlers checked among 15 more names ([`5693e7f`](https://github.com/internetdata/wordpress-plugin/commit/5693e7fa4aa738894bc03ef981e6778a630043c7))
- Read a proxy's zoned IPv6 address, and keep no record of private ones ([`9c1316b`](https://github.com/internetdata/wordpress-plugin/commit/9c1316b97b4395be2a30988c40b9d22be48391db))

## 1.5.6 - 2026-12-21

### Fixes

- Take SDK 3.6.2: forged crawlers checked among 12 more names ([`99fa2df`](https://github.com/internetdata/wordpress-plugin/commit/99fa2dfee0ad19e5c5c7e4caf47b4bf596d0cd1e))

## 1.5.5 - 2026-12-19

### Fixes

- Take SDK 3.6.1: forged crawlers checked among 13 more names ([`778e52b`](https://github.com/internetdata/wordpress-plugin/commit/778e52b6701eb28548aa5ff576606c629ff379c5))

## 1.5.4 - 2026-12-18

### Fixes

- Mark it tested with WooCommerce 11.4 ([`9c4af82`](https://github.com/internetdata/wordpress-plugin/commit/9c4af824a4687a3c4acf2e4d713a6cf2d724a487))

## 1.5.3 - 2026-12-17

### Fixes

- Take Guzzle 8.8.1, which fixes a proxy security advisory ([`9af860f`](https://github.com/internetdata/wordpress-plugin/commit/9af860f6d66d5d194d35a7c026232d8d4b18a9fb))

## 1.5.2 - 2026-12-16

### Fixes

- Read the API's three paid tiers, each answering more signals ([`9995df5`](https://github.com/internetdata/wordpress-plugin/commit/9995df5c791d744d9592af2f72a598fe2155b109))

## 1.5.1 - 2026-12-16

### Fixes

- Tell a visitor refused by a failed check that it failed, not that they're on a VPN ([`87e518c`](https://github.com/internetdata/wordpress-plugin/commit/87e518c1b361edf488e59e2861e7819be1c1e1e9))
- Judge a privacy relay as a relay, even where proxies were seen on it ([`4b5db02`](https://github.com/internetdata/wordpress-plugin/commit/4b5db02c8642d6b3229b013e06611da74bbfc3b7))

## 1.5.0 - 2026-12-15

### Features

- Add InternetData to WooCommerce's geolocation services ([`5282346`](https://github.com/internetdata/wordpress-plugin/commit/52823464419929ad7e5a3071dea0ce6e96fd6b5f))

## 1.4.1 - 2026-12-14

### Fixes

- Take Guzzle 8.6.4, which fixes five security advisories ([`8c149c5`](https://github.com/internetdata/wordpress-plugin/commit/8c149c51d217406b4e0f54cc5a261745274705a8))

## 1.4.0 - 2026-12-14

### Features

- Check Fluent Forms submissions in the Contact forms area ([`60a5f42`](https://github.com/internetdata/wordpress-plugin/commit/60a5f42bdac4b465f3ece659cb193500f66c85a8))

## 1.3.5 - 2026-12-11

### Fixes

- Take SDK 3.5.0: forged crawlers checked among 14 more names ([`ee87805`](https://github.com/internetdata/wordpress-plugin/commit/ee87805eeccc015fa9d78704ead8850827f1d898))

## 1.3.4 - 2026-12-10

### Fixes

- Retry the activity table when its creation fails ([`484e2f3`](https://github.com/internetdata/wordpress-plugin/commit/484e2f3a34fc119a4e01cab606cd493304f7b645))
- Check the administrator's address only when they ask ([`e8b48ec`](https://github.com/internetdata/wordpress-plugin/commit/e8b48ecc312ea26491835ae11ad8b015a5ae967d))
- Show the PHP notice only to those who can act on it ([`2e4632c`](https://github.com/internetdata/wordpress-plugin/commit/2e4632c9bb85ea8c012308548f5528e975c33ca4))

## 1.3.3 - 2026-12-09

### Fixes

- Tested up to WordPress 7.2 ([`c0d3ff9`](https://github.com/internetdata/wordpress-plugin/commit/c0d3ff9c3517c2e2d424a6d2a44264c232a22d41))

## 1.3.2 - 2026-12-08

### Fixes

- Take SDK 3.4.1: forged crawlers checked among 36 more names ([`fad1220`](https://github.com/internetdata/wordpress-plugin/commit/fad1220ccc53de9a42e46190a942ad4e418b7003))
  - Blocking forged crawlers now checks a visitor claiming to be any of 36 more named crawlers.

## 1.3.1 - 2026-12-07

### Fixes

- Take SDK 3.4.0: a spent quota is logged once a minute ([`50752a9`](https://github.com/internetdata/wordpress-plugin/commit/50752a9e5df94a77e99d31dd5501d653b3ec2e97))
  - A site whose organization's quota ran out now hears of it in its PHP error log as well as in the settings, at most once a minute.

## 1.3.0 - 2026-12-05

### Features

- ISP proxies: a signal of their own, off until an area turns it on ([`d084462`](https://github.com/internetdata/wordpress-plugin/commit/d08446243df85b20624a9e5e2aeacc503f995942))
  - Each area can act on ISP proxies, proxy servers in datacenters on address space an internet service provider registers or announces, on a paid plan. It is off until you tick it.
- Take SDK 3.3.0: the PHP SDK that reads ISP proxies ([`f02f849`](https://github.com/internetdata/wordpress-plugin/commit/f02f849c293f511cdb9ca4beb886b47f4511cd73))

## 1.2.8 - 2026-12-03

### Fixes

- A free key checks what no key does, on its organization's quota ([`cc83104`](https://github.com/internetdata/wordpress-plugin/commit/cc83104de1bc6f3e21b303abaa4b87b10c1919a9))
  - A free key checks what a site with no key does, on your organization's quota, and VPNs, proxies, hosting and forged crawlers need a paid plan. The account card counts the free plan's quota as it counts a paid plan's.

## 1.2.7 - 2026-12-03

### Fixes

- Take SDK 3.2.0: the PHP SDK that reads the Reverse fields ([`2bb5d56`](https://github.com/internetdata/wordpress-plugin/commit/2bb5d569b18cb602d2ec0579a2945ae577363901))
  - Takes the InternetData PHP SDK 3.2.0, which reads the API's newest fields. Visitors are checked as before.

## 1.2.6 - 2026-11-30

### Fixes

- Take SDK 3.1.0: a plan tier the API adds no longer fails the account card ([`1dc9da5`](https://github.com/internetdata/wordpress-plugin/commit/1dc9da5e7163d8786c09ca4bc73ba8f74eb3bf74))
  - Takes the InternetData PHP SDK 3.1.0. A plan the API adds later shows on the account card instead of failing it.

## 1.2.5 - 2026-11-29

### Fixes

- Take SDK 3.0.0: a check past the organization's checks with every signal fails, and an error notice says so ([`7b30fb4`](https://github.com/internetdata/wordpress-plugin/commit/7b30fb45ad72a660bf07c35b3305e5f44ab32a57))
  - Takes the InternetData PHP SDK 3.0.0. Once your organization's checks with every signal are used up, on a free key's day or past a paid plan's overage cap, visitors are let through unchecked, or refused if you chose to refuse on failure, and an error notice says so until they reset or the cap is raised in Billing.

## 1.2.4 - 2026-11-29

### Fixes

- Say the organization's checks with every signal are used up, naming no plan ([`2d6f9f1`](https://github.com/internetdata/wordpress-plugin/commit/2d6f9f1055cf134fb7587cab0b49e924a81ae387))
  - When your organization's checks with every signal are used up, on a free key's day or past a paid plan's overage cap, the notice says so and names no plan, where it named the overage cap alone.

## 1.2.3 - 2026-11-29

### Fixes

- Take SDK 2.21.0, which reads an answer without a company ([`a4dfc66`](https://github.com/internetdata/wordpress-plugin/commit/a4dfc66d0b56034c8d8a72b2029d96ccc643e4c0))
  - Checks without an API key work again: the InternetData PHP SDK 2.21.0 reads an answer with no company or abuse contact.
- Count a free key's day of full answers on the account card ([`8ede647`](https://github.com/internetdata/wordpress-plugin/commit/8ede6470347f1287a146cd2ef05a650707170817))
  - The account card counts the day's checks with every signal, and says when they reset.
- A spent day without a key says when it renews and offers a free account ([`88ffb94`](https://github.com/internetdata/wordpress-plugin/commit/88ffb943c3496a22e07117d5719009f0bdca76a8))
  - When checks without an API key are used up for the day, the notice says until when, and that connecting a free account keeps checking.

## 1.2.2 - 2026-11-28

### Fixes

- Take SDK 2.20.0 and name crawlers by its terms ([`624c659`](https://github.com/internetdata/wordpress-plugin/commit/624c659918497c2930ec4f39a6e97aee86f49788))
  - Bundles the InternetData PHP SDK 2.20.0. Forged crawlers sends a user agent only when the SDK names it a crawler.
- Check hosting on a paid plan or a free key's full answers ([`053ca79`](https://github.com/internetdata/wordpress-plugin/commit/053ca793ca501ec744f30141824b66b493e53f05))
  - Hosting networks are checked on a paid plan or a free key's full answers, with a warning otherwise. The signal's badge reads Paid plan or free key.

## 1.2.1 - 2026-11-27

### Fixes

- Take SDK 2.19.0, which reads the free plan's answer ([`e695f80`](https://github.com/internetdata/wordpress-plugin/commit/e695f80a13e092ef2fa2e8215fe4a52fd25a0c2b))

## 1.2.0 - 2026-11-26

### Features

- Refuse forged crawlers with a new signal, off until you tick it ([`6833346`](https://github.com/internetdata/wordpress-plugin/commit/683334667db193d550ba329b6e736e366c97dc41))
  - Forged crawlers, on a paid plan or the trial, refuses a client whose user agent claims a crawler, such as Googlebot, from an address that crawler doesn't use. While an area blocks it, a check sends the visitor's user agent when it names a crawler, never a browser's, for at most four crawler user agents per address every six hours.

## 1.1.3 - 2026-11-25

### Fixes

- Take SDK 2.17.0 ([`69bcd8b`](https://github.com/internetdata/wordpress-plugin/commit/69bcd8b93827c16e05d25d4fdc107ba352b88292))
  - Bundles the InternetData PHP SDK 2.17.0. What the plugin checks and shows is unchanged.

## 1.1.2 - 2026-11-25

### Fixes

- Settings: a paid plan checks every signal, not paid plans ([`e0bbc47`](https://github.com/internetdata/wordpress-plugin/commit/e0bbc47353d068c51879d983de3ad990c125f27e))
  - The settings page says a paid plan checks every signal on every visit, and answers a signal marked Paid plan or trial: InternetData sells one, at the quota you pick.

## 1.1.1 - 2026-11-24

### Fixes

- Count a free key's trial to its end, and say once it has ended ([`121bcc9`](https://github.com/internetdata/wordpress-plugin/commit/121bcc97d2ae47e6fb912a7ae02b114ee5cc802e))

## 1.1.0 - 2026-11-24

### Features

- Never refuse a vouched-for search engine crawler from your pages ([`0e5547b`](https://github.com/internetdata/wordpress-plugin/commit/0e5547be06b44930259a66ff8886521a06d5f6cf))

### Fixes

- Take SDK 2.16.0 ([`b865e08`](https://github.com/internetdata/wordpress-plugin/commit/b865e088c4605cbf6a7ecdcbbbceceb91a4ec10c))

## 1.0.8 - 2026-11-22

### Fixes

- Count a free key's trial by the month, with the day it resets ([`de1ca11`](https://github.com/internetdata/wordpress-plugin/commit/de1ca11dd113025ddc7275f441b36616bfeb55a7))
- Take SDK 2.15.0 ([`a568ae1`](https://github.com/internetdata/wordpress-plugin/commit/a568ae1c4e1cb26d19905c084139ec3231d7832d))

## 1.0.7 - 2026-11-21

### Fixes

- Take SDK 2.14.0 ([`c609faf`](https://github.com/internetdata/wordpress-plugin/commit/c609faff974388944bb397c1446ae3de4200426e))

## 1.0.6 - 2026-11-20

### Fixes

- Say when the overage cap holds signals back ([`75111f7`](https://github.com/internetdata/wordpress-plugin/commit/75111f71f7cc9fe79877bba71fa882b7d593d73e))

## 1.0.5 - 2026-11-20

### Fixes

- Take SDK 2.13.3 ([`c02f9ba`](https://github.com/internetdata/wordpress-plugin/commit/c02f9ba8fdfda76ff3e57424196bbc2200fdea6e))
- Settings and readme: the free trial without a count ([`8aa647d`](https://github.com/internetdata/wordpress-plugin/commit/8aa647d7219c9771345f54216d83468cb613b0f8))

## 1.0.4 - 2026-11-18

### Fixes

- Take SDK 2.13.1 ([`65a229c`](https://github.com/internetdata/wordpress-plugin/commit/65a229ceff4e061fe098efb65aa1c135cb618fe1))

## 1.0.3 - 2026-11-17

### Fixes

- Take SDK 2.13.0 ([`0d52f9e`](https://github.com/internetdata/wordpress-plugin/commit/0d52f9e98920ecc135d57c0f8e5e600b095f3201))

## 1.0.2 - 2026-11-16

### Fixes

- Show the plan's name as the account serves it ([`069fc88`](https://github.com/internetdata/wordpress-plugin/commit/069fc886307fadd7fc9b8b8ed1552488599169df))

## 1.0.1 - 2026-11-14

### Fixes

- Judge a privacy relay by relay alone, even on a hosting network ([`ba85637`](https://github.com/internetdata/wordpress-plugin/commit/ba856378572022906291ae00adcdd2f0d97e53cd))

## 1.0.0 - 2026-11-14

### Features

- Block or allow countries, redirect by country, and catch VPNs and Tor ([`3ef399a`](https://github.com/internetdata/wordpress-plugin/commit/3ef399a733338ad446e465b1e1b5ee968f3cf75c))
