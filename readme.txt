=== Sabriel AI - AI Agent & Chatbot for Customer Support ===
Contributors: sabrielagency, gabrieledaprile
Tags: chatbot, ai assistant, live chat, customer support, virtual assistant
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.17
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A white-label AI agent that answers your customers 24/7 in their own language. Your own Gemini, OpenAI or Claude key, your brand, no account.

== Description ==

Sabriel AI puts a real AI assistant on your site, styled to look like it was built for your brand, not like a widget you bolted on.

https://youtu.be/zi09LSvy250

You connect **your own API key** for Google Gemini, OpenAI or Anthropic Claude. The key is stored encrypted on your site (the System status page confirms that your server supports it) and is only ever sent to the provider you chose. There is no account to create, no service in the middle, and no data of yours passes through us.

= What the assistant can do =

* Answer questions about your business, using the details and the price list you enter in the settings
* Speak the language your visitor writes in, and switch mid-conversation if they do
* Read images your visitor attaches, and PDFs too when the engine you picked supports them
* Take voice messages: the visitor speaks instead of typing, and only the text reaches your site and the assistant. The speech is turned into text by the visitor's own browser, which usually does it on its maker's servers (Google for Chrome, Microsoft for Edge, Apple for Safari)
* Know your opening hours, check the day a visitor asks about ("tomorrow", "this weekend"), and tell someone writing at 11pm that you are closed instead of letting them wait
* Give prices in your currency, with your VAT rate, your deposit and your installment terms, exactly as you set them
* Hand the conversation over to a person, with the message already written. The WhatsApp button carries a short briefing the assistant writes on the spot (who is writing, what they were asking, where the conversation had got to) falling back to their last three messages if the engine is slow. The email button opens a message with the conversation already transcribed inside it, trimmed if the chat was very long, because mail links have a length limit that is not ours. The phone button dials the number you set, if you set one
* Take a written message when nobody is available, from a box inside the chat itself: it reaches your inbox through your own site, without the visitor having to open their mail program
* Email the visitor a tidy summary of the conversation when they leave, and notify you at the same time
* Recognize a visitor who comes back from the same device, and pick up from what you already talked about

= What you get in the admin panel =

* **A setup wizard that does the boring part.** It reads your homepage with the AI you just connected and suggests a tagline and a tone of voice for your assistant. It also pulls your business name, website and email straight from WordPress; the Settings page can add your WooCommerce address too. You approve what you want and skip the rest.
* **Seven ready-made tones** (e-commerce, professional practice, salon, restaurant, medical practice, craftsperson, estate agency) as a starting point you then edit in your own words.
* **A dashboard** with visits, unique visitors, chats opened, daily average, blocked abuse attempts and your most visited pages, over the last 30 days. Counted on your own site, without cookies.
* **A system status page** that checks the things that actually break: whether your key is readable, whether the server can encrypt it, whether your site can send email at all. With real tests for the key and email.
* **An AI engine error box.** If the engine refuses a request, for example because of a wrong key or used-up credit, the top of the AI Engine page tells you why and what to do. Neither the key nor visitors' texts are ever stored.
* **Export and import** of the whole configuration, to move a finished setup onto the next site.

= What you control =

* **Your brand.** Logo, bot name and the widget's main colors, with a live preview while you pick them. No credit of ours appears unless you choose to switch it on.
* **Behavior and tone.** A plain-text field where you tell the assistant how to talk and what your rules are: including the things that change from one day to the next: closed this evening for a private party, ten percent off this week, a dish that has run out. Whatever you write there, the assistant knows and says.
* **Your price list.** One row per service, with price and short description. The assistant quotes from it instead of inventing numbers.
* **Opening hours**, including shifts that cross midnight: the plugin splits them across the two days by itself.
* **Currency and VAT**, by country, with the rate filled in for you, and your deposit/balance structure.
* **Links to your pages.** The assistant cites them naturally when they are relevant, and never invents an address that does not exist.
* **Anti-abuse limits.** You set how many messages one visitor gets in 24 hours (your number, not one we impose). Built in: at most three conversation summaries per hour to the same address, and disposable email addresses turned away.

= Documentation inside the plugin =

There is a full Documentation page in the admin menu, in all nine languages, with live previews that reflect your actual configuration. You can also export it as a single HTML file, in the language you pick, and publish it on your own site for your team. The complete guide is also online: https://sabrielagency.com/en/sabriel-ai-complete-guide-en/

= A larger version exists =

A paid edition adds, on top of everything above:

* Appointment booking inside the chat, on a calendar of its own, no Google Calendar, no Calendly, no third-party account. It knows your opening hours, how long an appointment lasts and how many people fit in each slot, and it will not double-book. Customers get a confirmation email and can reschedule or cancel by themselves.
* Numbered PDF quotes with space for a signature, issued during the conversation, carrying your logo and your own terms and conditions.
* Lead scoring: every conversation is classified hot, warm or cold with a one-line reason, recalculated whenever the person writes again. Follow-up emails then go out on their own schedule, sent from your own site, each carrying an unsubscribe link, and they stop by themselves as soon as the person has an appointment booked.
* A free website check the assistant can run for a visitor and hand back as a report: built for web agencies, it looks at what is publicly visible (secure connection, speed, mobile rendering, headings and metadata, images, sitemap, contact details and more) and turns it into a conversation starter instead of a cold quote.
* Portfolio and products inside the chat, from wherever you already keep them: WooCommerce, a page of your own, a list you write by hand, your blog, or the portfolio your theme already provides. No rebuilding of a catalog you have built once already.
* A product search that understands how customers ask, even by size, color or lowest price, and admits what is not in your catalog.
* Knowledge of your site's pages, so the assistant answers from what is actually written on them: nothing to embed, no external index, no snippet to paste anywhere. It reads the pages you select, writes its own summary of each, and that summary is yours to correct.
* Client management dashboard: appointments, quotes, checks, analytics and consents in one place.
* Recoverable history: a visitor keeps the conversation moving from phone to laptop.
* Mailchimp synchronization with double opt-in.
* Wider anti-abuse limits, and far more room for customization: over thirty colors and nine font families.
* Native GDPR tools. Appointments and quotes plug straight into WordPress's own Export Personal Data and Erase Personal Data tools, so a visitor's "send me my data" or "delete me" request is one click, not a manual database search. Appointments and quotes are anonymized rather than deleted outright, since many countries require you to keep financial records; conversations are deleted in full.
* Site hardening, in one panel. Nine switches (disable XML-RPC, hide the WordPress version, block user enumeration, limit login attempts, a generic login error, security headers, disable the file editor, hide your readme and license files, hide or move your login page) so you are not installing a second plugin just to close the basics, plus a database clean-up, manual or scheduled.

Nothing here is locked. The paid edition is a separate plugin, not a key that unlocks code you already downloaded: none of the features listed above ship inside this one.

It is **not** required and this plugin does not nag you about it: everything described above works on its own, for everyone, forever. Details are on a single page inside the plugin, and at https://sabrielagency.com/en/sabriel-ai-en/

== Installation ==

1. Install the plugin from Plugins → Add New, or upload the folder to `/wp-content/plugins/`.
2. Activate it. The setup wizard opens by itself.
3. Choose the assistant's language and enter your business details.
4. Pick an AI engine and paste your API key. Google Gemini also has a free tier you can use for testing; for a public website with visitors in the European Economic Area, Switzerland or the UK, Google requires the paid tier.
5. Save. The chat widget appears on your site right away.

== Frequently Asked Questions ==

= Do I need to create an account? =

No. There is no registration, no license key and no service of ours in the middle. You only need an API key from the AI provider you choose.

= Where do I get an API key? =

Google Gemini: https://aistudio.google.com/apikey | OpenAI: https://platform.openai.com/api-keys | Anthropic Claude: https://console.anthropic.com/

= What does it cost to run? =

You pay your AI provider for what the assistant actually uses, at their published rates. The plugin adds nothing on top. A small business site typically spends very little per month. The AI Engine page shows an estimate of what you spend today, this month and in total, and you can set a monthly budget: the plugin emails you at 50, 75, 90 and 100% of it.

= Is my API key safe? =

It is encrypted before being written to your database, using PHP's OpenSSL extension, which almost every server has: if yours does not, the key is stored as typed and the System status page tells you so plainly. It is never shown again in the admin panel once saved, and it is only sent to the provider you selected, over HTTPS.

= Can I change AI provider later? =

Yes, at any time, without losing anything. Each provider keeps its own key.

= Does it work in my language? =

The assistant and the admin panel ship in nine languages: Italian, English, Spanish, French, German, Portuguese, Dutch, Russian and Indonesian, and the two can be different from each other. By default the assistant replies in whatever language the visitor writes in, whichever one that is. If you prefer, a switch in Settings makes it answer only in the one language you chose, and in that case it says so plainly when a visitor asks.

= Does it slow down my site? =

The widget loads its own small stylesheet and script and nothing else. There are no external fonts and no third-party trackers. Apart from sending email through your site's own mail system, the only outside server the site contacts is the AI provider you configured: when a visitor writes in the chat, and when you yourself use the setup wizard's "Read my site with AI" button or the "Test this key" button. See "External services" below.

== External services ==

This plugin connects to one external service, the AI provider you choose and configure. Nothing is sent to an AI provider until you save an API key for it, and only the provider selected as active is used ("Test this key" contacts the provider whose key you are testing).

**The AI provider you choose.** The plugin calls the provider's API over HTTPS with your own API key:

* Google Gemini (generativelanguage.googleapis.com): terms https://ai.google.dev/gemini-api/terms | privacy https://policies.google.com/privacy
* OpenAI (api.openai.com): terms https://openai.com/policies/ | privacy https://openai.com/policies/privacy-policy
* Anthropic Claude (api.anthropic.com): terms https://www.anthropic.com/legal/commercial-terms | privacy https://www.anthropic.com/legal/privacy

What is sent, and when:

* With each chat message: the conversation so far (the visitor's messages, the first name used in the greeting, the assistant's replies, any attached image or PDF), the business information you entered (business details, price list, opening hours, page links, tone instructions), the current date and time and, for a visitor returning on the same device, a short excerpt of their earlier messages kept in their own browser (about 1,200 characters at most).
* When the chat shows the card to contact a person: the conversation and the visitor's full name, to write the short summary that goes into the WhatsApp message.
* When you press "Read my site with AI" in the setup wizard: the visible text of your homepage (the first 3,000 characters).
* When you press "Test this key": a fixed one-word test message, with no visitor or business data.

How the provider uses and keeps this data is decided by its own terms, linked above.

**Voice input (only if a visitor uses the microphone).** Speech is turned into text by the visitor's own browser through the standard Web Speech API, not by this plugin. Most browsers send the audio to their maker's speech service (Google for Chrome, Microsoft for Edge, Apple for Safari). Only the resulting text reaches your site and the AI provider.

**WhatsApp (only if you set a number and the visitor taps the button).** The button opens wa.me with a message already written: the visitor's name, email and phone if given, and a short summary of the chat. Nothing reaches WhatsApp unless the visitor sends it. Terms https://www.whatsapp.com/legal/terms-of-service | privacy https://www.whatsapp.com/legal/privacy-policy

The plugin never contacts any server belonging to Sabriel Agency on its own, and sends us no usage statistics.

**Reporting a problem (optional).** The System status page has a form that emails a bug report to the plugin author (supporto@sabrielagency.com) through your site's own mail system: what you write, your reply address, an optional screenshot, your site address and the technical summary of the installation (versions, a few environment checks, the administrator email, the plugin configuration, the visit counters of the last 7 days and the last email error, with addresses masked). API keys are never included. Nothing is sent unless you fill in the form, tick the confirmation box and submit it.

== Privacy ==

**What leaves your site, and where it goes.** Only what is listed under External services above: the requests to the AI provider you selected, made with **your** API key and handled under that provider's own terms and, only if a visitor uses them, the browser's own voice recognition and the WhatsApp button. Your site never receives a visitor's audio and the plugin stores none of it.

**Visit statistics and abuse protection.** The widget builds a short code from nine characteristics of the visitor's browser: the way the browser identifies itself, its language, the screen size and color depth, the time zone, the number of processor cores, the platform, whether cookies are enabled and how many plugins it reports. No cookie is written, the code never leaves your site and it cannot be turned back into those characteristics. It is used in two ways. For the visit statistics, a version of it that changes every day is sent to your site with the page address and kept for 90 days with the visit counts: you can switch this off in Settings → Limits, and the chat works exactly the same either way. For the anti-abuse limits, the code is sent to your site with every chat message and with each check on the daily limit, so that the daily message cap can also be counted per device: this happens whether the statistics are on or off, and the site keeps the code only in scrambled form, inside counters that expire after 24 hours. In the EU, reading those characteristics counts as accessing the visitor's device: mention both uses in your privacy notice, and ask for consent where the law requires it.

**What stays on your site.** The visit counters and the AI engine usage figures (daily numbers only, no visitor data) are stored in your own WordPress database. The name, email and past conversations a visitor types into the chat stay in that visitor's own browser and are not saved in your database, except a summary waiting to be sent when the visitor leaves without closing the chat (usually five minutes, then deleted). Otherwise the only trace is a scrambled (hashed) form of the email address, the network address and the device code, inside the anti-abuse counters (they expire after one hour or 24 hours), inside the permission to email the chat summary (it expires after 30 days) and inside the mark of what was already emailed (one day). The assistant recognizes someone returning on the same device because the browser tells it, not because the site kept a record. Nothing is sent to Sabriel Agency.

**Emails.** The conversation summary is sent once, when the conversation ends, to the visitor's own address and to the address you configured, through your site's normal mail system.

**Removing everything.** Deleting the plugin from the Plugins screen removes its settings, API keys, visit counters, AI engine usage figures and scheduled tasks. Customer data left by the paid edition, if the site ever ran it, is only removed if you first switch on "Also delete customer data" in Settings, off by default. If the paid edition is still installed, deleting this one removes nothing: both share the same settings.

== Screenshots ==

1. The chat widget on a live site, in the colors of the business.
2. The customization page: logo, bot name and colors, with the live preview.
3. The AI engine page: three providers, your own key, and the price of every model.
4. Settings: business details, price list and page links.
5. The setup wizard, which reads your homepage and suggests a tone of voice.
6. System status: what is configured, what is missing, and real tests for the key and for email.
7. The documentation, built into the plugin and exportable as a single HTML file.

== Changelog ==

= 1.0.17 =
* New: on the AI Engine page the "AI engine usage" box shows the estimated spend of today, of the month and in total, the average per answer, input, output, reasoning and cached tokens, engine errors by type, retries and visitor limits.
* New: monthly budget for the AI engine, with an email at 50, 75, 90 and 100%.
* Improved: the conversation summary is emailed once, when the conversation is over: with the chat X, with a new conversation, after five minutes without writing, or when the visitor closes the tab, the browser or the phone app. Changing page, minimizing or closing just the chat window no longer sends emails.
* Improved: when the AI provider refuses just for a moment, without charging, the plugin retries once by itself before answering the visitor.
* Improved: a message the AI engine refuses without charging for it no longer uses up the visitor's message limit.
* Improved: with Claude the fixed part of the bot instructions goes into the prompt cache, which costs much less.
* Fixed: the "Your details" box stays open when you select the text of a field and release the mouse outside the box.
* Updated: model prices checked again on the official price lists; GPT-5, GPT-5 mini, GPT-5 nano and o3 among the retired models.
* Updated: the documentation explains usage, budget, automatic retry and prompt cache and, like the suggested privacy text, when the chat summary is sent.

= 1.0.16 =
* Improved: the plugin also recognizes the language of many short questions in Portuguese and Indonesian, such as "Têm artigos sobre pão?", and tells the bot to answer entirely in that language.
* Improved: the contact box that opens when the visitor asks to talk to a person (WhatsApp, email, phone and message) now takes the full width of the chat, on computers and on phones.

= 1.0.15 =
* Improved: languages. With "Speaks the language of whoever writes to it" on, if a customer goes back to the bot's language with a short message, for example "do you have bigger pots?" after writing in German, the plugin tells the bot that the customer has switched language, so the bot answers in that language.
* Improved: multilingual sites with Polylang or WPML. The privacy link under the welcome form and the links to your pages that the bot gives in its answers open the translated page in the language of the page, when there is one. A password-protected translation is never used.
* Fixed: in Brave for Android the chat could move slightly when the keyboard opened or closed. Now it stays still.
* Updated: AI models. In "Custom model…" GPT-5.1 and GPT-5.4 nano move among the models left out, with the date OpenAI switches them off, and Claude Sonnet 4.5, switched off by Anthropic on 30 November 2026, is among those already switched off. Prices and models checked again on 5 December 2026.
* Updated: tested with WordPress 7.2.
* Updated: the documentation explains the language switch and the links in the page language on sites with Polylang or WPML, in all nine languages.

= 1.0.14 =
* New: GPT-6.2 Astra, GPT-6.2 Sol and GPT-6.1 Terra in the OpenAI model list. GPT-6 Astra and GPT-6.1 Sol leave the list: they keep working for whoever uses them, and the panel suggests the replacement.
* New: in AI Engine and in the Setup wizard, choosing "Custom model…" shows the list of the other models that work with Sabriel AI, with price and notes (tap a name and it goes into the field), and which models were left out and why.
* New: a suggested text for your privacy policy. In WordPress, Settings, Privacy, the policy guide has a "Sabriel AI" entry you can copy.
* Improved: the chat colors and font stay inside the chat and no longer change the site's colors, even when the theme uses variables with the same name. Text on the primary color and on the message background, and the initials, take a light or dark shade by themselves when they would not read with your colors.
* Improved: the chat style sheets load at the bottom of the page together with the chat, so they no longer slow down the first display of your site. If your theme's CSS had rules for the chat, write body in front of them (for example body #sar-tog instead of #sar-tog): that way they still apply.
* Improved: the language of the answers. With one language chosen in the settings, the bot keeps it also after a very short message such as "ok"; without it, the bot answers in the language of the customer's message, also when it mixes two close languages such as Portuguese and Spanish, and an e-mail or web address no longer changes the language.
* Improved: when a customer asks for a person and the bot gives no contact details, the plugin opens the contact box; on a site with no contact details filled in, the sentence next to the box is written by the plugin and says how to write to you. Without a WhatsApp number, the bot no longer mentions WhatsApp.
* Improved: emails. When the support email is not on the site's domain, they leave from the site's address with your business name and replies still reach you, so they end up in spam less often. The same address receives at most six chat summaries a day, only after a bot reply in the last 24 hours.
* Improved: consents. With a cookie banner that uses the WP Consent API, or with Complianz, the chat visits are counted only after the visitor accepts statistics, also on the same page.
* Improved: the chat limits are saved in the plugin's own table, so they hold also on sites with an object cache (Memcached, Redis, LiteSpeed).
* Improved: importing a configuration accepts files saved again with Windows Notepad, names yes/no boxes written as words, and always lets you go back to the previous configuration.
* Improved: an API key that can no longer be read is always reported as unreadable.
* Updated: the documentation uses the same names as the panel and explains the list of custom models, the language of the answers, the contact box on sites without contact details and where the limits are saved.

= 1.0.13 =
* Improved: the chat can be used with the keyboard too, and screen readers read out the bot replies, the chat notices and the errors of the details form.
* Improved: the widget does not show inside page builder editors or on AMP pages, and it is not printed with the page.
* Improved: the WhatsApp button says "Preparing your message…" while the summary for your team is being prepared, then opens at the first tap on every phone, iPhone included.
* Improved: dates and amounts follow the site's country, for example British English. On multilingual sites the translated welcome bubble also shows on the variants of a language, and the widget, the Dashboard and the AI Engine page also work when WPML puts the language in the address.
* Improved: replies keep codes in square brackets such as [SUMMER10] and the text of links, the full stop at the end of a sentence stays out of addresses, and "Monday - Friday" or sizes such as "S-XL" stay ranges. A customer writing in another language can ask for your contacts again in their own words.
* Improved: when you save Customization or Settings, the plugin clears the page cache of the most used cache plugins (LiteSpeed Cache, WP Rocket, W3 Total Cache and others), so visitors see the changes right away.
* Improved: in AI Engine, "Test this key" reminds you to save a new key first, says "Works" only when the engine answers with some text and recognizes an expired session. The last error box also shows invalid answers and answers stopped by the provider's filters, and "Remove key" switches only to an engine with a readable key.
* Improved: the Setup wizard reads your site with AI right from the first install, with the key just pasted, and checks the shape of the key like the AI Engine page.
* Improved: heavy photos attached in the chat are sent lighter, so they work with all three engines, and the largest file accepted also takes the server memory into account.
* Improved: in Settings, percentages and the installment threshold can also be written with a comma, a time range written halfway is pointed out instead of disappearing, a link without a label takes the page title and the page titles synced from the site keep their symbols.
* Improved: the chat icons, "Minimize" included, look the same with any theme. If the browser does not let anything be saved, reopening the chat on the same page does not ask for the details again.
* Updated: the documentation explains keyboard and screen readers, where the widget does not show, dates and amounts, the WhatsApp button, the page cache, the key test and the last engine error, attached photos and files, and time ranges written halfway.

= 1.0.12 =
* New: two limits in Settings, Limits tab. "PDF attachments in the chat, every 24 hours" (5 per visitor by default) and "Chat messages for the whole site, per hour" (300 by default, 0 switches it off). When one is reached, the chat answers by itself with your email, without calling the AI engine, and for the hourly ceiling you also get an email, at most one a day.
* Improved: the chat's anti-abuse limits count more precisely. Messages sent all at once are counted one by one and an IPv6 address counts for its whole network. Behind a proxy or load balancer the chat keeps working for everyone: when every visitor arrives from an internal address, the per-connection limit is ten times higher.
* Improved: the chat works without the PHP mbstring extension too, and its answers are never stored by caches such as LiteSpeed, proxies or CDNs.
* Improved: real links of your site stay in the replies: files uploaded to the Media library (for example the PDF menu or price list), archives and categories.
* Improved: the "Your details" window keeps its rounded corners when it scrolls.
* Improved: "Unlock the limits" also resets the PDF count and the hourly ceiling. Uninstalling also removes the page texts read by a paid edition, if the site used one before.
* Updated: AI engine models and prices checked again on 15 November 2026. In the exported Documentation the price table says "Free edition".
* Updated: the documentation explains the two new limits, what "Unlock the limits" resets, sites behind a proxy and the real links kept in the replies.

= 1.0.11 =
* Improved: dates written by the customer are read with more care when they ask whether you are open. "Saturday 21/11", "Friday next week" and "a week from today" now lead to the day the customer means, in all nine languages.
* Improved: a day in the past ("last Friday"), a street named after a date or a date of birth no longer counts as the day the customer asks about: the assistant reads the whole message.
* Improved: when the chat closes by itself after five minutes of silence and the visitor reopens it, the assistant carries on with the same conversation, even if the visitor has moved to another page in the meantime: it remembers everything written before the pause and does not make up anything that was never said.
* Improved: on multilingual sites with Polylang or WPML, the chat follows the language of each page: the widget opens in that language, the assistant greets and answers in it, and the chat emails follow it too.
* Improved: if the complete edition of Sabriel AI is also installed on the site, this edition steps aside without errors, and deleting this edition removes nothing, because the two share the same settings.
* New: Claude Fable 5.2 takes the place of Fable 5.1 in the model list, at $8 / $40 instead of $10 / $50. If you were using Fable 5.1 it keeps working, and the AI engine page suggests Fable 5.2.
* New: after the first conversations, a one-time invitation at the top of the Dashboard to leave a review on WordPress.org. It offers nothing in return and closes for good with one click.
* Improved: in the exported documentation, a reader who cancels a payment goes back to the product page instead of the site the file was exported from.
* Updated: the documentation explains when Google requires the Gemini paid tier, what happens when the chat closes by itself, how the chat works on multilingual sites, when the review invitation appears and which days count as the day asked about.
* Updated: new plan prices of the complete edition.

= 1.0.10 =
* Improved: when a customer comes back and asks whether you remember them, the bot tells them what you talked about, taking it from the summary of previous conversations that their browser keeps, instead of replying that it has no details; it never confirms a price or a discount written in that summary on its own.
* Improved: the plugin removes the AI engine's internal reasoning in more cases, for example a note on the language and tone to use, or reasoning written in English before a reply in another language, both in the chat and in the conversation summary sent by email.
* Updated: documentation and translations in all nine languages.

= 1.0.9 =
* New: at the top of the AI Engine page, the "Last AI engine error" box tells you when the engine refused a request, with which engine and model, the error code and what to do; System status flags it when the assistant has stopped answering. Neither the key nor visitors' texts are ever stored.
* Improved: the days the customer asks about ("29 October", "29/10", "tomorrow", "in 5 days", "Saturday or Sunday", "this weekend") are read by the plugin in all 9 languages and checked against your opening hours, so the assistant knows straight away whether you are open that day and, for today, whether you are open right now.
* Improved: "are you open now?" and questions about lunch breaks or being open all day get the right answer, worked out by the plugin from your opening hours.
* Improved: opening hours reach the assistant in a clearer form, open days first and then all closing days together, so a closed day no longer looks attached to an open one.
* Improved: when you save the opening hours, a note points out a time range that starts at midnight without the evening shift before it, for example one left over from a night shift you removed. The saved hours stay as they are.
* Improved: prices in the chat. "VAT excluded" is written with the words of the reply's language, a price written as a single figure is given as a fixed price, and the payment split is explained in full sentences.
* Improved: the assistant knows your WhatsApp number when a customer asks how to reach you.
* Improved: when you allow off-topic conversations, the assistant really answers them, briefly, and then reminds the customer what you do.
* Improved: the AI engine's internal reasoning no longer reaches the customer or the chat summary email.
* Improved: in the setup wizard, "Read my site with AI" suggests the motto and tone in the bot's language.
* Updated: documentation and translations in all nine languages.

= 1.0.8 =
* Improved: on phones, the full-screen chat stays still under the finger, also with the keyboard open and while the browser hides or shows its bars.
* Improved: on phones, the chat always covers the whole visible screen and reaches the open keyboard, also in Brave with its bottom toolbar; any extra room the browser shows below it takes the chat color, darkened while «Your details» is open.
* Improved: the bot name at the bottom of the chat stays right below the typing field in every browser, Firefox included, with the room for the phone's system bar below it where it is needed.
* Updated: the «The chat on phones» section of the documentation, in all languages.

= 1.0.7 =
* New: Claude Haiku 5.5 is the recommended Claude model and GPT-6.1 Sol replaces GPT-6 Sol. A model that leaves the list keeps working, and the panel suggests its replacement.
* Improved: on phones, the full-screen chat stays in place while the keyboard is open, and the page behind it no longer scrolls or reloads. Better layout in landscape and on small laptop screens.
* Improved: faster and complete replies with Gemini 3.1 Pro and 3.8 Flash, and longer answers when a model needs them.
* Improved: GIFs and very large photos are prepared automatically, so they work with all three AI engines. Attachments are also checked by the server.
* Improved: a visitor who reached the message limit can write again as soon as the limit is lifted, without reloading the page, and the chat shows clearer messages when a limit is reached.
* Improved: the chat summary email shows bold text and links as they appear in the chat, shows the full address of links to other sites, and is more reliable.
* Improved: the privacy line under the chat's welcome form links your privacy policy also when it is listed as the «privacy» row in Page links.
* Improved: the chat stays open while the visitor is typing, keeps the contact buttons in long conversations full of emoji, and always shows the bot's initial in uppercase when no logo is set.
* Improved: accessibility: visible keyboard focus on the chat controls, notices that stay visible above the full-screen chat on phones, no automatic zoom on iPhone in the message box, and buttons that stay readable with any main color.
* Improved: opening hours that run past midnight are described to the assistant as one shift.
* Improved: when the business name is empty, emails and the assistant use the site name, written correctly even with apostrophes and ampersands.
* Improved: settings and setup wizard. Enter no longer closes the wizard halfway, a field with an error opens its step or tab, a website address without https:// is explained, very long price lists are handled safely, and the configuration import checks every value, names what it skipped and can be undone.
* Improved: System status shows clearer engine and key information, and masks email addresses in error reports and in the support summary.
* Improved: dates follow the panel language, visit statistics follow the site's time zone, old visit data is cleaned up every day, and the plugin writes far less to the database on busy sites.
* Improved: the documentation opens in the language chosen for the panel, and translations were reviewed in all nine languages, with American English throughout.
* Improved: the uninstall cleanup is more thorough.
* Updated: AI models and prices checked on the providers' official pages.
* Updated: documentation for every change, in all nine languages.

= 1.0.6 =
* AI engine: the model list and prices are up to date (Claude Opus 5.5, Sonnet 5.5 and Fable 5.1, Gemini 3.8 Flash, GPT-6, with GPT-6 Luna now the recommended OpenAI model), always shown at the full list price, with the date they were checked.
* When the model you use leaves the list, it keeps working: the menu still shows it and a notice on the plugin pages suggests the recommended replacement and its price. The notice disappears as soon as you switch.
* The newest Claude models are supported: each request is adapted to the model you pick (no temperature where it is no longer accepted, reasoning kept to a minimum), so replies are never cut short.
* "Test this key" now uses exactly the same request as the chat for all three engines, and a failed test explains the real reason in your language: key refused, credit used up, request limit reached, model not included in Google's free plan, or a busy service.
* The assistant's replies and all the plugin's texts now use regular punctuation instead of long dashes, in all nine languages.
* Translations: the unlock notice on the dashboard now uses the correct plural in every language.
* Documentation updated in all nine languages.

= 1.0.5 =
* Links to your own site are now checked before the visitor sees them. If the assistant writes a link to a page of your site that does not exist, the link is removed and its words stay, so nobody lands on a 404 page. Links to real pages, posts, products and categories, the pages you listed in the settings and links to other websites stay exactly as they are.
* Documentation updated in all nine languages.

= 1.0.4 =
* The direct contact card now closes the sentence it belongs to. When the assistant introduced the card in the middle of a sentence, the punctuation that came after it was left hanging under the card as a lone character in the chat bubble.
* The same tidy-up now applies wherever the plugin removes one of its internal markers from a reply, so no stray comma, colon or full stop is left behind in the bubble.
* Fixed: contact details containing the characters `$&` or `$'` are printed in the contact card exactly as you typed them.

= 1.0.3 =
* The "The bot speaks every language" switch now does exactly what its name says. With it off, the assistant answers in the language you chose and in that one only: a visitor writing in another language, and one who asks it outright to switch, both get a courteous line back in the chosen language and the conversation carries on from there.
* Asked which languages it speaks, the assistant now answers truthfully for your site: with the switch off it says it replies in that one language, with the switch on it says it follows whichever language the visitor writes in.
* Panel wording and built-in documentation reworded to match, in all nine languages.
* Tested with WordPress 7.1.

= 1.0.2 =
* Fixed: when a project's price reached or exceeded the instalment threshold, the assistant could still say the threshold wasn't reached and describe the standard payment as the only option. It now checks the real price against the threshold and, at or above it, puts the standard payment split and the instalment plan on the table together, as equal options for the customer to choose from.
* The threshold is now explicitly inclusive: a project priced at exactly that figure already qualifies for instalments, matching the "minimum threshold" label in the settings panel.
* If asked how many instalments there are, of what size, or over what period, the assistant no longer improvises: it explains the plan is agreed with you directly, since the plugin never collects those details.
* Documentation and System status now describe the threshold consistently with this behaviour.

= 1.0.1 =
* Description update: added details about the Pro edition's GDPR export/erase tools and site-hardening panel.

= 1.0.0 =
* First public release.
* Chat assistant powered by the engine you choose (Google Gemini, OpenAI or Anthropic Claude) with your own API key, stored encrypted on your own site and sent to nobody else. Every model is listed with what it costs, and you can switch engine at any time.
* Answers built from your own price list, business details, opening hours, currency, tax rate and payment terms. When the assistant does not know something it says so, and it never invents a price or a web address: it points visitors to the pages you listed, and to nothing else.
* Reads images and PDF documents your visitor attaches, when the engine you picked supports them.
* Takes voice messages: the visitor's browser turns speech into text, and only the text reaches your site and the AI provider.
* Knows your opening hours, shifts that run past midnight included, and tells someone writing at 11pm that you are closed instead of leaving them waiting.
* Hands the conversation over to a person when it should: WhatsApp, email and phone buttons with the message already written, or a written message that reaches you by email when nobody is available.
* Emails the visitor a tidy summary when they leave and notifies you at the same time, and recognises a returning visitor on the same device to pick up where you left off.
* Setup wizard that reads your homepage with the engine you just connected and suggests a tagline and a tone of voice, with seven ready-made tones to start from, and a free-text field where you tell the assistant how to talk.
* Your brand: bot name, logo and the widget's main colors with a live preview. Any credit under the chat is optional and off by default.
* Nine languages, in the panel and in the chat. The assistant replies in the language your customer writes in, from their very first message, and follows them if they switch mid-conversation.
* A daily message cap you decide, with abuse protection, and a dashboard of the last 30 days (visits, unique visitors, chats opened, blocked attempts and your most visited pages), with the data kept for 90 days, which you can switch off.
* System status page that checks what actually breaks (whether your key is readable, whether the server can encrypt it, whether each engine really answers) plus export and import of the whole configuration to move a finished setup onto the next site.
* Documentation built into the plugin, in all nine languages, exportable as a single HTML file.

== Upgrade Notice ==

= 1.0.17 =
AI engine usage and a monthly budget with email alerts, a safe automatic retry, prompt cache with Claude, and the chat summary emailed once per conversation.

= 1.0.16 =
The bot recognizes more short questions in Portuguese and Indonesian, and the contact box takes the full width of the chat.

= 1.0.15 =
Links in the right language on Polylang and WPML sites, the bot follows a customer who goes back to its language, steady chat in Brave for Android. Tested with WordPress 7.2.

= 1.0.14 =
New list of custom AI models and the new OpenAI models. The chat colors stay inside the chat, the site loads faster, the bot keeps the customer's language and opens the contact box when someone asks for a person.

= 1.0.13 =
The chat works with the keyboard and screen readers and stays out of page builders, AMP pages and print. Dates and amounts follow your site's country, the AI engine key test and errors are clearer, photos are lighter and settings are sturdier.

= 1.0.12 =
Two new limits keep your AI spending under control: PDF attachments per visitor every 24 hours and chat messages for the whole site per hour. The anti-abuse limits count more precisely and chat answers are never stored by caches.

= 1.0.11 =
Dates the customer writes are read with more care, the chat reopened after a pause carries on the same conversation, the chat follows the page language with Polylang and WPML, and Fable 5.2 joins the models.

= 1.0.10 =
Returning customers who ask whether you remember them get a real answer, and more of the AI engine's internal reasoning is kept out of the replies.

= 1.0.9 =
Clearer answers about opening days, open now and lunch breaks, VAT written in the customer's language, real answers to off-topic questions when you allow them, and a box that explains AI engine errors.

= 1.0.8 =
Steadier full-screen chat on phones: it stays still under the finger, reaches the open keyboard in every browser and always covers the page behind it.

= 1.0.7 =
Updated AI models, a steadier chat on phones, clearer chat summaries and many refinements to the settings and translations.

= 1.0.6 =
Up-to-date AI models and prices, support for the newest Claude models, and clearer messages when you test your API key.

= 1.0.5 =
Links to pages of your site that do not exist are no longer shown to visitors.

= 1.0.4 =
Tidier chat bubbles: no stray punctuation left under the contact card, and contact details always printed as you typed them.

= 1.0.3 =
The language switch now really locks the assistant to a single language when you turn it off, and the assistant describes its own languages accurately.

= 1.0.2 =
Instalment threshold now read correctly at or above the figure you set.

= 1.0.1 =
Description update only, no code changes.

= 1.0.0 =
First public release.