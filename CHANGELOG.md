# Changelog

## 0.2.0

- Uses NoncePay API v2; orders created before this version keep working.
- Each order gets a NoncePay checkout (`POST /v2/checkouts`) instead of a v1 payment link, with the order and cart
  ids as metadata. "Coins offered" keeps its ticker format (`trc20/usdt,bep20/usdt,btc`), sent as asset + network.
- The order is marked paid on the signed `checkout.paid` event (`NoncePay-Signature`, refused when more than 5
  minutes old), with the checkout id as transaction id; `payment.*` and `checkout.expired` events are logged.
- v1 links of orders placed before 0.2.0 keep their `x-ca-signature` callbacks at the same URL and are still reused
  by the **Pay with crypto** button while open.
- The return page matches the redirect on its `success_token`.

## 0.1.1

- PrestaShop 9 and PHP 8.4 supported.
- PrestaShop Addons validator: `.htaccess` in the module root, PrestaShop coding standard.

## 0.1.0

First release.

- "Pay with crypto" payment option at checkout through a NoncePay payment link and its hosted payment page.
- Orders placed in a new "Awaiting NoncePay payment" status; one link per order and total, reused when the customer
  comes back from the confirmation page or their order history.
- Signed callback (`x-ca-signature`, RSA-SHA256) moves the order to "Payment accepted" once, with the link id as
  transaction id.
- Underpayment tolerance (0 to 1%), overpayments recorded as received, option hidden for currencies NoncePay does not
  price.
- English and French.
