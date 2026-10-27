<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderStatusLog;
use App\Models\Payment;
use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $query = Order::with(['customer', 'service']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('kode_order', 'like', "%{$search}%")
                    ->orWhereHas('customer', function ($cq) use ($search) {
                        $cq->where('nama', 'like', "%{$search}%")
                            ->orWhere('no_hp', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->user()?->isPekerja()) {
            $query->where('status_cucian', 'diterima');
        } else {
            if ($statusCucian = $request->input('status_cucian')) {
                $query->where('status_cucian', $statusCucian);
            }
        }

        if ($statusPembayaran = $request->input('status_pembayaran')) {
            $query->where('status_pembayaran', $statusPembayaran);
        }

        if ($dateFrom = $request->input('date_from')) {
            $query->whereDate('tgl_masuk', '>=', $dateFrom);
        }

        if ($dateTo = $request->input('date_to')) {
            $query->whereDate('tgl_masuk', '<=', $dateTo);
        }

        $orders = $query->latest('tgl_masuk')->paginate(10)->withQueryString();

        $statuses = Order::listStatuses();

        return view('orders.index', compact('orders', 'statuses'));
    }

    public function create()
    {
        $customers = $this->getActiveCustomers();
        $services = $this->getActiveServices();

        return view('orders.create', compact('customers', 'services'));
    }

    protected function getActiveCustomers()
    {
        $cached = Cache::remember('active_customers_list', 300, function () {
            return Customer::select(['id', 'nama', 'kode_pelanggan', 'no_hp'])
                ->orderBy('nama')
                ->get()
                ->toArray();
        });

        if ($cached instanceof Collection) {
            return $cached;
        }

        if (is_array($cached)) {
            return Customer::hydrate($cached);
        }

        Cache::forget('active_customers_list');

        return Customer::select(['id', 'nama', 'kode_pelanggan', 'no_hp'])->orderBy('nama')->get();
    }

    protected function getActiveServices()
    {
        $cached = Cache::remember('active_services', 3600, function () {
            return Service::where('is_active', true)
                ->orderBy('nama_layanan')
                ->get()
                ->toArray();
        });

        if ($cached instanceof Collection) {
            return $cached;
        }

        if (is_array($cached)) {
            return Service::hydrate($cached);
        }

        Cache::forget('active_services');

        return Service::where('is_active', true)->orderBy('nama_layanan')->get();
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'customer_id' => ['required', function ($attribute, $value, $fail) {
                if (! $this->getActiveCustomers()->contains('id', (int) $value)) {
                    if (! Customer::where('id', $value)->exists()) {
                        $fail('Pelanggan yang dipilih tidak valid.');
                    }
                }
            }],
            'service_id' => ['required', function ($attribute, $value, $fail) {
                if (! $this->getActiveServices()->contains('id', (int) $value)) {
                    if (! Service::where('id', $value)->exists()) {
                        $fail('Layanan yang dipilih tidak valid.');
                    }
                }
            }],
            'berat_atau_jumlah' => 'required|numeric|min:0.1',
            'catatan' => 'nullable|string',
            'bayar_sekarang' => 'nullable|boolean',
            'metode_pembayaran' => 'required_if:bayar_sekarang,1|nullable|in:tunai,transfer,qris',
            'uang_diterima' => 'nullable|numeric|min:0',
        ]);

        $service = $this->getActiveServices()->firstWhere('id', (int) $validated['service_id'])
            ?? Service::findOrFail($validated['service_id']);
        $hargaPerSatuan = $service->harga;
        $totalHarga = round($validated['berat_atau_jumlah'] * $hargaPerSatuan, 2);

        // Generate Order Code ORD-YYYYMMDD-XXX
        $dateCode = Carbon::now()->format('Ymd');
        $todayStart = Carbon::today()->startOfDay();
        $todayOrdersCount = Order::where('tgl_masuk', '>=', $todayStart)->count();
        $kodeOrder = 'ORD-'.$dateCode.'-'.str_pad($todayOrdersCount + 1, 3, '0', STR_PAD_LEFT);

        $now = Carbon::now();
        $estimasiSelesai = $now->copy()->addHours($service->durasi_jam ?? 24);

        $bayarSekarang = $request->boolean('bayar_sekarang');
        $statusPembayaran = $bayarSekarang ? 'lunas' : 'belum_lunas';
        $metodePembayaran = $bayarSekarang ? $validated['metode_pembayaran'] : null;

        $uangDiterima = null;
        $kembalian = 0.0;

        if ($bayarSekarang) {
            if ($metodePembayaran === 'tunai') {
                $rawUang = $request->input('uang_diterima');
                if ($rawUang === null || $rawUang === '') {
                    return back()->withInput()->with('error', 'Nominal uang yang diterima wajib diisi untuk pembayaran tunai!');
                }
                $uangDiterima = (float) $rawUang;
                if ($uangDiterima < $totalHarga) {
                    return back()->withInput()->with('error', 'Uang yang diterima (Rp '.number_format($uangDiterima, 0, ',', '.').') kurang dari total tagihan (Rp '.number_format($totalHarga, 0, ',', '.').')!');
                }
                $kembalian = max(0, $uangDiterima - $totalHarga);
            } else {
                $uangDiterima = $totalHarga;
                $kembalian = 0.0;
            }
        }

        DB::beginTransaction();
        try {
            $order = Order::create([
                'kode_order' => $kodeOrder,
                'customer_id' => $validated['customer_id'],
                'service_id' => $validated['service_id'],
                'berat_atau_jumlah' => $validated['berat_atau_jumlah'],
                'harga_per_satuan' => $hargaPerSatuan,
                'total_harga' => $totalHarga,
                'tgl_masuk' => $now,
                'estimasi_selesai' => $estimasiSelesai,
                'status_cucian' => 'diterima',
                'status_pembayaran' => $statusPembayaran,
                'metode_pembayaran' => $metodePembayaran,
                'catatan' => $validated['catatan'] ?? null,
            ]);

            // Create initial status log
            OrderStatusLog::create([
                'order_id' => $order->id,
                'status' => 'diterima',
                'keterangan' => 'Order baru diterima di kasir ('.$service->nama_layanan.')',
                'diupdate_oleh' => auth()->user()->name ?? 'Kasir / Admin',
            ]);

            // If paid now, record payment
            if ($bayarSekarang) {
                $paymentCount = Payment::where('tgl_bayar', '>=', $todayStart)->count();
                $kodePembayaran = 'INV-'.$dateCode.'-'.str_pad($paymentCount + 1, 3, '0', STR_PAD_LEFT);

                Payment::create([
                    'order_id' => $order->id,
                    'kode_pembayaran' => $kodePembayaran,
                    'jumlah_bayar' => $totalHarga,
                    'uang_diterima' => $uangDiterima,
                    'kembalian' => $kembalian,
                    'metode_pembayaran' => $metodePembayaran,
                    'status' => 'lunas',
                    'tgl_bayar' => $now,
                    'catatan' => 'Pembayaran saat order masuk',
                ]);
            }

            DB::commit();
            $this->clearOrderCache();

            return redirect()->route('orders.show', $order)
                ->with('success', "Order {$order->kode_order} berhasil dibuat!");
        } catch (\Throwable $e) {
            DB::rollBack();

            return back()->withInput()->with('error', 'Gagal membuat order: '.$e->getMessage());
        }
    }

    public function show(Order $order)
    {
        if (auth()->user()?->isPekerja() && $order->status_cucian !== 'diterima') {
            abort(403, 'Akses ditolak. Pekerja hanya dapat melihat orderan dengan status Diterima.');
        }

        $order->loadMissing(['customer', 'service', 'statusLogs', 'payments']);
        $statuses = Order::listStatuses();

        return view('orders.show', compact('order', 'statuses'));
    }

    public function edit(Order $order)
    {
        $customers = $this->getActiveCustomers();
        $services = $this->getActiveServices();

        return view('orders.edit', compact('order', 'customers', 'services'));
    }

    public function update(Request $request, Order $order)
    {
        $validated = $request->validate([
            'customer_id' => ['required', function ($attribute, $value, $fail) {
                if (! $this->getActiveCustomers()->contains('id', (int) $value)) {
                    if (! Customer::where('id', $value)->exists()) {
                        $fail('Pelanggan yang dipilih tidak valid.');
                    }
                }
            }],
            'service_id' => ['required', function ($attribute, $value, $fail) {
                if (! $this->getActiveServices()->contains('id', (int) $value)) {
                    if (! Service::where('id', $value)->exists()) {
                        $fail('Layanan yang dipilih tidak valid.');
                    }
                }
            }],
            'berat_atau_jumlah' => 'required|numeric|min:0.1',
            'catatan' => 'nullable|string',
        ]);

        $service = $this->getActiveServices()->firstWhere('id', (int) $validated['service_id'])
            ?? Service::findOrFail($validated['service_id']);
        $hargaPerSatuan = $service->harga;
        $totalHarga = round($validated['berat_atau_jumlah'] * $hargaPerSatuan, 2);

        $order->update([
            'customer_id' => $validated['customer_id'],
            'service_id' => $validated['service_id'],
            'berat_atau_jumlah' => $validated['berat_atau_jumlah'],
            'harga_per_satuan' => $hargaPerSatuan,
            'total_harga' => $totalHarga,
            'catatan' => $validated['catatan'],
        ]);

        $this->clearOrderCache();

        return redirect()->route('orders.show', $order)
            ->with('success', "Data order {$order->kode_order} berhasil diperbarui!");
    }

    public function destroy(Order $order)
    {
        $code = $order->kode_order;
        $order->delete();
        $this->clearOrderCache();

        return redirect()->route('orders.index')
            ->with('success', "Order {$code} berhasil dihapus.");
    }

    public function updateStatus(Request $request, Order $order)
    {
        $validated = $request->validate([
            'status_cucian' => 'required|in:diterima,siap_diambil,selesai',
            'keterangan' => 'nullable|string|max:255',
        ]);

        $newStatus = $validated['status_cucian'];
        $now = Carbon::now();

        $updateData = ['status_cucian' => $newStatus];

        if ($newStatus === 'siap_diambil' && ! $order->tgl_selesai) {
            $updateData['tgl_selesai'] = $now;
        }

        if ($newStatus === 'selesai') {
            if (! $order->tgl_selesai) {
                $updateData['tgl_selesai'] = $now;
            }
            $updateData['tgl_diambil'] = $now;
        }

        $order->update($updateData);

        OrderStatusLog::create([
            'order_id' => $order->id,
            'status' => $newStatus,
            'keterangan' => $validated['keterangan'] ?? 'Status diubah ke '.$order->status_label,
            'diupdate_oleh' => auth()->user()->name ?? 'Kasir / Admin',
        ]);

        $this->clearOrderCache();

        if ($request->input('redirect_to') === 'index') {
            return redirect()->to($request->header('referer', route('orders.index')))
                ->with('success', "Status cucian {$order->kode_order} berhasil diperbarui menjadi {$order->status_label}!");
        }

        return redirect()->route('orders.show', $order)
            ->with('success', "Status cucian berhasil diperbarui menjadi {$order->status_label}!");
    }

    public function print(Order $order)
    {
        $order->load(['customer', 'service', 'payment']);

        return view('orders.print', compact('order'));
    }

    protected function clearOrderCache(): void
    {
        Cache::forget('dashboard_stats');
    }
}
