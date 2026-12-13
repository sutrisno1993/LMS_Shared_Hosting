<template>
  <Head title="Laporan Kuesioner" />

  <AppLayout
    :title="`Laporan: ${questionnaire.judul}`"
    subtitle="Rekapitulasi hasil penilaian siswa terhadap kinerja Pendidik"
    :navigation="navigation"
  >
    <template #topbar-actions>
      <button
        type="button"
        @click="exportExcel"
        :disabled="!rekapGuru || rekapGuru.length === 0"
        class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow-lg shadow-emerald-600/20 disabled:opacity-40"
      >
        📥 Export Excel
      </button>
    </template>

    <div class="space-y-6">
      
      <div class="flex items-center gap-4 mb-8">
        <a href="/admin/kuesioner" class="w-10 h-10 rounded-full bg-slate-100 flex items-center justify-center text-slate-900 hover:bg-slate-100 transition-colors">
          ←
        </a>
        <div>
          <div class="text-xs font-bold text-slate-600">Total Pertanyaan: {{ questionnaire.questions.length }}</div>
          <div class="text-xs font-bold" :class="questionnaire.is_active ? 'text-green-400' : 'text-slate-500'">
            Status: {{ questionnaire.is_active ? 'SEDANG BERJALAN' : 'DITUTUP' }}
          </div>
        </div>
      </div>

      <!-- Panel Link Evaluasi Wali Murid per Kelas (Khusus Kuesioner WALI_KELAS) -->
      <div v-if="questionnaire.tipe === 'WALI_KELAS' && classLinks && classLinks.length > 0" class="rounded-2xl border border-emerald-500/30 p-5 space-y-3" style="background: var(--card)">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h3 class="font-bold text-sm text-slate-900">🔗 Link Penilaian Wali Kelas untuk Orang Tua / Wali Murid</h3>
            <p class="text-xs text-slate-600 mt-0.5">
              Bagikan tautan masing-masing kelas ke grup WhatsApp Wali Murid. Orang tua dapat menilai Wali Kelas tanpa perlu login.
            </p>
          </div>
          <span v-if="!questionnaire.is_active" class="px-2.5 py-1 rounded-lg bg-amber-500/15 text-amber-500 text-[11px] font-bold">
            ⚠️ Kuesioner sedang ditutup — aktifkan dulu agar ortu bisa mengirim
          </span>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3 max-h-64 overflow-y-auto pr-1">
          <div
            v-for="lnk in classLinks"
            :key="lnk.id_kelas"
            class="p-3 rounded-xl border border-slate-200 bg-slate-100 flex items-center justify-between gap-2"
          >
            <div class="min-w-0">
              <div class="text-xs font-bold text-slate-900 truncate">{{ lnk.nama_kelas }}</div>
              <div class="text-[11px] text-slate-600 truncate">Walas: {{ lnk.wali_kelas }}</div>
            </div>
            <div class="flex items-center gap-1.5 shrink-0">
              <button
                type="button"
                @click="copyClassLink(lnk.url, lnk.id_kelas)"
                class="px-2.5 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white text-[11px] font-bold"
              >
                {{ copiedClassId === lnk.id_kelas ? '✓ Tersalin' : '📋 Salin' }}
              </button>
              <a
                :href="`https://wa.me/?text=${encodeURIComponent(`Assalamu'alaikum Bapak/Ibu Wali Murid Kelas ${lnk.nama_kelas}, mohon kesediaannya mengisi kuesioner evaluasi Wali Kelas (${lnk.wali_kelas}) melalui tautan berikut:\n${lnk.url}`)}`"
                target="_blank"
                class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-[11px] font-bold"
              >
                WA
              </a>
            </div>
          </div>
        </div>
      </div>

      <!-- Rekap Guru -->
      <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        <div v-for="guru in rekapGuru" :key="guru.id_guru" 
             class="rounded-2xl border border-slate-200 p-5 space-y-4" style="background: var(--card)">
          
          <div class="flex gap-4 items-center border-b border-slate-200 pb-4">
            <div class="w-12 h-12 rounded-full bg-indigo-500/20 text-indigo-400 flex items-center justify-center font-bold text-lg">
              {{ guru.nama_guru.charAt(0) }}
            </div>
            <div>
              <div class="font-bold text-slate-900 text-sm line-clamp-1">{{ guru.nama_guru }}</div>
              <div class="text-[10px] text-slate-600 mt-1">
                Dinilai {{ guru.total_respon }} responden
                <span v-if="questionnaire.tipe === 'WALI_KELAS'">
                  ({{ guru.total_respon_siswa || 0 }} Murid • {{ guru.total_respon_ortu || 0 }} Orang Tua)
                </span>
              </div>
            </div>
          </div>

          <div class="flex items-end justify-between">
            <div class="text-xs font-bold text-slate-600">Rating Rata-Rata</div>
            <div class="flex items-center gap-1">
              <span class="text-yellow-400 text-lg">★</span>
              <span class="text-2xl font-black text-slate-900">{{ guru.avg_rating }}</span>
              <span class="text-xs text-slate-500 mb-1">/5.0</span>
            </div>
          </div>

          <div v-if="questionnaire.tipe === 'WALI_KELAS'" class="grid grid-cols-2 gap-2 text-center">
            <div class="rounded-lg border border-slate-200 bg-slate-100 p-2">
              <div class="text-[10px] font-bold text-slate-600">Murid</div>
              <div class="text-sm font-black text-indigo-500">{{ guru.avg_rating_siswa ?? '-' }} ★</div>
            </div>
            <div class="rounded-lg border border-slate-200 bg-slate-100 p-2">
              <div class="text-[10px] font-bold text-slate-600">Orang Tua</div>
              <div class="text-sm font-black text-emerald-500">{{ guru.avg_rating_ortu ?? '-' }} ★</div>
            </div>
          </div>

          <button @click="openComments(guru)" class="w-full py-2 rounded-lg bg-slate-100 hover:bg-slate-100 text-xs font-semibold text-indigo-400 transition-colors border border-slate-200">
            Lihat {{ guru.komentar.length }} Komentar
          </button>
        </div>
      </div>

      <div v-if="rekapGuru.length === 0" class="text-center p-10 border border-slate-200 rounded-2xl">
        <div class="text-4xl mb-4">📭</div>
        <div class="text-slate-900 font-bold mb-2">Belum Ada Data</div>
        <div class="text-sm text-slate-600">Belum ada satupun siswa yang mengisi kuesioner ini.</div>
      </div>

      <!-- Modal Comments -->
      <div v-if="selectedGuru" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-sm">
        <div class="w-full max-w-2xl bg-[#f8fafc] border border-slate-200 rounded-2xl p-0 shadow-2xl overflow-hidden flex flex-col max-h-[85vh]">
          
          <div class="p-5 border-b border-slate-200 flex items-center justify-between bg-slate-100">
            <div>
              <h3 class="font-bold text-slate-900 text-base">{{ selectedGuru.nama_guru }}</h3>
              <p class="text-xs text-slate-600">Daftar keluhan & saran dari siswa (Kurikulum memiliki akses identitas siswa)</p>
            </div>
            <button @click="selectedGuru = null" class="w-8 h-8 rounded-lg hover:bg-slate-100 text-slate-600 flex items-center justify-center">✕</button>
          </div>

          <div class="p-5 overflow-y-auto flex-1 space-y-4">
            <div v-for="(c, i) in selectedGuru.komentar" :key="i" class="p-4 rounded-xl border border-slate-200 bg-slate-100">
              <div class="flex items-start justify-between mb-2">
                <div class="flex flex-wrap items-center gap-1.5">
                  <span
                    class="text-[10px] font-bold px-2 py-0.5 rounded"
                    :class="c.respondent_type === 'ORANG_TUA' ? 'bg-emerald-600 text-white' : 'bg-indigo-600 text-white'"
                  >
                    {{ c.respondent_type === 'ORANG_TUA' ? `Orang Tua (${c.parent_name})` : 'Murid' }}
                  </span>
                  <span class="text-xs font-bold text-slate-900">{{ c.nama_siswa }}</span>
                  <span class="text-[10px] px-2 py-0.5 rounded bg-slate-200 text-slate-700">{{ c.kelas }}</span>
                </div>
                <div class="flex text-yellow-400 text-[10px]">
                  <span v-for="star in 5" :key="star" :class="star <= c.rating ? 'opacity-100' : 'opacity-20'">★</span>
                </div>
              </div>
              <p class="text-sm text-slate-700 italic">"{{ c.komentar }}"</p>
            </div>

            <div v-if="selectedGuru.komentar.length === 0" class="text-center py-8 text-sm text-slate-500">
              Tidak ada siswa yang meninggalkan komentar tertulis.
            </div>
          </div>
        </div>
      </div>

    </div>
  </AppLayout>
</template>

<script setup>
import { ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import * as XLSX from 'xlsx';

const props = defineProps({
  questionnaire: Object,
  rekapGuru: Array,
  classLinks: { type: Array, default: () => [] },
});

const selectedGuru = ref(null);
const copiedClassId = ref(null);

const copyClassLink = async (url, idKelas) => {
  try {
    await navigator.clipboard.writeText(url);
    copiedClassId.value = idKelas;
    setTimeout(() => { copiedClassId.value = null; }, 2000);
  } catch {}
};

const exportExcel = () => {
  const wb = XLSX.utils.book_new();
  const isWalas = props.questionnaire?.tipe === 'WALI_KELAS';

  const rekapSheet = XLSX.utils.json_to_sheet((props.rekapGuru || []).map((g, i) => {
    const row = {
      No: i + 1,
      'Nama Guru / Wali Kelas': g.nama_guru,
      'Rata-Rata Gabungan': g.avg_rating,
      'Total Responden': g.total_respon,
    };
    if (isWalas) {
      row['Skor Murid'] = g.avg_rating_siswa ?? '-';
      row['Responden Murid'] = g.total_respon_siswa ?? 0;
      row['Skor Orang Tua'] = g.avg_rating_ortu ?? '-';
      row['Responden Orang Tua'] = g.total_respon_ortu ?? 0;
    }
    return row;
  }));
  XLSX.utils.book_append_sheet(wb, rekapSheet, 'Rekap_Rating');

  const commentRows = [];
  (props.rekapGuru || []).forEach((g) => {
    (g.komentar || []).forEach((c) => {
      commentRows.push({
        No: commentRows.length + 1,
        'Nama Guru / Wali Kelas': g.nama_guru,
        'Responden': c.respondent_type === 'ORANG_TUA' ? 'Orang Tua' : 'Murid',
        'Nama Orang Tua': c.parent_name || '-',
        'Nama Siswa': c.nama_siswa,
        Kelas: c.kelas,
        Rating: c.rating,
        Komentar: c.komentar,
      });
    });
  });
  const commentSheet = XLSX.utils.json_to_sheet(commentRows.length ? commentRows : [{ Info: 'Belum ada komentar tertulis' }]);
  XLSX.utils.book_append_sheet(wb, commentSheet, 'Daftar_Komentar');

  const safeTitle = String(props.questionnaire?.judul || 'Kuesioner').replace(/[^a-zA-Z0-9_-]+/g, '_');
  XLSX.writeFile(wb, `Hasil_Kuesioner_${safeTitle}.xlsx`);
};

const openComments = (guru) => {
  selectedGuru.value = guru;
};
const navigation = [
  {
    label: 'Utama',
    items: [
      { href: '/admin/dashboard', icon: '📊', label: 'Dashboard' },
    ],
  },
  {
    label: 'Sekolah',
    items: [
      { href: '/admin/wali-kelas', icon: '👤', label: 'Wali Kelas' },
      { href: '/admin/siswa', icon: '👥', label: 'Data Siswa' },
      { href: '/admin/events', icon: '🗓️', label: 'Event & Libur' },
      { href: '/admin/kuesioner', icon: '⭐', label: 'Kuesioner Kinerja' },
    ],
  },
  {
    label: 'Konfigurasi',
    items: [
      { href: '/admin/jadwal-jp', icon: '⏰', label: 'Jadwal JP' },
      { href: '/admin/grade-config', icon: '⚖️', label: 'Bobot Nilai' },
      { href: '/admin/timeline', icon: '📅', label: 'Timeline' },
    ],
  },
  {
    label: 'Laporan',
    items: [
      { href: '/admin/monitoring-nilai', icon: '📈', label: 'Monitoring Nilai' },
      { href: '/admin/rapor', icon: '📋', label: 'Ekspor Rapor' },
      { href: '/admin/laporan-performa', icon: '🏆', label: 'Laporan Performa' },
      { href: '/admin/jurnal', icon: '📓', label: 'Jurnal Tatap Muka' },
    ],
  }
];
</script>
