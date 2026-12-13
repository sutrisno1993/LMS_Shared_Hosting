<template>
  <Head title="Manajemen Tahun Ajaran" />

  <AppLayout
    title="Manajemen Tahun Ajaran"
    subtitle="Transisi tahun ajaran aman (pertahankan data master) atau reset penuh database"
  >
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

const props = defineProps({
  stats: Object,
  currentAcademicYear: String,
  currentSemester: String,
});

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
