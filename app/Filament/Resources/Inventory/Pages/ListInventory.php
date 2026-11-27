<?php

namespace App\Filament\Resources\Inventory\Pages;

use App\Filament\Resources\Inventory\InventoryResource;
use Filament\Resources\Pages\ListRecords;

class ListInventory extends ListRecords
{
    protected static string $resource = InventoryResource::class;

    protected ?string $subheading = 'Stock, prices and thresholds save automatically when you leave the field. Select variants to set, add or remove stock together.';
}
