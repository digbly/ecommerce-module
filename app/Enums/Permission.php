<?php

namespace Modules\Ecommerce\Enums;

enum Permission: string
{
    case ProductsView = 'ecommerce.products.view';
    case ProductsCreate = 'ecommerce.products.create';
    case ProductsUpdate = 'ecommerce.products.update';
    case ProductsDelete = 'ecommerce.products.delete';

    case CategoriesView = 'ecommerce.categories.view';
    case CategoriesCreate = 'ecommerce.categories.create';
    case CategoriesUpdate = 'ecommerce.categories.update';
    case CategoriesDelete = 'ecommerce.categories.delete';

    case CouponsView = 'ecommerce.coupons.view';
    case CouponsCreate = 'ecommerce.coupons.create';
    case CouponsUpdate = 'ecommerce.coupons.update';
    case CouponsDelete = 'ecommerce.coupons.delete';

    case OrdersView = 'ecommerce.orders.view';
    case OrdersCreate = 'ecommerce.orders.create';
    case OrdersUpdate = 'ecommerce.orders.update';

    case PaymentMethodsView = 'ecommerce.payment-methods.view';
    case PaymentMethodsCreate = 'ecommerce.payment-methods.create';
    case PaymentMethodsUpdate = 'ecommerce.payment-methods.update';
    case PaymentMethodsDelete = 'ecommerce.payment-methods.delete';

    case SettingsUpdate = 'ecommerce.settings.update';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
