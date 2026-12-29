<?php

// PERBAIKAN: Namespace diubah agar sesuai dengan lokasi file
namespace App\Filament\Admin\Widgets;

use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use App\Models\Pesanan;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;

class LaporanPenjualanWidget extends BaseWidget
{
    protected static ?int $sort = 2; // Urutan widget di dashboard, sesuaikan jika perlu

    protected int | string | array $columnSpan = 'full'; // Agar widget memenuhi lebar halaman

    public function table(Table $table): Table
    {
        return $table
            ->query(
                // Query dasar untuk mengambil data pesanan
                Pesanan::query()->where('status', 'selesai')
            )
            ->columns([
                Tables\Columns\TextColumn::make('nomor_pesanan')->searchable(),
                Tables\Columns\TextColumn::make('profile.user.name')->label('Pelanggan')->searchable(),
                Tables\Columns\TextColumn::make('tanggal')->date('d M Y'),
                Tables\Columns\TextColumn::make('total')->money('IDR'),
            ])
            ->filters([
                // Filter 1: Rentang Tanggal Pesanan
                Filter::make('tanggal')
                    ->form([
                        DatePicker::make('dari_tanggal'),
                        DatePicker::make('sampai_tanggal'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['dari_tanggal'],
                                fn (Builder $query, $date): Builder => $query->whereDate('tanggal', '>=', $date),
                            )
                            ->when(
                                $data['sampai_tanggal'],
                                fn (Builder $query, $date): Builder => $query->whereDate('tanggal', '<=', $date),
                            );
                    }),

                // Filter 2: Jenis Barang
                SelectFilter::make('jenis_id')
                    ->label('Jenis Barang')
                    // --- PERBAIKAN DI SINI: Mengubah 'nama' menjadi 'name' ---
                    ->relationship('items.obat.jenis', 'name')
                    ->searchable()
                    ->preload(),

                // Filter 3: Tanggal Kadaluarsa
                Filter::make('kadaluarsa_sebelum')
                    ->form([
                        DatePicker::make('tanggal_kadaluarsa')
                            ->label('Obat Kadaluarsa Sebelum Tanggal'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query->when(
                            $data['tanggal_kadaluarsa'],
                            fn (Builder $query, $date): Builder => 
                                $query->whereHas('items.obat', function ($subQuery) use ($date) {
                                    $subQuery->where('tanggal_kadaluarsa', '<=', $date);
                                })
                        );
                    }),

                // Filter 4: Operator / Pelanggan
                SelectFilter::make('user_id')
                    ->label('Pelanggan')
                    ->relationship('profile.user', 'name')
                    ->searchable()
                    ->preload(),
            ]);
    }
}
