<?php

namespace Meldgaard\ProductFeed\Tests\Stub;

use SilverStripe\Assets\Image;
use SilverStripe\Core\Extension;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\Dev\TestOnly;

/**
 * Sites like ditgulv add hasAvailableStock() to products and variations.
 * Here: in stock unless the InternalItemID ends with "-OOS".
 */
class StockExtension extends Extension implements TestOnly
{
    /** @var int[] image IDs returned by FeedImages() for the product with InternalItemID OAK-1 */
    public static array $images = [];

    /** Stands in for a site gallery method such as ribecykellager's SortedImages(). */
    public function FeedImages(): ArrayList
    {
        if ($this->getOwner()->InternalItemID !== 'OAK-1' || !static::$images) {
            return ArrayList::create();
        }
        return ArrayList::create(array_map(fn ($id) => Image::get()->byID($id), static::$images));
    }

    public function hasAvailableStock(): bool
    {
        return !str_ends_with((string) $this->getOwner()->InternalItemID, '-OOS');
    }
}
