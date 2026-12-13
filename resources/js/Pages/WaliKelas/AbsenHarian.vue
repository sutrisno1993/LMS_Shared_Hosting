<template>
  <Head title="Absen Harian & Petugas Kelas" />

  <AppLayout
    title="Absensi Harian & Petugas Absen Kelas"
    :subtitle="kelas ? `Kelas Perwalian ${kelas.nama_kelas} — Koreksi Wali Kelas & Penunjukan Sekretaris` : 'Anda belum ditugaskan sebagai Wali Kelas'"
  >
    <div v-if="!kelas" class="rounded-2xl border border-slate-200 p-10 text-center text-slate-600" style="background: var(--card)">
      Anda belum memiliki kelas perwalian aktif.
    </div>

    <div v-else class="space-y-6 max-w-6xl">
      <!-- 1. ALERT NOTIFIKASI INDIKASI BOLOS SESI (HADIR HARIAN/SESI 1 TAPI ALPA DI SESI BERIKUTNYA) -->
      <div
        v-if="unresolvedAnomalies.length > 0"
        class="rounded-2xl border border-rose-500/40 bg-rose-500/10 p-5 space-y-3 shadow-lg shadow-rose-500/5"
      >
        <div class="flex items-center justify-between gap-2">
          <div class="font-black text-sm text-rose-300 flex items-center gap-2">
            <span>🚨</span> Peringatan Indikasi Meninggalkan Kelas / Bolos Sesi ({{ unresolvedAnomalies.length }})
          </div>
          <span class="text-[10px] font-bold uppercase tracking-wider px-2.5 py-0.5 rounded-full bg-rose-500/20 text-rose-300">
            Hadir Pagi / Sesi Awal → Alfa di Sesi Berikutnya
          </span>
        </div>

        <div class="space-y-2">
          <div
            v-for="anom in unresolvedAnomalies"
            :key="anom.id"
            class="p-3.5 rounded-xl bg-black/30 border border-rose-500/25 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
          >
            <div>
              <div class="text-xs font-bold text-slate-900">
                {{ anom.nama_siswa }} <span class="text-slate-600 font-mono">({{ anom.nis }})</span> •
                <span class="text-rose-300">{{ anom.tanggal }}</span>
              </div>
              <div class="text-xs text-rose-200/90 mt-0.5">{{ anom.deskripsi }}</div>
              <div class="text-[10px] text-slate-600 mt-0.5">Mapel: {{ anom.mapel }} • Guru: {{ anom.guru }}</div>
            </div>
            <button
              type="button"
              @click="resolveAnomaly(anom.id)"
              class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold whitespace-nowrap"
            >
              ✓ Tandai Sudah Dicek
            </button>
          </div>
        </div>
      </div>

      <!-- 2. KARTU LINK DINAMIS HARIAN GRUP WA WALI MURID -->
      <div v-if="dailyLink" class="rounded-2xl border border-emerald-500/30 bg-emerald-500/[0.06] p-5 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
          <div>
            <h3 class="font-black text-sm text-slate-900 flex items-center gap-2">
              <span>📲</span> Link Dinamis Pantau Wali Murid ({{ selectedDate }})
            </h3>
            <p class="text-xs text-slate-700 mt-0.5">
              Link bersifat 100% Read-Only untuk Grup WA Wali Murid: menampilkan foto kegiatan kelas, kehadiran &amp; keterlambatan, live KBM guru, serta peringkat &amp; detail nilai per anak.
            </p>
          </div>
          <div class="flex flex-wrap gap-2">
            <button
              type="button"
              @click="copyLink"
              class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 border border-slate-200 text-slate-900 text-xs font-bold"
            >
              {{ linkCopied ? '✓ Tersalin!' : '📋 Salin Link' }}
            </button>
            <a
              :href="waShareUrl"
              target="_blank"
              class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-black shadow-lg shadow-emerald-600/20"
            >
              💬 Share ke Grup WA
            </a>
            <button
              type="button"
              @click="resetToken"
              class="px-3 py-2 rounded-xl bg-amber-500/15 hover:bg-amber-500/25 border border-amber-500/30 text-amber-300 text-xs font-bold"
              title="Acak ulang link sehingga link lama tidak bisa diakses lagi"
            >
              🔄 Reset Link
            </button>
          </div>
        </div>

        <div class="p-2.5 rounded-xl bg-black/35 border border-slate-200 flex flex-wrap items-center justify-between gap-3 text-xs">
          <span class="font-mono text-indigo-300 truncate">{{ dailyLink.share_url }}</span>
          <div class="flex flex-wrap items-center gap-4">
            <label class="inline-flex items-center gap-1.5 cursor-pointer">
              <input type="checkbox" v-model="linkActive" @change="saveLinkSetting" class="accent-emerald-500 rounded" />
              <span class="text-[11px] font-bold text-slate-800">Link Aktif</span>
            </label>
            <label class="inline-flex items-center gap-1.5 cursor-pointer">
              <input type="checkbox" v-model="linkShowRanking" @change="saveLinkSetting" class="accent-indigo-500 rounded" />
              <span class="text-[11px] font-bold text-slate-800">Tampilkan Peringkat Berjalan</span>
            </label>
            <a :href="dailyLink.share_url" target="_blank" class="text-emerald-300 hover:underline font-bold">
              Buka Portal ↗
            </a>
          </div>
        </div>

        <div v-if="dailyLink.foto_kegiatan_pagi && dailyLink.foto_kegiatan_pagi.length > 0" class="flex flex-wrap items-center gap-3 pt-1">
          <img
            v-for="img in dailyLink.foto_kegiatan_pagi"
            :key="img"
            :src="img"
            class="w-24 h-16 object-cover rounded-xl border border-slate-200"
            alt="Foto Pagi Kelas"
          />
          <span class="text-xs text-slate-700 italic">{{ dailyLink.catatan_pagi || 'Foto kegiatan pagi kelas oleh Petugas Absen' }}</span>
        </div>
      </div>

      <!-- 3. PENUNJUKAN 1 ATAU 2 SISWA PETUGAS ABSEN KELAS -->
      <div class="rounded-2xl border border-indigo-500/30 p-5 space-y-4" style="background: var(--card)">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
          <div>
            <h3 class="font-black text-sm text-slate-900 flex items-center gap-2">
              <span>🎖️</span> Penunjukan Petugas Absen Kelas (Maksimal 2 Siswa)
            </h3>
            <p class="text-xs text-slate-600 mt-0.5">
              Siswa yang ditunjuk dapat menginput kehadiran harian kelas (Sakit / Izin / Alfa). Jika siswa datang terlambat dan dicatat Petugas Piket, status Alfa otomatis berubah menjadi Hadir (Terlambat).
            </p>
          </div>
          <button
            type="button"
            @click="savePetugas"
            :disabled="petugasForm.processing"
            class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold whitespace-nowrap disabled:opacity-50"
          >
            {{ petugasForm.processing ? 'Menyimpan...' : '💾 Simpan Petugas Absen' }}
          </button>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Petugas Absen 1 (Sekretaris / Ketua)</label>
            <select
              v-model="petugas1"
              class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs font-semibold text-slate-900 outline-none focus:border-indigo-500"
            >
              <option :value="null">-- Belum Ditunjuk --</option>
              <option v-for="s in students" :key="'p1-'+s.id_siswa" :value="s.id_siswa" :disabled="s.id_siswa === petugas2">
                {{ s.nama_siswa }} ({{ s.nis }})
              </option>
            </select>
          </div>

          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Petugas Absen 2 (Wakil / Cadangan — Opsional)</label>
            <select
              v-model="petugas2"
              class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs font-semibold text-slate-900 outline-none focus:border-indigo-500"
            >
              <option :value="null">-- Tidak Ada --</option>
              <option v-for="s in students" :key="'p2-'+s.id_siswa" :value="s.id_siswa" :disabled="s.id_siswa === petugas1">
                {{ s.nama_siswa }} ({{ s.nis }})
              </option>
            </select>
          </div>
        </div>
      </div>

      <!-- 3B. KONTROL AKSES ABSEN KELEWAT (SUSULAN) OLEH PETUGAS KELAS & DAFTAR TANGGAL KELEWAT -->
      <div
        class="rounded-2xl border p-5 space-y-4"
        :class="allowStudentBackfill ? 'border-amber-500/40' : 'border-slate-200'"
        style="background: var(--card)"
      >
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
          <div>
            <div class="flex flex-wrap items-center gap-2">
              <h3 class="font-black text-sm text-slate-900">🔓 Akses Isi Absensi Kelewat untuk Petugas Kelas</h3>
              <span
                v-if="allowStudentBackfill"
                class="px-2.5 py-0.5 rounded-full bg-amber-500 text-white text-[10px] font-black"
              >
                DIBUKA SEMENTARA
              </span>
              <span
                v-else
                class="px-2.5 py-0.5 rounded-full bg-slate-100 border border-slate-200 text-[10px] font-bold text-slate-600"
              >
                🔒 DITUTUP (Default)
              </span>
            </div>
            <p class="text-xs text-slate-600 mt-1">
              Secara default hanya Wali Kelas yang dapat mengisi/mengoreksi absensi tanggal yang sudah lewat. Aktifkan sementara jika ingin mengizinkan Petugas Absen Siswa melengkapi tanggal yang terlewat, lalu tutup kembali setelah selesai.
            </p>
          </div>
          <button
            type="button"
            @click="toggleBackfill"
            :disabled="togglingBackfill"
            class="px-4 py-2.5 rounded-xl text-xs font-black whitespace-nowrap disabled:opacity-50"
            :class="allowStudentBackfill ? 'bg-rose-600 hover:bg-rose-500 text-white' : 'bg-amber-600 hover:bg-amber-500 text-white'"
          >
            {{ togglingBackfill ? 'Memproses...' : (allowStudentBackfill ? '🔒 Tutup Kembali Akses Susulan' : '🔓 Buka Akses Susulan Petugas') }}
          </button>
        </div>

        <div v-if="missedPastDates && missedPastDates.length > 0" class="pt-3 border-t border-slate-200 space-y-2">
          <div class="text-xs font-bold text-rose-500">
            ⚠️ Terdeteksi {{ missedPastDates.length }} hari efektif (30 hari terakhir) yang belum memiliki absensi harian — klik tanggal untuk langsung mengisi:
          </div>
          <div class="flex flex-wrap gap-1.5">
            <button
              v-for="d in missedPastDates"
              :key="d.tanggal"
              type="button"
              @click="jumpToDate(d.tanggal)"
              class="px-2.5 py-1 rounded-lg border text-[11px] font-mono font-bold transition-colors"
              :class="selectedDate === d.tanggal ? 'bg-indigo-600 border-indigo-600 text-white' : 'bg-rose-500/15 border-rose-500/30 text-rose-500 hover:bg-rose-500/25'"
            >
              {{ d.label }}
            </button>
          </div>
        </div>
        <div v-else class="pt-2 border-t border-slate-200 text-xs font-semibold text-emerald-500">
          ✓ Tidak ada tanggal efektif yang kelewat pada 30 hari terakhir untuk kelas {{ kelas.nama_kelas }}.
        </div>
      </div>

      <!-- 4. TABEL ABSENSI HARIAN KELAS & KOREKSI WALI KELAS -->
      <div class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
        <div class="p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-4 bg-white/[0.02]">
          <div class="flex flex-wrap items-center gap-3">
            <div>
              <label class="block text-[10px] uppercase font-bold text-slate-600 mb-1">Tanggal Kehadiran</label>
              <input
                type="date"
                v-model="selectedDate"
                @change="changeDate"
                class="bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2 text-xs font-bold text-slate-900 outline-none focus:border-indigo-500"
              />
            </div>

            <div class="flex flex-wrap gap-2 pt-4 text-xs">
              <span class="px-2.5 py-1 rounded-lg bg-emerald-500/10 text-emerald-300 font-bold">Hadir: {{ summaryCounts.HADIR }}</span>
              <span class="px-2.5 py-1 rounded-lg bg-amber-500/10 text-amber-300 font-bold">Terlambat: {{ summaryCounts.TERLAMBAT }}</span>
              <span class="px-2.5 py-1 rounded-lg bg-sky-500/10 text-sky-300 font-bold">Sakit: {{ summaryCounts.SAKIT }}</span>
              <span class="px-2.5 py-1 rounded-lg bg-indigo-500/10 text-indigo-300 font-bold">Izin: {{ summaryCounts.IZIN }}</span>
              <span class="px-2.5 py-1 rounded-lg bg-rose-500/10 text-rose-300 font-bold">Alfa: {{ summaryCounts.ALPA }}</span>
            </div>
          </div>

          <button
            type="button"
            @click="saveAbsenHarian"
            :disabled="absenForm.processing"
            class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-black shadow-lg shadow-emerald-600/20 disabled:opacity-50"
          >
            {{ absenForm.processing ? 'Menyimpan...' : '💾 Simpan / Koreksi Absen Harian' }}
          </button>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-left">
            <thead>
              <tr class="border-b border-slate-200 bg-black/25">
                <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase w-12 text-center">No</th>
                <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase">Nama Siswa</th>
                <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase">Status Kehadiran Harian</th>
                <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase">Keterangan (Surat WA Ortu / Catatan)</th>
                <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase">Sumber Input</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="(row, idx) in localRows"
                :key="row.id_siswa"
                class="border-b border-slate-200 hover:bg-white/[0.02] transition-colors"
              >
                <td class="px-4 py-3 text-xs text-slate-500 text-center font-mono">{{ idx + 1 }}</td>
                <td class="px-4 py-3">
                  <div class="flex items-center gap-2">
                    <span class="text-xs font-bold text-slate-900">{{ row.nama_siswa }}</span>
                    <span v-if="row.is_petugas_absen" class="px-1.5 py-0.5 rounded bg-indigo-500/20 text-indigo-300 text-[9px] font-black">
                      PETUGAS
                    </span>
                    <span v-if="row.is_terlambat && row.status === 'HADIR'" class="px-1.5 py-0.5 rounded bg-amber-500/20 text-amber-300 text-[9px] font-black">
                      ⏰ TERLAMBAT {{ row.waktu_datang ? row.waktu_datang.substring(0, 5) : '' }}
                    </span>
                  </div>
                  <div class="text-[10px] text-slate-500 font-mono">{{ row.nis }}</div>
                </td>
                <td class="px-4 py-3">
                  <div class="inline-flex rounded-xl bg-black/30 p-1 border border-slate-200 gap-1">
                    <button
                      v-for="st in ['HADIR', 'SAKIT', 'IZIN', 'ALPA']"
                      :key="st"
                      type="button"
                      @click="row.status = st"
                      class="px-2.5 py-1 rounded-lg text-[10px] font-black transition-all"
                      :class="row.status === st ? badgeActiveClass(st) : 'text-slate-500 hover:text-slate-700'"
                    >
                      {{ st === 'ALPA' ? 'ALFA' : st }}
                    </button>
                  </div>
                </td>
                <td class="px-4 py-3">
                  <input
                    v-model="row.keterangan"
                    type="text"
                    placeholder="Contoh: Surat izin WA orang tua / demam..."
                    class="w-full bg-[#f8fafc] border border-slate-200 rounded-lg px-3 py-1.5 text-xs text-slate-900 placeholder-slate-600 outline-none focus:border-indigo-500"
                  />
                </td>
                <td class="px-4 py-3 text-[11px] text-slate-600">
                  <span v-if="row.recorded_by_role === 'PIKET'" class="text-amber-300 font-semibold">👮 Piket (Auto-Telat)</span>
                  <span v-else-if="row.recorded_by_role === 'WALI_KELAS'" class="text-emerald-300 font-semibold">👨‍🏫 Wali Kelas</span>
                  <span v-else-if="row.recorded_by_role === 'PETUGAS_SISWA'" class="text-indigo-300 font-semibold">📋 Petugas Siswa</span>
                  <span v-else-if="row.recorded_by_role === 'GURU'" class="text-sky-400 font-semibold">📘 Guru Sesi (Auto-Fill)</span>
                  <span v-else class="text-slate-600 italic">Default Hadir</span>
                </td>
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
import { Head, useForm, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
  kelas: Object,
  tanggal: String,
  students: Array,
  petugasIds: Array,
  anomalies: Array,
  allowStudentBackfill: { type: Boolean, default: false },
  missedPastDates: { type: Array, default: () => [] },
  dailyLink: Object,
});

const selectedDate = ref(props.tanggal);
const togglingBackfill = ref(false);
const linkCopied = ref(false);
const linkActive = ref(props.dailyLink?.is_active ?? true);
const linkShowRanking = ref(props.dailyLink?.show_ranking ?? true);

watch(() => props.dailyLink, (val) => {
  linkActive.value = val?.is_active ?? true;
  linkShowRanking.value = val?.show_ranking ?? true;
});
const petugas1 = ref(props.petugasIds?.[0] ?? null);
const petugas2 = ref(props.petugasIds?.[1] ?? null);

const localRows = ref((props.students || []).map((s) => ({ ...s })));

watch(() => props.students, (val) => {
  localRows.value = (val || []).map((s) => ({ ...s }));
}, { deep: true });

watch(() => props.petugasIds, (val) => {
  petugas1.value = val?.[0] ?? null;
  petugas2.value = val?.[1] ?? null;
});

const unresolvedAnomalies = computed(() => (props.anomalies || []).filter((a) => !a.is_resolved));

const summaryCounts = computed(() => {
  const c = { HADIR: 0, TERLAMBAT: 0, SAKIT: 0, IZIN: 0, ALPA: 0 };
  localRows.value.forEach((r) => {
    if (c[r.status] !== undefined) c[r.status]++;
    if (r.status === 'HADIR' && r.is_terlambat) c.TERLAMBAT++;
  });
  return c;
});

const badgeActiveClass = (st) => ({
  HADIR: 'bg-emerald-600 text-white shadow',
  SAKIT: 'bg-sky-600 text-white shadow',
  IZIN: 'bg-indigo-600 text-white shadow',
  ALPA: 'bg-rose-600 text-white shadow',
}[st]);

const changeDate = () => {
  router.get('/walikelas/absen-harian', { tanggal: selectedDate.value }, { preserveState: false });
};

const jumpToDate = (dateStr) => {
  selectedDate.value = dateStr;
  changeDate();
};

const toggleBackfill = () => {
  togglingBackfill.value = true;
  router.post('/walikelas/absen-harian/toggle-backfill', {
    allow: !props.allowStudentBackfill,
  }, {
    preserveScroll: true,
    onFinish: () => { togglingBackfill.value = false; },
  });
};

const petugasForm = useForm({ petugas_ids: [] });
const savePetugas = () => {
  petugasForm.petugas_ids = [petugas1.value, petugas2.value].filter((v) => v !== null && v !== '');
  petugasForm.post('/walikelas/petugas-absen', { preserveScroll: true });
};

const absenForm = useForm({
  tanggal: props.tanggal,
  records: [],
});

const saveAbsenHarian = () => {
  absenForm.tanggal = selectedDate.value;
  absenForm.records = localRows.value.map((r) => ({
    id_siswa: r.id_siswa,
    status: r.status,
    keterangan: r.keterangan,
  }));
  absenForm.post('/walikelas/absen-harian', { preserveScroll: true });
};

const resolveAnomaly = (id) => {
  router.post(`/walikelas/anomali/${id}/resolve`, {}, { preserveScroll: true });
};

const waShareUrl = computed(() => {
  const url = props.dailyLink?.share_url || '';
  const text = `*LAPORAN LIVE KELAS ${props.kelas?.nama_kelas || ''}* (${selectedDate.value})\nPantau foto kegiatan kelas, kehadiran/keterlambatan, aktivitas KBM guru, serta monitoring nilai & peringkat berjalan siswa:\n${url}`;
  return `https://wa.me/?text=${encodeURIComponent(text)}`;
});

const copyLink = async () => {
  if (!props.dailyLink?.share_url) return;
  try {
    await navigator.clipboard.writeText(props.dailyLink.share_url);
    linkCopied.value = true;
    setTimeout(() => { linkCopied.value = false; }, 2000);
  } catch {}
};

const resetToken = () => {
  router.post('/walikelas/absen-harian/reset-link', { tanggal: selectedDate.value }, { preserveScroll: true });
};

const saveLinkSetting = () => {
  router.post('/walikelas/absen-harian/link-setting', {
    tanggal: selectedDate.value,
    is_active: linkActive.value,
    show_ranking: linkShowRanking.value,
  }, { preserveScroll: true });
};
</script>
