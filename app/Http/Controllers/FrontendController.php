<?php

namespace App\Http\Controllers;

use App\Models\Obat;
use App\Models\Pesanan;
use App\Models\Pengajuan;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class FrontendController extends Controller
{
    public function home()
    {
        $popularObats = Obat::with('jenis')
            ->withSum('pesananItems as total_terjual', 'qty')
            ->orderByDesc('total_terjual')
            ->limit(6)
            ->get();

        $obats = Obat::with('jenis')->get();

        return view('frontend.home', compact('obats', 'popularObats'));
    }

    public function pengajuan()
    {
        $user = auth()->user();
        $pengajuans = $user->profile
            ? $user->profile->pengajuans()->latest()->get()
            : collect();

        return view('frontend.pengajuan', compact('pengajuans'));
    }

    public function pesanan()
    {
        $user = auth()->user();
        $pesanans = $user->profile
            ? $user->profile
                ->pesanans()
                ->with([
                    'items.obat',
                    'profile.user',
                    'pengiriman',
                ])
                ->latest()
                ->get()
            : collect();

        return view('frontend.pesanan', compact('pesanans'));
    }

    public function downloadInvoice(Pesanan $pesanan)
    {
        if ($pesanan->profile->user_id !== auth()->id()) {
            abort(403);
        }
        $pdf = Pdf::loadView('frontend.invoice', compact('pesanan'))->setPaper('a4', 'portrait');
        $filename = 'invoice-' . $pesanan->nomor_pesanan . '.pdf';
        return $pdf->download($filename);
    }

    public function pesananresep()
    {
        $user = auth()->user();
        $pesananResep = $user->profile
            ? $user->profile
                ->pesanans()
                ->whereNotNull('pengajuan_id')
                ->with('items', 'pengiriman')
                ->latest()
                ->get()
            : collect();
        return view('frontend.pesananresep', compact('pesananResep'));
    }

    public function profile()
    {
        $user = auth()->user();
        $profile = $user->profile;
        return view('frontend.profile', compact('user', 'profile'));
    }

    public function updateprofile(Request $request)
    {
        $user    = Auth::user();
        $profile = $user->profile;
        $data = $request->validate([
            'nama_lengkap'   => 'required|string|max:255',
            'nomor_telepon'  => 'nullable|string|max:20',
            'tanggal_lahir'  => 'nullable|date',
            'jenis_kelamin'  => 'nullable|in:Laki-laki,Perempuan',
            'image'          => 'nullable|image|max:2048',
        ]);
        if ($request->hasFile('image')) {
            if ($profile->image && Storage::disk('public')->exists($profile->image)) {
                Storage::disk('public')->delete($profile->image);
            }
            $data['image'] = $request->file('image')->store('profiles', 'public');
        }
        $profile->update($data);
        return redirect()->route('profile')->with('success', 'Profil berhasil diperbarui.');
    }
    
    public function submitPesananResep(Request $request)
    {
        $request->validate([
            'uploadResep' => 'required|image|max:2048',
            'catatan'     => 'nullable|string',
            'jarak'       => 'required|numeric',
            'total'       => 'required|numeric',
            'alamat'      => 'required|string',
        ]);
        $user    = auth()->user();
        $profile = $user->profile;
        if (! $profile) {
            return redirect()->back()->with('error', 'Profil tidak ditemukan.');
        }
        $imagePath = $request->file('uploadResep')->store('resep', 'public');
        $jarak  = $request->jarak;
        $ongkir = $request->total;
        $alamat = $request->alamat;
        DB::transaction(function () use ($profile, $jarak, $ongkir, $alamat, $request, $imagePath) {
            $pengajuan = Pengajuan::create([
                'profile_id'      => $profile->id,
                'nomor_pengajuan' => 'PNJ-' . strtoupper(Str::random(8)),
                'catatan'         => $request->catatan,
                'tanggal'         => now(),
                'alamat'          => $alamat,
                'jarak'           => $jarak,
                'total'           => $ongkir,
                'status'          => 'menunggu',
                'image'           => $imagePath,
            ]);
            $pesanan = $pengajuan->pesanans()->create([
                'profile_id'    => $profile->id,
                'tanggal'       => now(),
                'status'        => 'menunggu',
            ]);
            $pesanan->pengiriman()->create([
                'alamat'    => $alamat,
                'status'    => 'menunggu',
            ]);
        });
        return redirect()->route('frontend.pengajuan')->with('success', 'Pengajuan resep dan pesanan berhasil dibuat!');
    }

    /**
     * Menambahkan item ke keranjang (AJAX) dengan penanganan error.
     */
    public function addToCart(Request $request)
    {
        try {
            $validated = $request->validate([
                'obat_id' => 'required|exists:obats,id',
                'jumlah' => 'required|integer|min:1',
            ]);

            // --- PERBAIKAN DI SINI ---
            // Kita memuat relasi 'jenis' untuk mencegah error "property on null"
            // yang mungkin terjadi di proses latar belakang (observer/event).
            $obat = Obat::with('jenis')->findOrFail($validated['obat_id']);

            if ($obat->stok < $validated['jumlah']) {
                return response()->json([
                    'success' => false,
                    'message' => 'Maaf, stok obat tidak mencukupi.'
                ], 422);
            }

            $cart = session()->get('cart', []);
            $obatId = $validated['obat_id'];

            if (isset($cart[$obatId])) {
                if ($obat->stok < ($cart[$obatId]['jumlah'] + $validated['jumlah'])) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Maaf, jumlah di keranjang melebihi stok yang tersedia.'
                    ], 422);
                }
                $cart[$obatId]['jumlah'] += $validated['jumlah'];
            } else {
                $cart[$obatId] = [
                    "id"        => $obat->id,
                    "nama_obat" => $obat->nama_obat,
                    "jumlah"    => $validated['jumlah'],
                    "harga"     => $obat->harga,
                    "image"     => $obat->image
                ];
            }

            session()->put('cart', $cart);

            return response()->json([
                'success'   => true,
                'message'   => 'Obat berhasil ditambahkan ke keranjang.',
                'cart'      => $cart,
                'cartCount' => count($cart)
            ]);
        } catch (\Exception $e) {
            Log::error('AddToCart Error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan di server: ' . $e->getMessage()
            ], 500);
        }
    }
}
