<?php

namespace Meldgaard\ProductFeed\Tests;

use Meldgaard\ProductFeed\ProductFeedCategory;
use Meldgaard\ProductFeed\ProductFeedController;
use Meldgaard\ProductFeed\Tests\Stub\ExcludedProduct;
use Meldgaard\ProductFeed\Tests\Stub\FeedHookExtension;
use Meldgaard\ProductFeed\Tests\Stub\StockExtension;
use SilverShop\Discounts\Extensions\SpecificPricingExtension;
use SilverShop\Discounts\Model\SpecificPrice;
use SilverShop\Model\Variation\Variation;
use SilverShop\Page\Product;
use SilverShop\Page\ProductCategory;
use SilverStripe\Assets\Dev\TestAssetStore;
use SilverStripe\Assets\Image;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\Control\Controller;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\FunctionalTest;
use SilverStripe\Model\ArrayData;
use SilverStripe\SiteConfig\SiteConfig;
use SilverStripe\TemplateEngine\SSTemplateEngine;
use SilverStripe\Versioned\Versioned;
use SilverStripe\View\ViewLayerData;

class ProductFeedTest extends FunctionalTest
{
    protected static $fixture_file = 'ProductFeedTest.yml';

    protected static $extra_dataobjects = [
        ExcludedProduct::class,
    ];

    protected static $required_extensions = [
        Product::class => [StockExtension::class],
        Variation::class => [StockExtension::class],
        ProductCategory::class => [\Meldgaard\ProductFeed\CategoryFeedExtension::class],
        ProductFeedController::class => [FeedHookExtension::class],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        FeedHookExtension::$active = false;

        foreach (SiteTree::get() as $page) {
            $page->publishSingle();
        }
        foreach (Variation::get() as $variation) {
            $variation->publishSingle();
        }
    }

    // ---- helpers ---------------------------------------------------------------------------

    private function feed(string $action = 'google'): \SimpleXMLElement
    {
        $response = $this->get('productfeeds/' . $action);
        $this->assertSame(200, $response->getStatusCode(), $response->getBody());
        $this->assertStringContainsString('application/xml', $response->getHeader('Content-Type'));
        $this->assertSame('noindex', $response->getHeader('X-Robots-Tag'));
        $xml = simplexml_load_string($response->getBody());
        $this->assertNotFalse($xml, 'feed is well-formed XML: ' . $response->getBody());
        return $xml;
    }

    /**
     * @return array<string,array<string,string>> g:id => [tag => value]
     */
    private function googleItems(): array
    {
        $items = [];
        foreach ($this->feed('google')->channel->item as $item) {
            $row = ['rss_title' => (string) $item->title];
            foreach ($item->children('g', true) as $name => $value) {
                if ($name === 'shipping') {
                    $row['shipping'] = (string) $value->children('g', true)->country . '|' . (string) $value->children('g', true)->price;
                    continue;
                }
                $row[$name] = isset($row[$name]) ? $row[$name] . ',' . $value : (string) $value;
            }
            $items[$row['id']] = $row;
        }
        return $items;
    }

    private static function normalise(string $xml): string
    {
        $xml = preg_replace('/>\s+</', '><', $xml);
        return trim(preg_replace('/\s+/', ' ', $xml));
    }

    private function renderLegacy(string $template, string $hook): string
    {
        $controller = ProductFeedController::create();
        $items = $controller->getProducts();
        if ($hook === 'google') {
            $items = $items->filter('RemoveFromProductFeed', false);
            $controller->extend('updateGoogleShoppingFeedItems', $items);
        } else {
            $controller->extend('updatePricerunnerFeedItems', $items);
        }
        $model = $controller->customise(ArrayData::create([
            'SiteConfig'      => SiteConfig::current_site_config(),
            'Items'           => $items,
            'DefaultDelivery' => '',
        ]));
        $source = file_get_contents(__DIR__ . '/legacy/' . $template);
        return (new SSTemplateEngine())->renderString($source, ViewLayerData::create($model), [], false);
    }

    // ---- tests -----------------------------------------------------------------------------

    public function testGoogleFeedDefaults(): void
    {
        $items = $this->googleItems();

        // products with variations become one item per variation; flagged variation, flagged
        // product and the hook-excluded class (ditgulv: SampleProduct) are left out
        $this->assertEqualsCanonicalizing(['OAK-1', 'RUG-OOS', 'ML-S', 'ML-L-OOS', 'HOOK-OUT'], array_keys($items));

        $oak = $items['OAK-1'];
        $this->assertSame('Oak Plank', $oak['title']);
        $this->assertSame('Oak Plank', $oak['rss_title']);
        $this->assertSame('Solid oak & very nice "planks".', $oak['description']);
        $this->assertSame('5700000000001', $oak['gtin']);
        $this->assertSame('new', $oak['condition']);
        $this->assertSame('In Stock', $oak['availability']);
        $this->assertSame('$100.00', $oak['price']);
        $this->assertStringEndsWith('/oak-plank', rtrim($oak['link'], '/'));
        // default = own values only, no inheritance (as before)
        $this->assertArrayNotHasKey('brand', $oak);
        $this->assertArrayNotHasKey('google_product_category', $oak);
        // opt-in fields are off
        foreach (['item_group_id', 'mpn', 'sale_price', 'product_type', 'custom_label_0', 'custom_label_1', 'shipping'] as $tag) {
            $this->assertArrayNotHasKey($tag, $oak, $tag);
        }

        $rug = $items['RUG-OOS'];
        $this->assertSame('OwnBrand', $rug['brand']);
        $this->assertSame('598', $rug['google_product_category']);
        $this->assertSame('used', $rug['condition']);
        $this->assertSame('Out of Stock', $rug['availability']);

        $this->assertSame('Mona Lisa - Str.:Small', $items['ML-S']['title']);
        $this->assertSame('$500.00', $items['ML-S']['price']);
        $this->assertSame('111', $items['ML-S']['gtin']);
        $this->assertSame('Out of Stock', $items['ML-L-OOS']['availability']);
        $this->assertStringEndsWith('/mona-lisa', rtrim($items['ML-S']['link'], '/'));
    }

    public function testDefaultGoogleOutputMatchesSs4Template(): void
    {
        // the ss4 template ignores RemoveFromProductFeed on variations; take the flag off for the comparison
        $hidden = $this->objFromFixture(Variation::class, 'hidden');
        $hidden->RemoveFromProductFeed = false;
        $hidden->write();
        $hidden->publishSingle();

        $legacy = $this->renderLegacy('google_ss4.ss', 'google');
        $new = $this->get('productfeeds/google')->getBody();

        $this->assertSame(6, substr_count($legacy, '<item>'));
        $this->assertSame(self::normalise($legacy), self::normalise($new));
    }

    public function testPricerunnerOutputMatchesSs4Template(): void
    {
        $legacy = $this->renderLegacy('pricerunner_ss4.ss', 'pricerunner');
        $new = $this->get('productfeeds/pricerunner')->getBody();
        $this->assertSame(self::normalise($legacy), self::normalise($new));

        $xml = $this->feed('pricerunner');
        $skus = [];
        foreach ($xml->product as $product) {
            $skus[] = (string) $product->productSKU;
        }
        // pricerunner keeps products flagged RemoveFromProductFeed (as before) but not flagged variations
        $this->assertEqualsCanonicalizing(['OAK-1', 'RUG-OOS', 'ML-S', 'ML-L-OOS', 'GONE', 'HOOK-OUT'], $skus);
    }

    public function testInheritedValuesSkipParentsWithoutTheRelation(): void
    {
        /** @var Product $oak */
        $oak = $this->objFromFixture(Product::class, 'simple');
        // Oak -> Parquet (empty) -> Floors (set) -> Shop (plain SiteTree, no relation)
        $this->assertSame('CatBrand', $oak->getInheritedBrand());
        $this->assertSame(2826, (int) $oak->getInheritedGoogleProductCategory()->GoogleID);
        $this->assertSame('Gulve', $oak->getInheritedPricerunnerProductCategory()->Title);
        $this->assertSame('2-3 dage', $oak->getInheritedPricerunnerDeliveryTime());

        /** @var Product $rug */
        $rug = $this->objFromFixture(Product::class, 'own');
        $this->assertSame('OwnBrand', $rug->getInheritedBrand());
        $this->assertSame(598, (int) $rug->getInheritedGoogleProductCategory()->GoogleID);

        // Rugs and Shop have nothing: defaults
        $hook = $this->objFromFixture(Product::class, 'hookout');
        $this->assertSame('', $hook->getInheritedBrand());
        $this->assertFalse($hook->getInheritedGoogleProductCategory()->exists());
    }

    public function testInheritedValuesInFeed(): void
    {
        Config::modify()->set(ProductFeedController::class, 'use_inherited_values', true);
        $items = $this->googleItems();
        $this->assertSame('CatBrand', $items['OAK-1']['brand']);
        $this->assertSame('2826', $items['OAK-1']['google_product_category']);
        $this->assertSame('2826', $items['ML-S']['google_product_category']);
        $this->assertSame('598', $items['RUG-OOS']['google_product_category']);
    }

    /**
     * ditgulv's own google.ss uses these constructs; they must keep working on SS6.
     */
    public function testDitgulvTemplateConstructs(): void
    {
        $template = '<% loop $Items %>[$InternalItemID:'
            . '<% with $getInheritedGoogleProductCategory %><% if $exists %>$GoogleID<% end_if %><% end_with %>:'
            . '<% with $getInheritedBrand %><% if $Me %>$Me<% else %>Ditgulv.dk<% end_if %><% end_with %>]<% end_loop %>';
        $items = Product::get()->filter('InternalItemID', ['OAK-1', 'RUG-OOS', 'HOOK-OUT'])->sort('InternalItemID');
        $model = ArrayData::create(['Items' => $items]);
        $out = (new SSTemplateEngine())->renderString($template, ViewLayerData::create($model), [], false);
        $this->assertSame('[HOOK-OUT::Ditgulv.dk][OAK-1:2826:CatBrand][RUG-OOS:598:OwnBrand]', $out);
    }

    public function testRouteWithoutActionServesGoogleFeed(): void
    {
        $response = $this->get('productfeeds');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('<g:id>OAK-1</g:id>', $response->getBody());

        // a site rule (YAML with After: '#rootroutes') comes before the CMS catch-all; the request
        // strips the .xml extension, so the rule is 'shoppingfeed'
        $rules = Config::inst()->get(\SilverStripe\Control\Director::class, 'rules');
        Config::modify()->remove(\SilverStripe\Control\Director::class, 'rules');
        Config::modify()->set(\SilverStripe\Control\Director::class, 'rules', ['shoppingfeed//$Action' => ProductFeedController::class] + $rules);
        $response = $this->get('shoppingfeed.xml');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('<g:id>OAK-1</g:id>', $response->getBody());
    }

    public function testProductsOnlyMode(): void
    {
        Config::modify()->set(ProductFeedController::class, 'include_variations', false);
        $items = $this->googleItems();
        $this->assertEqualsCanonicalizing(['OAK-1', 'RUG-OOS', 'ML', 'HOOK-OUT'], array_keys($items));
        $this->assertSame('Mona Lisa', $items['ML']['title']);
        $this->assertSame('$1,000.00', $items['ML']['price']);
    }

    public function testOptionalFields(): void
    {
        Config::modify()->merge(ProductFeedController::class, 'optional_fields', [
            'item_group_id'  => true,
            'mpn'            => true,
            'product_type'   => true,
            'custom_label_0' => true,
            'custom_label_1' => true,
        ]);
        Config::modify()->set(ProductFeedController::class, 'shipping', [['country' => 'DK', 'price' => '0 DKK']]);
        Config::modify()->set(ProductFeedController::class, 'price_format', 'google');
        Config::modify()->set(ProductFeedController::class, 'currency', 'DKK');

        $items = $this->googleItems();
        $oak = $items['OAK-1'];
        $this->assertSame('OAK-1', $oak['mpn']);
        $this->assertSame('100.00 DKK', $oak['price']);
        $this->assertSame('Shop > Floors > Parquet', $oak['product_type']);
        $this->assertSame('Shop > Floors > Parquet', $oak['custom_label_0']);
        $this->assertSame('Shop > Floors > Parquet | Shop > Rugs', $oak['custom_label_1']);
        $this->assertSame('DK|0 DKK', $oak['shipping']);
        $this->assertArrayNotHasKey('item_group_id', $oak);

        $this->assertSame('ML', $items['ML-S']['item_group_id']);
        $this->assertSame('ML-S', $items['ML-S']['mpn']);
        $this->assertSame('500.00 DKK', $items['ML-S']['price']);
        // variation without own price: product base price (like Variation::sellingPrice())
        $this->assertSame('1000.00 DKK', $items['ML-L-OOS']['price']);
    }

    public function testSalePriceFromDiscountsSpecificPrice(): void
    {
        if (!class_exists(SpecificPrice::class)) {
            $this->markTestSkipped('silvershop/discounts not installed');
        }
        Config::modify()->merge(ProductFeedController::class, 'optional_fields', ['sale_price' => true]);
        Config::modify()->set(ProductFeedController::class, 'price_format', 'google');
        Config::modify()->set(ProductFeedController::class, 'currency', 'DKK');

        // sites switch SpecificPrices on themselves (not in discounts' default config)
        Product::add_extension(SpecificPricingExtension::class);
        $oak = $this->objFromFixture(Product::class, 'simple');
        SpecificPrice::create(['ProductID' => $oak->ID, 'Price' => 79.5])->write();

        $items = $this->googleItems();
        $this->assertSame('100.00 DKK', $items['OAK-1']['price']);
        $this->assertSame('79.50 DKK', $items['OAK-1']['sale_price']);
        $this->assertArrayNotHasKey('sale_price', $items['RUG-OOS']);

        // 'nice' format keeps rendering through the Currency field
        Config::modify()->set(ProductFeedController::class, 'price_format', 'nice');
        $items = $this->googleItems();
        $this->assertSame('$100.00', $items['OAK-1']['price']);
        $this->assertSame('$79.50', $items['OAK-1']['sale_price']);
        Product::remove_extension(SpecificPricingExtension::class);
    }

    public function testFeedItemHook(): void
    {
        FeedHookExtension::$active = true;
        $items = $this->googleItems();
        $this->assertArrayNotHasKey('STOCK-HOOK-OUT', $items);
        $this->assertArrayHasKey('STOCK-OAK-1', $items);
        $this->assertSame('female', $items['STOCK-OAK-1']['gender']);
    }

    public function testExcludedClassesAndCanView(): void
    {
        Config::modify()->set(ProductFeedController::class, 'excluded_classes', [Product::class]);
        $this->assertSame([], $this->googleItems());

        Config::modify()->set(ProductFeedController::class, 'excluded_classes', []);
        Config::modify()->set(ProductFeedController::class, 'check_can_view', true);
        Config::modify()->set(ProductFeedController::class, 'require_title_and_price', true);
        $rug = $this->objFromFixture(Product::class, 'own');
        $rug->CanViewType = 'LoggedInUsers';
        $rug->write();
        $rug->publishSingle();
        $this->assertArrayNotHasKey('RUG-OOS', $this->googleItems());
    }

    public function testDefaultAvailabilityWithoutStockMethod(): void
    {
        Product::remove_extension(StockExtension::class);
        Variation::remove_extension(StockExtension::class);
        try {
            Config::modify()->set(ProductFeedController::class, 'default_availability', 'in stock');
            $items = $this->googleItems();
            $this->assertSame('in stock', $items['OAK-1']['availability']);
            $this->assertSame('in stock', $items['ML-L-OOS']['availability']);
        } finally {
            Product::add_extension(StockExtension::class);
            Variation::add_extension(StockExtension::class);
        }
    }

    public function testImages(): void
    {
        TestAssetStore::activate('ProductFeedTest');
        try {
            $gd = imagecreatetruecolor(40, 40);
            ob_start();
            imagepng($gd);
            $png = ob_get_clean();
            $images = [];
            foreach (['main.png', 'second.png', 'third.png'] as $name) {
                $image = Image::create();
                $image->setFromString($png, $name);
                $image->write();
                $image->publishSingle();
                $images[] = $image;
            }
            $oak = $this->objFromFixture(Product::class, 'simple');
            $oak->ImageID = $images[0]->ID;
            $oak->write();
            $oak->publishSingle();
            StockExtension::$images = [$images[1]->ID, $images[2]->ID];

            $items = $this->googleItems();
            $this->assertStringEndsWith('/main.png', $items['OAK-1']['image_link']);
            $this->assertSame('', $items['RUG-OOS']['image_link']);

            // images_method: first image = image_link, the rest = additional_image_link (max_additional_images)
            Config::modify()->set(ProductFeedController::class, 'images_method', 'FeedImages');
            Config::modify()->merge(ProductFeedController::class, 'optional_fields', ['additional_image_link' => true]);
            Config::modify()->set(ProductFeedController::class, 'max_additional_images', 1);
            $items = $this->googleItems();
            $this->assertStringEndsWith('/second.png', $items['OAK-1']['image_link']);
            $this->assertStringEndsWith('/third.png', $items['OAK-1']['additional_image_link']);
            // products where the method returns nothing fall back to Image()
            $this->assertSame('', $items['RUG-OOS']['image_link']);

            Config::modify()->set(ProductFeedController::class, 'image_size', [10, 10]);
            $items = $this->googleItems();
            $this->assertMatchesRegularExpression('#/second__Fit[^/]*\.png$#', $items['OAK-1']['image_link']);
        } finally {
            StockExtension::$images = [];
            TestAssetStore::reset();
        }
    }

    public function testCmsFields(): void
    {
        $fields = $this->objFromFixture(Product::class, 'simple')->getCMSFields();
        foreach (['RemoveFromProductFeed', 'Brand', 'EAN', 'GoogleCondition', 'GoogleProductCategoryID', 'PricerunnerProductCategoryID', 'PricerunnerDeliveryTime'] as $name) {
            $this->assertNotNull($fields->dataFieldByName($name), $name);
        }
        $this->assertInstanceOf(\TractorCow\AutoComplete\AutoCompleteField::class, $fields->dataFieldByName('GoogleProductCategoryID'));
        $this->assertSame(['new' => 'new', 'refurbished' => 'refurbished', 'used' => 'used'], $fields->dataFieldByName('GoogleCondition')->getSource());

        $fields = $this->objFromFixture(ProductCategory::class, 'floors')->getCMSFields();
        foreach (['Brand', 'GoogleProductCategoryID', 'PricerunnerProductCategoryID', 'PricerunnerDeliveryTime'] as $name) {
            $this->assertNotNull($fields->dataFieldByName($name), $name);
        }

        $fields = $this->objFromFixture(Variation::class, 'small')->getCMSFields();
        $this->assertNotNull($fields->dataFieldByName('EAN'));
        $this->assertNotNull($fields->dataFieldByName('RemoveFromProductFeed'));
    }

    public function testTaxonomyImport(): void
    {
        $categories = ProductFeedCategory::singleton()->getGoogleCategories();
        $this->assertGreaterThan(5000, count($categories));
        $this->assertSame('Animals & Pet Supplies', $categories[1]);
        $this->assertSame('Animals & Pet Supplies > Live Animals', $categories[3237]);

        ProductFeedCategory::get()->removeAll();
        $this->assertSame(0, ProductFeedCategory::get()->count());
        ProductFeedCategory::singleton()->requireDefaultRecords();
        $this->assertSame(count($categories), ProductFeedCategory::get()->count());
        $this->assertSame('Animals & Pet Supplies > Live Animals', ProductFeedCategory::get()->filter('GoogleID', 3237)->first()->Title);

        // second run adds nothing
        ProductFeedCategory::singleton()->requireDefaultRecords();
        $this->assertSame(count($categories), ProductFeedCategory::get()->count());
        $this->assertFalse(ProductFeedCategory::get()->first()->canDelete());
    }
}
