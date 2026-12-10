# SilverShop Product Feed

Google Shopping (`/productfeeds/google`) and Pricerunner (`/productfeeds/pricerunner`) XML feeds for SilverShop.

Branch `ss6`: Silverstripe 6.3+, SilverShop core 6.4+, PHP 8.3+.
(`ss4` / `ss5` are the older branches.)

## Installation

```json
"repositories": [
    {"type": "vcs", "url": "https://github.com/nobrainer-web/silvershop-product-feed.git"}
],
"require": {
    "meldgaard/silvershop-product-feed": "dev-ss6"
}
```

Until `ss6` is pushed, use the local clone as a path repo:
`{"type": "path", "url": "/path/to/silvershop-product-feed", "options": {"symlink": true, "versions": {"meldgaard/silvershop-product-feed": "dev-ss6"}}}`.

Run `sake db:build --flush`. The first build imports the Google product taxonomy
(`thirdparty/google-taxonomy.txt`, ~5,400 rows) into `ProductFeedCategory`.

The module adds these fields to products: `RemoveFromProductFeed`, `GoogleCondition`, `Brand`, `EAN`,
`PricerunnerDeliveryTime`, `GoogleProductCategory` and `PricerunnerProductCategory` (CMS tab "Product Feeds").
It adds `RemoveFromProductFeed` and `EAN` to variations.

The category settings that products inherit are opt-in:

```yaml
SilverShop\Page\ProductCategory:
  extensions:
    - Meldgaard\ProductFeed\CategoryFeedExtension
```

## Which products are in the feeds

- Published products (the feeds run in Live mode), except the classes in `excluded_classes`.
- Google: products without `RemoveFromProductFeed`. Pricerunner: all products (as before).
- Variations with `RemoveFromProductFeed` are left out of both feeds.
- Options `check_can_view` and `require_title_and_price` (both off by default).
- Hooks that change the product list: `updateGoogleShoppingFeedItems(&$items)` and `updatePricerunnerFeedItems(&$items)`.

## Configuration (Google feed)

All defaults keep the output of the pre-SS6 module.

```yaml
Meldgaard\ProductFeed\ProductFeedController:
  include_variations: true        # false = one <item> per product ("products only")
  use_inherited_values: false     # true = Brand / google_product_category from the nearest category when the product has none
  default_condition: 'new'        # when the product has no GoogleCondition
  default_availability: 'in stock' # when neither the variation nor the product has hasAvailableStock()
  price_format: 'nice'            # 'nice' = the Price field's own rendering (as before); 'google' = "1195.00 DKK"
  currency: ''                    # for 'google'; empty = ShopConfigExtension base_currency
  id_field: 'InternalItemID'      # g:id
  mpn_field: 'InternalItemID'     # g:mpn
  images_method: ''               # e.g. 'SortedImages': first image = g:image_link, the next ones = additional_image_link
  max_additional_images: 10
  image_size: []                  # e.g. [800, 800] = Fit(800, 800)
  category_separator: ' > '
  category_depth: 10
  shipping: []                    # fixed blocks: [{country: DK, price: '0 DKK'}] (keys country, region, service, price)
  check_can_view: false
  require_title_and_price: false
  excluded_classes:
    - GiftVoucherProduct
  optional_fields:                # built-in fields, all off by default
    item_group_id: false          # variations: the product's id_field (or ID)
    mpn: false
    sale_price: false             # regular price in g:price, selling price in g:sale_price when it is lower
    product_type: false           # path of the product's parent category
    custom_label_0: false         # most specific (deepest) category path of the parent + ProductCategories
    custom_label_1: false         # all of those category paths, ' | ' separated
    additional_image_link: false
  DefaultDelivery: ''             # Pricerunner productDeliveryTime fallback
```

`sale_price` knows about silvershop/discounts. When `ProductDiscountExtension` is installed, it uses
`getTotalReduction()` (for example a SpecificPrice). Otherwise it compares `sellingPrice()` with the base price.

Availability is `In Stock` / `Out of Stock` from a `hasAvailableStock()` method on the variation or the product
(sites add this method). Without it, the feed uses `default_availability`.

## Hooks for site-specific values

Add an extension to `Meldgaard\ProductFeed\ProductFeedController`:

```php
public function updateFeedItem(array &$data, Product $product, ?Variation $variation, string $feed): void
```

The `$data` keys are:

- `Title`, `Description`, `ID`, `Link`, `ImageLink`
- `Price`, `SalePrice`, `Condition`, `GTIN`, `Availability`
- `Brand`, `GoogleProductCategory` (taxonomy ID), `ItemGroupID`, `MPN`
- `ProductType`, `CustomLabel0`, `CustomLabel1`
- `AdditionalImageLinks`: a list of `['Link' => ...]`
- `Shipping`: a list of `['Country' => ..., 'Price' => ...]`
- `Extra`: a list of `['Tag' => 'g:gender', 'Value' => 'female']`, rendered as `<g:gender>female</g:gender>`
- `Product`, `Variation`, `IsVariation`

Set `$data['Exclude'] = true` to drop the item. The template XML-escapes all values.

`updateFeedItemList(ArrayList $list, string $feed)` runs after all items are built.

The module's `google.ss` renders `$FeedItems` (the built items). The template still gets `$Items` (the product
list), so older site template overrides that loop products and variations themselves keep working.

## Templates

- `templates/Meldgaard/ProductFeed/google.ss` loops `$FeedItems`.
- `templates/Meldgaard/ProductFeed/pricerunner.ss` loops `$Items` and `$Variations` (unchanged).

Override them in your theme or in `app/templates/Meldgaard/ProductFeed/`. Products also have these methods for templates:

- `getInheritedBrand()`
- `getInheritedGoogleProductCategory()`
- `getInheritedPricerunnerProductCategory()`
- `getInheritedPricerunnerDeliveryTime()`

A route to the controller without an action (for example a site's old URL) serves the Google feed.

## Example: ribecykellager (products only, replaces i-lateral/googleshoppingfeed)

```yaml
Meldgaard\ProductFeed\ProductFeedController:
  include_variations: false
  use_inherited_values: true
  check_can_view: true
  require_title_and_price: true
  price_format: 'google'
  currency: 'DKK'
  images_method: 'SortedImages'
  max_additional_images: 1
  image_size: [800, 800]
  shipping:
    - country: DK
      price: '0 DKK'
  mpn_field: 'MPN'               # the site's own field
  optional_fields:
    mpn: true
    sale_price: true
    product_type: true
    custom_label_0: true
    custom_label_1: true
    additional_image_link: true
  extensions:
    - App\Shop\ShoppingFeedExtension

---
Name: ribe-shoppingfeed-route
After:
  - '#rootroutes'
  - '#coreroutes'
---
# keep the old URL /shoppingfeed.xml (serves the Google feed). The request strips ".xml",
# and the rule must come before the CMS catch-all, hence After: '#rootroutes'.
SilverStripe\Control\Director:
  rules:
    'shoppingfeed//$Action': 'Meldgaard\ProductFeed\ProductFeedController'
```

```php
namespace App\Shop;

use SilverShop\Model\Variation\Variation;
use SilverShop\Page\Product;
use SilverStripe\Core\Extension;

class ShoppingFeedExtension extends Extension
{
    public function updateFeedItem(array &$data, Product $product, ?Variation $variation, string $feed): void
    {
        $data['ID'] = $product->StockID ?: $product->ID;
        $data['Description'] = trim(strip_tags($product->ShortDescription . ' ' . $product->Content));
        $data['Availability'] = $product->Availability ?: 'in stock';
        if ($product->Brand()->exists()) {                // has_one to a BrandPage
            $data['Brand'] = $product->Brand()->Title;
        }
        if ($gender = $product->getInheritedGender()) {   // site method
            $data['Extra'][] = ['Tag' => 'g:gender', 'Value' => $gender];
        }
    }
}
```

Note: ribe's `Brand` has_one has the same name as this module's `Brand` text field. They coexist (tested):
`$product->Brand` is the text field and `$product->Brand()` / `BrandID` is the relation. In a template,
`$Brand` resolves to the relation, so set the brand in the hook as above.

## Tests

PHPUnit 11 with SQLite, so no MySQL is needed:

```sh
composer install
vendor/bin/phpunit          # phpunit.xml.dist sets DB=SQLITE
```

`tests/legacy/` holds the ss4 templates. The tests render them against the same data and check that the
default output has not changed (whitespace aside). `tests/bootstrap.php` copies a stub `Page` (SilverShop's Product extends Page) from `tests/app/` to the
git-ignored `testapp/` folder. `tests/app/` is excluded from the class manifest, so the stub never clashes with
a site's own `Page` when a site runs its test suite.
