<template>
  <Head :title="isSimpleMode ? 'Rekap Mengajar & Honor Guru' : 'Laporan Performa Guru & Wali Kelas'" />

  <AppLayout
    :title="isSimpleMode ? 'Rekap Mengajar & Honor Guru' : 'Laporan Performa'"
    :subtitle="isSimpleMode
      ? 'Perbandingan Target vs Realisasi Pertemuan & JP Mengajar Guru beserta Ekspor Excel untuk Rekap Honor'
      : 'Evaluasi Kinerja Kehadiran Guru & Penilaian Wali Kelas'"
  >
    <!-- TOP ACTIONS & FILTER -->
    <div class="flex flex-wrap items-end justify-between gap-4 mb-8">
      <div class="flex flex-wrap items-end gap-3">
        <!-- Semester Toggle -->
        <div>
          <label class="block text-[10px] uppercase font-bold text-slate-500 mb-1">Semester</label>
          <div class="flex bg-[#f1f5f9] border border-slate-200 rounded-xl p-1">
            <button
              @click="selectedSemester = 'GANJIL'; selectedMonth = 'ALL'; applyFilter()"
              class="px-3.5 py-1.5 rounded-lg text-xs font-bold transition-all"
              :class="selectedSemester === 'GANJIL' ? 'bg-indigo-600 text-white shadow' : 'text-slate-600 hover:text-slate-900'"
            >Ganjil (Jul–Des)</button>
            <button
              @click="selectedSemester = 'GENAP'; selectedMonth = 'ALL'; applyFilter()"
              class="px-3.5 py-1.5 rounded-lg text-xs font-bold transition-all"
              :class="selectedSemester === 'GENAP' ? 'bg-indigo-600 text-white shadow' : 'text-slate-600 hover:text-slate-900'"
            >Genap (Jan–Jun)</button>
          </div>
        </div>

        <!-- Bulan Spesifik (Memudahkan Rekap Honor Bulanan) -->
        <div>
          <label class="block text-[10px] uppercase font-bold text-slate-500 mb-1">Filter Bulan</label>
          <select
            v-model="selectedMonth"
            @change="onMonthChange"
            class="bg-[#f1f5f9] border border-slate-200 rounded-xl px-3.5 py-2 text-xs text-slate-900 font-semibold outline-none focus:border-indigo-500"
          >
            <option value="ALL">1 Semester Penuh</option>
            <option v-for="m in monthOptions" :key="m.value" :value="String(m.value)">{{ m.label }}</option>
          </select>
        </div>

        <!-- Tahun -->
        <div>
          <label class="block text-[10px] uppercase font-bold text-slate-500 mb-1">Tahun</label>
          <select
            v-model="selectedYear"
            @change="applyFilter"
            class="bg-[#f1f5f9] border border-slate-200 rounded-xl px-3.5 py-2 text-xs text-slate-900 font-semibold outline-none focus:border-indigo-500"
          >
            <option v-for="y in availableYears" :key="y" :value="y">{{ y }}</option>
          </select>
        </div>

        <!-- Pengali Minggu Efektif (Untuk Kalkulasi Target Periode) -->
        <div v-if="isSimpleMode || activeTab === 'HONOR'">
          <label class="block text-[10px] uppercase font-bold text-emerald-400 mb-1">Minggu Efektif</label>
          <input
            v-model.number="effectiveWeeks"
            @change="applyFilter"
            type="number"
            min="1"
            max="30"
            class="w-24 bg-[#f1f5f9] border border-emerald-500/30 rounded-xl px-3 py-2 text-xs text-slate-900 font-mono font-bold outline-none focus:border-emerald-400"
          />
        </div>
      </div>

      <div class="flex gap-2.5">
        <button
          @click="downloadExcelXlsx"
          class="flex items-center gap-2 bg-emerald-600 hover:bg-emerald-500 border border-emerald-500 px-4 py-2.5 rounded-xl text-xs font-bold text-white transition-all shadow-lg shadow-emerald-500/20"
        >
          <span>📥</span> Ekspor Excel Honor (.xlsx)
        </button>
      </div>
    </div>

    <!-- TABS -->
    <div class="flex flex-wrap items-center gap-4 border-b border-slate-200 mb-6">
      <button
        @click="activeTab = 'SEMUA'"
        class="px-4 py-3 text-xs sm:text-sm font-bold uppercase tracking-wider border-b-2 transition-colors flex items-center gap-2"
        :class="activeTab === 'SEMUA' ? 'border-indigo-500 text-indigo-400' : 'border-transparent text-slate-500 hover:text-slate-700'"
      >
        <span>👨‍🏫</span> {{ isSimpleMode ? 'Target vs Realisasi Mengajar (JP & Pertemuan)' : 'Performa Absensi Guru' }}
      </button>
      <button
        v-if="!isSimpleMode"
        @click="activeTab = 'HONOR'"
        class="px-4 py-3 text-xs sm:text-sm font-bold uppercase tracking-wider border-b-2 transition-colors flex items-center gap-2"
        :class="activeTab === 'HONOR' ? 'border-emerald-500 text-emerald-400' : 'border-transparent text-slate-500 hover:text-slate-700'"
      >
        <span>💰</span> Target vs Realisasi JP (Honor)
      </button>
      <button
        @click="activeTab = 'WALI'"
        class="px-4 py-3 text-xs sm:text-sm font-bold uppercase tracking-wider border-b-2 transition-colors flex items-center gap-2"
        :class="activeTab === 'WALI' ? 'border-indigo-500 text-indigo-400' : 'border-transparent text-slate-500 hover:text-slate-700'"
      >
        <span>⭐</span> Penilaian Wali Kelas
      </button>
      <button
        @click="activeTab = 'SISWA'"
        class="px-4 py-3 text-xs sm:text-sm font-bold uppercase tracking-wider border-b-2 transition-colors flex items-center gap-2"
        :class="activeTab === 'SISWA' ? 'border-indigo-500 text-indigo-400' : 'border-transparent text-slate-500 hover:text-slate-700'"
      >
        <span>👥</span> Keaktivan Siswa (Top Absen)
      </button>
    </div>

    <!-- TABEL MODE SEDERHANA / TARGET VS REALISASI HONOR -->
    <div v-if="(activeTab === 'SEMUA' && isSimpleMode) || activeTab === 'HONOR'" class="bg-[#f1f5f9] border border-slate-200 rounded-2xl overflow-hidden shadow-2xl">
      <div class="px-5 py-3.5 bg-emerald-500/5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-700">
        <span>
          Periode: <strong class="text-slate-900">{{ periodLabel }}</strong> • Asumsi <strong class="text-emerald-400">{{ effectiveWeeks }} Minggu Efektif</strong>
        </span>
        <span class="text-slate-600">
          Total Realisasi Seluruh Guru: <strong class="text-emerald-400">{{ totalAllPertemuan }} Pertemuan</strong> (<strong class="text-indigo-300">{{ totalAllJp }} JP</strong>)
        </span>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-left">
          <thead>
            <tr class="bg-black/20 border-b border-slate-200">
              <th class="px-4 py-3.5 text-[10px] font-bold text-slate-600 uppercase tracking-wider w-10">No</th>
              <th class="px-4 py-3.5 text-[10px] font-bold text-slate-600 uppercase tracking-wider">Nama Guru</th>
              <th class="px-4 py-3.5 text-[10px] font-bold text-slate-600 uppercase tracking-wider text-center">Target / Mgg</th>
              <th class="px-4 py-3.5 text-[10px] font-bold text-indigo-300 uppercase tracking-wider text-center">Target Periode ({{ effectiveWeeks }} Mgg)</th>
              <th class="px-4 py-3.5 text-[10px] font-bold text-emerald-400 uppercase tracking-wider text-center">Realisasi Pertemuan</th>
              <th class="px-4 py-3.5 text-[10px] font-bold text-emerald-400 uppercase tracking-wider text-center">Realisasi Total JP</th>
              <th class="px-4 py-3.5 text-[10px] font-bold text-slate-600 uppercase tracking-wider text-center">Capaian Target JP</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="laporanGuru.length === 0">
              <td colspan="7" class="px-5 py-10 text-center text-slate-500">Tidak ada data guru.</td>
            </tr>
            <tr v-for="(row, idx) in laporanGuru" :key="row.id_guru" class="border-b border-slate-200 hover:bg-slate-100 transition-colors">
              <td class="px-4 py-3.5 text-xs text-slate-500">{{ idx + 1 }}</td>
              <td class="px-4 py-3.5">
                <div class="text-sm font-bold text-slate-900">{{ row.nama_guru }}</div>
                <div class="text-[10px] text-slate-600 truncate max-w-xs" :title="row.kelas_mapel">
                  Kode: {{ row.kode_guru || '-' }} • {{ row.kelas_mapel }}
                </div>
              </td>
              <td class="px-4 py-3.5 text-center text-xs text-slate-700 font-mono">
                {{ row.target_pertemuan_mingguan }}x / <strong>{{ row.target_jp_mingguan }} JP</strong>
              </td>
              <td class="px-4 py-3.5 text-center text-xs text-indigo-300 font-mono">
                {{ row.target_pertemuan_periode }}x / <strong>{{ row.target_jp_periode }} JP</strong>
              </td>
              <td class="px-4 py-3.5 text-center">
                <div class="text-sm font-black text-slate-900 font-mono">{{ row.realisasi_pertemuan }}x</div>
                <div v-if="row.pertemuan_inval > 0" class="text-[10px] text-amber-300 font-semibold">
                  ({{ row.pertemuan_utama }} utama + {{ row.pertemuan_inval }} inval)
                </div>
              </td>
              <td class="px-4 py-3.5 text-center">
                <span class="px-3 py-1 rounded-lg bg-emerald-500/15 border border-emerald-500/30 text-emerald-300 font-mono text-sm font-black">
                  {{ row.realisasi_jp }} JP
                </span>
                <div v-if="row.jp_inval > 0" class="text-[10px] text-amber-300 mt-0.5">
                  Termasuk {{ row.jp_inval }} JP inval
                </div>
              </td>
              <td class="px-4 py-3.5">
                <div class="flex items-center justify-center gap-2.5">
                  <div class="w-24 h-2 rounded-full bg-black/40 border border-slate-200 overflow-hidden">
                    <div class="h-full" :class="getScoreColor(Math.min(100, row.capaian_jp_pct))" :style="`width: ${Math.min(100, row.capaian_jp_pct)}%`"></div>
                  </div>
                  <span class="text-xs font-black font-mono" :class="getTextColor(row.capaian_jp_pct)">
                    {{ row.capaian_jp_pct }}%
                  </span>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- TABEL MODE PRO: ABSENSI BERJALAN GURU -->
    <div v-if="activeTab === 'SEMUA' && !isSimpleMode" class="bg-[#f1f5f9] border border-slate-200 rounded-2xl overflow-hidden shadow-2xl">
      <table class="w-full">
        <thead>
          <tr class="bg-black/20 border-b border-slate-200">
            <th class="text-left px-5 py-4 text-xs font-bold text-slate-600 uppercase tracking-widest w-12">No</th>
            <th class="text-left px-5 py-4 text-xs font-bold text-slate-600 uppercase tracking-widest">Nama Guru</th>
            <th class="text-center px-5 py-4 text-xs font-bold text-slate-600 uppercase tracking-widest">Total Sesi</th>
            <th class="text-center px-5 py-4 text-xs font-bold text-green-400 uppercase tracking-widest">Hadir</th>
            <th class="text-center px-5 py-4 text-xs font-bold text-yellow-400 uppercase tracking-widest">Telat</th>
            <th class="text-center px-5 py-4 text-xs font-bold text-red-400 uppercase tracking-widest">Alpa</th>
            <th class="text-center px-5 py-4 text-xs font-bold text-slate-600 uppercase tracking-widest">Skor Kehadiran</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="laporanGuru.length === 0">
            <td colspan="7" class="px-5 py-10 text-center text-slate-500">Tidak ada data yang ditemukan untuk filter ini.</td>
          </tr>
          <tr v-for="(row, idx) in laporanGuru" :key="row.id_guru" class="border-b border-slate-200 hover:bg-slate-100 transition-colors group">
            <td class="px-5 py-4 text-sm text-slate-500">{{ idx + 1 }}</td>
            <td class="px-5 py-4 text-sm font-semibold text-slate-900 group-hover:text-indigo-400 transition-colors">{{ row.nama_guru }}</td>
            <td class="px-5 py-4 text-sm text-slate-600 text-center">{{ row.total_sesi }}</td>
            <td class="px-5 py-4 text-sm font-bold text-green-400 text-center">{{ row.hadir }}</td>
            <td class="px-5 py-4 text-sm font-bold text-yellow-400 text-center">{{ row.terlambat }}</td>
            <td class="px-5 py-4 text-sm font-bold text-red-400 text-center">{{ row.alpa }}</td>
            <td class="px-5 py-4">
              <div class="flex items-center justify-center gap-3">
                <div class="w-24 h-2 rounded-full bg-black/40 border border-slate-200 overflow-hidden">
                  <div class="h-full" :class="getScoreColor(row.persentase)" :style="`width: ${row.persentase}%`"></div>
                </div>
                <span class="text-xs font-black" :class="getTextColor(row.persentase)">{{ row.persentase }}%</span>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- DATA GRID WALI KELAS -->
    <div v-if="activeTab === 'WALI'" class="bg-[#f1f5f9] border border-slate-200 rounded-2xl overflow-hidden shadow-2xl">
      <table class="w-full">
        <thead>
          <tr class="bg-black/20 border-b border-slate-200">
            <th class="text-left px-5 py-4 text-xs font-bold text-slate-600 uppercase tracking-widest w-12">No</th>
            <th class="text-left px-5 py-4 text-xs font-bold text-slate-600 uppercase tracking-widest">Nama Guru (Wali Kelas)</th>
            <th class="text-left px-5 py-4 text-xs font-bold text-indigo-400 uppercase tracking-widest">Kelas Wali</th>
            <th class="text-center px-5 py-4 text-xs font-bold text-slate-600 uppercase tracking-widest">Total Responden Siswa</th>
            <th class="text-center px-5 py-4 text-xs font-bold text-yellow-400 uppercase tracking-widest">Skor Kuesioner (1-5)</th>
            <th class="text-center px-5 py-4 text-xs font-bold text-slate-600 uppercase tracking-widest">Kepuasan Kelas</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="laporanWaliKelas.length === 0">
            <td colspan="6" class="px-5 py-10 text-center text-slate-500">Belum ada data kuesioner wali kelas untuk periode ini.</td>
          </tr>
          <tr v-for="(row, idx) in laporanWaliKelas" :key="row.id_guru" class="border-b border-slate-200 hover:bg-slate-100 transition-colors group">
            <td class="px-5 py-4 text-sm text-slate-500">{{ idx + 1 }}</td>
            <td class="px-5 py-4 text-sm font-semibold text-slate-900 group-hover:text-indigo-400 transition-colors">{{ row.nama_guru }}</td>
            <td class="px-5 py-4">
              <span class="bg-indigo-500/20 text-indigo-300 border border-indigo-500/30 px-3 py-1 rounded text-xs font-bold tracking-widest uppercase">
                {{ row.kelas_wali }}
              </span>
            </td>
            <td class="px-5 py-4 text-sm text-slate-600 text-center">{{ row.total_respon }} Siswa</td>
            <td class="px-5 py-4 text-sm font-black text-yellow-400 text-center">⭐ {{ row.skor_kuesioner }}</td>
            <td class="px-5 py-4">
              <div class="flex items-center justify-center gap-3">
                <div class="w-24 h-2 rounded-full bg-black/40 border border-slate-200 overflow-hidden">
                  <div class="h-full" :class="getScoreColor(row.persentase)" :style="`width: ${row.persentase}%`"></div>
                </div>
                <span class="text-xs font-black" :class="getTextColor(row.persentase)">{{ row.persentase }}%</span>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- DATA GRID KEAKTIVAN SISWA -->
    <div v-if="activeTab === 'SISWA'" class="bg-[#f1f5f9] border border-slate-200 rounded-2xl overflow-hidden shadow-2xl">
      <table class="w-full">
        <thead>
          <tr class="bg-black/20 border-b border-slate-200">
            <th class="text-left px-5 py-4 text-xs font-bold text-slate-600 uppercase tracking-widest w-12">No</th>
            <th class="text-left px-5 py-4 text-xs font-bold text-slate-600 uppercase tracking-widest">Nama Siswa</th>
            <th class="text-left px-5 py-4 text-xs font-bold text-indigo-400 uppercase tracking-widest">Kelas</th>
            <th class="text-center px-5 py-4 text-xs font-bold text-yellow-500 uppercase tracking-widest">Sakit</th>
            <th class="text-center px-5 py-4 text-xs font-bold text-blue-400 uppercase tracking-widest">Izin</th>
            <th class="text-center px-5 py-4 text-xs font-bold text-red-400 uppercase tracking-widest">Alpa</th>
            <th class="text-center px-5 py-4 text-xs font-bold text-slate-900 uppercase tracking-widest bg-slate-100">Total Absen</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="laporanSiswa.length === 0">
            <td colspan="7" class="px-5 py-10 text-center text-slate-500">Tidak ada data absensi siswa yang terekam pada periode ini.</td>
          </tr>
          <tr v-for="(row, idx) in laporanSiswa" :key="row.id_siswa" class="border-b border-slate-200 hover:bg-slate-100 transition-colors group">
            <td class="px-5 py-4 text-sm text-slate-500">{{ idx + 1 }}</td>
            <td class="px-5 py-4">
              <div class="text-sm font-semibold text-slate-900 group-hover:text-indigo-400 transition-colors">{{ row.nama_siswa }}</div>
              <div class="text-[10px] text-slate-500">{{ row.nis }}</div>
            </td>
            <td class="px-5 py-4">
              <span class="bg-indigo-500/20 text-indigo-300 border border-indigo-500/30 px-3 py-1 rounded text-xs font-bold tracking-widest uppercase">
                {{ row.kelas }}
              </span>
            </td>
            <td class="px-5 py-4 text-sm text-yellow-500 text-center font-bold">{{ row.sakit }}</td>
            <td class="px-5 py-4 text-sm text-blue-400 text-center font-bold">{{ row.izin }}</td>
            <td class="px-5 py-4 text-sm text-red-400 text-center font-bold">{{ row.alpa }}</td>
            <td class="px-5 py-4 text-sm text-slate-900 text-center font-black bg-slate-100">{{ row.total_tidak_hadir }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import * as XLSX from 'xlsx';

const props = defineProps({
  laporanGuru: Array,
  laporanWaliKelas: Array,
  laporanSiswa: Array,
  selectedSemester: String,
  selectedYear: [String, Number],
  selectedMonth: { type: [String, Number], default: 'ALL' },
  mingguEfektif: { type: Number, default: 18 },
  operationMode: String,
});

const page = usePage();
const isSimpleMode = computed(() => (props.operationMode || page.props.app?.settings?.operation_mode) === 'SIMPLE');

const currentYear = new Date().getFullYear();
const availableYears = [currentYear - 1, currentYear, currentYear + 1];

const selectedSemester = ref(props.selectedSemester || 'GANJIL');
const selectedYear = ref(parseInt(props.selectedYear) || currentYear);
const selectedMonth = ref(String(props.selectedMonth || 'ALL'));
const effectiveWeeks = ref(props.mingguEfektif || (selectedMonth.value === 'ALL' ? 18 : 4));
const activeTab = ref('SEMUA');

const monthNames = [
  { value: 1, label: 'Januari' },
  { value: 2, label: 'Februari' },
  { value: 3, label: 'Maret' },
  { value: 4, label: 'April' },
  { value: 5, label: 'Mei' },
  { value: 6, label: 'Juni' },
  { value: 7, label: 'Juli' },
  { value: 8, label: 'Agustus' },
  { value: 9, label: 'September' },
  { value: 10, label: 'Oktober' },
  { value: 11, label: 'November' },
  { value: 12, label: 'Desember' },
];

const monthOptions = computed(() => {
  return selectedSemester.value === 'GANJIL'
    ? monthNames.filter((m) => m.value >= 7)
    : monthNames.filter((m) => m.value <= 6);
});

const periodLabel = computed(() => {
  if (selectedMonth.value !== 'ALL') {
    const found = monthNames.find((m) => String(m.value) === String(selectedMonth.value));
    return `${found ? found.label : ''} ${selectedYear.value}`;
  }
  return selectedSemester.value === 'GANJIL'
    ? `Juli – Desember ${selectedYear.value}`
    : `Januari – Juni ${selectedYear.value}`;
});

const totalAllPertemuan = computed(() => (props.laporanGuru || []).reduce((acc, r) => acc + (r.realisasi_pertemuan || 0), 0));
const totalAllJp = computed(() => (props.laporanGuru || []).reduce((acc, r) => acc + (r.realisasi_jp || 0), 0));

const onMonthChange = () => {
  effectiveWeeks.value = selectedMonth.value === 'ALL' ? 18 : 4;
  applyFilter();
};

const applyFilter = () => {
  router.get('/admin/laporan-performa', {
    semester: selectedSemester.value,
    year: selectedYear.value,
    month: selectedMonth.value,
    minggu_efektif: effectiveWeeks.value,
  }, {
    preserveState: true,
    preserveScroll: true,
  });
};

const getScoreColor = (pct) => {
  if (pct >= 90) return 'bg-emerald-400';
  if (pct >= 75) return 'bg-yellow-400';
  return 'bg-red-500';
};

const getTextColor = (pct) => {
  if (pct >= 90) return 'text-emerald-400';
  if (pct >= 75) return 'text-yellow-400';
  return 'text-red-400';
};

const downloadExcelXlsx = () => {
  let rows = [];
  let sheetName = 'Rekap Honor Guru';
  let filePrefix = 'Rekap_Mengajar_Honor_Guru';

  if (activeTab.value === 'WALI') {
    sheetName = 'Penilaian Wali Kelas';
    filePrefix = 'Laporan_Wali_Kelas';
    rows = (props.laporanWaliKelas || []).map((r, idx) => ({
      'No': idx + 1,
      'Nama Guru (Wali Kelas)': r.nama_guru,
      'Kelas Wali': r.kelas_wali,
      'Total Responden': r.total_respon,
      'Skor Kuesioner (1-5)': r.skor_kuesioner,
      'Persentase Kepuasan (%)': r.persentase,
    }));
  } else if (activeTab.value === 'SISWA') {
    sheetName = 'Top Absen Siswa';
    filePrefix = 'Laporan_Absensi_Siswa';
    rows = (props.laporanSiswa || []).map((r, idx) => ({
      'No': idx + 1,
      'NIS': r.nis,
      'Nama Siswa': r.nama_siswa,
      'Kelas': r.kelas,
      'Sakit': r.sakit,
      'Izin': r.izin,
      'Alpa': r.alpa,
      'Total Tidak Hadir': r.total_tidak_hadir,
    }));
  } else {
    rows = (props.laporanGuru || []).map((r, idx) => ({
      'No': idx + 1,
      'Kode Guru': r.kode_guru || '-',
      'Nama Guru': r.nama_guru,
      'Kelas & Mapel Diampu': r.kelas_mapel,
      'Target Pertemuan / Mgg': r.target_pertemuan_mingguan,
      'Target JP / Mgg': r.target_jp_mingguan,
      'Minggu Efektif': effectiveWeeks.value,
      'Target Pertemuan Periode': r.target_pertemuan_periode,
      'Target JP Periode': r.target_jp_periode,
      'Realisasi Pertemuan (Utama)': r.pertemuan_utama,
      'Realisasi Pertemuan (Inval)': r.pertemuan_inval,
      'Total Realisasi Pertemuan': r.realisasi_pertemuan,
      'Realisasi JP Utama': r.jp_utama,
      'Realisasi JP Inval': r.jp_inval,
      'Total Realisasi JP (Honor)': r.realisasi_jp,
      'Selisih JP': r.selisih_jp,
      'Capaian Target (%)': r.capaian_jp_pct,
    }));
  }

  if (rows.length === 0) {
    window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Tidak ada data untuk diekspor!', type: 'warning' } }));
    return;
  }

  const ws = XLSX.utils.json_to_sheet(rows);
  const wb = XLSX.utils.book_new();
  XLSX.utils.book_append_sheet(wb, ws, sheetName);

  const safePeriod = periodLabel.value.replace(/[^a-zA-Z0-9]+/g, '_');
  XLSX.writeFile(wb, `${filePrefix}_${safePeriod}.xlsx`);
};
</script>
