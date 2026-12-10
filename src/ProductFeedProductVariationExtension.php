<?php

namespace Meldgaard\ProductFeed;

use SilverStripe\Core\Extension;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\TextField;

/**
 * @property bool $RemoveFromProductFeed
 * @property string $EAN
 */
class ProductFeedProductVariationExtension extends Extension
{
    private static $db = [
        'RemoveFromProductFeed' => 'Boolean',
        'EAN'                   => 'Varchar',
    ];

    protected function updateCMSFields(FieldList $fields)
    {
        $fields->removeByName(['RemoveFromProductFeed', 'EAN']);
        $fields->push(CheckboxField::create('RemoveFromProductFeed', _t(__CLASS__ . '.RemoveFromProductFeed', 'Remove from product feed')));
        $fields->push(TextField::create('EAN', 'EAN'));
    }
}
