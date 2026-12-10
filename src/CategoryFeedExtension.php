<?php

namespace Meldgaard\ProductFeed;

use SilverStripe\Core\Extension;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\TextField;
use SilverStripe\Forms\ToggleCompositeField;
use TractorCow\AutoComplete\AutoCompleteField;

/**
 * Feed settings on product categories. Products without their own value inherit
 * Brand, PricerunnerDeliveryTime and the feed categories from the nearest category.
 *
 * Apply to SilverShop\Page\ProductCategory in your project config.
 *
 * @property string $Brand
 * @property string $PricerunnerDeliveryTime
 * @method ProductFeedCategory GoogleProductCategory()
 * @method ProductFeedCategory PricerunnerProductCategory()
 */
class CategoryFeedExtension extends Extension
{
    private static $db = [
        'Brand'                   => 'Varchar',
        'PricerunnerDeliveryTime' => 'Varchar',
    ];

    private static $has_one = [
        'GoogleProductCategory'      => ProductFeedCategory::class,
        'PricerunnerProductCategory' => ProductFeedCategory::class,
    ];

    protected function updateCMSFields(FieldList $fields)
    {
        if (!$fields->fieldByName('Root')) {
            return;
        }

        // SS6 scaffolds extension db/has_one fields itself; place them in Root.ProductFeeds only
        $fields->removeByName([
            'Brand', 'PricerunnerDeliveryTime',
            'GoogleProductCategory', 'GoogleProductCategoryID', 'PricerunnerProductCategory', 'PricerunnerProductCategoryID',
        ]);

        $fields->addFieldsToTab('Root.ProductFeeds', [
            TextField::create('Brand', _t(__CLASS__ . '.Brand', 'Brand')),
            ToggleCompositeField::create(
                'GoogleShoppingSettings',
                _t('GoogleShoppingFeed.GoogleShoppingFeed', 'Google Shopping Feed'),
                [
                    AutoCompleteField::create(
                        'GoogleProductCategoryID',
                        _t(__CLASS__ . '.Category', 'Category'),
                        '',
                        ProductFeedCategory::class,
                        'Title'
                    ),
                ]
            ),
            ToggleCompositeField::create(
                'PriceRunnerSettings',
                _t('GoogleShoppingFeed.PricerunnerFeed', 'Pricerunner Shopping Feed'),
                [
                    AutoCompleteField::create(
                        'PricerunnerProductCategoryID',
                        _t(__CLASS__ . '.Category', 'Category'),
                        '',
                        ProductFeedCategory::class,
                        'Title'
                    ),
                    TextField::create('PricerunnerDeliveryTime', _t(__CLASS__ . '.DeliveryTime', 'Leveringstid')),
                ]
            ),
        ]);
    }
}
