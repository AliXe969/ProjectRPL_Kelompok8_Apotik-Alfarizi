<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Carbon; // Pastikan ini di-import

class Obat extends Model
{
    use HasFactory;

    protected $fillable = [
        'jenis_id',
        'golongan_id',
        'kode_obat',
        'nama_obat',
        'komposisi',
        'dosis',
        'aturan_pakai',
        'nomor_izin_edaar',
        'tanggal_kadaluarsa',
        'harga',
        'stok',
        'status_label',
        'status',
        'image',
    ];

    // --- KODE BARU DIMULAI DI SINI ---
    
    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'tanggal_kadaluarsa' => 'date',
    ];

    // --- AKHIR DARI KODE BARU ---

    public function jenis()
    {
        return $this->belongsTo(Jenis::class);
    }

    public function golongan()
    {
        return $this->belongsTo(Golongan::class);
    }

    public function pesananItems()
    {
        return $this->hasMany(PesananItem::class);
    }

    // --- KODE BARU DIMULAI DI SINI ---

    /**
     * Accessor untuk memeriksa apakah obat sudah kadaluarsa.
     *
     * @return bool
     */
    public function getIsExpiredAttribute()
    {
        // Jika tanggal kadaluarsa ada dan sudah lewat dari hari ini, kembalikan true
        return $this->tanggal_kadaluarsa && $this->tanggal_kadaluarsa->isPast();
    }

    // --- AKHIR DARI KODE BARU ---

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($obat) {
            // Hanya isi kode_obat jika belum diset
            if (empty($obat->kode_obat)) {
                $lastId = self::max('id') ?? 0;
                $nextId = $lastId + 1;
                $obat->kode_obat = 'OBT-' . str_pad($nextId, 6, '0', STR_PAD_LEFT);
            }
        });
    }
}
