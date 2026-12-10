<?php

namespace Meldgaard\ProductFeed;

use SilverStripe\Core\Extension;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\TextField;
use SilverStripe\Forms\ToggleCompositeField;
use SilverStripe\ORM\DataObject;
use TractorCow\AutoComplete\AutoCompleteField;

/**
 * Feed fields on SilverShop products.
 *
 * @property bool $RemoveFromProductFeed
 * @property string $GoogleCondition
 * @property string $Brand
 * @property string $EAN
 * @property string $PricerunnerDeliveryTime
 * @method ProductFeedCategory GoogleProductCategory()
 * @method ProductFeedCategory PricerunnerProductCategory()
 */
class ProductFeedExtension extends Extension
{
    private static $db = [
        'RemoveFromProductFeed'   => 'Boolean',
        'GoogleCondition'         => 'Enum(array("new","refurbished","used"),"new")',
        'Brand'                   => 'Varchar',
        'EAN'                     => 'Varchar',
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

        $owner = $this->getOwner();

        // SS6 scaffolds extension db/has_one fields itself; place them in Root.ProductFeeds only
        $fields->removeByName([
            'RemoveFromProductFeed', 'GoogleCondition', 'Brand', 'EAN', 'PricerunnerDeliveryTime',
            'GoogleProductCategory', 'GoogleProductCategoryID', 'PricerunnerProductCategory', 'PricerunnerProductCategoryID',
        ]);

        $fields->addFieldsToTab('Root.ProductFeeds', [
            CheckboxField::create('RemoveFromProductFeed', _t(__CLASS__ . '.RemoveFromProductFeed', 'Remove from product feed')),
            TextField::create('Brand', _t(__CLASS__ . '.Brand', 'Brand')),
            TextField::create('EAN', 'EAN'),
            ToggleCompositeField::create(
                'GoogleShoppingSettings',
                _t('GoogleShoppingFeed.GoogleShoppingFeed', 'Google Shopping Feed'),
                [
                    DropdownField::create(
                        'GoogleCondition',
                        _t(__CLASS__ . '.Condition', 'Product condition'),
                        $owner->dbObject('GoogleCondition')->enumValues()
                    ),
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

    public function getInheritedPricerunnerDeliveryTime()
    {
        return $this->getNearestInheritedField('PricerunnerDeliveryTime', '');
    }

    public function getInheritedBrand()
    {
        return $this->getNearestInheritedField('Brand', '');
    }

    public function getInheritedPricerunnerProductCategory()
    {
        return $this->getNearestInheritedRelation('PricerunnerProductCategory', ProductFeedCategory::create());
    }

    public function getInheritedGoogleProductCategory()
    {
        return $this->getNearestInheritedRelation('GoogleProductCategory', ProductFeedCategory::create());
    }

    /**
     * The has_one $relation of this product, or of the nearest parent that has it set.
     *
     * Parents that do not have the relation (e.g. a plain Page above the categories) are skipped.
     * Note: has_one getters are magic methods, so method_exists() is always false for them
     * (that bug dropped g:google_product_category in ss4 after 7fe7cf5 and in ss5).
     */
    public function getNearestInheritedRelation($relation, $default = null)
    {
        $owner = $this->getOwner();
        $value = $owner->hasMethod($relation) ? $owner->{$relation}() : null;
        if ($value instanceof DataObject && $value->exists()) {
            return $value;
        }

        foreach ($this->getFeedAncestors() as $parent) {
            if (!$parent->hasMethod($relation)) {
                continue;
            }
            $inherited = $parent->{$relation}();
            if ($inherited instanceof DataObject && $inherited->exists()) {
                return $inherited;
            }
        }

        return $default;
    }

    /**
     * The value of $field on this product, or on the nearest parent that has a non-empty value.
     */
    public function getNearestInheritedField($field, $default = null)
    {
        $value = $this->getOwner()->{$field};
        if ($value) {
            return $value;
        }

        foreach ($this->getFeedAncestors() as $parent) {
            if (!$parent->hasField($field) && !$parent->hasMethod('get' . $field)) {
                continue;
            }
            $inherited = $parent->{$field};
            if ($inherited) {
                return $inherited;
            }
        }

        return $default;
    }

    /**
     * Parents of the product, nearest first (guards against loops in broken trees).
     *
     * @return DataObject[]
     */
    protected function getFeedAncestors(): array
    {
        $owner = $this->getOwner();
        if (!$owner->hasMethod('Parent')) {
            return [];
        }

        $ancestors = [];
        $seen = [$owner->ID => true];
        $parent = $owner->Parent();
        while ($parent && $parent->exists() && !isset($seen[$parent->ID])) {
            $seen[$parent->ID] = true;
            $ancestors[] = $parent;
            $parent = $parent->Parent();
        }
        return $ancestors;
    }
}
