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
          <span class="px-2.5 py-1 rounded-lg text-[10px] font-bold"
                :class="[
                      assignment.status === 'AKTIF' && 'bg-green-500/20 text-green-400 border border-green-500/30',
                      assignment.status === 'DRAFT' && 'bg-slate-500/20 text-slate-600 border border-slate-500/30',
                      assignment.status === 'SELESAI' && 'bg-blue-500/20 text-blue-400 border border-blue-500/30',
                      assignment.status === 'DITUTUP' && 'bg-red-500/20 text-red-400 border border-red-500/30',
                    ]">
            {{ assignment.status }}
          </span>
        </div>
        <h2 class="text-xl font-bold text-slate-900">{{ assignment.judul }}</h2>
        <p v-if="assignment.deskripsi" class="text-sm text-slate-600 mt-1">{{ assignment.deskripsi }}</p>
        <div class="flex flex-wrap items-center gap-4 mt-3 text-xs text-slate-500">
          <span>📚 {{ assignment.subject?.nama_mapel }}</span>
          <span>👨‍🏫 {{ assignment.teacher?.nama_guru }}</span>
          <span>📅 Deadline: {{ formatDateTime(assignment.deadline) }}</span>
          <span>📁 Max: {{ assignment.max_file_mb }}MB</span>
          <span>📎 {{ assignment.allowed_ext?.join(', ') || '-' }}</span>
        </div>
      </div>
      <div class="flex items-center gap-2 flex-shrink-0">
        <Link :href="`/walikelas/tugas`" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-100 text-slate-700 text-xs font-bold rounded-lg border border-slate-200 transition-colors">
          ← Kembali
        </Link>
        <a :href="`/walikelas/tugas/${assignment.id_tugas}/export`"
           class="px-3 py-1.5 bg-green-500/20 hover:bg-green-500/30 text-green-400 text-xs font-bold rounded-lg border border-green-500/20 transition-colors">
          📥 Export CSV
        </a>
      </div>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
      <div class="rounded-2xl border border-slate-200 p-4 text-center" style="background: var(--card)">
        <div class="font-bold text-2xl text-emerald-400">{{ stats?.sudah_kumpul || 0 }}</div>
        <div class="text-[10px] text-slate-500">Sudah Kumpul</div>
      </div>
      <div class="rounded-2xl border border-slate-200 p-4 text-center" style="background: var(--card)">
        <div class="font-bold text-2xl text-red-400">{{ stats?.belum_kumpul || 0 }}</div>
        <div class="text-[10px] text-slate-500">Belum Kumpul</div>
      </div>
      <div class="rounded-2xl border border-slate-200 p-4 text-center" style="background: var(--card)">
        <div class="font-bold text-2xl" :class="stats?.persentase_kumpul === 100 ? 'text-green-400' : stats?.persentase_kumpul > 50 ? 'text-amber-400' : 'text-red-400'">
          {{ stats?.persentase_kumpul || 0 }}%
        </div>
        <div class="text-[10px] text-slate-500">Persentase</div>
      </div>
      <div class="rounded-2xl border border-slate-200 p-4 text-center" style="background: var(--card)">
        <div class="font-bold text-2xl" :class="stats?.rata_rata_nilai >= 75 ? 'text-green-400' : stats?.rata_rata_nilai !== null && stats?.rata_rata_nilai !== undefined ? 'text-red-400' : 'text-slate-500'">
          {{ stats?.rata_rata_nilai ?? '-' }}
        </div>
        <div class="text-[10px] text-slate-500">Rata-rata Nilai</div>
      </div>
    </div>

    <!-- Students Table -->
    <div class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
      <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
        <div>
          <div class="font-bold text-sm">Daftar Siswa & Status Pengumpulan</div>
          <div class="text-xs text-slate-500">{{ kelas.nama_kelas }} — {{ students.length }} siswa</div>
        </div>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full">
          <thead>
            <tr class="text-left text-[10px] font-bold text-slate-500 uppercase tracking-wider bg-slate-100">
              <th class="px-4 py-3">No</th>
              <th class="px-4 py-3">Siswa</th>
              <th class="px-4 py-3">Status</th>
              <th class="px-4 py-3">File</th>
              <th class="px-4 py-3">Tgl Kumpul</th>
              <th class="px-4 py-3">Nilai</th>
              <th class="px-4 py-3">Feedback</th>
              <th class="px-4 py-3">Dinilai Oleh</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(s, idx) in students" :key="s.id" class="border-t border-slate-200 hover:bg-slate-100 transition-colors">
              <td class="px-4 py-3 text-sm text-slate-600">{{ idx + 1 }}</td>
              <td class="px-4 py-3">
                <div class="flex items-center gap-3">
                  <div class="w-8 h-8 rounded-lg flex items-center justify-center text-xs font-bold bg-slate-700 text-slate-700">
                    {{ s.nama.split(' ').map(w=>w[0]).slice(0,2).join('') }}
                  </div>
                  <div>
                    <div class="text-sm font-semibold text-slate-900">{{ s.nama }}</div>
                    <div class="text-[10px] text-slate-500 font-mono">{{ s.nis }}</div>
                  </div>
                </div>
              </td>
              <td class="px-4 py-3">
                <span v-if="!s.submission" class="px-2 py-1 rounded text-[10px] font-bold bg-red-500/20 text-red-400 border border-red-500/30">
                  BELUM KUMPUL
                </span>
                <span v-else :class="[
                      s.submission.status === 'TERKIRIM' && 'bg-amber-500/20 text-amber-400 border border-amber-500/30',
                      s.submission.status === 'DINILAI' && 'bg-green-500/20 text-green-400 border border-green-500/30',
                      s.submission.status === 'DITOLAK' && 'bg-rose-500/20 text-rose-400 border border-rose-500/30',
                    ]" class="px-2 py-1 rounded text-[10px] font-bold">
                  {{ s.submission.status }}
                </span>
              </td>
              <td class="px-4 py-3">
                <div v-if="s.submission" class="flex items-center gap-2">
                  <span class="text-xs">{{ s.submission.file_icon }}</span>
                  <span class="text-xs text-slate-700 truncate max-w-[150px]">{{ s.submission.file_name }}</span>
                  <span class="text-[10px] text-slate-500">({{ formatFileSize(s.submission.file_size) }})</span>
                </div>
                <span v-else class="text-slate-500 text-xs">-</span>
              </td>
              <td class="px-4 py-3 text-xs text-slate-600">
                {{ s.submission ? formatDateTime(s.submission.submitted_at) : '-' }}
              </td>
              <td class="px-4 py-3">
                <div v-if="s.submission && s.submission.status === 'DINILAI'" class="flex items-center gap-2">
                  <span class="font-bold text-lg" :class="s.submission.nilai >= 75 ? 'text-green-400' : 'text-red-400'">{{ s.submission.nilai }}</span>
                  <span class="text-[10px] text-slate-500">/100</span>
                </div>
                <span v-else-if="s.submission" class="text-slate-500 text-xs">Belum dinilai</span>
                <span v-else class="text-slate-500 text-xs">-</span>
              </td>
              <td class="px-4 py-3">
                <span v-if="s.submission && s.submission.feedback" class="text-xs text-slate-600 line-clamp-1 max-w-[120px] block">{{ s.submission.feedback }}</span>
                <span v-else class="text-slate-500 text-xs">-</span>
              </td>
              <td class="px-4 py-3 text-xs text-slate-600">
                {{ s.submission?.grader || '-' }}
                <div v-if="s.submission?.graded_at" class="text-[10px]">{{ formatDateTime(s.submission.graded_at) }}</div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Students Belum Kumpul Quick List -->
    <div v-if="belumKumpul.length > 0" class="rounded-2xl border border-amber-500/30 p-4 bg-amber-500/5">
      <div class="font-bold text-amber-400 mb-3 flex items-center gap-2">
        ⚠️ Siswa Belum Kumpul ({{ belumKumpul.length }})
      </div>
      <div class="flex flex-wrap gap-2">
        <span v-for="s in belumKumpul" :key="s.id" class="px-2 py-1 bg-slate-100 border border-slate-200 rounded-lg text-xs text-slate-700">
          {{ s.nama }} ({{ s.nis }})
        </span>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed } from 'vue';
import { Link } from '@inertiajs/vue3';

const props = defineProps({
  kelas: Object,
  assignment: Object,
  students: Array,
  stats: Object,
});

const belumKumpul = computed(() => props.students.filter(s => !s.submission));

const formatDateTime = (dt) => {
  if (!dt) return '-';
  const d = new Date(dt);
  return d.toLocaleDateString('id-ID', { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' }) + ' ' + d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
};

const formatFileSize = (bytes) => {
  if (!bytes) return '0 B';
  const k = 1024;
  const sizes = ['B', 'KB', 'MB', 'GB'];
  const i = Math.floor(Math.log(bytes) / Math.log(k));
  return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
};
</script>