<template>
  <Head :title="`Detail Tugas — ${assignment.judul}`" />

  <AppLayout
    :title="assignment.judul"
    :subtitle="`${assignment.subject?.nama_mapel || ''} • ${assignment.teacher?.nama_guru || ''}`"
  >
    <div class="max-w-3xl mx-auto space-y-5">
      <!-- Kartu Info Utama Tugas & Konteks TP -->
      <div class="rounded-2xl border border-slate-200 p-5 space-y-3" style="background: var(--card)">
        <div class="flex items-start justify-between gap-4">
          <div class="flex flex-wrap items-center gap-2">
            <span v-if="assignment.urutan_tp" class="px-2.5 py-1 rounded-lg text-xs font-mono font-black bg-indigo-600 text-white">
              Kegiatan #{{ assignment.urutan_tp }}
            </span>
            <span
              class="px-2.5 py-1 rounded-lg text-xs font-extrabold"
              :class="assignment.fungsi_asesmen === 'SUMATIF' ? 'bg-indigo-500/15 text-indigo-500 border border-indigo-500/30' : 'bg-amber-500/15 text-amber-500 border border-amber-500/30'"
            >
              {{ assignment.fungsi_asesmen === 'SUMATIF' ? 'Penilaian Sumatif TP' : 'Latihan Formatif' }}
            </span>
            <span v-if="assignment.jenis_kegiatan === 'ULANGAN_HARIAN'" class="px-2.5 py-1 rounded-lg text-xs font-bold bg-purple-500/15 text-purple-500">
              🎯 Ulangan Harian
            </span>
            <span v-if="assignment.is_locked" class="px-2.5 py-1 rounded-lg text-xs font-bold bg-amber-500/15 text-amber-500">
              🔒 Terkunci Prasyarat
            </span>
            <span v-else-if="mySubmission" class="px-2.5 py-1 rounded-lg text-xs font-bold bg-emerald-500/15 text-emerald-500">
              {{ mySubmission.status }}
            </span>
          </div>

          <Link href="/siswa/tugas" class="px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-100 border border-slate-200 text-slate-700 hover:text-slate-900 shrink-0">
            ← Kembali ke Alur
          </Link>
        </div>

        <h2 class="text-xl font-extrabold text-slate-900">{{ assignment.judul }}</h2>

        <div v-if="assignment.tp" class="p-3 rounded-xl bg-slate-100 border border-slate-200 text-xs space-y-1">
          <div class="font-bold text-slate-900">🎯 {{ assignment.tp.kode_tp }} — {{ assignment.tp.deskripsi_tp }}</div>
          <div v-if="assignment.tp.kriteria_ketercapaian" class="text-slate-600">
            <strong>Kriteria Keberhasilan (KKTP):</strong> {{ assignment.tp.kriteria_ketercapaian }}
          </div>
        </div>

        <p v-if="assignment.deskripsi" class="text-sm text-slate-700 whitespace-pre-line leading-relaxed">{{ assignment.deskripsi }}</p>

        <div class="flex flex-wrap items-center gap-4 pt-2 border-t border-slate-200 text-xs text-slate-500">
          <span>📚 {{ assignment.subject?.nama_mapel }}</span>
          <span>👨‍🏫 {{ assignment.teacher?.nama_guru }}</span>
          <span v-if="assignment.has_deadline && assignment.deadline">📅 Deadline: {{ formatDateTime(assignment.deadline) }}</span>
          <span v-else>📅 Tanpa batas jam khusus</span>
        </div>
      </div>

      <!-- Peringatan Terkunci Urutan Prasyarat -->
      <div v-if="assignment.is_locked" class="rounded-2xl border border-amber-500/30 bg-amber-500/10 p-6 text-center space-y-2">
        <div class="text-4xl">🔒</div>
        <div class="text-base font-extrabold text-slate-900">Kegiatan Ini Masih Terkunci Prasyarat Pengerjaan</div>
        <p class="text-sm text-amber-600 font-semibold max-w-lg mx-auto">{{ assignment.lock_reason }}</p>
        <p class="text-xs text-slate-500">Begitu kegiatan sebelumnya berhasil dikumpulkan, kegiatan ini langsung terbuka otomatis tanpa harus menunggu nilai guru.</p>
      </div>

      <!-- Bukti yang Sudah Dikumpulkan & Nilai / Feedback -->
      <div v-if="mySubmission" class="rounded-2xl border border-slate-200 p-5 space-y-4" style="background: var(--card)">
        <div class="flex items-center justify-between flex-wrap gap-2">
          <h3 class="font-bold text-sm text-slate-900">📄 Bukti Pengerjaan Anda</h3>
          <span class="text-xs text-slate-500">Dikumpulkan: {{ formatDateTime(mySubmission.submitted_at) }}</span>
        </div>

        <div v-if="mySubmission.has_file" class="flex items-center gap-3 p-3 rounded-xl bg-slate-100 border border-slate-200">
          <span class="text-2xl">{{ mySubmission.file_icon }}</span>
          <div class="flex-1 min-w-0">
            <div class="text-sm font-bold text-slate-900 truncate">{{ mySubmission.file_name }}</div>
          </div>
          <a :href="mySubmission.file_path" target="_blank" class="px-3 py-1.5 rounded-lg text-xs font-bold bg-indigo-600 text-white">
            Buka Berkas
          </a>
        </div>

        <div v-if="mySubmission.jawaban_teks" class="p-3.5 rounded-xl bg-slate-100 border border-slate-200 text-sm text-slate-800 whitespace-pre-line">
          {{ mySubmission.jawaban_teks }}
        </div>

        <div v-if="mySubmission.tautan_url" class="text-xs">
          Tautan terkirim: <a :href="mySubmission.tautan_url" target="_blank" class="font-bold text-indigo-500 hover:underline">{{ mySubmission.tautan_url }}</a>
        </div>

        <div v-if="mySubmission.catatan" class="text-xs text-slate-600 bg-slate-100 p-2.5 rounded-lg">
          <strong>Catatan Anda:</strong> {{ mySubmission.catatan }}
        </div>

        <!-- Hasil Penilaian Guru -->
        <div v-if="mySubmission.status === 'DINILAI' && mySubmission.nilai !== null" class="p-4 rounded-xl border border-emerald-500/30 bg-emerald-500/10 space-y-2">
          <div class="flex items-center justify-between flex-wrap gap-3">
            <div>
              <div class="text-[11px] font-bold text-slate-600 uppercase">Hasil Penilaian Guru</div>
              <div class="text-2xl font-black text-emerald-500">
                {{ mySubmission.nilai_efektif ?? mySubmission.nilai }} <span class="text-xs font-semibold text-slate-500">/ 100</span>
              </div>
              <div v-if="mySubmission.is_remedial" class="text-xs text-purple-500 font-semibold">
                🩹 Telah mengikuti Remedial (Nilai awal: {{ mySubmission.nilai_awal ?? '-' }} • Nilai remedial: {{ mySubmission.nilai_remedial ?? '-' }})
              </div>
            </div>
            <div class="text-xs text-slate-500">
              Dinilai oleh {{ mySubmission.grader || 'Guru' }}
            </div>
          </div>

          <div v-if="mySubmission.feedback" class="p-3 rounded-lg bg-[#ffffff] border border-slate-200 text-xs text-slate-800">
            <strong>Feedback Guru:</strong> {{ mySubmission.feedback }}
          </div>
          <div v-if="mySubmission.catatan_remedial" class="p-3 rounded-lg bg-[#ffffff] border border-slate-200 text-xs text-slate-800">
            <strong>Catatan Remedial:</strong> {{ mySubmission.catatan_remedial }}
          </div>
        </div>

        <!-- Form Kirim Ulang jika diminta perbaikan -->
        <div v-if="mySubmission.status === 'DITOLAK'" class="p-4 rounded-xl border border-rose-500/30 bg-rose-500/5 space-y-3">
          <div class="text-xs text-rose-500 font-bold">
            ⚠️ Guru meminta perbaikan pada tugas ini.
            <span v-if="mySubmission.feedback" class="block mt-1 font-normal text-slate-700">Catatan Guru: "{{ mySubmission.feedback }}"</span>
          </div>
          <SubmitForm v-if="assignment.can_resubmit" :assignment="assignment" :isResubmit="true" @submitted="onSubmitted" />
          <div v-else class="text-xs text-slate-500">Pengumpulan ulang sudah ditutup karena melewati batas waktu atau tugas telah ditutup.</div>
        </div>
      </div>

      <!-- Form Pengumpulan Pertama -->
      <div v-if="!assignment.is_locked && !mySubmission && assignment.can_submit" class="rounded-2xl border border-indigo-500/30 p-5 bg-indigo-500/5 space-y-3">
        <div class="font-bold text-sm text-indigo-500">📤 Kumpulkan Bukti Pengerjaan</div>
        <div v-if="assignment.is_overdue && assignment.allow_late_submit" class="p-3 rounded-xl bg-amber-500/10 border border-amber-500/30 text-xs text-amber-500 font-semibold">
          ⏰ Melewati tenggat waktu — Anda tetap dapat mengumpulkan agar urutan belajar berlanjut (pengumpulan akan tercatat sebagai Terlambat).
        </div>
        <SubmitForm :assignment="assignment" :isResubmit="false" @submitted="onSubmitted" />
      </div>

      <!-- Keterangan bila kegiatan berupa Tes Tulis / Praktik langsung dinilai Guru -->
      <div
        v-else-if="!assignment.is_locked && !mySubmission && (assignment.bentuk_bukti === 'INPUT_GURU' || assignment.bentuk_bukti === 'UJIAN_LIVE')"
        class="rounded-2xl border border-slate-200 p-6 text-center space-y-2"
        style="background: var(--card)"
      >
        <div class="text-3xl">📝</div>
        <div class="font-bold text-slate-900">Kegiatan Disahkan &amp; Dinilai Langsung oleh Guru</div>
        <p class="text-xs text-slate-600 max-w-md mx-auto">
          {{ assignment.bentuk_bukti === 'UJIAN_LIVE'
            ? 'Ikuti sesi Ujian Live saat guru meluncurkan paket soal di kelas.'
            : 'Kegiatan praktik / ulangan tertulis ini dilaksanakan bersama guru dan nilainya dicatat langsung oleh guru.' }}
        </p>
      </div>

      <!-- Keterangan bila sudah lewat deadline / ditutup -->
      <div
        v-else-if="!assignment.is_locked && !mySubmission && !assignment.can_submit"
        class="rounded-2xl border border-slate-200 p-6 text-center space-y-1.5"
        style="background: var(--card)"
      >
        <div class="text-3xl">⏰</div>
        <div class="font-bold text-slate-900">Pengumpulan Sudah Ditutup</div>
        <p class="text-xs text-slate-500">
          {{ assignment.is_overdue ? `Batas waktu pengumpulan berakhir pada ${formatDateTime(assignment.deadline)}.` : 'Tugas tidak lagi menerima pengumpulan.' }}
        </p>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import SubmitForm from './Partial/SubmitForm.vue';

const props = defineProps({
  assignment: { type: Object, required: true },
});

const mySubmission = computed(() => props.assignment.my_submission || null);

const onSubmitted = () => {
  router.reload({ preserveScroll: true });
};

const formatDateTime = (dt) => {
  if (!dt) return '-';
  const d = new Date(dt);
  return d.toLocaleDateString('id-ID', { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' }) + ' ' + d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
};
</script>
