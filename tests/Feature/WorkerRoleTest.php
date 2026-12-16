<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkerRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_pekerja_can_login_and_is_redirected_to_orders_index(): void
    {
        $pekerja = User::factory()->pekerja()->create([
            'email' => 'pekerja@laundry.test',
            'password' => bcrypt('password'),
        ]);

        $response = $this->post('/login', [
            'email' => 'pekerja@laundry.test',
            'password' => 'password',
        ]);

        $response->assertRedirect(route('orders.index'));
        $this->assertAuthenticatedAs($pekerja);
    }

    public function test_pekerja_accessing_dashboard_is_redirected_to_orders_index(): void
    {
        $pekerja = User::factory()->pekerja()->create();

        $response = $this->actingAs($pekerja)->get(route('dashboard'));
        $response->assertRedirect(route('orders.index'));

        $rootResponse = $this->actingAs($pekerja)->get('/');
        $rootResponse->assertRedirect(route('dashboard'));
    }

    public function test_pekerja_cannot_access_restricted_modules(): void
    {
        $pekerja = User::factory()->pekerja()->create();

        $this->actingAs($pekerja)->get(route('customers.index'))->assertStatus(403);
        $this->actingAs($pekerja)->get(route('services.index'))->assertStatus(403);
        $this->actingAs($pekerja)->get(route('payments.index'))->assertStatus(403);
        $this->actingAs($pekerja)->get(route('reports.index'))->assertStatus(403);
        $this->actingAs($pekerja)->get(route('users.index'))->assertStatus(403);
        $this->actingAs($pekerja)->get(route('orders.create'))->assertStatus(403);
    }

    public function test_pekerja_only_sees_orders_with_status_diterima(): void
    {
        $pekerja = User::factory()->pekerja()->create();
        $customer = Customer::create([
            'kode_pelanggan' => 'CUST-001',
            'nama' => 'Budi Pelanggan',
            'no_hp' => '0812345678',
        ]);
        $service = Service::create([
            'nama_layanan' => 'Cuci Kering',
            'jenis' => 'kiloan',
            'harga' => 6000,
            'durasi_jam' => 24,
            'is_active' => true,
        ]);

        $orderDiterima = Order::create([
            'kode_order' => 'ORD-TEST-001',
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'berat_atau_jumlah' => 2,
            'harga_per_satuan' => 6000,
            'total_harga' => 12000,
            'tgl_masuk' => now(),
            'estimasi_selesai' => now()->addDay(),
            'status_cucian' => 'diterima',
            'status_pembayaran' => 'belum_lunas',
        ]);

        $orderSelesai = Order::create([
            'kode_order' => 'ORD-TEST-002',
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'berat_atau_jumlah' => 3,
            'harga_per_satuan' => 6000,
            'total_harga' => 18000,
            'tgl_masuk' => now(),
            'estimasi_selesai' => now()->addDay(),
            'status_cucian' => 'selesai',
            'status_pembayaran' => 'lunas',
        ]);

        $response = $this->actingAs($pekerja)->get(route('orders.index'));
        $response->assertStatus(200);
        $response->assertSee('ORD-TEST-001');
        $response->assertDontSee('ORD-TEST-002');

        // Buka detail order Diterima -> 200 OK
        $this->actingAs($pekerja)->get(route('orders.show', $orderDiterima))->assertStatus(200);

        // Buka detail order Selesai -> 403 Forbidden
        $this->actingAs($pekerja)->get(route('orders.show', $orderSelesai))->assertStatus(403);
    }

    public function test_admin_can_create_and_update_pekerja_user(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Staf Baru',
            'email' => 'staf@laundry.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'pekerja',
            'no_hp' => '081233344455',
        ]);

        $response->assertRedirect(route('users.index'));
        $this->assertDatabaseHas('users', [
            'email' => 'staf@laundry.test',
            'role' => 'pekerja',
        ]);

        $user = User::where('email', 'staf@laundry.test')->first();

        $updateResponse = $this->actingAs($admin)->put(route('users.update', $user), [
            'name' => 'Staf Diperbarui',
            'email' => 'staf@laundry.test',
            'role' => 'kasir',
            'no_hp' => '081233344455',
        ]);

        $updateResponse->assertRedirect(route('users.index'));
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'role' => 'kasir',
        ]);
    }

    public function test_pekerja_views_do_not_contain_action_buttons(): void
    {
        $pekerja = User::factory()->pekerja()->create();
        $customer = Customer::create([
            'kode_pelanggan' => 'CUST-002',
            'nama' => 'Pelanggan UI',
            'no_hp' => '0812345678',
        ]);
        $service = Service::create([
            'nama_layanan' => 'Cuci Kering',
            'jenis' => 'kiloan',
            'harga' => 6000,
            'durasi_jam' => 24,
            'is_active' => true,
        ]);

        $order = Order::create([
            'kode_order' => 'ORD-UI-001',
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'berat_atau_jumlah' => 2,
            'harga_per_satuan' => 6000,
            'total_harga' => 12000,
            'tgl_masuk' => now(),
            'estimasi_selesai' => now()->addDay(),
            'status_cucian' => 'diterima',
            'status_pembayaran' => 'belum_lunas',
        ]);

        $indexResponse = $this->actingAs($pekerja)->get(route('orders.index'));
        $indexResponse->assertStatus(200);
        $indexResponse->assertDontSee('Terima Order Baru');
        $indexResponse->assertDontSee('href="'.route('customers.index').'"', false);
        $indexResponse->assertDontSee('name="status_pembayaran"', false);
        $indexResponse->assertDontSee('Belum Lunas');

        $showResponse = $this->actingAs($pekerja)->get(route('orders.show', $order));
        $showResponse->assertStatus(200);
        $showResponse->assertDontSee('Update Status Cucian');
        $showResponse->assertDontSee('Konfirmasi Pembayaran Lunas');
        $showResponse->assertDontSee('Status Pembayaran');
        $showResponse->assertDontSee('BELUM LUNAS');
        $showResponse->assertDontSee(route('orders.edit', $order));
        $showResponse->assertDontSee('Kirim WA');
        $showResponse->assertDontSee('https://wa.me/', false);

        // Kasir tetap bisa melihat tombol Kirim WA dan informasi pembayaran
        $kasir = User::factory()->kasir()->create();
        $kasirIndexResponse = $this->actingAs($kasir)->get(route('orders.index'));
        $kasirIndexResponse->assertStatus(200);
        $kasirIndexResponse->assertSee('name="status_pembayaran"', false);
        $kasirIndexResponse->assertSee('Belum Lunas');

        $kasirResponse = $this->actingAs($kasir)->get(route('orders.show', $order));
        $kasirResponse->assertStatus(200);
        $kasirResponse->assertSee('Kirim WA');
        $kasirResponse->assertSee('https://wa.me/', false);
        $kasirResponse->assertSee('Status Pembayaran');
        $kasirResponse->assertSee('BELUM LUNAS');
    }

    public function test_pekerja_can_see_order_notes_in_order_list_table(): void
    {
        $pekerja = User::factory()->pekerja()->create();
        $customer = Customer::create([
            'kode_pelanggan' => 'CUST-NOTE-01',
            'nama' => 'Rina Catatan',
            'no_hp' => '081234567811',
        ]);
        $service = Service::create([
            'nama_layanan' => 'Cuci Kering',
            'jenis' => 'kiloan',
            'harga' => 6000,
            'durasi_jam' => 24,
            'is_active' => true,
        ]);

        Order::create([
            'kode_order' => 'ORD-NOTE-001',
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'berat_atau_jumlah' => 2,
            'harga_per_satuan' => 6000,
            'total_harga' => 12000,
            'tgl_masuk' => now(),
            'estimasi_selesai' => now()->addDay(),
            'status_cucian' => 'diterima',
            'status_pembayaran' => 'belum_lunas',
            'catatan' => 'Jangan pakai pewangi mawar, alergi',
        ]);

        $response = $this->actingAs($pekerja)->get(route('orders.index'));
        $response->assertStatus(200);
        $response->assertSee('Catatan');
        $response->assertSee('Jangan pakai pewangi mawar, alergi');
    }
}
