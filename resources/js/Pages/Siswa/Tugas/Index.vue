<template>
  <Head title="Alur Belajar & Tugas Berurutan" />

  <AppLayout
    title="Alur Belajar CP–TP & Tugas Saya"
    subtitle="Pelajari materi CP lalu kerjakan kegiatan berurutan (Tugas 1 → Tugas 2 → Ulangan Harian) pada setiap TP"
  >
    <div class="max-w-5xl mx-auto space-y-6">
      <!-- Filter Mapel & Mode Tampilan -->
      <div class="rounded-2xl border border-slate-200 p-4 flex flex-wrap items-center justify-between gap-3" style="background: var(--card)">
        <div class="flex items-center gap-2.5 flex-wrap">
          <label class="text-xs font-bold text-slate-600 uppercase">Mata Pelajaran:</label>
          <select
            v-model="localSelectedMapel"
            @change="onFilterChange"
            class="bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900 font-semibold outline-none focus:border-indigo-500 min-w-[210px]"
          >
            <option value="">Semua Mata Pelajaran</option>
            <option v-for="m in mapelList" :key="m.id_mapel" :value="m.id_mapel">
              {{ m.nama_mapel }}
            </option>
          </select>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <button type="button" @click="viewMode = 'alur'" :class="modeBtnClass('alur')">
            🧭 Alur CP–TP Berurutan
          </button>
          <button type="button" @click="viewMode = 'daftar'" :class="modeBtnClass('daftar')">
            📋 Daftar Semua Tugas ({{ assignments.length }})
          </button>
          <Link href="/siswa/tugas/riwayat" class="px-3 py-2 rounded-xl text-xs font-bold bg-slate-100 border border-slate-200 text-slate-700 hover:text-slate-900">
            📜 Riwayat Kumpul
          </Link>
        </div>
      </div>

      <!-- =========================================================================
           MODE 1: ALUR BELAJAR CP -> MATERI -> TP -> TUGAS BERURUTAN
           ========================================================================= -->
      <div v-if="viewMode === 'alur'" class="space-y-6">
        <div v-if="!learningPaths.length" class="rounded-2xl border border-slate-200 p-12 text-center text-slate-500 space-y-2" style="background: var(--card)">
          <div class="text-4xl">📭</div>
          <div class="font-bold text-slate-900">Belum Ada Materi atau Kegiatan Dipublikasikan</div>
          <p class="text-xs">Guru mata pelajaran belum mempublikasikan alur CP–TP atau tugas aktif untuk kelas Anda.</p>
        </div>

        <div v-for="mp in learningPaths" :key="mp.id_mapel" class="rounded-2xl border border-slate-200 overflow-hidden shadow-sm" style="background: var(--card)">
          <!-- Header Mapel -->
          <div class="px-5 py-4 border-b border-slate-200 bg-slate-100 flex flex-wrap items-center justify-between gap-3">
            <div>
              <h2 class="text-base font-extrabold text-slate-900">📚 {{ mp.nama_mapel }}</h2>
              <div class="text-xs text-slate-600">Guru: {{ mp.nama_guru }} • KKM/KKTP Dasar: <strong>{{ mp.kkm }}</strong></div>
            </div>
            <div class="text-right">
              <div class="text-[10px] font-bold text-slate-500 uppercase">Rata-Rata Sumatif TP</div>
              <div v-if="mp.rata_tp_mapel !== null" class="text-lg font-black text-indigo-500">
                {{ mp.rata_tp_mapel }}
                <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-indigo-500/15 text-indigo-500 ml-1">{{ mp.label_status_mapel }}</span>
              </div>
              <div v-else class="text-xs font-semibold text-slate-500">{{ mp.label_status_mapel }}</div>
            </div>
          </div>

          <div class="p-5 space-y-6">
            <!-- Setiap CP -->
            <div v-for="cp in mp.cps" :key="cp.id_cp" class="space-y-4">
              <div class="border-l-4 border-indigo-500 pl-3.5">
                <div class="flex items-center gap-2">
                  <span class="text-xs font-mono font-black text-indigo-500">{{ cp.kode_cp }}</span>
                  <span v-if="cp.fase" class="text-[10px] font-bold px-2 py-0.5 rounded bg-slate-100 border border-slate-200 text-slate-600">Fase {{ cp.fase }}</span>
                </div>
                <h3 class="text-sm font-bold text-slate-900">{{ cp.judul_cp }}</h3>
                <p class="text-xs text-slate-600 mt-0.5">{{ cp.deskripsi_cp }}</p>
              </div>

              <!-- Materi CP (Langsung Terbuka Tanpa Terkunci Tugas) -->
              <div v-if="cp.materials?.length" class="p-3.5 rounded-xl bg-sky-500/5 border border-sky-500/20 space-y-2.5">
                <div class="text-[11px] font-extrabold text-sky-600 uppercase tracking-wider">📖 Materi Belajar CP (Dapat Dibaca Kapan Saja)</div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5">
                  <div v-for="mat in cp.materials" :key="mat.id_cp_material" class="p-3 rounded-xl bg-[#ffffff] border border-slate-200 space-y-1.5">
                    <div class="text-xs font-bold text-slate-900">{{ mat.judul_materi }}</div>
                    <p v-if="mat.ringkasan" class="text-[11px] text-slate-600 whitespace-pre-line">{{ mat.ringkasan }}</p>
                    <div class="flex flex-wrap gap-3 pt-1 text-[11px] font-bold">
                      <a v-if="mat.tautan_url" :href="mat.tautan_url" target="_blank" rel="noopener" class="text-indigo-500 hover:underline">
                        🔗 Buka Tautan Materi
                      </a>
                      <a v-if="mat.has_file" :href="`/siswa/materi-cp/${mat.id_cp_material}/download`" class="text-emerald-500 hover:underline">
                        ⬇️ Unduh {{ mat.file_name }}
                      </a>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Daftar TP & Urutan Kegiatan (#1 -> #2 -> #3) -->
              <div v-for="tp in cp.tps" :key="tp.id_tp" class="rounded-xl border border-slate-200 p-4 space-y-3.5 bg-slate-100">
                <div class="flex flex-wrap items-start justify-between gap-3">
                  <div class="space-y-1">
                    <div class="flex items-center gap-2 flex-wrap">
                      <span class="px-2 py-0.5 rounded text-xs font-mono font-black bg-emerald-500/15 text-emerald-500 border border-emerald-500/30">
                        {{ tp.kode_tp }}
                      </span>
                      <span class="text-sm font-bold text-slate-900">{{ tp.deskripsi_tp }}</span>
                    </div>
                    <p v-if="tp.kriteria_ketercapaian" class="text-xs text-slate-600">
                      <strong>Kriteria Keberhasilan (KKTP):</strong> {{ tp.kriteria_ketercapaian }}
                    </p>
                  </div>

                  <div class="text-right shrink-0">
                    <span v-if="tp.nilai_tp !== null" class="px-2.5 py-1 rounded-lg text-xs font-black" :class="tp.kompetensi_status === 'TERCAPAI' ? 'bg-emerald-500/15 text-emerald-500' : 'bg-amber-500/15 text-amber-500'">
                      Nilai TP: {{ tp.nilai_tp }} ({{ tp.label_kelengkapan }})
                    </span>
                    <span v-else class="px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-slate-100 border border-slate-200 text-slate-500">
                      {{ tp.label_kelengkapan }}
                    </span>
                  </div>
                </div>

                <div v-if="!tp.tasks.length" class="text-xs text-slate-500 italic">
                  Belum ada tugas/penilaian yang dipublikasikan guru pada TP ini.
                </div>

                <!-- Rantai Berurutan Tugas 1 -> Tugas 2 -> UH -->
                <div v-else class="space-y-2.5">
                  <div
                    v-for="task in tp.tasks"
                    :key="task.id_tugas"
                    class="p-3.5 rounded-xl border flex flex-col sm:flex-row sm:items-center justify-between gap-3 transition-all"
                    :class="task.is_locked ? 'border-slate-200 bg-slate-100 opacity-80' : 'border-slate-200 bg-[#ffffff] hover:border-indigo-500/40'"
                  >
                    <div class="flex items-start gap-3 min-w-0">
                      <div
                        class="w-8 h-8 rounded-xl flex items-center justify-center text-xs font-black shrink-0 mt-0.5"
                        :class="taskStepBadgeClass(task)"
                      >
                        {{ task.is_locked ? '🔒' : (task.my_submission ? '✓' : (task.urutan_tp || '•')) }}
                      </div>

                      <div class="min-w-0 space-y-1">
                        <div class="flex flex-wrap items-center gap-1.5">
                          <span class="text-sm font-bold text-slate-900">{{ task.judul }}</span>
                          <span
                            class="px-2 py-0.5 rounded text-[10px] font-extrabold"
                            :class="task.fungsi_asesmen === 'SUMATIF' ? 'bg-indigo-500/15 text-indigo-500' : 'bg-amber-500/15 text-amber-500'"
                          >
                            {{ task.fungsi_asesmen === 'SUMATIF' ? 'Penilaian TP' : 'Latihan' }}
                          </span>
                          <span v-if="task.jenis_kegiatan === 'ULANGAN_HARIAN'" class="px-2 py-0.5 rounded text-[10px] font-extrabold bg-purple-500/15 text-purple-500">
                            🎯 Ulangan Harian
                          </span>
                          <span v-else-if="task.jenis_kegiatan === 'PROJECT'" class="px-2 py-0.5 rounded text-[10px] font-extrabold bg-sky-500/15 text-sky-500">
                            🛠️ Proyek
                          </span>
                        </div>

                        <!-- Alasan penguncian atau status pengumpulan -->
                        <div v-if="task.is_locked" class="text-xs text-amber-500 font-semibold">
                          {{ task.lock_reason }}
                        </div>
                        <div v-else class="flex flex-wrap items-center gap-3 text-[11px] text-slate-500">
                          <span v-if="task.my_submission?.status === 'DINILAI'" class="text-emerald-500 font-bold">
                            ✅ Dinilai: {{ task.my_submission.nilai_efektif ?? task.my_submission.nilai }}/100
                            <template v-if="task.my_submission.is_remedial"> (Remedial)</template>
                          </span>
                          <span v-else-if="task.my_submission?.status === 'TERKIRIM'" class="text-indigo-500 font-bold">
                            📤 Terkirim • Menunggu penilaian guru
                          </span>
                          <span v-else-if="task.my_submission?.status === 'DITOLAK'" class="text-rose-500 font-bold">
                            ⚠️ Perlu Perbaikan — silakan kirim ulang
                          </span>
                          <span v-else-if="task.bentuk_bukti === 'INPUT_GURU'" class="text-slate-600 font-semibold">
                            📝 Dilaksanakan di kelas &amp; dinilai langsung oleh guru
                          </span>
                          <span v-else class="text-emerald-500 font-semibold">
                            🟢 Tersedia untuk dikerjakan
                          </span>

                          <span v-if="task.has_deadline && task.deadline">
                            📅 Batas: {{ formatDateTime(task.deadline) }}
                          </span>
                        </div>
                      </div>
                    </div>

                    <div class="shrink-0 flex items-center gap-2">
                      <Link
                        :href="`/siswa/tugas/${task.id_tugas}`"
                        class="px-3.5 py-2 rounded-xl text-xs font-bold transition-colors"
                        :class="task.is_locked
                          ? 'bg-slate-100 text-slate-500 border border-slate-200'
                          : (task.can_submit || task.can_resubmit
                              ? 'bg-indigo-600 hover:bg-indigo-500 text-white shadow-sm'
                              : 'bg-slate-100 text-slate-800 border border-slate-200 hover:border-indigo-500/40')"
                      >
                        {{ task.is_locked ? '🔒 Terkunci' : (task.can_submit ? '📤 Kerjakan' : (task.can_resubmit ? '🔄 Perbaiki' : '👁️ Lihat Detail')) }}
                      </Link>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- Ulangan Harian Lintas TP / Tugas Tambahan di luar slot -->
            <div v-if="mp.other_tasks?.length" class="space-y-2.5 pt-2 border-t border-slate-200">
              <div class="text-xs font-extrabold text-slate-600 uppercase">🎯 Ulangan Harian Lintas TP &amp; Tugas Lainnya</div>
              <div
                v-for="task in mp.other_tasks"
                :key="'oth-' + task.id_tugas"
                class="p-3.5 rounded-xl border border-slate-200 bg-slate-100 flex items-center justify-between gap-3"
              >
                <div>
                  <div class="text-sm font-bold text-slate-900">{{ task.judul }}</div>
                  <div class="text-xs text-slate-500">
                    <span v-if="task.my_submission?.status === 'DINILAI'" class="text-emerald-500 font-bold">Nilai: {{ task.my_submission.nilai }}/100</span>
                    <span v-else-if="task.my_submission">{{ task.my_submission.status }}</span>
                    <span v-else>Belum ada pengumpulan/nilai</span>
                  </div>
                </div>
                <Link :href="`/siswa/tugas/${task.id_tugas}`" class="px-3.5 py-2 rounded-xl text-xs font-bold bg-indigo-600 text-white">
                  Buka
                </Link>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- =========================================================================
           MODE 2: DAFTAR SEMUA TUGAS
           ========================================================================= -->
      <div v-else class="space-y-3">
        <div v-if="!assignments.length" class="rounded-2xl border border-slate-200 p-10 text-center text-slate-500" style="background: var(--card)">
          Tidak ada tugas aktif saat ini.
        </div>

        <div
          v-for="a in assignments"
          :key="a.id_tugas"
          class="rounded-2xl border border-slate-200 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4"
          style="background: var(--card)"
        >
          <div class="space-y-1">
            <div class="flex flex-wrap items-center gap-2">
              <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-500/15 text-indigo-500">
                {{ a.subject?.nama_mapel }}
              </span>
              <span v-if="a.urutan_tp" class="px-2 py-0.5 rounded text-[10px] font-mono font-bold bg-slate-100 border border-slate-200 text-slate-700">
                Urutan #{{ a.urutan_tp }}
              </span>
              <span v-if="a.is_locked" class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-500/15 text-amber-500">
                🔒 Terkunci Prasyarat
              </span>
              <span v-else-if="a.my_submission" class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-500/15 text-emerald-500">
                {{ a.my_submission.status }}
              </span>
            </div>
            <h3 class="text-sm font-bold text-slate-900">{{ a.judul }}</h3>
            <p v-if="a.is_locked" class="text-xs text-amber-500 font-semibold">{{ a.lock_reason }}</p>
            <p v-else-if="a.deskripsi" class="text-xs text-slate-500 line-clamp-2">{{ a.deskripsi }}</p>
          </div>

          <Link
            :href="`/siswa/tugas/${a.id_tugas}`"
            class="px-4 py-2 rounded-xl text-xs font-bold shrink-0 text-center"
            :class="a.is_locked ? 'bg-slate-100 text-slate-500 border border-slate-200' : 'bg-indigo-600 text-white'"
          >
            {{ a.is_locked ? '🔒 Terkunci' : 'Buka Tugas' }}
          </Link>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
  assignments: { type: Array, default: () => [] },
  learningPaths: { type: Array, default: () => [] },
  mapelList: { type: Array, default: () => [] },
  selectedMapel: [String, Number],
});

const viewMode = ref('alur');
const localSelectedMapel = ref(props.selectedMapel || '');

const onFilterChange = () => {
  router.get('/siswa/tugas', {
    id_mapel: localSelectedMapel.value || undefined,
  }, { preserveState: true, preserveScroll: true });
};

const modeBtnClass = (m) => [
  'px-3.5 py-2 rounded-xl text-xs font-bold border transition-colors cursor-pointer',
  viewMode.value === m
    ? 'bg-indigo-600 text-white border-indigo-600'
    : 'bg-slate-100 text-slate-700 border-slate-200 hover:text-slate-900',
];

const taskStepBadgeClass = (task) => {
  if (task.is_locked) return 'bg-slate-200 text-slate-500';
  if (task.my_submission?.status === 'DINILAI') return 'bg-emerald-500/20 text-emerald-500';
  if (task.my_submission?.status === 'DITOLAK') return 'bg-rose-500/20 text-rose-500';
  if (task.my_submission) return 'bg-indigo-500/20 text-indigo-500';
  return 'bg-emerald-600 text-white';
};

const formatDateTime = (dt) => {
  if (!dt) return '-';
  const d = new Date(dt);
  return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' }) + ' ' + d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
};

watch(() => props.selectedMapel, (val) => {
  localSelectedMapel.value = val || '';
});
</script>
