<?php

use App\Models\Shop;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

Artisan::command('shop:create {name} {--slug=}', function (string $name) {
    $slug = $this->option('slug') ?: Str::slug($name);

    if (! preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) {
        $this->error("Invalid slug '{$slug}'. Use lowercase letters, digits and dashes, e.g. --slug=moj-obchod.");

        return 1;
    }

    if (Shop::where('slug', $slug)->exists()) {
        $this->error("Shop '{$slug}' already exists. Use shop:rotate-key {$slug} for a new key.");

        return 1;
    }

    $shop = new Shop(['name' => $name, 'slug' => $slug]);
    $key = $shop->rotateApiKey();

    $this->info("Shop created: {$shop->name}");
    $this->line('Voucher form: '.url("/{$shop->slug}/poukazka"));
    $this->line("API key:      {$key}");
    $this->warn('The key is shown only now. Only its hash is stored, it cannot be recovered.');
})->purpose('Create a shop and print its API key once');

Artisan::command('shop:rotate-key {slug}', function (string $slug) {
    $shop = Shop::where('slug', $slug)->first();

    if (! $shop) {
        $this->error("Shop '{$slug}' not found.");

        return 1;
    }

    $key = $shop->rotateApiKey();

    $this->line("New API key for {$shop->slug}: {$key}");
    $this->warn('The old key stopped working right now. The new one is shown only once.');
})->purpose('Replace a leaked or lost API key');
