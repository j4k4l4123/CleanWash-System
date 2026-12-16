<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ObfuscatedRoutesTest extends TestCase
{
    use RefreshDatabase;

    public function test_internal_route_urls_do_not_expose_predictable_paths(): void
    {
        $routesToCheck = [
            route('dashboard', [], false),
            route('orders.index', [], false),
            route('orders.create', [], false),
            route('customers.index', [], false),
            route('customers.quick-store', [], false),
            route('users.index', [], false),
            route('reports.index', [], false),
        ];

        $forbiddenWords = ['orders', 'create', 'customers', 'users', 'reports', 'dashboard', 'api'];

        foreach ($routesToCheck as $path) {
            $this->assertStringStartsWith('/s/', $path);
            foreach ($forbiddenWords as $word) {
                $this->assertStringNotContainsString($word, strtolower($path));
            }
        }
    }

    public function test_predictable_plain_paths_return_404(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/orders/create')->assertStatus(404);
        $this->actingAs($admin)->get('/orders')->assertStatus(404);
        $this->actingAs($admin)->get('/customers')->assertStatus(404);
        $this->actingAs($admin)->get('/users')->assertStatus(404);
        $this->actingAs($admin)->get('/reports')->assertStatus(404);
        $this->actingAs($admin)->get('/dashboard')->assertStatus(404);
        $this->actingAs($admin)->postJson('/api/customers/quick-create', [])->assertStatus(404);
    }

    public function test_model_route_urls_encrypt_ids_and_reject_raw_or_tampered_tokens(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = Customer::create([
            'kode_pelanggan' => 'CUST-0001',
            'nama' => 'Siti Aminah',
            'no_hp' => '081234567890',
        ]);
        $service = Service::create([
            'nama_layanan' => 'Cuci Kiloan',
            'jenis' => 'kiloan',
            'harga' => 8000,
            'durasi_jam' => 24,
            'is_active' => true,
        ]);
        $order = Order::create([
            'kode_order' => 'ORD-ENC-001',
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'berat_atau_jumlah' => 2,
            'harga_per_satuan' => 8000,
            'total_harga' => 16000,
            'tgl_masuk' => now(),
            'estimasi_selesai' => now()->addDay(),
            'status_cucian' => 'diterima',
            'status_pembayaran' => 'belum_lunas',
        ]);

        $orderUrl = route('orders.show', $order, false);
        $customerUrl = route('customers.show', $customer, false);
        $userEditUrl = route('users.edit', $admin, false);

        $this->assertStringNotContainsString('/'.$order->id, $orderUrl);
        $this->assertStringNotContainsString('/'.$customer->id, $customerUrl);
        $this->assertStringNotContainsString('/'.$admin->id, $userEditUrl);

        // Valid encrypted URLs work
        $this->actingAs($admin)->get($orderUrl)->assertStatus(200);
        $this->actingAs($admin)->get($customerUrl)->assertStatus(200);
        $this->actingAs($admin)->get($userEditUrl)->assertStatus(200);

        // Raw numeric IDs fail with 404
        $this->actingAs($admin)->get('/s/7b3e9c1a4f/'.$order->id)->assertStatus(404);
        $this->actingAs($admin)->get('/s/4e9a1f7c3b/'.$customer->id)->assertStatus(404);

        // Tampered token fails with 404
        $this->actingAs($admin)->get($orderUrl.'tampered')->assertStatus(404);

        // Cross-model token replay (Customer token used on Order route) fails with 404
        $this->actingAs($admin)->get('/s/7b3e9c1a4f/'.$customer->getRouteKey())->assertStatus(404);
    }

    public function test_obfuscated_routes_enforce_authentication_and_roles(): void
    {
        $this->get(route('orders.create'))->assertRedirect(route('login'));
        $this->get(route('customers.index'))->assertRedirect(route('login'));
        $this->get(route('reports.index'))->assertRedirect(route('login'));

        $pekerja = User::factory()->pekerja()->create();
        $this->actingAs($pekerja)->get(route('orders.create'))->assertStatus(403);
        $this->actingAs($pekerja)->get(route('customers.index'))->assertStatus(403);
    }

    public function test_quick_create_customer_works_from_orders_create_even_with_vercel_script_name(): void
    {
        $kasir = User::factory()->kasir()->create();

        $orderCreateResponse = $this->actingAs($kasir)->get(route('orders.create'));
        $orderCreateResponse->assertStatus(200);
        $orderCreateResponse->assertSee(route('customers.quick-store'), false);

        $response = $this->actingAs($kasir)
            ->withServerVariables([
                'SCRIPT_NAME' => '/api/index.php',
                'PHP_SELF' => '/api/index.php',
            ])
            ->postJson(route('customers.quick-store'), [
                'nama' => 'Rina Quick',
                'no_hp' => '081234500001',
                'alamat' => 'Jl. Melati No. 7',
            ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'customer' => [
                'nama' => 'Rina Quick',
                'no_hp' => '081234500001',
            ],
        ]);

        $this->assertDatabaseHas('customers', [
            'nama' => 'Rina Quick',
            'no_hp' => '081234500001',
        ]);
    }
}
