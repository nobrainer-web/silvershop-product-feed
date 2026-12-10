<?php

use SilverStripe\CMS\Model\SiteTree;

/**
 * SilverShop's Product extends Page, which a site normally provides. For the module's own tests only.
 */
class Page extends SiteTree
{
    private static $table_name = 'Page';
}
