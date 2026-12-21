<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Novasemantics\Payngin\Money\Money;

class Product extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'slug', 'category', 'description', 'price', 'emoji', 'active'];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'active' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function money(): Money
    {
        return Money::npr($this->price);
    }
}
