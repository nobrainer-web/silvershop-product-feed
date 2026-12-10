<?php

namespace Meldgaard\ProductFeed;

use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;
use SilverStripe\ORM\Queries\SQLInsert;

/**
 * A category from the Google product taxonomy. Used for g:google_product_category
 * (GoogleID) and for the Pricerunner productCategory (Title).
 *
 * @property int $GoogleID
 * @property string $Title
 */
class ProductFeedCategory extends DataObject
{
    private static $table_name = 'ProductFeedCategory';

    private static $singular_name = 'Product feed category';

    private static $plural_name = 'Product feed categories';

    private static $db = [
        'GoogleID' => 'Int',
        'Title'    => 'Varchar(255)',
    ];

    private static $indexes = [
        'GoogleID' => true,
    ];

    private static $summary_fields = [
        'GoogleID',
        'Title',
    ];

    private static $default_sort = '"Title" ASC';

    /**
     * Path to the taxonomy file ("<id> - <full path>" per line), relative to BASE_PATH
     * or absolute. Empty = the copy shipped in thirdparty/.
     */
    private static $taxonomy_file = '';

    /**
     * Import the Google taxonomy on the first dev/build (db:build), when the table is empty.
     */
    public function requireDefaultRecords()
    {
        parent::requireDefaultRecords();

        if (static::get()->exists()) {
            return;
        }

        $categories = $this->getGoogleCategories();
        if (!$categories) {
            return;
        }

        DB::alteration_message('Creating product feed categories', 'created');
        $count = static::importCategories($categories);
        DB::alteration_message("Created {$count} product feed categories", 'created');
    }

    /**
     * Bulk insert taxonomy rows (one query per 500 rows instead of one write() per row).
     *
     * @param array<int,string> $categories GoogleID => Title
     */
    public static function importCategories(array $categories): int
    {
        $table = DataObject::getSchema()->tableName(static::class);
        $now = DB::get_conn()->now();
        $count = 0;
        foreach (array_chunk($categories, 500, true) as $chunk) {
            $insert = SQLInsert::create('"' . $table . '"');
            foreach ($chunk as $googleId => $title) {
                $insert->addRow([
                    '"ClassName"'  => static::class,
                    '"Created"'    => [$now => []],
                    '"LastEdited"' => [$now => []],
                    '"GoogleID"'   => (int) $googleId,
                    '"Title"'      => $title,
                ]);
                $count++;
            }
            $insert->execute();
        }
        return $count;
    }

    /**
     * Google shopping categories from the taxonomy file.
     *
     * @return array<int,string> GoogleID => full category name
     */
    public function getGoogleCategories(): array
    {
        $file = static::config()->get('taxonomy_file') ?: dirname(__DIR__) . '/thirdparty/google-taxonomy.txt';
        if (!str_starts_with($file, '/') && defined('BASE_PATH')) {
            $file = BASE_PATH . '/' . $file;
        }
        if (!is_readable($file)) {
            return [];
        }

        $result = [];
        foreach (preg_split('/\r\n|\r|\n/', (string) file_get_contents($file)) as $line) {
            $exploded = explode(' - ', $line, 2);
            if ($line && count($exploded) === 2 && ctype_digit(trim($exploded[0]))) {
                $result[(int) trim($exploded[0])] = trim($exploded[1]);
            }
        }
        return $result;
    }

    public function canDelete($member = null)
    {
        return false;
    }
}
