<template>
  <Head title="Manajemen Tahun Ajaran" />

  <AppLayout
    title="Manajemen Tahun Ajaran"
    subtitle="Transisi tahun ajaran aman (pertahankan data master) atau reset penuh database"
  >
    <!-- KENAIKAN KELAS & KELULUSAN BERBASIS NIS + KELAS_STATUS (TRACK RECORD UTUH) -->
    <div class="rounded-2xl border border-indigo-500/30 p-5 mb-8 space-y-4" style="background: var(--card)">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 class="text-sm font-black text-slate-900">🎓 Kenaikan Kelas &amp; Kelulusan Berbasis NIS (Track Record Utuh)</h2>
          <p class="text-xs text-slate-600 mt-0.5">
            Upload Excel berisi kolom <code class="font-mono font-bold">NIS</code> dan <code class="font-mono font-bold">Kelas_Status</code> (isi nama kelas tujuan seperti <code class="font-mono">XI TKJ 3</code>, atau <code class="font-mono">LULUS</code> / <code class="font-mono">TINGGAL</code>). Sistem otomatis mencatat riwayat kelas lama sebelum memindahkan siswa.
          </p>
        </div>
        <button
          type="button"
          @click="downloadPromotionTemplate"
          class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 border border-slate-200 text-xs font-bold text-slate-900"
        >
          📥 Download Template Excel
        </button>
      </div>

      <div class="flex flex-wrap items-center gap-3">
        <label class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold cursor-pointer">
          <span>📤 Pilih File Excel (.xlsx / .csv)</span>
          <input type="file" accept=".xlsx,.xls,.csv" class="hidden" @change="onPickPromotionFile" />
        </label>
        <span class="text-xs text-slate-600">
          Riwayat kelas tersimpan: <strong class="text-slate-900">{{ historyCount || 0 }}</strong> catatan
        </span>
      </div>

      <!-- Hasil Preview / Dry-Run -->
      <div v-if="promotionPreview" class="rounded-xl border border-slate-200 bg-slate-100 p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div class="flex flex-wrap gap-2 text-xs font-bold">
            <span class="px-2.5 py-1 rounded-lg bg-emerald-600 text-white">Naik Kelas: {{ promotionPreview.summary.naik_kelas }}</span>
            <span class="px-2.5 py-1 rounded-lg bg-indigo-600 text-white">Lulus: {{ promotionPreview.summary.lulus }}</span>
            <span class="px-2.5 py-1 rounded-lg bg-amber-600 text-white">Tinggal: {{ promotionPreview.summary.tinggal }}</span>
            <span v-if="promotionPreview.summary.error_count > 0" class="px-2.5 py-1 rounded-lg bg-rose-600 text-white">
              Error: {{ promotionPreview.summary.error_count }}
            </span>
          </div>

          <button
            type="button"
            @click="applyPromotion"
            :disabled="applyingPromotion || promotionPreview.summary.error_count > 0"
            class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-black disabled:opacity-40 disabled:cursor-not-allowed"
          >
            {{ applyingPromotion ? 'Menerapkan...' : '✅ Terapkan Kenaikan & Kelulusan' }}
          </button>
        </div>

        <div class="max-h-56 overflow-y-auto rounded-lg border border-slate-200 bg-white">
          <table class="w-full text-left text-xs">
            <thead>
              <tr class="border-b border-slate-200 bg-slate-100 text-[10px] uppercase text-slate-600">
                <th class="px-3 py-2">NIS</th>
                <th class="px-3 py-2">Nama Siswa</th>
                <th class="px-3 py-2">Kelas Lama</th>
                <th class="px-3 py-2">Tujuan / Status</th>
                <th class="px-3 py-2">Keterangan</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="r in promotionPreview.rows" :key="r.row_num" class="border-b border-slate-200">
                <td class="px-3 py-2 font-mono">{{ r.nis }}</td>
                <td class="px-3 py-2 font-semibold text-slate-900">{{ r.nama_siswa }}</td>
                <td class="px-3 py-2 text-slate-600">{{ r.kelas_lama }}</td>
                <td class="px-3 py-2 font-bold" :class="r.action === 'ERROR' ? 'text-rose-600' : 'text-emerald-600'">
                  {{ r.kelas_status }}
                </td>
                <td class="px-3 py-2 text-[11px]" :class="r.error ? 'text-rose-600 font-semibold' : 'text-slate-500'">
                  {{ r.error || r.action }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- Mode Selector -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5 mb-8">
      <div
        @click="selectedMode = 'TRANSITION'"
        class="rounded-2xl border p-5 cursor-pointer transition-all"
        :class="selectedMode === 'TRANSITION' ? 'border-emerald-500 bg-emerald-500/10' : 'border-slate-200 bg-slate-100 hover:border-slate-200'"
      >
        <div class="flex items-center justify-between mb-2">
          <span class="font-black text-base text-emerald-400">🛡️ Mode Transisi / Tahun Ajaran Baru (Aman)</span>
          <span class="px-2 py-0.5 rounded bg-emerald-500/20 text-emerald-300 text-[10px] font-bold">Direkomendasikan</span>
        </div>
        <p class="text-xs text-slate-700 leading-relaxed">
          Membersihkan data transaksi tahun lalu (sesi KBM, absensi, nilai, ujian, rapor), namun <strong>MEMPERTAHANKAN</strong> Master Guru, Kelas, Mapel, Siswa, Struktur Kurikulum/CP/TP, Bank Soal, dan Jadwal JP. Cocok untuk LMS standalone.
        </p>
      </div>

      <div
        @click="selectedMode = 'FULL_RESET'"
        class="rounded-2xl border p-5 cursor-pointer transition-all"
        :class="selectedMode === 'FULL_RESET' ? 'border-rose-500 bg-rose-500/10' : 'border-slate-200 bg-slate-100 hover:border-slate-200'"
      >
        <div class="flex items-center justify-between mb-2">
          <span class="font-black text-base text-rose-400">⚠️ Mode Reset Total</span>
          <span class="px-2 py-0.5 rounded bg-rose-500/20 text-rose-300 text-[10px] font-bold">Destruktif</span>
        </div>
        <p class="text-xs text-slate-700 leading-relaxed">
          Menghapus seluruh data master &amp; transaksi kecuali <strong>Jadwal JP</strong>, <strong>Pengaturan Kurikulum</strong>, dan <strong>Akun Admin</strong>. Gunakan jika ingin membangun ulang seluruh data sekolah dari awal.
        </p>
      </div>
    </div>

    <!-- Periode Baru -->
    <div class="rounded-2xl border border-slate-200 p-5 mb-8 grid grid-cols-1 sm:grid-cols-2 gap-4" style="background: var(--card)">
      <div>
        <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Tahun Ajaran Baru</label>
        <input v-model="newAcademicYear" type="text" placeholder="2026/2027" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 font-mono" />
      </div>
      <div>
        <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Semester Awal</label>
        <select v-model="newSemester" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900">
          <option value="GANJIL">GANJIL</option>
          <option value="GENAP">GENAP</option>
        </select>
      </div>
    </div>

    <!-- Stats Grid -->
    <h2 class="text-sm font-bold text-slate-500 uppercase tracking-widest mb-4">📊 Ringkasan Data Saat Ini</h2>
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 gap-4 mb-8">
      <div
        v-for="item in statItems"
        :key="item.label"
        class="rounded-2xl border border-slate-200 p-5"
        style="background: var(--card)"
      >
        <div class="text-lg mb-2">{{ item.icon }}</div>
        <div class="text-2xl font-black tracking-tight text-slate-900 mb-0.5">
          {{ item.value.toLocaleString('id-ID') }}
        </div>
        <div class="text-[11px] text-slate-500 font-medium">{{ item.label }}</div>
      </div>
    </div>

    <!-- Execute Button -->
    <div class="flex justify-center">
      <button
        @click="confirmExecute"
        :disabled="isProcessing"
        class="px-8 py-4 font-bold rounded-2xl transition-all shadow-lg flex items-center gap-3 text-base text-slate-900 disabled:opacity-50"
        :class="selectedMode === 'TRANSITION' ? 'bg-emerald-600 hover:bg-emerald-500 shadow-emerald-500/20' : 'bg-rose-600 hover:bg-rose-500 shadow-rose-500/20'"
      >
        <span class="text-xl">{{ isProcessing ? '⏳' : '🔄' }}</span>
        {{ selectedMode === 'TRANSITION' ? 'Jalankan Transisi Tahun Ajaran (Aman)' : 'Jalankan Reset Total Database' }}
      </button>
    </div>

    <!-- Confirm Modal -->
    <div v-if="showModal" class="fixed inset-0 z-[9999] flex items-center justify-center p-4">
      <div class="absolute inset-0 bg-black/70 backdrop-blur-sm" @click="showModal = false"></div>
      <div class="relative bg-[#f1f5f9] border border-slate-200 rounded-2xl shadow-2xl w-full max-w-md p-7 z-10">
        <h3 class="text-xl font-black text-slate-900 mb-2 text-center">Konfirmasi Keamanan</h3>
        <p class="text-xs text-slate-600 text-center mb-5">
          Mode: <strong class="text-slate-900">{{ selectedMode }}</strong>. Masukkan password admin Anda 2 kali untuk melanjutkan.
        </p>

        <div class="space-y-4 mb-6">
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1 uppercase">Password Admin</label>
            <input v-model="password" type="password" class="w-full bg-black/20 border border-slate-200 rounded-xl px-4 py-2.5 text-sm text-slate-900" />
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1 uppercase">Konfirmasi Password Admin</label>
            <input v-model="passwordConfirmation" type="password" class="w-full bg-black/20 border border-slate-200 rounded-xl px-4 py-2.5 text-sm text-slate-900" />
          </div>
          <p v-if="validationError" class="text-xs text-rose-400 font-medium">⚠️ {{ validationError }}</p>
        </div>

        <div class="flex gap-3">
          <button @click="showModal = false" class="flex-1 px-4 py-2.5 bg-slate-100 hover:bg-slate-100 border border-slate-200 text-slate-700 font-bold rounded-xl text-sm">
            Batalkan
          </button>
          <button
            @click="executeReset"
            :disabled="isProcessing || !password || !passwordConfirmation"
            class="flex-1 px-4 py-2.5 bg-indigo-600 hover:bg-indigo-500 text-white font-bold rounded-xl text-sm disabled:opacity-50"
          >
            {{ isProcessing ? 'Memproses...' : 'Ya, Jalankan' }}
          </button>
        </div>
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
  stats: Object,
  currentAcademicYear: String,
  currentSemester: String,
  classes: { type: Array, default: () => [] },
  historyCount: { type: Number, default: 0 },
});

const promotionPreview = ref(null);
const applyingPromotion = ref(false);

const downloadPromotionTemplate = () => {
  const wb = XLSX.utils.book_new();
  const ws = XLSX.utils.json_to_sheet([
    { NIS: '23321', Kelas_Status: 'XI TKJ 3' },
    { NIS: '76898', Kelas_Status: 'LULUS' },
  ]);
  XLSX.utils.book_append_sheet(wb, ws, 'Kenaikan_Kelulusan');
  XLSX.writeFile(wb, 'Template_Kenaikan_Kelulusan_NIS.xlsx');
};

const onPickPromotionFile = async (e) => {
  const file = e.target.files?.[0];
  if (!file) return;
  const buf = await file.arrayBuffer();
  const wb = XLSX.read(buf);
  const ws = wb.Sheets[wb.SheetNames[0]];
  const rawRows = XLSX.utils.sheet_to_json(ws);
  const rows = rawRows
    .map((r) => ({
      nis: String(r.NIS ?? r.nis ?? '').trim(),
      kelas_status: String(r.Kelas_Status ?? r.kelas_status ?? r['Kelas / Status'] ?? '').trim(),
    }))
    .filter((r) => r.nis && r.kelas_status);

  if (rows.length === 0) {
    e.target.value = '';
    return;
  }

  const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
  const res = await fetch('/admin/tahun-ajaran/promotion-preview', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'Accept': 'application/json',
      'X-CSRF-TOKEN': csrf,
    },
    body: JSON.stringify({ rows }),
  });
  if (res.ok) {
    promotionPreview.value = await res.json();
  }
  e.target.value = '';
};

const applyPromotion = () => {
  if (!promotionPreview.value || promotionPreview.value.summary.error_count > 0) return;
  applyingPromotion.value = true;
  const validRows = promotionPreview.value.rows.map((r) => ({
    nis: r.nis,
    kelas_status: r.kelas_status,
  }));
  router.post('/admin/tahun-ajaran/promotion-apply', {
    rows: validRows,
    new_academic_year: newAcademicYear.value,
  }, {
    preserveScroll: true,
    onSuccess: () => {
      promotionPreview.value = null;
    },
    onFinish: () => {
      applyingPromotion.value = false;
    },
  });
};

const selectedMode = ref('TRANSITION');
const newAcademicYear = ref(props.currentAcademicYear || '2026/2027');
const newSemester = ref(props.currentSemester || 'GANJIL');

const showModal = ref(false);
const isProcessing = ref(false);
const password = ref('');
const passwordConfirmation = ref('');
const validationError = ref('');

const statItems = computed(() => [
  { label: 'Siswa', value: props.stats?.total_siswa ?? 0, icon: '👥' },
  { label: 'Guru', value: props.stats?.total_guru ?? 0, icon: '👨‍🏫' },
  { label: 'Kelas', value: props.stats?.total_kelas ?? 0, icon: '🏫' },
  { label: 'Mapel', value: props.stats?.total_mapel ?? 0, icon: '📚' },
  { label: 'Sesi KBM', value: props.stats?.total_kbm ?? 0, icon: '🗓️' },
  { label: 'Absensi', value: props.stats?.total_absensi ?? 0, icon: '✅' },
  { label: 'Nilai Siswa', value: props.stats?.total_nilai ?? 0, icon: '📈' },
  { label: 'Rapor', value: props.stats?.total_rapor ?? 0, icon: '📋' },
  { label: 'Ujian Live', value: props.stats?.total_ujian ?? 0, icon: '📝' },
  { label: 'Materi', value: props.stats?.total_materi ?? 0, icon: '📁' },
]);

const confirmExecute = () => {
  password.value = '';
  passwordConfirmation.value = '';
  validationError.value = '';
  showModal.value = true;
};

const executeReset = () => {
  if (password.value !== passwordConfirmation.value) {
    validationError.value = 'Password dan konfirmasi tidak cocok.';
    return;
  }
  isProcessing.value = true;
  router.post('/admin/tahun-ajaran/execute', {
    password: password.value,
    mode: selectedMode.value,
    new_academic_year: newAcademicYear.value,
    new_semester: newSemester.value,
  }, {
    preserveScroll: true,
    onFinish: () => { isProcessing.value = false; },
    onSuccess: () => { showModal.value = false; },
  });
};
</script>
