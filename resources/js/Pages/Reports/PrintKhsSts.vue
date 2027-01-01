<template>
  <Head :title="`KHS STS — ${header.nama_kelas_resmi}`" />

  <div class="min-h-screen bg-slate-200 py-6 print:bg-white print:py-0 text-black font-serif">
    <!-- Toolbar Non-Cetak -->
    <div class="no-print max-w-[210mm] mx-auto mb-4 px-4 py-3 bg-white rounded-xl border border-slate-300 shadow-sm flex flex-wrap items-center justify-between gap-3 font-sans">
      <div class="flex items-center gap-3">
        <a :href="backUrl" class="px-3 py-1.5 rounded-lg border border-slate-300 text-xs font-semibold text-slate-700 hover:bg-slate-100">
          Kembali
        </a>
        <div class="text-xs text-slate-600">
          Siap Cetak KHS STS: <strong>{{ reports.length }} Siswa</strong> ({{ header.nama_kelas_resmi }})
        </div>
      </div>
      <button
        type="button"
        @click="triggerPrint"
        class="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold cursor-pointer"
      >
        Cetak / Simpan PDF (A4)
      </button>
    </div>

    <!-- Lembar A4 per Siswa -->
    <div
      v-for="(rep, rIdx) in reports"
      :key="rep.student.id_siswa"
      class="khs-sheet bg-white mx-auto shadow-lg print:shadow-none px-[12mm] py-[10mm]"
      :class="{ 'page-break': rIdx < reports.length - 1 }"
    >
      <!-- Kop Resmi 2 Logo -->
      <div class="flex items-center justify-between gap-3 pb-2 border-b-[3px] border-double border-black">
        <img :src="header.left_logo_url" alt="Logo Kiri" class="w-16 h-16 object-contain shrink-0" />
        <div class="text-center flex-1 leading-tight">
          <div class="text-[13px] font-bold uppercase tracking-wide">{{ header.school_official_name }}</div>
          <div class="text-[12px] font-bold uppercase">{{ header.school_sub_name }}</div>
          <div class="text-[11px] font-bold uppercase">BIDANG KEAHLIAN : {{ header.bidang_keahlian }}</div>
          <div class="text-[9.5px] mt-0.5">{{ header.school_address }}. No. Telp {{ header.school_phone }}</div>
        </div>
        <img :src="header.school_logo_url" alt="Logo Sekolah" class="w-16 h-16 object-contain shrink-0" />
      </div>

      <!-- Judul -->
      <div class="text-center my-2.5 leading-snug">
        <div class="text-[12px] font-bold uppercase tracking-wide">KARTU HASIL STUDI</div>
        <div class="text-[12px] font-bold uppercase">SUMATIF TENGAH SEMESTER {{ header.semester }}</div>
      </div>

      <!-- Identitas Siswa -->
      <div class="grid grid-cols-12 gap-x-4 text-[10.5px] mb-2.5 leading-snug">
        <div class="col-span-7 space-y-0.5">
          <div class="flex"><span class="w-36 shrink-0">Nama Siswa</span><span class="font-bold italic">: {{ rep.student.nama_siswa }}</span></div>
          <div class="flex"><span class="w-36 shrink-0">NIS / NISN</span><span>: {{ rep.student.nis }} / {{ rep.student.nisn }}</span></div>
          <div class="flex"><span class="w-36 shrink-0">Program Keahlian</span><span>: {{ header.program_keahlian }}</span></div>
          <div class="flex"><span class="w-36 shrink-0">Konsentrasi Keahlian</span><span>: {{ header.konsentrasi_keahlian }}</span></div>
        </div>
        <div class="col-span-5 space-y-0.5">
          <div class="flex"><span class="w-28 shrink-0">Tahun Pelajaran</span><span>: {{ header.academic_year }}</span></div>
          <div class="flex"><span class="w-28 shrink-0">Kelas</span><span>: {{ header.nama_kelas_resmi }}</span></div>
          <div class="flex"><span class="w-28 shrink-0">Semester</span><span>: {{ header.semester_khs_label }}</span></div>
        </div>
      </div>

      <!-- Tabel Nilai KHS -->
      <table class="w-full border-collapse border border-black text-[10px] mb-2.5">
        <thead>
          <tr class="bg-slate-100">
            <th rowspan="2" class="border border-black px-1.5 py-1 text-center w-8">No</th>
            <th rowspan="2" class="border border-black px-2 py-1 text-center">MATA PELAJARAN</th>
            <th rowspan="2" class="border border-black px-2 py-1 text-center w-12">KKM</th>
            <th colspan="3" class="border border-black px-2 py-1 text-center">Nilai Hasil Belajar</th>
          </tr>
          <tr class="bg-slate-100">
            <th class="border border-black px-1.5 py-0.5 text-center w-14">Angka</th>
            <th class="border border-black px-2 py-0.5 text-center w-44">Huruf</th>
            <th class="border border-black px-2 py-0.5 text-center w-20">Predikat</th>
          </tr>
        </thead>
        <tbody>
          <template v-for="grp in rep.groups" :key="grp.roman">
            <tr v-if="grp.rows.length > 0">
              <td class="border border-black px-1.5 py-1 text-center font-bold">{{ grp.roman }}</td>
              <td colspan="5" class="border border-black px-2 py-1 font-bold">{{ grp.title }}</td>
            </tr>
            <tr v-for="(row, rNum) in grp.rows" :key="row.id_mapel">
              <td class="border border-black px-1.5 py-0.5 text-center tabular-nums">{{ rNum + 1 }}</td>
              <td class="border border-black px-2 py-0.5">{{ row.nama_mapel }}</td>
              <td class="border border-black px-1.5 py-0.5 text-center tabular-nums">{{ row.kkm }}</td>
              <td class="border border-black px-1.5 py-0.5 text-center font-semibold tabular-nums">{{ row.nilai ?? '-' }}</td>
              <td class="border border-black px-2 py-0.5 text-center italic">{{ row.terbilang }}</td>
              <td class="border border-black px-2 py-0.5 text-center italic">{{ row.predikat }}</td>
            </tr>
          </template>
        </tbody>
      </table>

      <!-- Catatan, Kepribadian, Pernyataan Peringkat, & Kehadiran -->
      <div class="grid grid-cols-12 gap-2.5 text-[10px] mb-3">
        <div class="col-span-6 space-y-2">
          <div>
            <div class="font-semibold mb-0.5">Catatan Untuk Perhatian Orang Tua / Wali</div>
            <div class="border border-black px-2.5 py-2 min-h-[44px] flex items-center justify-center text-center italic">
              {{ rep.catatan_walas || 'Tingkatkan konsistensi belajar dan kedisiplinan kehadiran.' }}
            </div>
          </div>
          <div>
            <div class="font-semibold mb-0.5">Pernyataan</div>
            <div class="border border-black px-3 py-1.5">
              Peringkat ke - <strong class="ml-6 tabular-nums">{{ rep.peringkat ?? '-' }}</strong>
              <span class="text-[9px] text-slate-600 ml-2">(dari {{ rep.total_siswa }} siswa)</span>
            </div>
          </div>
        </div>

        <div class="col-span-6 space-y-2">
          <div>
            <div class="font-semibold mb-0.5">Komponen Kepribadian</div>
            <table class="w-full border-collapse border border-black">
              <thead>
                <tr>
                  <th class="border border-black px-1.5 py-0.5 text-center w-8">No</th>
                  <th class="border border-black px-2 py-0.5 text-center">Kepribadian</th>
                  <th class="border border-black px-2 py-0.5 text-center w-20">Penilaian</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td class="border border-black px-1.5 py-0.5 text-center">1</td>
                  <td class="border border-black px-2 py-0.5">Kelakuan</td>
                  <td class="border border-black px-2 py-0.5 text-center font-semibold">{{ rep.kepribadian.kelakuan }}</td>
                </tr>
                <tr>
                  <td class="border border-black px-1.5 py-0.5 text-center">2</td>
                  <td class="border border-black px-2 py-0.5">Kerajinan</td>
                  <td class="border border-black px-2 py-0.5 text-center font-semibold">{{ rep.kepribadian.kerajinan }}</td>
                </tr>
                <tr>
                  <td class="border border-black px-1.5 py-0.5 text-center">3</td>
                  <td class="border border-black px-2 py-0.5">Kerapihan</td>
                  <td class="border border-black px-2 py-0.5 text-center font-semibold">{{ rep.kepribadian.kerapihan }}</td>
                </tr>
              </tbody>
            </table>
          </div>

          <div>
            <div class="font-semibold mb-0.5">Kehadiran</div>
            <table class="w-full border-collapse border border-black tabular-nums">
              <tbody>
                <tr>
                  <td class="border border-black px-1.5 py-0.5 w-6 text-center">1</td>
                  <td class="border border-black px-2 py-0.5">Sakit</td>
                  <td class="border border-black px-2 py-0.5 text-center w-12">{{ rep.kehadiran.sakit }}</td>
                  <td class="border border-black px-2 py-0.5 w-14">Hari</td>
                </tr>
                <tr>
                  <td class="border border-black px-1.5 py-0.5 text-center">2</td>
                  <td class="border border-black px-2 py-0.5">Izin</td>
                  <td class="border border-black px-2 py-0.5 text-center">{{ rep.kehadiran.izin }}</td>
                  <td class="border border-black px-2 py-0.5">Hari</td>
                </tr>
                <tr>
                  <td class="border border-black px-1.5 py-0.5 text-center">3</td>
                  <td class="border border-black px-2 py-0.5">Alpha</td>
                  <td class="border border-black px-2 py-0.5 text-center">{{ rep.kehadiran.alpa }}</td>
                  <td class="border border-black px-2 py-0.5">Hari</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- Area Tanda Tangan Basah & Stempel Fisik -->
      <div class="grid grid-cols-2 text-[10.5px] mt-4">
        <div class="pl-4">
          <div>Orang Tua / Wali</div>
          <div class="h-14"></div>
          <div class="w-40 border-b border-black"></div>
        </div>
        <div class="text-right pr-4">
          <div>{{ header.city }}, {{ header.issue_date_formatted }}</div>
          <div>Wali Kelas</div>
          <div class="h-14"></div>
          <div class="font-semibold underline">{{ header.wali_kelas_name }}</div>
        </div>
      </div>

      <div class="text-center text-[10.5px] mt-2">
        <div>Mengetahui,</div>
        <div>Kepala {{ header.school_sub_name }}</div>
        <div class="h-14"></div>
        <div class="font-bold underline uppercase">{{ header.principal_name }}</div>
        <div v-if="header.principal_nip" class="text-[9.5px]">NIP. {{ header.principal_nip }}</div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { Head } from '@inertiajs/vue3';

defineProps({
  header: Object,
  reports: { type: Array, default: () => [] },
  backUrl: { type: String, default: '/walikelas/rapor-kelengkapan' },
});

const triggerPrint = () => window.print();
</script>

<style scoped>
.khs-sheet {
  width: 210mm;
  min-height: 297mm;
  box-sizing: border-box;
}

.page-break {
  page-break-after: always;
  break-after: page;
  margin-bottom: 16px;
}

@media print {
  @page {
    size: A4 portrait;
    margin: 6mm;
  }
  .no-print {
    display: none !important;
  }
  .khs-sheet {
    width: 100%;
    min-height: auto;
    margin: 0 !important;
    padding: 4mm 6mm !important;
  }
  .page-break {
    margin-bottom: 0;
  }
}
</style>
