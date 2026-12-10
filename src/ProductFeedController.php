<?php

namespace Meldgaard\ProductFeed;

use SilverShop\Extension\ShopConfigExtension;
use SilverShop\Model\Variation\Variation;
use SilverShop\Page\Product;
use SilverStripe\Assets\Image;
use SilverStripe\Control\Controller;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\Model\List\SS_List;
use SilverStripe\ORM\DataList;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\FieldType\DBField;
use SilverStripe\SiteConfig\SiteConfig;
use SilverStripe\View\SSViewer;

/**
 * /productfeeds/google and /productfeeds/pricerunner.
 *
 * Templates get:
 *  - $Items: the product DataList (after updateGoogleShoppingFeedItems / updatePricerunnerFeedItems),
 *    for templates that loop products and variations themselves (as all pre-SS6 overrides do);
 *  - $FeedItems (google): one ArrayData per feed item, built in PHP from config and the
 *    updateFeedItem hook. The module's google.ss renders this.
 */
class ProductFeedController extends Controller
{
    private static $allowed_actions = [
        'google',
        'pricerunner',
    ];

    /**
     * One <item> per variation (true) or one per product (false: "products only").
     */
    private static $include_variations = true;

    /**
     * Use Brand / GoogleProductCategory inherited from the nearest category when the product has none.
     * Off by default: the pre-SS6 default template only used the product's own values.
     */
    private static $use_inherited_values = false;

    /**
     * g:condition when the product has no GoogleCondition.
     */
    private static $default_condition = 'new';

    /**
     * g:availability when neither the variation nor the product has a hasAvailableStock() method.
     */
    private static $default_availability = 'in stock';

    /**
     * 'nice': the price is rendered by its Currency field (as before; site Currency extensions apply).
     * 'google': "1195.00 DKK" (number with '.' and two decimals, then the currency code).
     */
    private static $price_format = 'nice';

    /**
     * Currency code for price_format 'google'. Empty = ShopConfigExtension base_currency.
     */
    private static $currency = '';

    /**
     * Built-in optional fields. All off by default, so the default output is the same as before.
     */
    private static $optional_fields = [
        'item_group_id'         => false, // variations: the product's id
        'mpn'                   => false, // from mpn_field
        'sale_price'            => false, // when the selling price < regular price (silvershop/discounts aware)
        'product_type'          => false, // parent category path
        'custom_label_0'        => false, // most specific category path
        'custom_label_1'        => false, // all category paths, ' | ' separated
        'additional_image_link' => false, // from images_method (2nd image onwards)
    ];

    /**
     * Field on the product/variation used for g:id.
     */
    private static $id_field = 'InternalItemID';

    /**
     * Field on the product/variation used for g:mpn.
     */
    private static $mpn_field = 'InternalItemID';

    /**
     * Separator and depth for category paths (product_type, custom_label_0/1).
     */
    private static $category_separator = ' > ';

    private static $category_depth = 10;

    /**
     * Method on the product that returns a list of images (e.g. 'SortedImages').
     * When set, g:image_link is its first image and additional_image_link the next ones.
     * Empty = Product::Image().
     */
    private static $images_method = '';

    private static $max_additional_images = 10;

    /**
     * Resize images to fit this box, e.g. [800, 800]. Empty = original file.
     */
    private static $image_size = [];

    /**
     * Fixed g:shipping blocks, e.g. [{country: DK, price: '0 DKK'}] (keys: country, region, service, price).
     */
    private static $shipping = [];

    /**
     * Skip products the current visitor cannot view.
     */
    private static $check_can_view = false;

    /**
     * Skip products without a title or a base price.
     */
    private static $require_title_and_price = false;

    /**
     * Product classes that are never in the feeds.
     */
    private static $excluded_classes = [
        'GiftVoucherProduct',
    ];

    /**
     * Pricerunner productDeliveryTime when neither product nor category has one.
     */
    private static $DefaultDelivery = '';

    /**
     * /productfeeds and any route pointed at this controller without an action (e.g. a site's old
     * /shoppingfeed.xml) serve the Google feed.
     */
    public function index()
    {
        return $this->google();
    }

    public function google()
    {
        $this->prepareXmlResponse();

        $items = $this->getProducts()->filter('RemoveFromProductFeed', false);
        $this->extend('updateGoogleShoppingFeedItems', $items);

        return $this->customise(ArrayData::create([
            'SiteConfig' => SiteConfig::current_site_config(),
            'Items'      => $items,
            'FeedItems'  => $this->buildFeedItems($items, 'google'),
        ]))->renderWith('Meldgaard/ProductFeed/google');
    }

    public function pricerunner()
    {
        $this->prepareXmlResponse();

        $items = $this->getProducts();
        $this->extend('updatePricerunnerFeedItems', $items);

        return $this->customise(ArrayData::create([
            'SiteConfig'      => SiteConfig::current_site_config(),
            'Items'           => $items,
            'DefaultDelivery' => static::config()->get('DefaultDelivery'),
        ]))->renderWith('Meldgaard/ProductFeed/pricerunner');
    }

    /**
     * All products before the per-feed filters and hooks.
     */
    public function getProducts(): DataList
    {
        $products = Product::get();
        $excluded = array_values(array_filter((array) static::config()->get('excluded_classes')));
        if ($excluded) {
            $products = $products->exclude('ClassName', $excluded);
        }
        return $products;
    }

    protected function prepareXmlResponse(): void
    {
        SSViewer::config()->set('source_file_comments', false);

        $this->getResponse()->addHeader('Content-Type', 'application/xml; charset="utf-8"');
        $this->getResponse()->addHeader('X-Robots-Tag', 'noindex');
    }

    /**
     * One ArrayData per feed item.
     *
     * Hooks (extensions on this controller):
     *  - updateFeedItem(array &$data, Product $product, ?Variation $variation, string $feed)
     *    change or add values; set $data['Exclude'] = true to drop the item;
     *    add custom tags with $data['Extra'][] = ['Tag' => 'g:gender', 'Value' => 'female'].
     *  - updateFeedItemList(ArrayList $list, string $feed)
     */
    public function buildFeedItems(SS_List $products, string $feed = 'google'): ArrayList
    {
        $list = ArrayList::create();
        $includeVariations = (bool) static::config()->get('include_variations');

        foreach ($products as $product) {
            if (!$this->includeProduct($product)) {
                continue;
            }

            $variations = $includeVariations && $product->hasMethod('Variations')
                ? $product->Variations()
                : null;

            if ($variations && $variations->exists()) {
                foreach ($variations as $variation) {
                    if ($variation->RemoveFromProductFeed) {
                        continue;
                    }
                    if ($item = $this->buildFeedItem($product, $variation, $feed)) {
                        $list->push($item);
                    }
                }
            } elseif ($item = $this->buildFeedItem($product, null, $feed)) {
                $list->push($item);
            }
        }

        $this->extend('updateFeedItemList', $list, $feed);

        return $list;
    }

    protected function includeProduct(Product $product): bool
    {
        $config = static::config();
        if ($config->get('check_can_view') && !$product->canView()) {
            return false;
        }
        if ($config->get('require_title_and_price') && (!$product->Title || (float) $product->BasePrice <= 0)) {
            return false;
        }
        return true;
    }

    public function buildFeedItem(Product $product, ?Variation $variation, string $feed = 'google'): ?ArrayData
    {
        $config = static::config();
        $optional = (array) $config->get('optional_fields');
        $buyable = $variation ?: $product;
        $inherit = (bool) $config->get('use_inherited_values');
        $idField = (string) $config->get('id_field');

        $images = $this->getImages($product);
        $mainImage = array_shift($images);

        $brand = $inherit && $product->hasMethod('getInheritedBrand') ? $product->getInheritedBrand() : $product->Brand;
        $category = $inherit && $product->hasMethod('getInheritedGoogleProductCategory')
            ? $product->getInheritedGoogleProductCategory()
            : $product->GoogleProductCategory();

        $data = [
            'Product'               => $product,
            'Variation'             => $variation,
            'IsVariation'           => (bool) $variation,
            'Title'                 => $variation ? $product->Title . ' - ' . $variation->Title : $product->Title,
            'Description'           => $product->dbObject('Content')->Summary(),
            'ID'                    => $buyable->{$idField},
            'Link'                  => $product->AbsoluteLink(),
            'ImageLink'             => $mainImage ? $this->imageLink($mainImage) : '',
            'Price'                 => $this->formatPrice($buyable->obj('Price'), $this->getRegularPrice($product, $variation)),
            'SalePrice'             => null,
            'Condition'             => $product->GoogleCondition ?: $config->get('default_condition'),
            'GTIN'                  => $buyable->EAN,
            'Availability'          => $this->getAvailability($product, $variation),
            'Brand'                 => $brand,
            'GoogleProductCategory' => $category && $category->exists() ? $category->GoogleID : null,
            'ItemGroupID'           => null,
            'MPN'                   => null,
            'ProductType'           => null,
            'CustomLabel0'          => null,
            'CustomLabel1'          => null,
            'AdditionalImageLinks'  => [],
            'Shipping'              => (array) $config->get('shipping'),
            'Extra'                 => [],
            'Exclude'               => false,
        ];

        if (!empty($optional['item_group_id']) && $variation) {
            $data['ItemGroupID'] = $product->{$idField} ?: $product->ID;
        }
        if (!empty($optional['mpn'])) {
            $data['MPN'] = $buyable->{$config->get('mpn_field')};
        }
        if (!empty($optional['sale_price'])) {
            $this->applySalePrice($data, $product, $variation);
        }
        if (!empty($optional['product_type'])) {
            $parent = $product->Parent();
            $data['ProductType'] = $parent && $parent->exists() ? $this->categoryPath($parent) : null;
        }
        if (!empty($optional['custom_label_0']) || !empty($optional['custom_label_1'])) {
            $paths = array_values(array_unique(array_map(fn ($c) => $this->categoryPath($c), $this->getCategories($product))));
            if ($paths && !empty($optional['custom_label_0'])) {
                $data['CustomLabel0'] = $this->deepestPath($paths);
            }
            if ($paths && !empty($optional['custom_label_1'])) {
                $data['CustomLabel1'] = implode(' | ', $paths);
            }
        }
        if (!empty($optional['additional_image_link'])) {
            foreach (array_slice($images, 0, (int) $config->get('max_additional_images')) as $image) {
                $data['AdditionalImageLinks'][] = ['Link' => $this->imageLink($image)];
            }
        }

        $this->extend('updateFeedItem', $data, $product, $variation, $feed);

        if (!empty($data['Exclude'])) {
            return null;
        }

        foreach (['AdditionalImageLinks', 'Shipping', 'Extra'] as $listKey) {
            $rows = [];
            foreach ((array) $data[$listKey] as $row) {
                $rows[] = is_array($row) ? ArrayData::create(static::ucfirstKeys($row)) : $row;
            }
            $data[$listKey] = ArrayList::create($rows);
        }

        return ArrayData::create($data);
    }

    /**
     * 'In Stock' / 'Out of Stock' from hasAvailableStock() on the variation or product, else default_availability.
     */
    protected function getAvailability(Product $product, ?Variation $variation): string
    {
        foreach (array_filter([$variation, $product]) as $buyable) {
            if ($buyable->hasMethod('hasAvailableStock')) {
                return $buyable->hasAvailableStock() ? 'In Stock' : 'Out of Stock';
            }
        }
        return (string) static::config()->get('default_availability');
    }

    /**
     * The price before reductions: the product's BasePrice, or the variation's own Price
     * (falling back to the product's BasePrice like Variation::sellingPrice()).
     */
    protected function getRegularPrice(Product $product, ?Variation $variation): float
    {
        if ($variation) {
            if ($product->PriceVariationsFromBase || (float) $variation->Price <= 0) {
                return (float) $product->BasePrice;
            }
            return (float) $variation->Price;
        }
        return (float) $product->BasePrice;
    }

    /**
     * g:sale_price when the selling price is lower than the regular price, e.g. a
     * silvershop/discounts SpecificPrice (ProductDiscountExtension::getTotalReduction()).
     * g:price then carries the regular price.
     */
    protected function applySalePrice(array &$data, Product $product, ?Variation $variation): void
    {
        $buyable = $variation ?: $product;
        $regular = $this->getRegularPrice($product, $variation);

        if (class_exists('SilverShop\\Discounts\\Extensions\\ProductDiscountExtension')
            && $buyable->hasMethod('getTotalReduction')
        ) {
            $selling = $regular - (float) $buyable->getTotalReduction($variation ? 'Price' : 'BasePrice');
        } else {
            $selling = (float) $buyable->sellingPrice();
        }

        if ($selling > 0 && $selling < $regular - 0.001) {
            $data['Price'] = $this->formatPrice($buyable->obj('Price'), $regular, true);
            $data['SalePrice'] = $this->formatPrice($buyable->obj('Price'), $selling, true);
        }
    }

    /**
     * 'nice': the buyable's own Price field, rendered as before ($useAmount: with another amount).
     * 'google': "1195.00 DKK".
     */
    protected function formatPrice(?DBField $field, float $amount, bool $useAmount = false): DBField|string
    {
        if (static::config()->get('price_format') === 'google' || !$field) {
            $currency = static::config()->get('currency') ?: ShopConfigExtension::get_site_currency();
            return trim(number_format($amount, 2, '.', '') . ' ' . $currency);
        }
        if ($useAmount) {
            $field = clone $field;
            $field->setValue($amount);
        }
        return $field;
    }

    /**
     * @return Image[]
     */
    protected function getImages(Product $product): array
    {
        $method = static::config()->get('images_method');
        if ($method && $product->hasMethod($method)) {
            $images = [];
            foreach ($product->{$method}() as $image) {
                if ($image && $image->exists()) {
                    $images[] = $image;
                }
            }
            if ($images) {
                return $images;
            }
        }
        $image = $product->Image();
        return $image && $image->exists() ? [$image] : [];
    }

    protected function imageLink(Image $image): string
    {
        $size = array_values((array) static::config()->get('image_size'));
        if (count($size) === 2 && $image->getIsImage()) {
            $resized = $image->Fit((int) $size[0], (int) $size[1]);
            if ($resized) {
                return (string) $resized->getAbsoluteURL();
            }
        }
        return (string) $image->AbsoluteLink();
    }

    /**
     * The product's parent plus its ProductCategories (many_many).
     *
     * @return DataObject[]
     */
    protected function getCategories(Product $product): array
    {
        $categories = [];
        $parent = $product->Parent();
        if ($parent && $parent->exists()) {
            $categories[$parent->ID] = $parent;
        }
        if ($product->hasMethod('ProductCategories')) {
            foreach ($product->ProductCategories() as $category) {
                $categories[$category->ID] = $category;
            }
        }
        return array_values($categories);
    }

    protected function categoryPath(DataObject $category): string
    {
        return (string) $category->NestedTitle(
            (int) static::config()->get('category_depth'),
            (string) static::config()->get('category_separator')
        );
    }

    /**
     * The path with the most levels (first one wins on a tie).
     */
    protected function deepestPath(array $paths): string
    {
        $separator = (string) static::config()->get('category_separator');
        $best = $paths[0];
        foreach ($paths as $path) {
            if (substr_count($path, $separator) > substr_count($best, $separator)) {
                $best = $path;
            }
        }
        return $best;
    }

    /**
     * ['country' => 'DK'] => ['Country' => 'DK'], so YAML can use lower-case keys.
     */
    protected static function ucfirstKeys(array $row): array
    {
        $out = [];
        foreach ($row as $key => $value) {
            $out[is_string($key) ? ucfirst($key) : $key] = $value;
        }
        return $out;
    }
}
