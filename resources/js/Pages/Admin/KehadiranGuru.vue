<template>
  <Head title="Laporan Kehadiran Guru" />

  <AppLayout
    title="Laporan Kehadiran Guru (Per Hari & Per Sesi)"
    :subtitle="operationMode === 'SIMPLE'
      ? 'Mode Sederhana: Menonjolkan Kehadiran Harian Guru & Realisasi Sesi yang Dibuka (tanpa Alfa per sesi)'
      : 'Mode Pro: Kehadiran Harian Guru & Kepatuhan Slot Sesi Terjadwal'"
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

    <!-- TABS & FILTER BAR -->
    <div class="rounded-2xl border border-slate-200 p-4 mb-6 flex flex-wrap items-center justify-between gap-4" style="background: var(--card)">
      <div class="flex flex-wrap bg-[#f8fafc] border border-slate-200 rounded-xl p-1 gap-1">
        <button
          type="button"
          @click="activeTab = 'HARIAN_INPUT'"
          class="px-3.5 py-2 rounded-lg text-xs font-black transition-all"
          :class="activeTab === 'HARIAN_INPUT' ? 'bg-indigo-600 text-white shadow' : 'text-slate-600 hover:text-slate-900'"
        >
          📅 1. Absen Harian ({{ tanggal }})
        </button>
        <button
          type="button"
          @click="activeTab = 'HARIAN_REKAP'"
          class="px-3.5 py-2 rounded-lg text-xs font-black transition-all"
          :class="activeTab === 'HARIAN_REKAP' ? 'bg-indigo-600 text-white shadow' : 'text-slate-600 hover:text-slate-900'"
        >
          📊 2. Rekap Bulanan Per Hari
        </button>
        <button
          type="button"
          @click="activeTab = 'SESI'"
          class="px-3.5 py-2 rounded-lg text-xs font-black transition-all"
          :class="activeTab === 'SESI' ? 'bg-indigo-600 text-white shadow' : 'text-slate-600 hover:text-slate-900'"
        >
          📚 3. Kehadiran Per Sesi Pembelajaran
        </button>
      </div>

      <div class="flex flex-wrap items-center gap-2.5">
        <div v-if="activeTab === 'HARIAN_INPUT'" class="flex items-center gap-2">
          <label class="text-xs text-slate-600 font-bold">Tanggal:</label>
          <input
            type="date"
            v-model="filterTanggal"
            @change="reloadPage"
            class="bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs font-bold text-slate-900 outline-none focus:border-indigo-500"
          />
        </div>
        <template v-else>
          <select
            v-model="filterBulan"
            @change="reloadPage"
            class="bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs font-bold text-slate-900 outline-none focus:border-indigo-500"
          >
            <option v-for="(m, i) in monthNames" :key="i+1" :value="i+1">{{ m }}</option>
          </select>
          <input
            v-model.number="filterTahun"
            @change="reloadPage"
            type="number"
            min="2024"
            max="2035"
            class="w-20 bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs font-mono font-bold text-slate-900 outline-none focus:border-indigo-500"
          />
        </template>

        <input
          v-model="search"
          type="text"
          placeholder="🔍 Cari nama guru..."
          class="bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2 text-xs text-slate-900 placeholder-slate-500 outline-none focus:border-indigo-500 w-48"
        />
      </div>
    </div>

    <!-- ===================================================================== -->
    <!-- TAB 1: INPUT & PANTAU KEHADIRAN HARIAN GURU PER TANGGAL               -->
    <!-- ===================================================================== -->
    <div v-if="activeTab === 'HARIAN_INPUT'" class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
      <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 bg-white/[0.02]">
        <div>
          <h3 class="font-black text-sm text-slate-900">Kehadiran Harian Guru — {{ tanggal }}</h3>
          <p class="text-xs text-slate-600">
            Dicatat oleh Petugas Piket atau Admin (otomatis tertulis Hadir apabila guru sudah membuka sesi mengajar hari tersebut).
          </p>
        </div>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-left">
          <thead>
            <tr class="border-b border-slate-200 bg-black/25">
              <th class="px-5 py-3 text-[10px] font-bold text-slate-600 uppercase w-12">No</th>
              <th class="px-5 py-3 text-[10px] font-bold text-slate-600 uppercase">Nama Guru</th>
              <th class="px-5 py-3 text-[10px] font-bold text-slate-600 uppercase text-center">Sesi Mengajar Hari Ini</th>
              <th class="px-5 py-3 text-[10px] font-bold text-slate-600 uppercase">Status Kehadiran Harian</th>
              <th class="px-5 py-3 text-[10px] font-bold text-slate-600 uppercase">Keterangan</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="(row, idx) in filteredDailyRows"
              :key="row.id_guru"
              class="border-b border-slate-200 hover:bg-white/[0.02] transition-colors"
            >
              <td class="px-5 py-3 text-xs text-slate-500 font-mono">{{ idx + 1 }}</td>
              <td class="px-5 py-3">
                <div class="text-xs font-bold text-slate-900">{{ row.nama_guru }}</div>
                <div class="text-[10px] text-slate-500 font-mono">Kode: {{ row.kode_guru || '-' }} • Shift {{ row.shift }}</div>
              </td>
              <td class="px-5 py-3 text-center text-xs">
                <span v-if="row.sesi_hari_ini > 0" class="px-2.5 py-1 rounded-lg bg-emerald-500/15 text-emerald-300 font-bold">
                  {{ row.sesi_hari_ini }} Sesi ({{ row.jp_hari_ini }} JP)
                </span>
                <span v-else class="text-slate-600">-</span>
              </td>
              <td class="px-5 py-3">
                <select
                  v-model="row.status"
                  @change="saveDailyGuru(row)"
                  class="bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-1.5 text-xs font-bold text-slate-900 outline-none focus:border-indigo-500"
                >
                  <option :value="null">-- Belum Dicatat --</option>
                  <option value="HADIR">HADIR</option>
                  <option value="TERLAMBAT">TERLAMBAT</option>
                  <option value="SAKIT">SAKIT</option>
                  <option value="IZIN">IZIN</option>
                  <option value="ALPA">ALFA HARIAN</option>
                  <option value="LAINNYA">DINAS / LAINNYA</option>
                </select>
              </td>
              <td class="px-5 py-3">
                <input
                  v-model="row.keterangan_jam"
                  @blur="row.status && saveDailyGuru(row)"
                  type="text"
                  placeholder="Catatan harian..."
                  class="w-full bg-[#f8fafc] border border-slate-200 rounded-lg px-3 py-1.5 text-xs text-slate-900 placeholder-slate-600 outline-none focus:border-indigo-500"
                />
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ===================================================================== -->
    <!-- TAB 2: REKAP BULANAN KEHADIRAN HARIAN GURU                            -->
    <!-- ===================================================================== -->
    <div v-else-if="activeTab === 'HARIAN_REKAP'" class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
      <div class="overflow-x-auto">
        <table class="w-full text-left">
          <thead>
            <tr class="border-b border-slate-200 bg-black/25">
              <th class="px-5 py-3.5 text-[10px] font-bold text-slate-600 uppercase w-12">No</th>
              <th class="px-5 py-3.5 text-[10px] font-bold text-slate-600 uppercase">Nama Guru</th>
              <th class="px-4 py-3.5 text-[10px] font-bold text-slate-600 uppercase text-center">Hari Hadir</th>
              <th class="px-4 py-3.5 text-[10px] font-bold text-slate-600 uppercase text-center">Terlambat</th>
              <th class="px-4 py-3.5 text-[10px] font-bold text-slate-600 uppercase text-center">Sakit (Hari)</th>
              <th class="px-4 py-3.5 text-[10px] font-bold text-slate-600 uppercase text-center">Izin (Hari)</th>
              <th class="px-4 py-3.5 text-[10px] font-bold text-slate-600 uppercase text-center">Dinas/Lainnya</th>
              <th class="px-5 py-3.5 text-[10px] font-bold text-slate-600 uppercase text-center">Alfa Harian</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="(row, idx) in filteredMonthlyDaily"
              :key="'md-'+row.id_guru"
              class="border-b border-slate-200 hover:bg-white/[0.02]"
            >
              <td class="px-5 py-3.5 text-xs text-slate-500 font-mono">{{ idx + 1 }}</td>
              <td class="px-5 py-3.5 text-xs font-bold text-slate-900">{{ row.nama_guru }}</td>
              <td class="px-4 py-3.5 text-center font-mono text-xs font-bold text-emerald-400">{{ row.hadir }}</td>
              <td class="px-4 py-3.5 text-center font-mono text-xs font-bold" :class="row.terlambat > 0 ? 'text-amber-400' : 'text-slate-600'">{{ row.terlambat }}</td>
              <td class="px-4 py-3.5 text-center font-mono text-xs font-bold" :class="row.sakit > 0 ? 'text-sky-400' : 'text-slate-600'">{{ row.sakit }}</td>
              <td class="px-4 py-3.5 text-center font-mono text-xs font-bold" :class="row.izin > 0 ? 'text-indigo-400' : 'text-slate-600'">{{ row.izin }}</td>
              <td class="px-4 py-3.5 text-center font-mono text-xs font-bold text-slate-700">{{ row.lainnya }}</td>
              <td class="px-5 py-3.5 text-center font-mono text-xs font-black" :class="row.alpa_harian > 0 ? 'text-rose-400' : 'text-slate-600'">{{ row.alpa_harian }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ===================================================================== -->
    <!-- TAB 3: KEHADIRAN PER SESI PEMBELAJARAN                                -->
    <!-- ===================================================================== -->
    <div v-else class="space-y-4">
      <div
        v-if="operationMode === 'SIMPLE'"
        class="p-4 rounded-2xl border border-emerald-500/30 bg-emerald-500/10 text-xs text-emerald-200"
      >
        ⚡ <strong>Aturan Mode Sederhana Aktif:</strong> Guru <strong>tidak pernah dihitung Alfa per sesi pembelajaran</strong> meskipun tidak membuka kelas pada hari tertentu. Tabel di bawah menampilkan murni realisasi sesi &amp; JP yang benar-benar dibuka dan diajar oleh guru.
      </div>

      <div class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
        <div class="overflow-x-auto">
          <table class="w-full text-left">
            <thead>
              <tr class="border-b border-slate-200 bg-black/25">
                <th class="px-5 py-3.5 text-[10px] font-bold text-slate-600 uppercase w-12">No</th>
                <th class="px-5 py-3.5 text-[10px] font-bold text-slate-600 uppercase">Nama Guru</th>
                <th class="px-5 py-3.5 text-[10px] font-bold text-slate-600 uppercase text-center">Sesi Terlaksana</th>
                <th class="px-5 py-3.5 text-[10px] font-bold text-slate-600 uppercase text-center">Total JP Diajar</th>
                <template v-if="operationMode !== 'SIMPLE'">
                  <th class="px-5 py-3.5 text-[10px] font-bold text-slate-600 uppercase text-center">Slot Terjadwal</th>
                  <th class="px-5 py-3.5 text-[10px] font-bold text-slate-600 uppercase text-center">Alfa Sesi</th>
                  <th class="px-5 py-3.5 text-[10px] font-bold text-slate-600 uppercase text-center">% Kepatuhan Sesi</th>
                </template>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="(row, idx) in filteredSessionSummary"
                :key="'gs-'+row.id_guru"
                class="border-b border-slate-200 hover:bg-white/[0.02]"
              >
                <td class="px-5 py-3.5 text-xs text-slate-500 font-mono">{{ idx + 1 }}</td>
                <td class="px-5 py-3.5 text-xs font-bold text-slate-900">{{ row.nama_guru }}</td>
                <td class="px-5 py-3.5 text-center font-mono text-xs font-black text-emerald-400">{{ row.sesi_terlaksana }} Sesi</td>
                <td class="px-5 py-3.5 text-center font-mono text-xs font-black text-indigo-300">{{ row.jp_terlaksana }} JP</td>
                <template v-if="operationMode !== 'SIMPLE'">
                  <td class="px-5 py-3.5 text-center font-mono text-xs text-slate-700">{{ row.sesi_terjadwal }}</td>
                  <td class="px-5 py-3.5 text-center font-mono text-xs font-bold" :class="row.alpa_sesi > 0 ? 'text-rose-400' : 'text-slate-600'">{{ row.alpa_sesi }}</td>
                  <td class="px-5 py-3.5 text-center font-mono text-xs font-black text-emerald-400">{{ row.pct_sesi }}%</td>
                </template>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, computed, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import * as XLSX from 'xlsx';

const props = defineProps({
  operationMode: String,
  tanggal: String,
  bulan: Number,
  tahun: Number,
  dailyRows: Array,
  monthlyDailySummary: Array,
  sessionSummary: Array,
});

const activeTab = ref('HARIAN_INPUT');
const filterTanggal = ref(props.tanggal);
const filterBulan = ref(props.bulan || new Date().getMonth() + 1);
const filterTahun = ref(props.tahun || new Date().getFullYear());
const search = ref('');

const localDailyRows = ref((props.dailyRows || []).map((r) => ({ ...r })));
watch(() => props.dailyRows, (val) => {
  localDailyRows.value = (val || []).map((r) => ({ ...r }));
}, { deep: true });

const monthNames = [
  'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
  'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];

const reloadPage = () => {
  router.get('/admin/kehadiran-guru', {
    tanggal: filterTanggal.value,
    bulan: filterBulan.value,
    tahun: filterTahun.value,
  }, { preserveState: true, preserveScroll: true });
};

const saveDailyGuru = (row) => {
  if (!row.status) return;
  router.post('/admin/kehadiran-guru', {
    tanggal: filterTanggal.value,
    id_guru: row.id_guru,
    status: row.status,
    shift: row.shift,
    keterangan_jam: row.keterangan_jam,
  }, { preserveScroll: true });
};

const matchGuru = (r) => {
  if (!search.value) return true;
  const q = search.value.toLowerCase();
  return r.nama_guru?.toLowerCase().includes(q) || String(r.kode_guru || '').toLowerCase().includes(q);
};

const filteredDailyRows = computed(() => localDailyRows.value.filter(matchGuru));
const filteredMonthlyDaily = computed(() => (props.monthlyDailySummary || []).filter(matchGuru));
const filteredSessionSummary = computed(() => (props.sessionSummary || []).filter(matchGuru));

const exportExcel = () => {
  const wb = XLSX.utils.book_new();

  const dailySheet = XLSX.utils.json_to_sheet((props.monthlyDailySummary || []).map((r, i) => ({
    No: i + 1,
    'Nama Guru': r.nama_guru,
    'Hari Hadir': r.hadir,
    Terlambat: r.terlambat,
    'Hari Sakit': r.sakit,
    'Hari Izin': r.izin,
    'Dinas/Lainnya': r.lainnya,
    'Alfa Harian': r.alpa_harian,
  })));
  XLSX.utils.book_append_sheet(wb, dailySheet, 'Rekap_Harian_Guru');

  const sesSheet = XLSX.utils.json_to_sheet((props.sessionSummary || []).map((r, i) => {
    const base = {
      No: i + 1,
      'Nama Guru': r.nama_guru,
      'Sesi Terlaksana': r.sesi_terlaksana,
      'Total JP Diajar': r.jp_terlaksana,
    };
    if (props.operationMode !== 'SIMPLE') {
      base['Slot Terjadwal'] = r.sesi_terjadwal;
      base['Alfa Sesi'] = r.alpa_sesi;
      base['% Kepatuhan'] = `${r.pct_sesi}%`;
    }
    return base;
  }));
  XLSX.utils.book_append_sheet(wb, sesSheet, 'Rekap_Per_Sesi_Guru');

  XLSX.writeFile(wb, `Laporan_Kehadiran_Guru_${filterBulan.value}_${filterTahun.value}.xlsx`);
};
</script>
