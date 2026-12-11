<template>
  <div class="space-y-5">
    <!-- Header -->
    <div class="flex items-start justify-between gap-4">
      <div class="flex-1">
        <div class="flex items-center gap-3 flex-wrap mb-2">
          <span class="px-2.5 py-1 rounded-lg text-[10px] font-bold"
                :class="assignment.tipe === 'PROJECT' ? 'bg-amber-500/20 text-amber-400 border border-amber-500/30' : 'bg-sky-500/20 text-sky-400 border border-sky-500/30'">
            {{ assignment.tipe }}
          </span>
          <span v-if="mySubmission" class="px-2.5 py-1 rounded-lg text-[10px] font-bold"
                :class="[
                      mySubmission.status === 'TERKIRIM' && 'bg-amber-500/20 text-amber-400 border border-amber-500/30',
                      mySubmission.status === 'DINILAI' && 'bg-green-500/20 text-green-400 border border-green-500/30',
                      mySubmission.status === 'DITOLAK' && 'bg-rose-500/20 text-rose-400 border border-rose-500/30',
                    ]">
            {{ mySubmission.status }}
          </span>
          <span v-else class="px-2.5 py-1 rounded-lg text-[10px] font-bold bg-red-500/20 text-red-400 border border-red-500/30">
            BELUM KUMPUL
          </span>
          <span v-if="isOverdue" class="px-2.5 py-1 rounded-lg text-[10px] font-bold bg-rose-500/20 text-rose-400 border border-rose-500/30 animate-pulse">
            ⏰ LEWAT DEADLINE
          </span>
        </div>
        <h2 class="text-xl font-bold text-slate-900">{{ assignment.judul }}</h2>
        <p v-if="assignment.deskripsi" class="text-sm text-slate-600 mt-2">{{ assignment.deskripsi }}</p>
        <div class="flex flex-wrap items-center gap-4 mt-3 text-xs text-slate-500">
          <span>📚 {{ assignment.subject?.nama_mapel }}</span>
          <span>👨‍🏫 {{ assignment.teacher?.nama_guru }}</span>
          <span>📅 Deadline: {{ formatDateTime(assignment.deadline) }}</span>
          <span>📁 Max: {{ assignment.max_file_mb }}MB</span>
          <span>📎 {{ assignment.allowed_ext?.join(', ') || '-' }}</span>
        </div>
      </div>
      <Link :href="`/siswa/tugas`" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-100 text-slate-700 text-xs font-bold rounded-lg border border-slate-200 transition-colors flex-shrink-0">
        ← Kembali
      </Link>
    </div>

    <!-- File Preview (if submitted) -->
    <div v-if="mySubmission" class="rounded-2xl border border-slate-200 p-4 space-y-3" style="background: var(--card)">
      <div class="font-bold text-sm text-slate-900">📄 File yang Dikumpulkan</div>
      <div class="flex items-center gap-3 p-3 rounded-xl bg-slate-100 border border-slate-200">
        <span class="text-2xl">{{ mySubmission.file_icon }}</span>
        <div class="flex-1 min-w-0">
          <div class="text-sm font-semibold text-slate-900 truncate">{{ mySubmission.file_name }}</div>
          <div class="text-xs text-slate-500">Dikumpulkan: {{ formatDateTime(mySubmission.submitted_at) }}</div>
        </div>
        <div class="flex items-center gap-2">
          <a v-if="mySubmission.is_image" :href="mySubmission.file_path" target="_blank"
             class="px-3 py-1.5 bg-slate-100 hover:bg-slate-100 text-slate-700 hover:text-slate-900 text-xs font-bold rounded-lg border border-slate-200 transition-colors">
            👁️ Lihat
          </a>
          <a v-else-if="mySubmission.is_pdf" :href="mySubmission.file_path" target="_blank"
             class="px-3 py-1.5 bg-slate-100 hover:bg-slate-100 text-slate-700 hover:text-slate-900 text-xs font-bold rounded-lg border border-slate-200 transition-colors">
            📄 Buka PDF
          </a>
          <a v-else :href="mySubmission.file_path" download
             class="px-3 py-1.5 bg-slate-100 hover:bg-slate-100 text-slate-700 hover:text-slate-900 text-xs font-bold rounded-lg border border-slate-200 transition-colors">
            ⬇️ Unduh
          </a>
        </div>
      </div>

      <div v-if="mySubmission.catatan" class="text-xs text-slate-600 bg-slate-100 p-2 rounded-lg">
        <strong>Catatan:</strong> {{ mySubmission.catatan }}
      </div>

      <!-- Grade Display -->
      <div v-if="mySubmission.status === 'DINILAI'" class="rounded-xl p-4 space-y-2" :class="mySubmission.nilai >= 75 ? 'bg-green-500/10 border border-green-500/20' : 'bg-rose-500/10 border border-rose-500/20'">
        <div class="flex items-center justify-between">
          <div class="flex items-center gap-3">
            <div class="w-14 h-14 rounded-xl flex items-center justify-center text-2xl font-black"
                 :class="mySubmission.nilai >= 75 ? 'bg-green-500/20 text-green-400' : 'bg-rose-500/20 text-rose-400'">
              {{ mySubmission.nilai }}
            </div>
            <div>
              <div class="text-xs text-slate-500">NILAI TUGAS</div>
              <div class="font-bold text-lg" :class="mySubmission.nilai >= 75 ? 'text-green-400' : 'text-rose-400'">{{ mySubmission.nilai }}/100</div>
            </div>
          </div>
          <span class="text-xs text-slate-500">Dinilai: {{ formatDateTime(mySubmission.graded_at) }} oleh {{ mySubmission.grader || 'Guru' }}</span>
        </div>
        <div v-if="mySubmission.feedback" class="text-sm text-slate-700 bg-slate-100 p-3 rounded-lg border border-slate-200">
          <strong class="text-slate-900">Feedback Guru:</strong>
          <p class="mt-1">{{ mySubmission.feedback }}</p>
        </div>
      </div>

      <!-- Resubmit option if rejected -->
      <div v-if="mySubmission.status === 'DITOLAK' && canResubmit" class="pt-2">
        <p class="text-xs text-rose-400 mb-2">Tugas ditolak. Anda bisa mengumpulkan ulang sebelum deadline.</p>
        <ShowSubmitForm :assignment="assignment" :isResubmit="true" @submitted="onSubmitted" />
      </div>
    </div>

    <!-- Submit Form (if not submitted or can resubmit) -->
    <div v-if="!mySubmission && canSubmit" class="rounded-2xl border border-indigo-500/30 p-5 bg-indigo-500/5 shadow-[0_0_20px_rgba(79,70,229,0.1)]">
      <div class="font-bold text-sm text-indigo-400 mb-4">📤 Kumpulkan Tugas</div>
      <ShowSubmitForm :assignment="assignment" :isResubmit="false" @submitted="onSubmitted" />
    </div>

    <!-- Cannot submit message -->
    <div v-if="!canSubmit && !mySubmission" class="rounded-2xl border border-slate-200 p-5 text-center" style="background: var(--card)">
      <div class="text-3xl mb-2">🔒</div>
      <div class="font-bold text-slate-900 mb-1">Tidak Dapat Mengumpulkan</div>
      <div class="text-sm text-slate-500">
        <span v-if="assignment.status !== 'AKTIF'">Tugas tidak dalam status AKTIF.</span>
        <span v-else-if="isOverdue">Deadline sudah lewat pada {{ formatDateTime(assignment.deadline) }}.</span>
        <span v-else>Tidak memenuhi syarat pengumpulan.</span>
      </div>
    </div>

    <!-- KBM Session Info -->
    <div v-if="assignment.kbm_session" class="rounded-2xl border border-slate-200 p-4" style="background: var(--card)">
      <div class="font-bold text-sm text-slate-900 mb-2">📅 Terkait Sesi KBM</div>
      <div class="grid grid-cols-2 gap-3 text-xs">
        <div><span class="text-slate-500">Tanggal:</span> <span class="text-slate-900">{{ formatDate(assignment.kbm_session.tanggal) }}</span></div>
        <div><span class="text-slate-500">Jam ke-:</span> <span class="text-slate-900">{{ assignment.kbm_session.jam_ke }}</span></div>
        <div><span class="text-slate-500">Materi:</span> <span class="text-slate-900">{{ assignment.kbm_session.materi_log || '-' }}</span></div>
        <div><span class="text-slate-500">Status:</span> <span class="text-slate-900">{{ assignment.kbm_session.status_sesi }}</span></div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import ShowSubmitForm from './Partial/SubmitForm.vue';

const props = defineProps({
  assignment: Object,
});

const mySubmission = computed(() => props.assignment.my_submission || null);
const isOverdue = computed(() => props.assignment.is_overdue);
const canSubmit = computed(() => props.assignment.can_submit);
const canResubmit = computed(() => props.assignment.can_resubmit);

const onSubmitted = () => {
  // Reload page to show submission
  router.reload();
};

const formatDateTime = (dt) => {
  if (!dt) return '-';
  const d = new Date(dt);
  return d.toLocaleDateString('id-ID', { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' }) + ' ' + d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
};

const formatDate = (dt) => {
  if (!dt) return '-';
  const d = new Date(dt);
  return d.toLocaleDateString('id-ID', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' });
};
</script>