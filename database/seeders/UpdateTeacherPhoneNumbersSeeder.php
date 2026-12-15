<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class UpdateTeacherPhoneNumbersSeeder extends Seeder
{
    public function run(): void
    {
        $mapping = [
            'AGUNG AINUL HAKIM' => '089522168981',
            'AHMAD HUSEN NASUTION' => '087837640300',
            'ASTRI WULANDARI' => '081295733834',
            'AZMIRAL AZIS' => '089694765631',
            'CATUR WULANDARI' => '085711654857',
            'CHRISTIN SIREGAR' => '081210057949',
            'DEDE HIDAYATULLAH' => '082114833360',
            'DELA AMELIA PUTRI' => '085931271926',
            'DERA ISMAWATI' => '081398683349',
            'ENDANG KURNIAWAN' => '081297467160',
            'EUIS SUPRIHATIN' => '087784994748',
            'FAUZI' => '085810062553',
            'FITRI MULYANI' => '081281188750',
            'IDAYATUL MUSTAFIDAH' => '087779288059',
            'KOKO' => '085338375845',
            'KUAT SUPARTO' => '085647028506',
            'LUTHFI AHMAD NAZHIF' => '089615298657',
            'MUHAMMAD ANDIKA PRAWIRA' => '089506298652',
            'MUHAMMAD ALBAR SAPIN' => '085780457919',
            'MUHAMMAD SYAFE' => '081313527774',
            'MUHAMMAD SYACHTIKO' => '085771674492',
            'OKTARI QOMIMIS SYATUN' => '0895392791584',
            'RISKA AMELIA' => '081511177827',
            'SAMSUL HUDA' => '08128067454',
            'SISTER NINDA PUTRI' => '0895334297595',
            'SRI TITA MULYATI' => '085219685868',
            'SUHARNO' => '081316523015',
            'SUTRISNO' => '08981274514',
            'TAMAN SASTRA DIKARNA' => '081384395825',
            'TIARA SHANTI HARTONO' => '081959123201',
            'WIDA HARTANI' => '081210174447',
            'WIDJAYANTI' => '085880209972',
            'WIDONI SANTOSO' => '087889255259',
            'WISNU NARA UTAMA' => '08158133530',
            'WIWIK UMAYAH' => '081328189180',
            'YULISTIO HARDIYANTO' => '085813093766',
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
