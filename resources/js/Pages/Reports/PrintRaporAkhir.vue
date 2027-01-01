<template>
  <Head :title="`Rapor Akhir — ${header.nama_kelas_resmi}`" />

  <div class="min-h-screen bg-slate-200 py-6 print:bg-white print:py-0 text-black font-sans">
    <!-- Toolbar Non-Cetak -->
    <div class="no-print max-w-[210mm] mx-auto mb-4 px-4 py-3 bg-white rounded-xl border border-slate-300 shadow-sm flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-center gap-3">
        <a :href="backUrl" class="px-3 py-1.5 rounded-lg border border-slate-300 text-xs font-semibold text-slate-700 hover:bg-slate-100">
          Kembali
        </a>
        <div class="text-xs text-slate-600">
          Siap Cetak Rapor Semester: <strong>{{ reports.length }} Siswa</strong> ({{ header.nama_kelas_resmi }})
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

    <!-- 2 Halaman A4 per Siswa -->
    <template v-for="(rep, rIdx) in reports" :key="rep.student.id_siswa">
      <!-- HALAMAN 1/2: IDENTITAS + NILAI & CAPAIAN KOMPETENSI -->
      <div class="rapor-sheet page-break bg-white mx-auto shadow-lg print:shadow-none px-[12mm] py-[11mm] flex flex-col justify-between relative overflow-hidden">
        <!-- Watermark Logo Sekolah dari Kop -->
        <div class="pointer-events-none select-none absolute inset-0 flex items-center justify-center z-0">
          <img :src="header.school_logo_url" alt="" class="w-[105mm] h-[105mm] object-contain opacity-[0.09] grayscale" />
        </div>

        <div class="relative z-10">
          <!-- Identitas Peserta Didik -->
          <div class="grid grid-cols-12 gap-x-4 text-[10.5px] mb-3 leading-snug">
            <div class="col-span-7 space-y-0.5">
              <div class="flex"><span class="w-36 shrink-0">Nama Peserta Didik</span><span>: <strong class="italic">{{ rep.student.nama_siswa }}</strong></span></div>
              <div class="flex"><span class="w-36 shrink-0">Nomor Induk / NISN</span><span>: {{ rep.student.nis }} / {{ rep.student.nisn }}</span></div>
              <div class="flex"><span class="w-36 shrink-0">Sekolah</span><span>: {{ header.school_sub_name }}</span></div>
              <div class="flex"><span class="w-36 shrink-0">Konsentrasi Keahlian</span><span>: {{ header.konsentrasi_keahlian }}</span></div>
            </div>
            <div class="col-span-5 space-y-0.5">
              <div class="flex"><span class="w-28 shrink-0">Kelas</span><span>: {{ header.nama_kelas_resmi }}</span></div>
              <div class="flex"><span class="w-28 shrink-0">Fase</span><span>: {{ header.fase }}</span></div>
              <div class="flex"><span class="w-28 shrink-0">Semester</span><span>: {{ header.semester_rapor_label }}</span></div>
              <div class="flex"><span class="w-28 shrink-0">Tahun Pelajaran</span><span>: {{ header.academic_year }}</span></div>
            </div>
          </div>

          <!-- Tabel Mata Pelajaran Umum & Kejuruan -->
          <table class="w-full border-collapse border border-black text-[9.5px] leading-snug">
            <thead>
              <tr class="bg-slate-200/80">
                <th class="border border-black px-1.5 py-1.5 text-center w-8">No</th>
                <th class="border border-black px-2 py-1.5 text-center w-44">Mata Pelajaran</th>
                <th class="border border-black px-2 py-1.5 text-center w-16">Nilai Akhir</th>
                <th class="border border-black px-2 py-1.5 text-center">Capaian Kompetensi</th>
              </tr>
            </thead>
            <tbody>
              <!-- Kelompok Umum -->
              <tr v-if="rep.umum_rows.length">
                <td colspan="4" class="border border-black px-2 py-1 font-bold bg-slate-100/70">Umum</td>
              </tr>
              <tr v-for="(row, uIdx) in rep.umum_rows" :key="`umum-${row.id_mapel}`">
                <td class="border border-black px-1.5 py-1 text-center align-top tabular-nums">{{ uIdx + 1 }}</td>
                <td class="border border-black px-2 py-1 align-top">{{ row.nama_mapel }}</td>
                <td class="border border-black px-2 py-1 text-center align-top font-semibold tabular-nums">{{ row.nilai_akhir ?? '-' }}</td>
                <td class="border border-black px-2 py-1 align-top whitespace-pre-line">{{ row.capaian_kompetensi }}</td>
              </tr>

              <!-- Kelompok Kejuruan -->
              <tr v-if="rep.kejuruan_rows.length">
                <td colspan="4" class="border border-black px-2 py-1 font-bold bg-slate-100/70">Kejuruan</td>
              </tr>
              <tr v-for="(row, kIdx) in rep.kejuruan_rows" :key="`kej-${row.id_mapel}`">
                <td class="border border-black px-1.5 py-1 text-center align-top tabular-nums">{{ rep.umum_rows.length + kIdx + 1 }}</td>
                <td class="border border-black px-2 py-1 align-top">
                  <div>{{ row.nama_mapel }}</div>
                  <div v-if="row.is_grouped && row.sub_mapels.length" class="mt-1 space-y-0.5 border-t border-slate-300 pt-1 text-[9px]">
                    <div v-for="sub in row.sub_mapels" :key="sub.nama_resmi" class="pl-1">
                      {{ sub.nama_resmi }}
                    </div>
                  </div>
                </td>
                <td class="border border-black px-2 py-1 text-center align-top font-semibold tabular-nums">
                  <div>{{ row.nilai_akhir ?? '-' }}</div>
                  <div v-if="row.is_grouped && row.sub_mapels.length" class="mt-1 space-y-0.5 border-t border-slate-300 pt-1 text-[9px] font-normal">
                    <div v-for="sub in row.sub_mapels" :key="sub.nama_resmi">
                      {{ sub.nilai ?? '-' }}
                    </div>
                  </div>
                </td>
                <td class="border border-black px-2 py-1 align-top whitespace-pre-line">{{ row.capaian_kompetensi }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Footer Halaman 1/2 -->
        <div class="relative z-10 flex items-center justify-between text-[8.5px] italic text-slate-700 pt-3">
          <span>Page 1/2</span>
          <span>Raport_{{ header.semester }}_{{ rep.student.nama_siswa }}_{{ header.nama_kelas_resmi }}</span>
        </div>
      </div>

      <!-- HALAMAN 2/2: EKSTRAKURIKULER, KETIDAKHADIRAN, PRESTASI & PENGESAHAN -->
      <div
        class="rapor-sheet bg-white mx-auto shadow-lg print:shadow-none px-[12mm] py-[11mm] flex flex-col justify-between relative overflow-hidden"
        :class="{ 'page-break': rIdx < reports.length - 1 }"
      >
        <!-- Watermark Logo Sekolah dari Kop -->
        <div class="pointer-events-none select-none absolute inset-0 flex items-center justify-center z-0">
          <img :src="header.school_logo_url" alt="" class="w-[105mm] h-[105mm] object-contain opacity-[0.09] grayscale" />
        </div>

        <div class="relative z-10 space-y-5">
          <!-- Ekstrakurikuler -->
          <table class="w-full border-collapse border border-black text-[10px]">
            <thead>
              <tr class="bg-slate-200/80">
                <th class="border border-black px-2 py-1.5 text-center w-10">No</th>
                <th class="border border-black px-3 py-1.5 text-center w-56">Kegiatan Ekstrakurikuler</th>
                <th class="border border-black px-3 py-1.5 text-center">Keterangan</th>
              </tr>
            </thead>
            <tbody>
              <template v-if="rep.ekstrakurikuler.length > 0">
                <tr v-for="(eks, eIdx) in rep.ekstrakurikuler" :key="eIdx">
                  <td class="border border-black px-2 py-1.5 text-center tabular-nums">{{ eIdx + 1 }}</td>
                  <td class="border border-black px-3 py-1.5">{{ eks.nama }}</td>
                  <td class="border border-black px-3 py-1.5">{{ eks.keterangan }}</td>
                </tr>
              </template>
              <tr v-else>
                <td class="border border-black px-2 py-1.5 text-center">1</td>
                <td class="border border-black px-3 py-1.5 text-center">-</td>
                <td class="border border-black px-3 py-1.5">-</td>
              </tr>
            </tbody>
          </table>

          <!-- Ketidakhadiran -->
          <table class="w-72 border-collapse border border-black text-[10px] tabular-nums">
            <thead>
              <tr class="bg-slate-200/80">
                <th colspan="3" class="border border-black px-3 py-1 text-left font-bold">Ketidakhadiran</th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td class="border border-black px-3 py-1 w-40">Sakit</td>
                <td class="border border-black px-2 py-1 text-center w-16">{{ rep.ketidakhadiran.sakit }}</td>
                <td class="border border-black px-2 py-1 w-16">hari</td>
              </tr>
              <tr>
                <td class="border border-black px-3 py-1">Izin</td>
                <td class="border border-black px-2 py-1 text-center">{{ rep.ketidakhadiran.izin }}</td>
                <td class="border border-black px-2 py-1">hari</td>
              </tr>
              <tr>
                <td class="border border-black px-3 py-1">Tanpa Keterangan</td>
                <td class="border border-black px-2 py-1 text-center">{{ rep.ketidakhadiran.alpa }}</td>
                <td class="border border-black px-2 py-1">hari</td>
              </tr>
            </tbody>
          </table>

          <!-- Prestasi / Peringkat -->
          <table class="w-72 border-collapse border border-black text-[10px]">
            <thead>
              <tr class="bg-slate-200/80">
                <th class="border border-black px-3 py-1 text-left font-bold">Prestasi</th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td class="border border-black px-3 py-3 min-h-[54px] space-y-1">
                  <div v-for="(line, pIdx) in rep.prestasi_lines" :key="pIdx">{{ line }}</div>
                  <div v-if="!rep.prestasi_lines.length">-</div>
                </td>
              </tr>
            </tbody>
          </table>

          <!-- Area Tanda Tangan Basah & Stempel Fisik -->
          <div class="pt-6 space-y-8 text-[10.5px]">
            <div class="grid grid-cols-2">
              <div class="pl-4">
                <div>Orang Tua / Wali,</div>
                <div class="h-16"></div>
                <div class="w-40 border-b border-black"></div>
              </div>
              <div class="pl-12">
                <div>{{ header.city }}, {{ header.issue_date_formatted }}</div>
                <div>Wali Kelas,</div>
                <div class="h-16"></div>
                <div class="w-48 border-b border-black pb-0.5 font-semibold">{{ header.wali_kelas_name }}</div>
              </div>
            </div>

            <div class="text-center pt-2">
              <div>Mengetahui,</div>
              <div>Kepala Sekolah</div>
              <div class="h-16"></div>
              <div class="inline-block border-b border-black px-4 pb-0.5 font-bold uppercase">
                {{ header.principal_name }}
              </div>
              <div v-if="header.principal_nip" class="text-[9.5px] mt-0.5">NIP. {{ header.principal_nip }}</div>
            </div>
          </div>
        </div>

        <!-- Footer Halaman 2/2 -->
        <div class="relative z-10 flex items-center justify-between text-[8.5px] italic text-slate-700 pt-3">
          <span>Page 2/2</span>
          <span>Raport_{{ header.semester }}_{{ rep.student.nama_siswa }}_{{ header.nama_kelas_resmi }}</span>
        </div>
      </div>
    </template>
  </div>
</template>

<script setup>
import { Head } from '@inertiajs/vue3';

defineProps({
  header: Object,
  reports: { type: Array, default: () => [] },
  backUrl: { type: String, default: '/walikelas/rapor-kelengkapan?periode=SAS' },
});

const triggerPrint = () => window.print();
</script>

<style scoped>
.rapor-sheet {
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
    margin: 8mm;
  }
  .no-print {
    display: none !important;
  }
  .rapor-sheet {
    width: 100%;
    min-height: 280mm;
    margin: 0 !important;
    padding: 4mm 6mm !important;
  }
  .page-break {
    margin-bottom: 0;
  }
}
</style>
