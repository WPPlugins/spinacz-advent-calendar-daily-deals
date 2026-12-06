=== Spinacz Advent Calendar & Daily Deals ===
Contributors: syntropicsignal
Tags: advent calendar, coupons, daily deals, christmas, woocommerce
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A calendar of daily deals for your store: every day shoppers open one window and get that day's coupon code.

== Description ==

Give shoppers a reason to come back every day. The calendar sits in a corner of your store as a small festive button. Each day one window opens, with that day's deal: a coupon code that works only that day, and a short message from you. Past windows show what shoppers missed; future ones stay shut until their day.

Use it for Advent (1–24 December), the 12 days before Christmas, Black Friday week, a birthday week of your store, or any run of up to 31 days.

= What shoppers see =

* A floating button with today's window number, and a reminder once a day while today's window waits.
* A grid of windows: today's opens like a little door and shows the code with Copy code and Apply code (straight into the cart).
* A countdown to the next window, and a teaser before the first day.
* The calendar inside any page with the `[spinacz_advent_calendar]` shortcode, and a link that opens it from a banner or a newsletter.

= What you set =

* The first and last day, and how many days before the start the teaser shows.
* Each day's deal: percent off, an amount off or free shipping, and a message.
* The same deal for every day in one click.
* One of four looks (Classic, Winter, Elegant, Colorful), the title, the reminder and the button's label and place.

The codes are ordinary WooCommerce coupons that the plugin creates and keeps for you. Each works only on its own day, in your store's time zone, and you see how many orders used it.

= Pro =

* A product of the day with Add to cart; that day's code then takes only that product off.
* Your own look: colors, fonts, lights, snow, windows and button.
* A minimum order for the codes.
* Windows opened and orders with the code for every day.

= Privacy and external services =

The calendar runs in your store and sends nothing about shoppers anywhere. The shopper's browser makes up a random id, keeps it in its local storage and sends it to your store when it opens a window and to show which windows it opened; your database keeps which windows that id opened, and when. The calendar sets no cookies and stores no personal data. Copy code puts the code on the shopper's clipboard; Apply code and Add to cart use the store's own WooCommerce cart, as the store's own buttons do.

Pro is sold by Freemius, Inc. (https://freemius.com), the reseller and merchant of record, through the Freemius SDK included in this plugin. The SDK asks you once whether to share data about your site with Freemius for updates, licensing and support; nothing is sent if you skip it. If you agree, it sends your name and e-mail address; the site's address and title, its language and the WordPress and PHP versions; the plugin's and the SDK's versions and whether the plugin is active, deactivated or uninstalled; and, unless you turn it off on that screen, the names, slugs and versions of your plugins and themes and whether they are active. When you open the Pro page and buy, the checkout runs on Freemius (checkout.freemius.com) and Freemius receives what you enter there.
Freemius Terms of Service: https://freemius.com/terms/
Freemius Privacy Policy: https://freemius.com/privacy/

== Installation ==

1. Install and activate the plugin. WooCommerce must be active.
2. Open WooCommerce > Advent Calendar.
3. Set the first and last day and each day's deal, then turn on "Show the calendar to shoppers" and save.

== Frequently Asked Questions ==

= When do the codes work? =

Only on their own day, from midnight to midnight in the time zone set in Settings > General. Before and after, WooCommerce refuses them with a message.

= Can I change a code's settings in WooCommerce > Coupons? =

Edit the deals in WooCommerce > Advent Calendar: saving the calendar sets the codes again.

= Free shipping does not apply =

A free shipping code needs a Free shipping method that accepts coupons, in WooCommerce > Settings > Shipping.

= Can I put the calendar on a page instead of the button? =

Yes. Add the `[spinacz_advent_calendar]` shortcode to the page and choose "No button" as the button place if you want it only there.

== Screenshots ==

1. The calendar in the store: today's window waits, past windows are opened or missed, and a festive button sits in the corner of every page.
2. Today's window: a coupon code valid only today, the store's message and a product of the day with Add to cart (Pro).
3. Add to cart in the calendar puts the product of the day in the WooCommerce cart with the day's code applied (Pro).
4. The calendar inside a page of the store, added with the [spinacz_advent_calendar] shortcode.
5. WooCommerce > Advent Calendar: each day's deal, product of the day (Pro), message and coupon code.
6. Four ready looks (Classic, Winter, Elegant, Colorful) with a live preview of every change.

== Changelog ==

= 1.0.0 =
* The calendar of daily deals: codes valid on their own day, four looks, teaser, shortcode and link.
