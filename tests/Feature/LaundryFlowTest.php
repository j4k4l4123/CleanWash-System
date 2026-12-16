<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LaundryFlowTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test laundry dashboard access for authenticated user.
     */
    public function test_authenticated_user_can_access_dashboard(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertStatus(200);
        $response->assertSee('CleanWash');
    }

    public function test_order_statuses_has_only_three_valid_statuses(): void
    {
        $statuses = Order::listStatuses();

        $this->assertEquals(['diterima', 'siap_diambil', 'selesai'], array_keys($statuses));
        $this->assertArrayNotHasKey('proses_cuci', $statuses);
        $this->assertArrayNotHasKey('pengeringan', $statuses);
        $this->assertArrayNotHasKey('setrika', $statuses);
    }

    public function test_can_update_status_to_siap_diambil_and_selesai(): void
    {
        $user = User::factory()->create();
        $customer = Customer::create(['kode_pelanggan' => 'CUST-001', 'nama' => 'Siti', 'no_hp' => '081234567891']);
        $service = Service::create([
            'kode_layanan' => 'CKR',
            'nama_layanan' => 'Cuci Kering',
            'kategori' => 'kiloan',
            'harga' => 7000,
            'satuan' => 'kg',
            'estimasi_hari' => 2,
            'estimasi_jam' => 0,
            'is_active' => true,
        ]);
        $order = Order::create([
            'kode_order' => 'ORD-TEST-001',
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'berat_atau_jumlah' => 2,
            'harga_per_satuan' => 7000,
            'total_harga' => 14000,
            'tgl_masuk' => now(),
            'estimasi_selesai' => now()->addDays(2),
            'status_cucian' => 'diterima',
            'status_pembayaran' => 'belum_lunas',
        ]);

        // Update to siap_diambil
        $response = $this->actingAs($user)->post(route('orders.update-status', $order), [
            'status_cucian' => 'siap_diambil',
            'keterangan' => 'Selesai dicuci dan siap diambil',
        ]);

        $response->assertRedirect(route('orders.show', $order));
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status_cucian' => 'siap_diambil',
        ]);

        // Update to selesai
        $response = $this->actingAs($user)->post(route('orders.update-status', $order), [
            'status_cucian' => 'selesai',
            'keterangan' => 'Sudah diambil pelanggan',
        ]);

        $response->assertRedirect(route('orders.show', $order));
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status_cucian' => 'selesai',
        ]);
    }

    public function test_cannot_update_to_removed_statuses(): void
    {
        $user = User::factory()->create();
        $customer = Customer::create(['kode_pelanggan' => 'CUST-002', 'nama' => 'Budi', 'no_hp' => '081234567892']);
        $service = Service::create([
            'kode_layanan' => 'CKR2',
            'nama_layanan' => 'Cuci Kering',
            'kategori' => 'kiloan',
            'harga' => 7000,
            'satuan' => 'kg',
            'estimasi_hari' => 2,
            'estimasi_jam' => 0,
            'is_active' => true,
        ]);
        $order = Order::create([
            'kode_order' => 'ORD-TEST-002',
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'berat_atau_jumlah' => 2,
            'harga_per_satuan' => 7000,
            'total_harga' => 14000,
            'tgl_masuk' => now(),
            'estimasi_selesai' => now()->addDays(2),
            'status_cucian' => 'diterima',
            'status_pembayaran' => 'belum_lunas',
        ]);

        foreach (['proses_cuci', 'pengeringan', 'setrika'] as $invalidStatus) {
            $response = $this->actingAs($user)->post(route('orders.update-status', $order), [
                'status_cucian' => $invalidStatus,
            ]);

            $response->assertSessionHasErrors('status_cucian');
        }
    }

    public function test_order_show_page_displays_only_three_steps(): void
    {
        $user = User::factory()->create();
        $customer = Customer::create(['kode_pelanggan' => 'CUST-003', 'nama' => 'Andi', 'no_hp' => '081234567893']);
        $service = Service::create([
            'kode_layanan' => 'CKR3',
            'nama_layanan' => 'Cuci Kering',
            'kategori' => 'kiloan',
            'harga' => 7000,
            'satuan' => 'kg',
            'estimasi_hari' => 2,
            'estimasi_jam' => 0,
            'is_active' => true,
        ]);
        $order = Order::create([
            'kode_order' => 'ORD-TEST-003',
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'berat_atau_jumlah' => 2,
            'harga_per_satuan' => 7000,
            'total_harga' => 14000,
            'tgl_masuk' => now(),
            'estimasi_selesai' => now()->addDays(2),
            'status_cucian' => 'diterima',
            'status_pembayaran' => 'belum_lunas',
        ]);

        $response = $this->actingAs($user)->get(route('orders.show', $order));

        $response->assertStatus(200);
        $response->assertSee('1. Diterima');
        $response->assertSee('2. Siap Diambil');
        $response->assertSee('3. Selesai');
        $response->assertDontSee('2. Dicuci');
        $response->assertDontSee('3. Dikeringkan');
        $response->assertDontSee('4. Disetrika');
    }

    public function test_update_status_from_index_redirects_to_orders_index(): void
    {
        $user = User::factory()->create();
        $customer = Customer::create(['kode_pelanggan' => 'CUST-004', 'nama' => 'Joko', 'no_hp' => '081234567894']);
        $service = Service::create([
            'nama_layanan' => 'Cuci Kiloan Regular',
            'jenis' => 'kiloan',
            'harga' => 8000,
            'durasi_jam' => 24,
            'is_active' => true,
        ]);
        $order = Order::create([
            'kode_order' => 'ORD-TEST-004',
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'berat_atau_jumlah' => 3,
            'harga_per_satuan' => 8000,
            'total_harga' => 24000,
            'tgl_masuk' => now(),
            'estimasi_selesai' => now()->addDay(),
            'status_cucian' => 'diterima',
            'status_pembayaran' => 'belum_lunas',
        ]);

        $response = $this->actingAs($user)
            ->from(route('orders.index'))
            ->post(route('orders.update-status', $order), [
                'status_cucian' => 'siap_diambil',
                'redirect_to' => 'index',
                'keterangan' => 'Sudah selesai dicuci',
            ]);

        $response->assertRedirect(route('orders.index'));
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status_cucian' => 'siap_diambil',
        ]);
        $this->assertDatabaseHas('order_status_logs', [
            'order_id' => $order->id,
            'status' => 'siap_diambil',
        ]);
    }

    public function test_cannot_create_order_with_immediate_cash_payment_when_money_is_insufficient(): void
    {
        $user = User::factory()->create(['role' => 'kasir']);
        $customer = Customer::create(['kode_pelanggan' => 'CUST-005', 'nama' => 'Bambang', 'no_hp' => '081234567895']);
        $service = Service::create([
            'nama_layanan' => 'Cuci Kiloan Kilat',
            'jenis' => 'kiloan',
            'harga' => 25000,
            'durasi_jam' => 12,
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)->post(route('orders.store'), [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'berat_atau_jumlah' => 1,
            'bayar_sekarang' => '1',
            'metode_pembayaran' => 'tunai',
            'uang_diterima' => 24000,
        ]);

        $response->assertSessionHas('error');
        $this->assertDatabaseMissing('orders', [
            'customer_id' => $customer->id,
            'status_pembayaran' => 'lunas',
        ]);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_can_create_order_with_immediate_cash_payment_when_money_is_sufficient(): void
    {
        $user = User::factory()->create(['role' => 'kasir']);
        $customer = Customer::create(['kode_pelanggan' => 'CUST-006', 'nama' => 'Dewi', 'no_hp' => '081234567896']);
        $service = Service::create([
            'nama_layanan' => 'Cuci Kiloan Standar',
            'jenis' => 'kiloan',
            'harga' => 25000,
            'durasi_jam' => 24,
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)->post(route('orders.store'), [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'berat_atau_jumlah' => 1,
            'bayar_sekarang' => '1',
            'metode_pembayaran' => 'tunai',
            'uang_diterima' => 30000,
        ]);

        $response->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('orders', [
            'customer_id' => $customer->id,
            'status_pembayaran' => 'lunas',
            'total_harga' => 25000,
        ]);
        $this->assertDatabaseHas('payments', [
            'jumlah_bayar' => 25000,
            'uang_diterima' => 30000,
            'kembalian' => 5000,
            'status' => 'lunas',
        ]);
    }

    public function test_cannot_settle_unpaid_order_with_insufficient_cash(): void
    {
        $user = User::factory()->create(['role' => 'kasir']);
        $customer = Customer::create(['kode_pelanggan' => 'CUST-007', 'nama' => 'Rina', 'no_hp' => '081234567897']);
        $service = Service::create([
            'nama_layanan' => 'Cuci Bedcover',
            'jenis' => 'satuan',
            'harga' => 25000,
            'durasi_jam' => 24,
            'is_active' => true,
        ]);
        $order = Order::create([
            'kode_order' => 'ORD-TEST-007',
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'berat_atau_jumlah' => 1,
            'harga_per_satuan' => 25000,
            'total_harga' => 25000,
            'tgl_masuk' => now(),
            'estimasi_selesai' => now()->addDay(),
            'status_cucian' => 'diterima',
            'status_pembayaran' => 'belum_lunas',
        ]);

        $response = $this->actingAs($user)->post(route('payments.store', $order), [
            'metode_pembayaran' => 'tunai',
            'uang_diterima' => 24000,
        ]);

        $response->assertSessionHas('error');
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status_pembayaran' => 'belum_lunas',
        ]);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_can_settle_unpaid_order_with_sufficient_cash(): void
    {
        $user = User::factory()->create(['role' => 'kasir']);
        $customer = Customer::create(['kode_pelanggan' => 'CUST-008', 'nama' => 'Agus', 'no_hp' => '081234567898']);
        $service = Service::create([
            'nama_layanan' => 'Cuci Boneka',
            'jenis' => 'satuan',
            'harga' => 25000,
            'durasi_jam' => 24,
            'is_active' => true,
        ]);
        $order = Order::create([
            'kode_order' => 'ORD-TEST-008',
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'berat_atau_jumlah' => 1,
            'harga_per_satuan' => 25000,
            'total_harga' => 25000,
            'tgl_masuk' => now(),
            'estimasi_selesai' => now()->addDay(),
            'status_cucian' => 'diterima',
            'status_pembayaran' => 'belum_lunas',
        ]);

        $response = $this->actingAs($user)->post(route('payments.store', $order), [
            'metode_pembayaran' => 'tunai',
            'uang_diterima' => 30000,
        ]);

        $response->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status_pembayaran' => 'lunas',
        ]);
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'jumlah_bayar' => 25000,
            'uang_diterima' => 30000,
            'kembalian' => 5000,
            'status' => 'lunas',
        ]);
    }
}
