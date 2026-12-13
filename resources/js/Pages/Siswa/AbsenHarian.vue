<template>
  <Head title="Input Absen Harian Kelas" />

  <AppLayout
    title="Input Absen Harian & Link Wali Murid"
    :subtitle="`Kelas ${kelas} • Petugas Absen yang Ditunjuk Wali Kelas (${waliKelas})`"
  >
    <div class="max-w-4xl mx-auto space-y-5">
      <!-- 0. BANNER AKSES SUSULAN (JIKA DIBUKA WALI KELAS) -->
      <div
        v-if="allowBackfill"
        class="rounded-2xl border border-amber-500/40 p-4 space-y-3"
        style="background: var(--card)"
      >
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <div class="text-xs font-black text-amber-500">🔓 Akses Pengisian Absensi Kelewat Sedang Dibuka Wali Kelas</div>
            <p class="text-[11px] text-slate-600 mt-0.5">
              Anda dapat memilih tanggal efektif yang belum terisi di bawah ini untuk melengkapi absensi susulan, atau kembali ke Hari Ini.
            </p>
          </div>
          <button
            type="button"
            @click="switchDate(todayDate)"
            class="px-3 py-1.5 rounded-lg text-xs font-bold border"
            :class="isToday ? 'bg-indigo-600 border-indigo-600 text-white' : 'bg-slate-100 border-slate-200 text-slate-800 hover:bg-slate-200'"
          >
            📅 Hari Ini ({{ todayDate }})
          </button>
        </div>

        <div v-if="missedPastDates && missedPastDates.length > 0" class="flex flex-wrap items-center gap-1.5">
          <span class="text-[11px] font-bold text-slate-600 mr-1">Tanggal Kelewat:</span>
          <button
            v-for="d in missedPastDates"
            :key="d.tanggal"
            type="button"
            @click="switchDate(d.tanggal)"
            class="px-2.5 py-1 rounded-lg text-[11px] font-mono font-bold border transition-colors"
            :class="tanggal === d.tanggal ? 'bg-amber-600 border-amber-600 text-white' : 'bg-rose-500/15 border-rose-500/30 text-rose-500 hover:bg-rose-500/25'"
          >
            {{ d.label }}
          </button>
        </div>
        <div v-else class="text-[11px] text-emerald-500 font-semibold">
          ✓ Semua tanggal efektif 30 hari terakhir sudah terisi.
        </div>
      </div>

      <!-- 1. KARTU FOTO SELFIE KELAS & BAGIKAN LINK DINAMIS KE GRUP WA WALI MURID -->
      <div class="rounded-2xl border border-emerald-500/30 bg-emerald-500/[0.06] p-5 space-y-4 shadow-lg shadow-emerald-500/5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
          <div>
            <div class="text-xs font-black uppercase tracking-wider text-emerald-300 flex items-center gap-1.5">
              <span>📲</span> Link Dinamis Laporan Kelas Hari Ini ({{ tanggal }})
            </div>
            <p class="text-xs text-slate-700 mt-0.5">
              Unggah foto suasana kelas pagi ini, simpan absensi, lalu bagikan link laporan live ke Grup WhatsApp Wali Murid.
            </p>
          </div>
          <div class="flex flex-wrap gap-2">
            <button
              type="button"
              @click="copyShareLink"
              class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 border border-slate-200 text-slate-900 text-xs font-bold"
            >
              {{ copied ? '✓ Tersalin!' : '📋 Salin Link' }}
            </button>
            <a
              :href="whatsappShareHref"
              target="_blank"
              class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-black shadow-lg shadow-emerald-600/25 flex items-center gap-1.5"
            >
              <span>💬</span> Share ke Grup WA Wali Murid
            </a>
          </div>
        </div>

        <!-- Preview Link -->
        <div class="p-2.5 rounded-xl bg-black/35 border border-slate-200 flex items-center justify-between gap-2 text-xs">
          <span class="font-mono text-indigo-300 truncate">{{ dailyLink?.share_url }}</span>
          <a :href="dailyLink?.share_url" target="_blank" class="text-emerald-300 hover:underline font-bold whitespace-nowrap">
            Buka Portal ↗
          </a>
        </div>

        <!-- Upload Foto Kegiatan Kelas Pagi -->
        <div class="pt-3 border-t border-slate-200 space-y-3">
          <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
              <div class="text-xs font-bold text-slate-900">📸 Foto Selfie Bersama Teman Sekelas (Maks. 3 Foto)</div>
              <span
                v-if="isToday"
                class="px-2 py-0.5 rounded-full text-[10px] font-black"
                :class="hasMorningPhoto ? 'bg-emerald-600 text-white' : 'bg-rose-600 text-white'"
              >
                {{ hasMorningPhoto ? '✓ Selfie Terunggah' : 'WAJIB SEBELUM SIMPAN' }}
              </span>
            </div>
            <label class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold cursor-pointer shadow">
              <span>🤳</span> {{ uploadingPhoto ? 'Mengunggah...' : 'Ambil / Unggah Foto Selfie Kelas' }}
              <input
                type="file"
                accept="image/*"
                class="hidden"
                :disabled="uploadingPhoto"
                @change="onPickMorningPhoto"
              />
            </label>
          </div>

          <div class="flex flex-col sm:flex-row gap-2">
            <input
              v-model="catatanPagi"
              type="text"
              placeholder="Keterangan kegiatan pagi (contoh: Doa pagi & literasi sebelum KBM dimulai)..."
              class="flex-1 bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2 text-xs text-slate-900 placeholder-slate-500 outline-none focus:border-indigo-500"
            />
            <button
              type="button"
              @click="saveMorningCaption"
              :disabled="uploadingPhoto"
              class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-xs font-bold text-slate-900 whitespace-nowrap"
            >
              Simpan Keterangan
            </button>
          </div>

          <!-- Galeri Foto Pagi -->
          <div v-if="dailyLink?.foto_kegiatan_pagi?.length > 0" class="grid grid-cols-2 sm:grid-cols-3 gap-3 pt-1">
            <div
              v-for="img in dailyLink.foto_kegiatan_pagi"
              :key="img"
              class="relative group rounded-xl overflow-hidden border border-slate-200 aspect-[4/3] bg-black/40"
            >
              <img :src="img" alt="Foto Kegiatan Kelas" class="w-full h-full object-cover" />
              <button
                type="button"
                @click="removePhoto(img)"
                class="absolute top-2 right-2 px-2 py-1 rounded-lg bg-rose-600/90 hover:bg-rose-500 text-white text-[10px] font-bold shadow"
              >
                ✕ Hapus
              </button>
            </div>
          </div>
          <div v-else class="text-[11px] font-semibold" :class="isToday ? 'text-rose-500' : 'text-slate-600 italic'">
            {{ isToday ? '⚠️ Wajib mengunggah minimal 1 foto selfie bersama teman sekelas sebelum menyimpan absensi hari ini.' : 'Belum ada foto kegiatan untuk tanggal ini (opsional untuk absensi susulan).' }}
          </div>
        </div>
      </div>

      <!-- 2. INFO & TOMBOL SIMPAN ABSEN HARIAN -->
      <div class="rounded-2xl border border-indigo-500/30 bg-indigo-500/10 p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="space-y-1">
          <div class="text-xs font-black uppercase tracking-wider text-indigo-300">
            📋 Absensi Harian Kelas {{ kelas }} — {{ tanggal }}
          </div>
          <p class="text-xs text-slate-700 leading-relaxed">
            Secara otomatis seluruh teman sekelas tertulis <strong>HADIR</strong>. Cukup tandai teman yang tidak ada di kelas menjadi <strong>SAKIT</strong>, <strong>IZIN</strong>, atau <strong>ALFA</strong> (apabila datang terlambat dan dicatat Piket, otomatis berubah menjadi Hadir Terlambat).
          </p>
        </div>

        <button
          type="button"
          @click="submitAbsen"
          :disabled="form.processing || (isToday && !hasMorningPhoto)"
          class="px-5 py-3 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-black whitespace-nowrap shadow-lg shadow-emerald-600/20 disabled:opacity-50 disabled:cursor-not-allowed"
        >
          {{ form.processing ? 'Menyimpan...' : (isToday && !hasMorningPhoto ? '📸 Unggah Foto Selfie Dulu' : (isToday ? '💾 Simpan Absen Kelas Hari Ini' : `💾 Simpan Absen Susulan (${tanggal})`)) }}
        </button>
      </div>

      <!-- Ringkasan Cepat -->
      <div class="grid grid-cols-4 gap-3">
        <div class="rounded-xl border border-slate-200 p-3 text-center" style="background: var(--card)">
          <div class="text-xl font-black text-emerald-400">{{ counts.HADIR }}</div>
          <div class="text-[10px] text-slate-600 font-bold uppercase">Hadir</div>
        </div>
        <div class="rounded-xl border border-slate-200 p-3 text-center" style="background: var(--card)">
          <div class="text-xl font-black text-sky-400">{{ counts.SAKIT }}</div>
          <div class="text-[10px] text-slate-600 font-bold uppercase">Sakit</div>
        </div>
        <div class="rounded-xl border border-slate-200 p-3 text-center" style="background: var(--card)">
          <div class="text-xl font-black text-indigo-400">{{ counts.IZIN }}</div>
          <div class="text-[10px] text-slate-600 font-bold uppercase">Izin</div>
        </div>
        <div class="rounded-xl border border-slate-200 p-3 text-center" style="background: var(--card)">
          <div class="text-xl font-black text-rose-400">{{ counts.ALPA }}</div>
          <div class="text-[10px] text-slate-600 font-bold uppercase">Alfa</div>
        </div>
      </div>

      <!-- Daftar Murid Kelas -->
      <div class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
        <div class="p-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
          <div class="font-bold text-sm text-slate-900">Daftar Siswa ({{ filteredRows.length }} Siswa)</div>
          <input
            v-model="search"
            type="text"
            placeholder="🔍 Cari nama teman..."
            class="bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2 text-xs text-slate-900 placeholder-slate-500 outline-none focus:border-indigo-500 w-60"
          />
        </div>

        <div class="divide-y divide-slate-200">
          <div
            v-for="(row, idx) in filteredRows"
            :key="row.id_siswa"
            class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-white/[0.02]"
          >
            <div>
              <div class="flex items-center gap-2">
                <span class="text-xs font-mono text-slate-500">{{ idx + 1 }}.</span>
                <span class="text-sm font-bold text-slate-900">{{ row.nama_siswa }}</span>
                <span v-if="row.is_terlambat && row.status === 'HADIR'" class="px-2 py-0.5 rounded bg-amber-500/20 text-amber-300 text-[10px] font-black">
                  ⏰ Hadir Terlambat
                </span>
              </div>
              <div class="text-[11px] text-slate-500 font-mono ml-5">NIS: {{ row.nis }}</div>
              <div v-if="row.is_locked" class="text-[11px] text-amber-300 mt-1 ml-5 font-semibold">
                🔒 {{ row.lock_reason }}
              </div>
            </div>

            <div class="flex flex-col sm:items-end gap-2">
              <div class="inline-flex rounded-xl bg-black/30 p-1 border border-slate-200 gap-1">
                <button
                  v-for="st in ['HADIR', 'SAKIT', 'IZIN', 'ALPA']"
                  :key="st"
                  type="button"
                  :disabled="row.is_locked"
                  @click="row.status = st"
                  class="px-3 py-1.5 rounded-lg text-[11px] font-black transition-all disabled:opacity-50 disabled:cursor-not-allowed"
                  :class="row.status === st ? badgeClass(st) : 'text-slate-500 hover:text-slate-700'"
                >
                  {{ st === 'ALPA' ? 'ALFA' : st }}
                </button>
              </div>

              <input
                v-if="row.status !== 'HADIR' && !row.is_locked"
                v-model="row.keterangan"
                type="text"
                placeholder="Keterangan singkat (opsional)..."
                class="w-full sm:w-56 bg-[#f8fafc] border border-slate-200 rounded-lg px-3 py-1.5 text-xs text-slate-900 placeholder-slate-600 outline-none focus:border-indigo-500"
              />
            </div>
          </div>
        </div>

        <div class="p-4 border-t border-slate-200 flex justify-end bg-black/20">
          <button
            type="button"
            @click="submitAbsen"
            :disabled="form.processing || (isToday && !hasMorningPhoto)"
            class="px-6 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-black shadow-lg shadow-emerald-600/20 disabled:opacity-50 disabled:cursor-not-allowed"
          >
            {{ form.processing ? 'Menyimpan...' : (isToday && !hasMorningPhoto ? '📸 Unggah Foto Selfie Dulu' : (isToday ? '💾 Simpan Absen Kelas Hari Ini' : `💾 Simpan Absen Susulan (${tanggal})`)) }}
          </button>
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
  kelas: String,
  waliKelas: String,
  tanggal: String,
  todayDate: String,
  isToday: { type: Boolean, default: true },
  allowBackfill: { type: Boolean, default: false },
  missedPastDates: { type: Array, default: () => [] },
  students: Array,
  alreadySubmitted: Boolean,
  dailyLink: Object,
});

const hasMorningPhoto = computed(() => (props.dailyLink?.foto_kegiatan_pagi || []).length > 0);

const switchDate = (dateStr) => {
  router.get('/siswa/absen-harian', { tanggal: dateStr }, { preserveState: false });
};

const search = ref('');
const copied = ref(false);
const uploadingPhoto = ref(false);
const catatanPagi = ref(props.dailyLink?.catatan_pagi || '');
const rows = ref((props.students || []).map((s) => ({ ...s })));

watch(() => props.students, (val) => {
  rows.value = (val || []).map((s) => ({ ...s }));
}, { deep: true });

watch(() => props.dailyLink?.catatan_pagi, (val) => {
  catatanPagi.value = val || '';
});

const filteredRows = computed(() => {
  if (!search.value) return rows.value;
  const q = search.value.toLowerCase();
  return rows.value.filter((r) => r.nama_siswa?.toLowerCase().includes(q) || String(r.nis || '').includes(q));
});

const counts = computed(() => {
  const c = { HADIR: 0, SAKIT: 0, IZIN: 0, ALPA: 0 };
  rows.value.forEach((r) => {
    if (c[r.status] !== undefined) c[r.status]++;
  });
  return c;
});

const whatsappShareHref = computed(() => {
  const url = props.dailyLink?.share_url || '';
  const sakitNames = rows.value.filter((r) => r.status === 'SAKIT').map((r) => r.nama_siswa);
  const izinNames = rows.value.filter((r) => r.status === 'IZIN').map((r) => r.nama_siswa);
  const alpaNames = rows.value.filter((r) => r.status === 'ALPA').map((r) => r.nama_siswa);
  const telatNames = rows.value
    .filter((r) => r.status === 'HADIR' && r.is_terlambat)
    .map((r) => r.waktu_datang ? `${r.nama_siswa} (${r.waktu_datang.substring(0, 5)})` : r.nama_siswa);

  const lines = [
    `*LAPORAN KEHADIRAN & LIVE KELAS ${props.kelas}*`,
    `📅 Tanggal: ${props.tanggal}`,
    `✅ Hadir: ${counts.value.HADIR} | ⏰ Telat: ${telatNames.length} | 🏥 Sakit: ${counts.value.SAKIT} | 📝 Izin: ${counts.value.IZIN} | ❌ Alfa: ${counts.value.ALPA}`,
    ``,
    `🏥 *Sakit:* ${sakitNames.length ? sakitNames.join(', ') : '-'}`,
    `📝 *Izin:* ${izinNames.length ? izinNames.join(', ') : '-'}`,
    `❌ *Alfa:* ${alpaNames.length ? alpaNames.join(', ') : '-'}`,
  ];

  if (telatNames.length > 0) {
    lines.push(`⏰ *Terlambat:* ${telatNames.join(', ')}`);
  }

  lines.push(
    ``,
    `Pantau foto kegiatan kelas, progress KBM guru yang berjalan hari ini, serta detail kehadiran & nilai masing-masing anak secara live (1 link dinamis) melalui tautan berikut:`,
    url
  );

  return `https://wa.me/?text=${encodeURIComponent(lines.join('\n'))}`;
});

const copyShareLink = async () => {
  if (!props.dailyLink?.share_url) return;
  try {
    await navigator.clipboard.writeText(props.dailyLink.share_url);
    copied.value = true;
    setTimeout(() => { copied.value = false; }, 2000);
  } catch {
    // Fallback
  }
};

const compressImageFile = (file) => new Promise((resolve) => {
  const reader = new FileReader();
  reader.onload = (ev) => {
    const img = new Image();
    img.onload = () => {
      const maxW = 1280;
      const scale = img.width > maxW ? maxW / img.width : 1;
      const canvas = document.createElement('canvas');
      canvas.width = Math.round(img.width * scale);
      canvas.height = Math.round(img.height * scale);
      const ctx = canvas.getContext('2d');
      ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
      resolve(canvas.toDataURL('image/jpeg', 0.8));
    };
    img.src = ev.target.result;
  };
  reader.readAsDataURL(file);
});

const onPickMorningPhoto = async (e) => {
  const file = e.target.files?.[0];
  if (!file) return;
  uploadingPhoto.value = true;
  try {
    const base64 = await compressImageFile(file);
    router.post('/siswa/absen-harian/foto-pagi', {
      foto_base64: base64,
      catatan_pagi: catatanPagi.value,
    }, {
      preserveScroll: true,
      onFinish: () => {
        uploadingPhoto.value = false;
        e.target.value = '';
      },
    });
  } catch {
    uploadingPhoto.value = false;
  }
};

const saveMorningCaption = () => {
  uploadingPhoto.value = true;
  router.post('/siswa/absen-harian/foto-pagi', {
    catatan_pagi: catatanPagi.value,
  }, {
    preserveScroll: true,
    onFinish: () => { uploadingPhoto.value = false; },
  });
};

const removePhoto = (path) => {
  router.post('/siswa/absen-harian/hapus-foto', { photo_path: path }, { preserveScroll: true });
};

const badgeClass = (st) => ({
  HADIR: 'bg-emerald-600 text-white shadow',
  SAKIT: 'bg-sky-600 text-white shadow',
  IZIN: 'bg-indigo-600 text-white shadow',
  ALPA: 'bg-rose-600 text-white shadow',
}[st]);

const form = useForm({ tanggal: props.tanggal, records: [] });

const submitAbsen = () => {
  form.tanggal = props.tanggal;
  form.records = rows.value.map((r) => ({
    id_siswa: r.id_siswa,
    status: r.status,
    keterangan: r.keterangan,
  }));
  form.post('/siswa/absen-harian', { preserveScroll: true });
};
</script>
