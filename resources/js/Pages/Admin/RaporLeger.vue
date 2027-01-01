<template>
  <Head title="Ekspor Rapor & Leger Nilai" />

  <AppLayout
    title="Ekspor Rapor & Download Leger Nilai Akhir"
    :subtitle="`Tahun Ajaran ${academicYear} • Semester ${semester}`"
  >
    <template #topbar-actions>
      <div class="flex flex-wrap items-center gap-2">
        <a
          v-if="filterKelas"
          :href="`/admin/rapor/kelengkapan?id_kelas=${filterKelas}&periode=${filterTipe}`"
          class="px-3.5 py-2 rounded-xl border border-slate-300 bg-[#ffffff] hover:bg-slate-100 text-slate-800 text-xs font-bold"
        >
          Edit Kelengkapan &amp; Capaian
        </a>
        <a
          v-if="filterKelas"
          :href="`/admin/rapor/cetak-khs?id_kelas=${filterKelas}`"
          target="_blank"
          class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold"
        >
          Cetak KHS (STS) 1 Kelas
        </a>
        <a
          v-if="filterKelas"
          :href="`/admin/rapor/cetak-akhir?id_kelas=${filterKelas}`"
          target="_blank"
          class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-white text-xs font-bold"
        >
          Cetak Rapor Akhir 1 Kelas
        </a>
        <button
          type="button"
          @click="exportLegerExcel"
          :disabled="!legerRows || legerRows.length === 0"
          class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-black shadow-lg shadow-emerald-600/20 disabled:opacity-40"
        >
          Download Leger {{ tipe }} (Excel)
        </button>
      </div>
    </template>

    <div class="space-y-5">
      <!-- Filter Bar -->
      <div class="rounded-2xl border border-slate-200 p-4 flex flex-wrap items-center justify-between gap-4" style="background: var(--card)">
        <div class="flex flex-wrap items-center gap-3">
          <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Pilih Kelas</label>
            <select
              v-model="filterKelas"
              @change="applyFilter"
              class="bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2 text-xs font-bold text-slate-900 outline-none focus:border-indigo-500"
            >
              <option v-for="c in classes" :key="c.id_kelas" :value="c.id_kelas">{{ c.nama_kelas }}</option>
            </select>
          </div>

          <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Periode Nilai Akhir</label>
            <div class="inline-flex rounded-xl bg-slate-100 border border-slate-200 p-1 gap-1">
              <button
                type="button"
                @click="switchTipe('STS')"
                class="px-3.5 py-1.5 rounded-lg text-xs font-black transition-all"
                :class="filterTipe === 'STS' ? 'bg-indigo-600 text-white shadow' : 'text-slate-600 hover:text-slate-900'"
              >
                STS (Tengah Semester)
              </button>
              <button
                type="button"
                @click="switchTipe('SAS')"
                class="px-3.5 py-1.5 rounded-lg text-xs font-black transition-all"
                :class="filterTipe === 'SAS' ? 'bg-indigo-600 text-white shadow' : 'text-slate-600 hover:text-slate-900'"
              >
                SAS (Akhir Semester / Rapor)
              </button>
            </div>
          </div>
        </div>

        <div class="text-xs text-slate-600">
          Kolom mata pelajaran otomatis menggunakan <strong>Nama Resmi Rapor</strong> (jika diisi di Master Mapel).
        </div>
      </div>

      <!-- Tabel Leger -->
      <div class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
        <div class="overflow-x-auto">
          <table class="w-full text-left border-collapse">
            <thead>
              <tr class="border-b border-slate-200 bg-slate-100">
                <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase text-center w-10">No</th>
                <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase">NIS</th>
                <th class="sticky left-0 z-20 bg-slate-100 px-4 py-3 text-[10px] font-bold text-slate-600 uppercase min-w-[180px] border-r border-slate-200">Nama Siswa</th>
                <th
                  v-for="sub in legerSubjects"
                  :key="sub.id_mapel"
                  class="px-3 py-3 text-[10px] font-bold text-slate-700 uppercase text-center min-w-[110px]"
                  :title="sub.is_grouped_produktif ? `Gabungan: ${(sub.sub_mapel_names || []).join(', ')}` : (sub.nama_resmi !== sub.nama_singkat ? `Singkatan: ${sub.nama_singkat}` : sub.nama_resmi)"
                >
                  <div>{{ sub.nama_resmi }}</div>
                  <div v-if="sub.is_grouped_produktif" class="text-[9px] font-bold text-emerald-600">
                    🔗 {{ sub.total_sub_mapel }} Sub-Mapel
                  </div>
                  <div v-else-if="sub.nama_resmi !== sub.nama_singkat" class="text-[9px] font-normal text-indigo-500">({{ sub.nama_singkat }})</div>
                </th>
                <th class="px-4 py-3 text-[10px] font-bold text-slate-700 uppercase text-center bg-slate-200/60">Jumlah</th>
                <th class="px-4 py-3 text-[10px] font-bold text-slate-700 uppercase text-center bg-slate-200/60">Rata-Rata</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="!legerRows || legerRows.length === 0">
                <td :colspan="5 + (legerSubjects?.length || 0)" class="px-5 py-12 text-center text-xs text-slate-500">
                  Belum ada siswa atau mata pelajaran pada kelas ini.
                </td>
              </tr>
              <tr v-for="(row, idx) in legerRows" :key="row.id_siswa" class="border-b border-slate-200 hover:bg-slate-100/50">
                <td class="px-4 py-3 text-xs font-mono text-slate-500 text-center">{{ idx + 1 }}</td>
                <td class="px-4 py-3 text-xs font-mono text-slate-600">{{ row.nis }}</td>
                <td class="sticky left-0 z-10 px-4 py-3 text-xs font-bold text-slate-900 border-r border-slate-200" style="background: var(--card)">{{ row.nama_siswa }}</td>
                <td
                  v-for="sub in legerSubjects"
                  :key="`${row.id_siswa}-${sub.id_mapel}`"
                  class="px-3 py-3 text-xs font-mono font-bold text-center"
                  :class="row.nilai_map[sub.id_mapel] === null ? 'text-slate-400' : (row.nilai_map[sub.id_mapel] < sub.kkm ? 'text-rose-500' : 'text-emerald-600')"
                >
                  <div>{{ row.nilai_map[sub.id_mapel] ?? '-' }}</div>
                  <div
                    v-if="sub.is_grouped_produktif && row.kelengkapan_map?.[sub.id_mapel] && row.kelengkapan_map[sub.id_mapel].filled < row.kelengkapan_map[sub.id_mapel].total"
                    class="text-[9px] font-sans font-semibold text-amber-600"
                    :title="`Baru ${row.kelengkapan_map[sub.id_mapel].filled} dari ${row.kelengkapan_map[sub.id_mapel].total} sub-mapel yang terisi`"
                  >
                    ({{ row.kelengkapan_map[sub.id_mapel].filled }}/{{ row.kelengkapan_map[sub.id_mapel].total }})
                  </div>
                </td>
                <td class="px-4 py-3 text-xs font-mono font-black text-center text-slate-900 bg-slate-100/60">{{ row.jumlah }}</td>
                <td class="px-4 py-3 text-xs font-mono font-black text-center text-indigo-600 bg-slate-100/60">{{ row.rata_rata ?? '-' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import * as XLSX from 'xlsx';

const props = defineProps({
  classes: Array,
  selectedKelasId: Number,
  tipe: String,
  academicYear: String,
  semester: String,
  legerSubjects: Array,
  legerRows: Array,
});

const filterKelas = ref(props.selectedKelasId || '');
const filterTipe = ref(props.tipe || 'SAS');

const applyFilter = () => {
  router.get('/admin/rapor', {
    id_kelas: filterKelas.value || undefined,
    tipe: filterTipe.value,
  }, { preserveState: false });
};

const switchTipe = (t) => {
  filterTipe.value = t;
  applyFilter();
};

const exportLegerExcel = () => {
  const kelasObj = (props.classes || []).find((c) => Number(c.id_kelas) === Number(filterKelas.value));
  const kelasNama = kelasObj?.nama_kelas || 'Kelas';

  const sheetData = (props.legerRows || []).map((row, idx) => {
    const obj = {
      No: idx + 1,
      NIS: row.nis,
      'Nama Siswa': row.nama_siswa,
      Kelas: kelasNama,
    };
    (props.legerSubjects || []).forEach((sub) => {
      obj[sub.nama_resmi] = row.nilai_map[sub.id_mapel] ?? '';
    });
    obj['Jumlah Nilai'] = row.jumlah;
    obj['Rata-Rata'] = row.rata_rata ?? '';
    return obj;
  });

  const wb = XLSX.utils.book_new();
  const ws = XLSX.utils.json_to_sheet(sheetData);
  XLSX.utils.book_append_sheet(wb, ws, `Leger_${filterTipe.value}`);
  XLSX.writeFile(wb, `Leger_${filterTipe.value}_${kelasNama.replace(/\s+/g, '_')}.xlsx`);
};
</script>
