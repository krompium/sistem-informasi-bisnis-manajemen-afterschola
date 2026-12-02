<?php

namespace Database\Seeders;

use App\Models\ReferenceSchool;
use Illuminate\Database\Seeder;

/**
 * Idempotent master catalog of 120 real SD, SMP & SMA schools in Kota Bandung
 * (covering East Bandung around Cinambo/Arcamanik/Antapani/Ujungberung/Gedebage & Central/North/South Bandung).
 */
class ReferenceSchoolSeeder extends Seeder
{
    public function run(): void
    {
        $schools = [
            // ================= SD (40 Sekolah Riil Bandung) =================
            ['sd', 'SDN 001 Merdeka', 'Sumur Bandung'],
            ['sd', 'SDN 005 Babakan Ciparay', 'Babakan Ciparay'],
            ['sd', 'SDN 012 Babakan Ciparay', 'Babakan Ciparay'],
            ['sd', 'SDN 028 Gumuruh', 'Batununggal'],
            ['sd', 'SDN 032 Tilil', 'Coblong'],
            ['sd', 'SDN 035 Soka', 'Sumur Bandung'],
            ['sd', 'SDN 036 Ujungberung', 'Ujungberung'],
            ['sd', 'SDN 043 Cimuncang', 'Cibeunying Kidul'],
            ['sd', 'SDN 062 Ciujung', 'Cibeunying Kidul'],
            ['sd', 'SDN 073 Pajagalan', 'Astanaanyar'],
            ['sd', 'SDN 077 Sejahtera', 'Sukajadi'],
            ['sd', 'SDN 103 Coblong', 'Coblong'],
            ['sd', 'SDN 113 Banjarsari', 'Sumur Bandung'],
            ['sd', 'SDN 137 Cijerokaso', 'Sukasari'],
            ['sd', 'SDN 148 Cibaduyut', 'Bojongloa Kidul'],
            ['sd', 'SDN 164 Karangpawulang', 'Lengkong'],
            ['sd', 'SDN 175 Tanjakan', 'Cidadap'],
            ['sd', 'SDN 195 Isola', 'Sukasari'],
            ['sd', 'SDN 201 Sukaluyu', 'Cibeunying Kaler'],
            ['sd', 'SDN 208 Luginasari Sukagalih', 'Sukajadi'],
            ['sd', 'SDN 222 Pasirpogor', 'Buahbatu'],
            ['sd', 'SDN 232 Blok Sawah', 'Cinambo'],
            ['sd', 'SDN 240 Cijerah Indah', 'Bandung Kulon'],
            ['sd', 'SDN 257 Pelita', 'Arcamanik'],
            ['sd', 'SDN 261 Margahayu Raya', 'Buahbatu'],
            ['sd', 'SDN 263 Rancaloa', 'Gedebage'],
            ['sd', 'SDN 267 Griya Bumi Antapani', 'Antapani'],
            ['sd', 'SD Salman Al Farisi', 'Coblong'],
            ['sd', 'SD Darul Hikam', 'Coblong'],
            ['sd', 'SD Taruna Bakti', 'Bandung Wetan'],
            ['sd', 'SD Santa Angela', 'Sumur Bandung'],
            ['sd', 'SD Santo Yusup Cikutra', 'Cibeunying Kidul'],
            ['sd', 'SDK 1 BPK Penabur Bandung', 'Sumur Bandung'],
            ['sd', 'SDK 6 BPK Penabur Bandung', 'Cicendo'],
            ['sd', 'SD Islam Al-Azhar 36 Bandung', 'Batununggal'],
            ['sd', 'SD Muhammadiyah 7 Antapani', 'Antapani'],
            ['sd', 'SD Plus Al-Ghifari', 'Arcamanik'],
            ['sd', 'SD Mutiara Bunda', 'Arcamanik'],
            ['sd', 'SD Cendekia Muda', 'Arcamanik'],
            ['sd', 'SD Laboratorium Percontohan UPI', 'Sukasari'],

            // ================= SMP (40 Sekolah Riil Bandung) =================
            ['smp', 'SMP Negeri 1 Bandung', 'Cicendo'],
            ['smp', 'SMP Negeri 2 Bandung', 'Sumur Bandung'],
            ['smp', 'SMP Negeri 3 Bandung', 'Regol'],
            ['smp', 'SMP Negeri 4 Bandung', 'Lengkong'],
            ['smp', 'SMP Negeri 5 Bandung', 'Sumur Bandung'],
            ['smp', 'SMP Negeri 7 Bandung', 'Bandung Wetan'],
            ['smp', 'SMP Negeri 8 Bandung', 'Ujungberung'],
            ['smp', 'SMP Negeri 9 Bandung', 'Andir'],
            ['smp', 'SMP Negeri 11 Bandung', 'Regol'],
            ['smp', 'SMP Negeri 12 Bandung', 'Sukasari'],
            ['smp', 'SMP Negeri 13 Bandung', 'Lengkong'],
            ['smp', 'SMP Negeri 14 Bandung', 'Bandung Wetan'],
            ['smp', 'SMP Negeri 15 Bandung', 'Sukasari'],
            ['smp', 'SMP Negeri 17 Bandung', 'Arcamanik'],
            ['smp', 'SMP Negeri 22 Bandung', 'Cibeunying Kidul'],
            ['smp', 'SMP Negeri 27 Bandung', 'Cibeunying Kaler'],
            ['smp', 'SMP Negeri 28 Bandung', 'Lengkong'],
            ['smp', 'SMP Negeri 30 Bandung', 'Kiaracondong'],
            ['smp', 'SMP Negeri 34 Bandung', 'Buahbatu'],
            ['smp', 'SMP Negeri 44 Bandung', 'Bandung Wetan'],
            ['smp', 'SMP Negeri 45 Bandung', 'Antapani'],
            ['smp', 'SMP Negeri 46 Bandung', 'Ujungberung'],
            ['smp', 'SMP Negeri 48 Bandung', 'Buahbatu'],
            ['smp', 'SMP Negeri 49 Bandung', 'Antapani'],
            ['smp', 'SMP Negeri 50 Bandung', 'Ujungberung'],
            ['smp', 'SMP Negeri 51 Bandung', 'Rancasari'],
            ['smp', 'SMP Negeri 54 Bandung', 'Gedebage'],
            ['smp', 'SMP Salman Al Farisi', 'Coblong'],
            ['smp', 'SMP Darul Hikam', 'Coblong'],
            ['smp', 'SMP Taruna Bakti', 'Bandung Wetan'],
            ['smp', 'SMP Santa Angela', 'Sumur Bandung'],
            ['smp', 'SMPK 1 BPK Penabur Bandung', 'Andir'],
            ['smp', 'SMPK 5 BPK Penabur Bandung', 'Cicendo'],
            ['smp', 'SMP Islam Al-Azhar 36 Bandung', 'Batununggal'],
            ['smp', 'SMP Alfa Centauri', 'Coblong'],
            ['smp', 'SMP Muhammadiyah 8 Antapani', 'Antapani'],
            ['smp', 'SMP Plus Al-Ghifari', 'Arcamanik'],
            ['smp', 'SMP Labschool UPI Bandung', 'Sukasari'],
            ['smp', 'SMP Pribadi Bandung', 'Cibeunying Kaler'],
            ['smp', 'SMP Edu Global Bandung', 'Sumur Bandung'],

            // ================= SMA / SMK (40 Sekolah Riil Bandung) =================
            ['sma', 'SMA Negeri 1 Bandung', 'Coblong'],
            ['sma', 'SMA Negeri 2 Bandung', 'Coblong'],
            ['sma', 'SMA Negeri 3 Bandung', 'Sumur Bandung'],
            ['sma', 'SMA Negeri 4 Bandung', 'Andir'],
            ['sma', 'SMA Negeri 5 Bandung', 'Sumur Bandung'],
            ['sma', 'SMA Negeri 6 Bandung', 'Cicendo'],
            ['sma', 'SMA Negeri 7 Bandung', 'Lengkong'],
            ['sma', 'SMA Negeri 8 Bandung', 'Lengkong'],
            ['sma', 'SMA Negeri 9 Bandung', 'Cicendo'],
            ['sma', 'SMA Negeri 10 Bandung', 'Cibeunying Kidul'],
            ['sma', 'SMA Negeri 11 Bandung', 'Regol'],
            ['sma', 'SMA Negeri 12 Bandung', 'Kiaracondong'],
            ['sma', 'SMA Negeri 14 Bandung', 'Cibeunying Kidul'],
            ['sma', 'SMA Negeri 15 Bandung', 'Sukasari'],
            ['sma', 'SMA Negeri 16 Bandung', 'Kiaracondong'],
            ['sma', 'SMA Negeri 19 Bandung', 'Coblong'],
            ['sma', 'SMA Negeri 20 Bandung', 'Bandung Wetan'],
            ['sma', 'SMA Negeri 21 Bandung', 'Buahbatu'],
            ['sma', 'SMA Negeri 22 Bandung', 'Lengkong'],
            ['sma', 'SMA Negeri 23 Bandung', 'Antapani'],
            ['sma', 'SMA Negeri 24 Bandung', 'Ujungberung'],
            ['sma', 'SMA Negeri 25 Bandung', 'Rancasari'],
            ['sma', 'SMA Negeri 26 Bandung', 'Cibiru'],
            ['sma', 'SMA Negeri 27 Bandung', 'Gedebage'],
            ['sma', 'SMK Negeri 1 Bandung', 'Sumur Bandung'],
            ['sma', 'SMK Negeri 2 Bandung', 'Bandung Wetan'],
            ['sma', 'SMK Negeri 4 Bandung', 'Lengkong'],
            ['sma', 'SMK Negeri 13 Bandung', 'Buahbatu'],
            ['sma', 'SMA Taruna Bakti Bandung', 'Bandung Wetan'],
            ['sma', 'SMAK 1 BPK Penabur Bandung', 'Andir'],
            ['sma', 'SMAK 2 BPK Penabur Bandung', 'Cicendo'],
            ['sma', 'SMAK 3 BPK Penabur Bandung', 'Coblong'],
            ['sma', 'SMA Santa Angela Bandung', 'Sumur Bandung'],
            ['sma', 'SMA Santo Aloysius 1 Bandung', 'Bandung Wetan'],
            ['sma', 'SMA Darul Hikam Bandung', 'Coblong'],
            ['sma', 'SMA Alfa Centauri Bandung', 'Coblong'],
            ['sma', 'SMA Labschool UPI Bandung', 'Sukasari'],
            ['sma', 'SMA Terpadu Krida Nusantara', 'Cibiru'],
            ['sma', 'SMA Pribadi Bandung', 'Cibeunying Kaler'],
            ['sma', 'SMA Plus Al-Ghifari Bandung', 'Arcamanik'],
        ];

        $now = now();
        foreach ($schools as [$level, $name, $district]) {
            ReferenceSchool::firstOrCreate(
                [
                    'education_level' => $level,
                    'normalized_name' => ReferenceSchool::normalizeName($name),
                ],
                [
                    'name' => $name,
                    'city' => 'Kota Bandung',
                    'district' => $district,
                    'is_verified' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }
    }
}
