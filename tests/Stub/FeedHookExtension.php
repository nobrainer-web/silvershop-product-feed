<?php

namespace Meldgaard\ProductFeed\Tests\Stub;

use SilverShop\Model\Variation\Variation;
use SilverShop\Page\Product;
use SilverStripe\Core\Extension;
use SilverStripe\Dev\TestOnly;

/**
 * Site hooks on ProductFeedController, switched on per test.
 */
class FeedHookExtension extends Extension implements TestOnly
{
    public static bool $active = false;

    /** Like ditgulv's ProductFeedControllerExtension (SampleProduct out of both feeds). */
    public function updateGoogleShoppingFeedItems(&$items): void
    {
        $items = $items->exclude('ClassName', ExcludedProduct::class);
    }

    public function updatePricerunnerFeedItems(&$items): void
    {
        $items = $items->exclude('ClassName', ExcludedProduct::class);
    }

    public function updateFeedItem(array &$data, Product $product, ?Variation $variation, string $feed): void
    {
        if (!static::$active) {
            return;
        }
        if ($product->InternalItemID === 'HOOK-OUT') {
            $data['Exclude'] = true;
            return;
        }
        $data['ID'] = 'STOCK-' . $data['ID'];
        $data['Extra'][] = ['Tag' => 'g:gender', 'Value' => 'female'];
    }
}
