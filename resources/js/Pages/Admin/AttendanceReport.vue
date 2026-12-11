<template>
  <Head title="Laporan Kehadiran Siswa" />

  <AppLayout
    title="Laporan Kehadiran Siswa (Per Hari & Per Sesi)"
    subtitle="Rekap kehadiran harian (Sekretaris/Walas/Piket), kehadiran per sesi pelajaran, serta deteksi indikasi bolos sesi"
  >
    <template #topbar-actions>
      <button
        type="button"
        @click="exportExcel"
        class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow-lg shadow-emerald-600/20"
      >
        📥 Export Excel
      </button>
    </template>

    <!-- FILTER BAR & TABS -->
    <div class="rounded-2xl border border-slate-200 p-4 mb-6 flex flex-wrap items-center justify-between gap-4" style="background: var(--card)">
      <div class="flex flex-wrap bg-[#f8fafc] border border-slate-200 rounded-xl p-1 gap-1">
        <button
          type="button"
          @click="activeTab = 'HARIAN'"
          class="px-3.5 py-2 rounded-lg text-xs font-black transition-all"
          :class="activeTab === 'HARIAN' ? 'bg-indigo-600 text-white shadow' : 'text-slate-600 hover:text-slate-900'"
        >
          📅 1. Kehadiran Per Hari
        </button>
        <button
          type="button"
          @click="activeTab = 'SESI'"
          class="px-3.5 py-2 rounded-lg text-xs font-black transition-all"
          :class="activeTab === 'SESI' ? 'bg-indigo-600 text-white shadow' : 'text-slate-600 hover:text-slate-900'"
        >
          📚 2. Kehadiran Per Sesi Pelajaran
        </button>
        <button
          type="button"
          @click="activeTab = 'ANOMALI'"
          class="px-3.5 py-2 rounded-lg text-xs font-black transition-all flex items-center gap-1.5"
          :class="activeTab === 'ANOMALI' ? 'bg-rose-600 text-white shadow' : 'text-slate-600 hover:text-slate-900'"
        >
          <span>🚨 Notifikasi Bolos Sesi</span>
          <span v-if="summary?.unresolvedAnomalies > 0" class="px-1.5 py-0.5 rounded-full bg-rose-500 text-white text-[10px]">
            {{ summary.unresolvedAnomalies }}
          </span>
        </button>
      </div>

      <div class="flex flex-wrap items-center gap-2.5">
        <select
          v-model="filterKelas"
          @change="applyFilter"
          class="bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-900 outline-none focus:border-indigo-500"
        >
          <option value="">Semua Kelas</option>
          <option v-for="cls in classes" :key="cls.id_kelas" :value="cls.id_kelas">{{ cls.nama_kelas }}</option>
        </select>

        <select
          v-model="filterBulan"
          @change="applyFilter"
          class="bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-900 outline-none focus:border-indigo-500"
        >
          <option v-for="(m, i) in monthNames" :key="i+1" :value="i+1">{{ m }}</option>
        </select>

        <input
          v-model.number="filterTahun"
          @change="applyFilter"
          type="number"
          min="2024"
          max="2035"
          class="w-20 bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs font-mono font-bold text-slate-900 outline-none focus:border-indigo-500"
        />

        <input
          v-model="search"
          type="text"
          placeholder="🔍 Cari siswa..."
          class="bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2 text-xs text-slate-900 placeholder-slate-500 outline-none focus:border-indigo-500 w-48"
        />
      </div>
    </div>

    <!-- BANNER RINGKAS ANOMALI BOLOS SESI JIKA ADA YANG BELUM DISELESAIKAN -->
    <div
      v-if="summary?.unresolvedAnomalies > 0 && activeTab !== 'ANOMALI'"
      class="mb-6 rounded-2xl border border-rose-500/40 bg-rose-500/10 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
    >
      <div class="text-xs text-rose-100">
        <strong>🚨 {{ summary.unresolvedAnomalies }} Notifikasi Indikasi Bolos Sesi Belum Diperiksa</strong> — terdapat siswa yang tercatat <strong>HADIR</strong> pagi / sesi awal namun <strong>ALFA</strong> pada sesi pelajaran berikutnya.
      </div>
      <button
        type="button"
        @click="activeTab = 'ANOMALI'"
        class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold whitespace-nowrap"
      >
        Lihat Detail Notifikasi →
      </button>
    </div>

    <!-- ===================================================================== -->
    <!-- TAB 1: KEHADIRAN PER HARI (1 HARI = 1 STATUS, ACUAN RAPOR & BK)       -->
    <!-- ===================================================================== -->
    <div v-if="activeTab === 'HARIAN'" class="space-y-6">
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="rounded-2xl border border-rose-500/30 bg-rose-500/10 p-4">
          <div class="text-[11px] font-bold text-rose-300 uppercase">Status Kritis (Alfa ≥ 5 Hari)</div>
          <div class="text-3xl font-black text-slate-900 mt-1">{{ summary?.totalKritis || 0 }} <span class="text-xs font-normal text-rose-200">siswa belum ditindak</span></div>
        </div>
        <div class="rounded-2xl border border-amber-500/30 bg-amber-500/10 p-4">
          <div class="text-[11px] font-bold text-amber-300 uppercase">Notifikasi Bolos Sesi</div>
          <div class="text-3xl font-black text-slate-900 mt-1">{{ summary?.unresolvedAnomalies || 0 }} <span class="text-xs font-normal text-amber-200">peringatan aktif</span></div>
        </div>
        <div class="rounded-2xl border border-slate-200 p-4 flex items-center justify-between" style="background: var(--card)">
          <div>
            <div class="text-[11px] font-bold text-slate-600 uppercase">Tampilan Baris</div>
            <div class="text-xs text-slate-700 mt-1">Filter hanya siswa yang punya catatan S / I / A / Telat</div>
          </div>
          <label class="inline-flex items-center gap-2 cursor-pointer">
            <input type="checkbox" v-model="onlyAbsentDaily" class="w-4 h-4 accent-indigo-500 rounded" />
            <span class="text-xs font-bold text-indigo-300">Hanya S/I/A/T</span>
          </label>
        </div>
      </div>

      <div class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
        <div class="overflow-x-auto">
          <table class="w-full text-left">
            <thead>
              <tr class="border-b border-slate-200 bg-black/25">
                <th class="px-5 py-3.5 text-[10px] font-bold text-slate-600 uppercase">Siswa &amp; Kelas</th>
                <th class="px-4 py-3.5 text-[10px] font-bold text-slate-600 uppercase text-center">Hari Hadir</th>
                <th class="px-4 py-3.5 text-[10px] font-bold text-slate-600 uppercase text-center">Terlambat</th>
                <th class="px-4 py-3.5 text-[10px] font-bold text-slate-600 uppercase text-center">Sakit (Hari)</th>
                <th class="px-4 py-3.5 text-[10px] font-bold text-slate-600 uppercase text-center">Izin (Hari)</th>
                <th class="px-4 py-3.5 text-[10px] font-bold text-slate-600 uppercase text-center">Alfa (Hari)</th>
                <th class="px-4 py-3.5 text-[10px] font-bold text-slate-600 uppercase">Status Penanganan</th>
                <th class="px-5 py-3.5 text-[10px] font-bold text-slate-600 uppercase text-right">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="filteredDaily.length === 0">
                <td colspan="8" class="px-5 py-12 text-center text-xs text-slate-500">
                  Tidak ada data kehadiran harian sesuai filter.
                </td>
              </tr>
              <tr
                v-for="row in filteredDaily"
                :key="row.id_siswa"
                class="border-b border-slate-200 hover:bg-white/[0.02] transition-colors"
              >
                <td class="px-5 py-3.5">
                  <div class="text-xs font-bold text-slate-900">{{ row.nama_siswa }}</div>
                  <div class="text-[11px] text-slate-600">NIS: {{ row.nis }} • <span class="text-indigo-300 font-semibold">{{ row.kelas }}</span></div>
                  <div class="text-[10px] text-slate-500">Walas: {{ row.wali_kelas }}</div>
                </td>
                <td class="px-4 py-3.5 text-center font-mono text-xs font-bold text-emerald-400">{{ row.hadir }}</td>
                <td class="px-4 py-3.5 text-center font-mono text-xs font-bold" :class="row.terlambat > 0 ? 'text-amber-400' : 'text-slate-600'">{{ row.terlambat }}</td>
                <td class="px-4 py-3.5 text-center font-mono text-xs font-bold" :class="row.sakit > 0 ? 'text-sky-400' : 'text-slate-600'">{{ row.sakit }}</td>
                <td class="px-4 py-3.5 text-center font-mono text-xs font-bold" :class="row.izin > 0 ? 'text-indigo-400' : 'text-slate-600'">{{ row.izin }}</td>
                <td class="px-4 py-3.5 text-center">
                  <span class="px-2.5 py-1 rounded-lg font-mono text-xs font-black" :class="row.alpa > 0 ? 'bg-rose-500/20 text-rose-400 border border-rose-500/30' : 'text-slate-600'">
                    {{ row.alpa }}
                  </span>
                </td>
                <td class="px-4 py-3.5">
                  <span v-if="row.status_penanganan === 'BELUM_DITINDAK'" class="px-2.5 py-1 rounded-lg bg-rose-500/15 text-rose-400 text-[11px] font-bold">
                    🔴 Belum Ditindak
                  </span>
                  <span v-else-if="row.status_penanganan === 'SUDAH_DITINDAK'" class="px-2.5 py-1 rounded-lg bg-emerald-500/15 text-emerald-400 text-[11px] font-bold">
                    🟢 Sudah Ditindak
                  </span>
                  <span v-else-if="row.status_penanganan === 'PERLU_DIPANTAU'" class="px-2.5 py-1 rounded-lg bg-amber-500/15 text-amber-300 text-[11px] font-bold">
                    🟡 Perlu Dipantau
                  </span>
                  <span v-else class="text-[11px] text-slate-500">Aman</span>
                </td>
                <td class="px-5 py-3.5 text-right">
                  <a
                    v-if="row.status_penanganan === 'BELUM_DITINDAK' && row.no_hp_wali"
                    :href="`https://wa.me/${row.no_hp_wali}?text=Halo Bapak/Ibu ${row.wali_kelas}, mohon menindaklanjuti kehadiran harian siswa ${row.nama_siswa} (${row.kelas}) yang memiliki ${row.alpa} hari Alfa.`"
                    target="_blank"
                    class="inline-flex px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold"
                  >
                    💬 WA Walas
                  </a>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ===================================================================== -->
    <!-- TAB 2: KEHADIRAN PER SESI PEMBELAJARAN (HANYA SESI YANG DIBUKA GURU)  -->
    <!-- ===================================================================== -->
    <div v-else-if="activeTab === 'SESI'" class="space-y-4">
      <div class="p-4 rounded-2xl border border-indigo-500/30 bg-indigo-500/10 text-xs text-indigo-200">
        ℹ️ <strong>Kehadiran Per Sesi Pembelajaran</strong> dihitung hanya dari sesi kelas yang benar-benar dibuka/dimasuki oleh Guru pada periode ini (sesi yang tidak dibuka tidak dihitung sebagai ketidakhadiran siswa).
      </div>

      <div class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
        <div class="overflow-x-auto">
          <table class="w-full text-left">
            <thead>
              <tr class="border-b border-slate-200 bg-black/25">
                <th class="px-5 py-3.5 text-[10px] font-bold text-slate-600 uppercase">Siswa &amp; Kelas</th>
                <th class="px-4 py-3.5 text-[10px] font-bold text-slate-600 uppercase text-center">Total Sesi Kelas</th>
                <th class="px-4 py-3.5 text-[10px] font-bold text-slate-600 uppercase text-center">Hadir Sesi</th>
                <th class="px-4 py-3.5 text-[10px] font-bold text-slate-600 uppercase text-center">Sakit Sesi</th>
                <th class="px-4 py-3.5 text-[10px] font-bold text-slate-600 uppercase text-center">Izin Sesi</th>
                <th class="px-4 py-3.5 text-[10px] font-bold text-slate-600 uppercase text-center">Alfa Sesi</th>
                <th class="px-5 py-3.5 text-[10px] font-bold text-slate-600 uppercase text-center">% Kehadiran Sesi</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="filteredSession.length === 0">
                <td colspan="7" class="px-5 py-12 text-center text-xs text-slate-500">
                  Belum ada data sesi pembelajaran sesuai filter.
                </td>
              </tr>
              <tr
                v-for="row in filteredSession"
                :key="'ses-'+row.id_siswa"
                class="border-b border-slate-200 hover:bg-white/[0.02] transition-colors"
              >
                <td class="px-5 py-3.5">
                  <div class="text-xs font-bold text-slate-900">{{ row.nama_siswa }}</div>
                  <div class="text-[11px] text-slate-600">NIS: {{ row.nis }} • <span class="text-indigo-300 font-semibold">{{ row.kelas }}</span></div>
                </td>
                <td class="px-4 py-3.5 text-center font-mono text-xs text-slate-700">{{ row.total_sesi }}</td>
                <td class="px-4 py-3.5 text-center font-mono text-xs font-bold text-emerald-400">{{ row.hadir_sesi }}</td>
                <td class="px-4 py-3.5 text-center font-mono text-xs font-bold" :class="row.sakit_sesi > 0 ? 'text-sky-400' : 'text-slate-600'">{{ row.sakit_sesi }}</td>
                <td class="px-4 py-3.5 text-center font-mono text-xs font-bold" :class="row.izin_sesi > 0 ? 'text-indigo-400' : 'text-slate-600'">{{ row.izin_sesi }}</td>
                <td class="px-4 py-3.5 text-center">
                  <span class="px-2.5 py-1 rounded-lg font-mono text-xs font-black" :class="row.alpa_sesi > 0 ? 'bg-rose-500/20 text-rose-400' : 'text-slate-600'">
                    {{ row.alpa_sesi }}
                  </span>
                </td>
                <td class="px-5 py-3.5 text-center font-mono text-xs font-black" :class="row.pct_sesi < 85 ? 'text-rose-400' : 'text-emerald-400'">
                  {{ row.pct_sesi }}%
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ===================================================================== -->
    <!-- TAB 3: NOTIFIKASI INDIKASI BOLOS SESI                                 -->
    <!-- ===================================================================== -->
    <div v-else class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
      <div class="px-5 py-4 border-b border-slate-200 bg-rose-500/5">
        <h3 class="font-black text-sm text-slate-900">🚨 Daftar Notifikasi Indikasi Meninggalkan Kelas / Bolos Sesi</h3>
        <p class="text-xs text-slate-600 mt-0.5">
          Tercatat otomatis ketika seorang siswa berstatus <strong>HADIR</strong> pada Absensi Harian atau Sesi awal, namun ditandai <strong>ALFA</strong> oleh guru pada sesi pelajaran berikutnya di hari yang sama.
        </p>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-left">
          <thead>
            <tr class="border-b border-slate-200 bg-black/25">
              <th class="px-5 py-3 text-[10px] font-bold text-slate-600 uppercase">Tanggal</th>
              <th class="px-5 py-3 text-[10px] font-bold text-slate-600 uppercase">Siswa &amp; Kelas</th>
              <th class="px-5 py-3 text-[10px] font-bold text-slate-600 uppercase">Sesi Alfa</th>
              <th class="px-5 py-3 text-[10px] font-bold text-slate-600 uppercase">Keterangan Deteksi</th>
              <th class="px-5 py-3 text-[10px] font-bold text-slate-600 uppercase text-right">Status</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="!anomalies || anomalies.length === 0">
              <td colspan="5" class="px-5 py-12 text-center text-xs text-slate-500">
                Tidak ada notifikasi indikasi bolos sesi pada periode ini.
              </td>
            </tr>
            <tr
              v-for="anom in anomalies"
              :key="anom.id"
              class="border-b border-slate-200 hover:bg-white/[0.02] transition-colors"
            >
              <td class="px-5 py-3.5 text-xs font-mono text-slate-900 whitespace-nowrap">{{ anom.tanggal }}</td>
              <td class="px-5 py-3.5">
                <div class="text-xs font-bold text-slate-900">{{ anom.nama_siswa }}</div>
                <div class="text-[11px] text-slate-600">{{ anom.nis }} • <span class="text-indigo-300 font-semibold">{{ anom.kelas }}</span></div>
              </td>
              <td class="px-5 py-3.5 text-xs">
                <div class="font-bold text-rose-300">{{ anom.mapel }}</div>
                <div class="text-[11px] text-slate-600">{{ anom.guru }}</div>
              </td>
              <td class="px-5 py-3.5 text-xs text-slate-800 max-w-md">{{ anom.deskripsi }}</td>
              <td class="px-5 py-3.5 text-right whitespace-nowrap">
                <span v-if="anom.is_resolved" class="px-2.5 py-1 rounded-full bg-emerald-500/15 text-emerald-400 text-[10px] font-bold">
                  ✓ Sudah Diperiksa
                </span>
                <button
                  v-else
                  type="button"
                  @click="resolveAnomaly(anom.id)"
                  class="px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold"
                >
                  ✓ Tandai Selesai
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import * as XLSX from 'xlsx';

const props = defineProps({
  operationMode: String,
  filters: Object,
  classes: Array,
  dailyReport: Array,
  sessionReport: Array,
  anomalies: Array,
  summary: Object,
});

const activeTab = ref('HARIAN');
const filterKelas = ref(props.filters?.id_kelas || '');
const filterBulan = ref(props.filters?.bulan || new Date().getMonth() + 1);
const filterTahun = ref(props.filters?.tahun || new Date().getFullYear());
const search = ref('');
const onlyAbsentDaily = ref(false);

const monthNames = [
  'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
  'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];

const applyFilter = () => {
  router.get('/admin/laporan-kehadiran', {
    id_kelas: filterKelas.value || undefined,
    bulan: filterBulan.value,
    tahun: filterTahun.value,
  }, { preserveState: true, preserveScroll: true });
};

const filteredDaily = computed(() => {
  return (props.dailyReport || []).filter((r) => {
    if (onlyAbsentDaily.value && r.sakit === 0 && r.izin === 0 && r.alpa === 0 && r.terlambat === 0) {
      return false;
    }
    if (!search.value) return true;
    const q = search.value.toLowerCase();
    return r.nama_siswa?.toLowerCase().includes(q) || String(r.nis || '').includes(q) || r.kelas?.toLowerCase().includes(q);
  });
});

const filteredSession = computed(() => {
  return (props.sessionReport || []).filter((r) => {
    if (!search.value) return true;
    const q = search.value.toLowerCase();
    return r.nama_siswa?.toLowerCase().includes(q) || String(r.nis || '').includes(q) || r.kelas?.toLowerCase().includes(q);
  });
});

const resolveAnomaly = (id) => {
  router.post(`/admin/laporan-kehadiran/anomali/${id}/resolve`, {}, { preserveScroll: true });
};

const exportExcel = () => {
  const wb = XLSX.utils.book_new();

  const dailySheet = XLSX.utils.json_to_sheet((props.dailyReport || []).map((r, i) => ({
    No: i + 1,
    NIS: r.nis,
    'Nama Siswa': r.nama_siswa,
    Kelas: r.kelas,
    'Wali Kelas': r.wali_kelas,
    'Hari Hadir': r.hadir,
    'Hari Terlambat': r.terlambat,
    'Hari Sakit': r.sakit,
    'Hari Izin': r.izin,
    'Hari Alfa': r.alpa,
  })));
  XLSX.utils.book_append_sheet(wb, dailySheet, 'Kehadiran_Harian');

  const sesSheet = XLSX.utils.json_to_sheet((props.sessionReport || []).map((r, i) => ({
    No: i + 1,
    NIS: r.nis,
    'Nama Siswa': r.nama_siswa,
    Kelas: r.kelas,
    'Total Sesi': r.total_sesi,
    'Hadir Sesi': r.hadir_sesi,
    'Sakit Sesi': r.sakit_sesi,
    'Izin Sesi': r.izin_sesi,
    'Alfa Sesi': r.alpa_sesi,
    '% Kehadiran Sesi': `${r.pct_sesi}%`,
  })));
  XLSX.utils.book_append_sheet(wb, sesSheet, 'Kehadiran_Per_Sesi');

  XLSX.writeFile(wb, `Laporan_Kehadiran_Siswa_${filterBulan.value}_${filterTahun.value}.xlsx`);
};
</script>
