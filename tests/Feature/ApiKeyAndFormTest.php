<?php

namespace Tests\Feature;

use App\Models\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ApiKeyAndFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_shop_create_prints_key_once_and_stores_only_its_hash(): void
    {
        $this->assertSame(0, Artisan::call('shop:create', ['name' => 'Kvetinárstvo Ruža']));
        preg_match('/shp_[A-Za-z0-9]+/', Artisan::output(), $m);
        $key = $m[0] ?? $this->fail('Key was not printed');

        $shop = Shop::where('slug', 'kvetinarstvo-ruza')->sole();
        $this->assertSame(hash('sha256', $key), $shop->api_key_hash);
        $this->assertStringNotContainsString($key, json_encode($shop->getAttributes()));
        $this->assertArrayNotHasKey('api_key_hash', $shop->toArray());

        $this->withToken($key)->postJson('/api/vouchers', ['amount' => 100])->assertCreated();
    }

    public function test_rotating_a_key_revokes_the_old_one(): void
    {
        $shop = new Shop(['name' => 'Ruža', 'slug' => 'ruza']);
        $old = $shop->rotateApiKey();
        $new = $shop->rotateApiKey();

        $this->withToken($old)->getJson('/api/vouchers/X')->assertUnauthorized();
        $this->withToken($new)->getJson('/api/vouchers/X')->assertNotFound();
    }

    public function test_api_responses_never_contain_the_key(): void
    {
        $shop = new Shop(['name' => 'Ruža', 'slug' => 'ruza']);
        $key = $shop->rotateApiKey();

        $body = $this->withToken($key)->postJson('/api/vouchers', ['amount' => 100])->getContent();

        $this->assertStringNotContainsString($key, $body);
        $this->assertStringNotContainsString($shop->api_key_hash, $body);
    }

    public function test_customer_sees_balance_and_expiry(): void
    {
        $shop = new Shop(['name' => 'Ruža', 'slug' => 'ruza']);
        $shop->rotateApiKey();
        $voucher = $shop->vouchers()->create(['code' => 'ABCDEFGHJKLMNPQR', 'initial_amount' => 5000, 'balance' => 1250, 'expires_on' => '2099-12-31']);

        $this->get('/ruza/poukazka')->assertOk()->assertSee('Kód poukážky');

        $this->post('/ruza/poukazka', ['code' => 'abcd-efgh-jklm-npqr'])
            ->assertOk()
            ->assertSee('12,50 €')
            ->assertSee('31. 12. 2099')
            ->assertSee('Platná')
            ->assertDontSee($voucher->code) // full code is never echoed back
            ->assertDontSee('abcd-efgh-jklm-npqr');
    }

    public function test_form_does_not_find_another_shops_voucher(): void
    {
        $a = new Shop(['name' => 'A', 'slug' => 'a']);
        $a->rotateApiKey();
        $a->vouchers()->create(['code' => 'ABCDEFGHJKLMNPQR', 'initial_amount' => 5000, 'balance' => 5000]);
        $b = new Shop(['name' => 'B', 'slug' => 'b']);
        $b->rotateApiKey();

        $this->post('/b/poukazka', ['code' => 'ABCDEFGHJKLMNPQR'])->assertOk()->assertSee('nenašli')->assertDontSee('50,00 €')
            ->assertSee('value="ABCDEFGHJKLMNPQR"', false); // miss keeps the typed code so a typo can be fixed
        $this->get('/neexistuje/poukazka')->assertNotFound();
    }

    public function test_shop_create_rejects_unusable_slug(): void
    {
        $this->assertSame(1, Artisan::call('shop:create', ['name' => '!!!']));
        $this->assertSame(1, Artisan::call('shop:create', ['name' => 'X', '--slug' => 'a/b']));
        $this->assertSame(0, Shop::count());
    }

    public function test_api_traffic_does_not_use_up_the_form_limit(): void
    {
        $shop = new Shop(['name' => 'Ruža', 'slug' => 'ruza']);
        $key = $shop->rotateApiKey();

        for ($i = 0; $i < 15; $i++) {
            $this->withToken($key)->getJson('/api/vouchers/NOPE')->assertNotFound();
        }
        $this->post('/ruza/poukazka', ['code' => 'WRONG'])->assertOk();
    }

    public function test_form_is_rate_limited(): void
    {
        $shop = new Shop(['name' => 'Ruža', 'slug' => 'ruza']);
        $shop->rotateApiKey();

        for ($i = 0; $i < 10; $i++) {
            $this->post('/ruza/poukazka', ['code' => "WRONG{$i}"])->assertOk();
        }
        $this->post('/ruza/poukazka', ['code' => 'WRONG'])->assertTooManyRequests()->assertSee('Príliš veľa');
    }
}
