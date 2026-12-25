<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([OwnerSeeder::class, StartingListsSeeder::class]);

        if (app()->isLocal()) {
            // Demo data for trying the app. Comment out this line when it is not needed any more.
            $this->call(DemoDataSeeder::class);
        }
    }
}
