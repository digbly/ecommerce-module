# Ecommerce module

Products with variants, categories, coupons, carts, orders and payments. It ships
the admin screens and backend services; there is no public storefront yet.
Shipping is not implemented.

## Standalone environment

The package runs without a host application on Orchestra Testbench with an
SQLite database:

```bash
composer install
composer build   # publish assets, recreate the tools database and seed it
composer serve   # http://127.0.0.1:8000/admin/ecommerce/orders
composer test    # PHPUnit with SQLite in memory
```

Sign in with `test@example.com` / `password`. `composer build` deletes all data.
To use another port, copy `workbench/.env.example` to `workbench/.env` and
change `SERVER_PORT`.

The module loader points at the parent directory of this package, so the
checkout directory does not need a fixed name.

## Setup in a host application

```bash
composer require digbly/ecommerce
php artisan migrate
php artisan module:enable Ecommerce
php artisan permission:generate
```

Unpaid online orders are cancelled by `ecommerce:cancel-expired-orders`, which
needs the Laravel scheduler (`php artisan schedule:run` every minute).

## Payment methods

Create them under **Shop → Payment methods**: cash on delivery, bank transfer
(the account details are the instructions), Stripe or PayPal, any number of
each. Prices are USD, stored as integer cents. Credentials are encrypted with
`APP_KEY`, so changing that key means entering them again.

Save an online method to see its webhook URL, register it at the provider, then
enter the secret the provider gives you.

| Gateway | Events |
| --- | --- |
| Stripe | `checkout.session.completed`, `checkout.session.expired`, `checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed` |
| PayPal | `CHECKOUT.ORDER.APPROVED`, `PAYMENT.CAPTURE.COMPLETED` |

## Building a storefront

```php
$cart = app(\Modules\Ecommerce\Services\CartService::class);
$cart->add($user, $variantId, 2);
$cart->applyCoupon($user, 'SAVE10');
$method = app(\Modules\Ecommerce\Payments\PaymentManager::class)->available()->first();
$order = $cart->checkout($user, $method->id, ['customer_name' => '…', 'customer_email' => '…']);

$intent = app(\Modules\Ecommerce\Payments\PaymentManager::class)->pay($order, $returnUrl, $cancelUrl);
// $intent->redirectUrl or $intent->instructions
```

Show options with `$product->localizedOptions()` and a variant with `$variant->label()`.
The `value` of an option never changes with the language.

Cancelling an order or marking it paid expires its open Stripe session.

Business rule failures throw `CommerceException` with a translated message.
Register another payment type with `PaymentManager::register()`.
