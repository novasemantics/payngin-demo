<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $products = [
            [
                'name' => 'Himalayan Momo Box',
                'slug' => 'himalayan-momo-box',
                'category' => 'Food',
                'description' => 'Hand-folded buff momos, 25 pieces, with tomato achar. Frozen and ready to steam at home.',
                'price' => 65000,
                'emoji' => '🥟',
            ],
            [
                'name' => 'Ilam Gold Tea',
                'slug' => 'ilam-gold-tea',
                'category' => 'Pantry',
                'description' => 'First-flush black tea from Ilam gardens. 100g loose leaf, bright and floral.',
                'price' => 45000,
                'emoji' => '🍃',
            ],
            [
                'name' => 'Everest Base Camp Map',
                'slug' => 'everest-base-camp-map',
                'category' => 'Books & Prints',
                'description' => 'Fold-out trekking map of the Everest region on waterproof paper.',
                'price' => 35000,
                'emoji' => '🗺️',
            ],
            [
                'name' => 'Pokhara Roast Coffee',
                'slug' => 'pokhara-roast-coffee',
                'category' => 'Pantry',
                'description' => 'Medium-roast 250g beans from Pokhara valley roasters. Whole bean or ground.',
                'price' => 52500,
                'emoji' => '☕',
            ],
            [
                'name' => 'Handwoven Pashmina Scarf',
                'slug' => 'handwoven-pashmina-scarf',
                'category' => 'Craft',
                'description' => 'Soft pashmina-blend scarf woven in Bhaktapur. Charcoal grey, 70 × 200 cm.',
                'price' => 285000,
                'emoji' => '🧣',
            ],
            [
                'name' => 'Annapurna Trail Mix',
                'slug' => 'annapurna-trail-mix',
                'category' => 'Food',
                'description' => 'Roasted peanuts, jaggery, sesame and dried apple for the trail. 200g pouch.',
                'price' => 32000,
                'emoji' => '🥜',
            ],
        ];

        foreach ($products as $product) {
            Product::query()->updateOrCreate(
                ['slug' => $product['slug']],
                $product + ['active' => true],
            );
        }
    }
}
