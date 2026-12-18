# Module listing — English

## Name

Pathly, the AI testing agent

## Short summary (under 200 characters)

Pathly tests your shop like a customer: the site answers, the cart and the checkout work. After each update it runs the tests again. You know before your customers.

## Description

### The problem

The server answers, the home page loads, and yet nobody can order: an updated module broke the "Order" button, the cart stays empty, the payment page is blank. You learn it from a customer, or from falling sales.

### What Pathly does

Pathly, the AI testing agent, visits your shop like a customer and tells you as soon as something breaks.

- **Your shop answers**: once connected, Pathly checks every 5 minutes that your shop is online.
- **Your cart and checkout work**: Pathly recognises PrestaShop and prepares the test of your cart: add a product, then go up to the payment page. You choose the test before it is saved.
- **After each update**: when you install or update a module, the theme or PrestaShop, Pathly runs your tests again by itself. An "I just updated my shop" button does the same by hand.
- **A widget read in 2 seconds** on the PrestaShop dashboard: "All is well" or "1 problem on your cart", the number of tests passed, and what Pathly suggests to test next.
- **Proof of ownership in one click**: when you connect your account, the shop is recognised as yours. Nothing to copy, nothing to paste.
- **Availability badge** in the footer, linked to your public status page. Off by default.

### Pathly does nothing behind your back

It never pays, never sends a form and only types test values.

### Data and security

- Nothing is sent to Pathly before you connect the module.
- Then only the address of the shop, the versions of PrestaShop and of the module, and the name of a module or theme you update are sent. No customer data, no order.
- The API key is encrypted in the shop and never displayed again.
- We apply the GDPR. App, API, workers and screenshots: GCP europe-west1. DPA available.
- Screens reserved to administrators.

### Good to know

Each run of the cart test creates a test cart on the shop. It can trigger your abandoned-cart reminders.

### Price

The module connects to a Pathly account: 7, 19 or 49 € excl. VAT per month and per test scenario. 14-day free trial.

### Compatibility

PrestaShop 1.7.7 to 9, PHP 7.2 or later. Multistore: the module watches the shop of the current context.

## FAQ

**Do I need a Pathly account?**
Yes. The module offers to try it free for 14 days, then you paste an API key.

**Which API key should I create?**
In Pathly, Settings then API keys, with the permissions listed on the settings page of the module.

**Does the cart test place real orders?**
No. It stops before payment and only types test values. It does create a test cart at each run.

**What happens after a module update?**
The module tells Pathly, which runs your tests again at once. Two runs are at least 10 minutes apart.

**How does Pathly know the shop is mine?**
When you connect, the module adds a small tag, invisible to visitors, in the pages. Pathly reads it and confirms the shop is yours.

**Do my customers see anything?**
Only if you turn the badge on: a small image in the footer, loaded from pathlyhq.com, that links to your status page.

**What if I uninstall the module?**
Its settings and the verification tag are deleted from the shop. Your tests stay in your Pathly account, where you can delete them.

**Does Pathly recognise every shop?**
It recognises PrestaShop. If your theme is heavily customised and Pathly does not find the cart, you can record the test yourself in Pathly, without code.

## Changelog

### V7 (coming)

- New name: Pathly, the AI testing agent. Plain-language texts.
- Proof of ownership of the shop in one click, when you connect.
- Dashboard widget: "All is well" or the problem in plain words, tests passed, proposals.
- Tests run again after the install or update of a module, of the theme or of PrestaShop, and an "I just updated my shop" button.

### 1.0.0

- Connection with an API key.
- Check of the shop every 5 minutes, created or reused automatically.
- Cart test prepared by Pathly, validated in one click.
- Tests run again after an update of PrestaShop or of a module.
- Dashboard widget, availability badge off by default.
- French, English, Spanish and German translations.
