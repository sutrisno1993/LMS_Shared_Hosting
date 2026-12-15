<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class JakartaUpdateTeacherPhoneNumbersSeeder extends Seeder
{
    public function run(): void
    {
        $mapping = [
            'APIAN CANDRA ADITYA' => '087775708284',
            'APRILIA DWI KARINA' => '085774611196',
            'AYU DESTIANI NURCAHYA' => '0895404741444',
            'DERA ISMAWATI' => '081398683349',
            'DEWI PERIYANTI' => '087780671441',
            'EKA HERLINAH' => '081513275208',
            'FAUZI' => '085810062553',
            'KHOIRIYAH' => '085814388475',
            'KUWAT SUPARTO' => '085647028506',
            'KUAT SUPARTO' => '085647028506',
            'LIS WIDIA' => '081282233320',
            'MUHAMMAD ANDIKA PRAWIRA' => '089506298652',
            'M. ANDIKA PRAWIRA' => '089506298652',
            'M. IMRON ROSADI' => '082110020075',
            'M. IMRON ROSYADI' => '082110020075',
            'MUHAMMAD SYACHTIKO' => '085771674492',
            'NAAFI WULANDARI' => '081297004515',
            'NURANNISA' => '085841424408',
            'NUR ANNISA' => '085841424408',
            'RIZKI YUNIJAR' => '085771212228',
            'SHERLI IKA SUSANTI' => '085772429400',
            'SOFIANA NASYWA' => '085891150949',
            'SOFIANA NAZWA' => '085891150949',
            'SRI TITA MULYATI' => '085219685868',
            'SUTIYARTI' => '081383408402',
            'TINANDAR HERMAWAN' => '085155154473',
            'UMIDA SHOLIKATIN' => '085282832363',
            'WIDJAJANTI' => '085880209972',
            'WIDJAYANTI' => '085880209972',
            'WIDONI SANTOSO' => '087889255259',
            'WISNU NARA UTAMA' => '08158133530',
            'SUHARNO' => '081316523015',
            'TAMAN SASTRA' => '081384395825',
            'SAMSUL HUDA' => '08128067454',
            'SUTRISNO' => '085725424166',
        ];

        $teachers = DB::table('teachers')->get(['id_guru', 'nama_guru']);
        foreach ($teachers as $t) {
            $upper = mb_strtoupper(trim((string) $t->nama_guru));
            foreach ($mapping as $prefix => $phone) {
                if (str_starts_with($upper, $prefix)) {
                    DB::table('teachers')
                        ->where('id_guru', $t->id_guru)
                        ->update(['no_wa' => $phone, 'updated_at' => now()]);
                    break;
                }
            }
        }
    }
}
