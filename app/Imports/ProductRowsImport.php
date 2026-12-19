<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Heading-aware rows of a products Excel file. It stores nothing by itself:
 * the API import service persists each row together with the branch stock, so
 * the imported products show up in the inventory with their initial stock.
 */
class ProductRowsImport implements WithHeadingRow
{
}
