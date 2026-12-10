<?php

namespace Meldgaard\ProductFeed\Tests\Stub;

use SilverShop\Page\Product;
use SilverStripe\Dev\TestOnly;

/** Stands in for ditgulv's SampleProduct. */
class ExcludedProduct extends Product implements TestOnly
{
    private static $table_name = 'ProductFeedTest_ExcludedProduct';
}
