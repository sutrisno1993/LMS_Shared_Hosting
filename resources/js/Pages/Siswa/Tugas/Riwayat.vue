<template>
  <Head title="Riwayat Pengumpulan Tugas" />

  <AppLayout
    title="Riwayat Pengumpulan Tugas"
    subtitle="Semua bukti tugas & penilaian yang pernah Anda kumpulkan"
  >
    <div class="max-w-5xl mx-auto space-y-5">
      <!-- Header -->
      <div class="flex items-center justify-between">
        <div>
          <h2 class="text-lg font-bold text-slate-900">📜 Riwayat Tugas</h2>
          <p class="text-xs text-slate-500">Semua tugas yang pernah dikumpulkan</p>
        </div>
        <Link :href="`/siswa/tugas`" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 hover:text-slate-900 text-xs font-bold rounded-lg border border-slate-200 transition-colors">
          ← Kembali ke Alur Belajar
        </Link>
      </div>

      <!-- Filter -->
      <div class="flex items-center gap-3 flex-wrap">
        <select v-model="filterMapel" @change="applyFilter"
                class="bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900 outline-none focus:border-indigo-500 min-w-[200px]">
          <option value="">Semua Mata Pelajaran</option>
          <option v-for="m in mapelList" :key="m.id_mapel" :value="m.id_mapel">
            {{ m.nama_mapel }}
          </option>
        </select>

        <select v-model="filterStatus" @change="applyFilter"
                class="bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900 outline-none focus:border-indigo-500 min-w-[150px]">
          <option value="">Semua Status</option>
          <option value="TERKIRIM">📤 Terkirim</option>
          <option value="DINILAI">✅ Dinilai</option>
          <option value="DITOLAK">❌ Perlu Perbaikan</option>
        </select>

        <input v-model="searchQuery" @input="applyFilter" type="text" placeholder="🔍 Cari judul tugas..."
               class="flex-1 min-w-[200px] bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900 outline-none focus:border-indigo-500">
      </div>

    <!-- List -->
    <div v-if="filteredSubmissions.length === 0" class="text-center py-10 text-slate-500 bg-slate-100 rounded-2xl border border-slate-200">
      <div class="text-4xl mb-2">📭</div>
      <div>Belum ada riwayat pengumpulan tugas.</div>
    </div>

    <div v-else class="space-y-3">
      <div v-for="sub in filteredSubmissions" :key="sub.id_pengumpulan"
           class="rounded-2xl border border-slate-200 p-4 transition-all hover:border-indigo-500/30"
           style="background: var(--card)">
        <div class="flex items-start justify-between gap-4">
          <div class="flex-1 min-w-0">
            <div class="flex items-center gap-3 flex-wrap mb-2">
              <span class="px-2.5 py-1 rounded-lg text-[10px] font-bold"
                    :class="sub.assignment.tipe === 'PROJECT' ? 'bg-amber-500/20 text-amber-400 border border-amber-500/30' : 'bg-sky-500/20 text-sky-400 border border-sky-500/30'">
                {{ sub.assignment.tipe }}
              </span>
              <span class="px-2.5 py-1 rounded-lg text-[10px] font-bold"
                    :class="[
                          sub.status === 'TERKIRIM' && 'bg-amber-500/20 text-amber-400 border border-amber-500/30',
                          sub.status === 'DINILAI' && 'bg-green-500/20 text-green-400 border border-green-500/30',
                          sub.status === 'DITOLAK' && 'bg-rose-500/20 text-rose-400 border border-rose-500/30',
                        ]">
                {{ sub.status }}
              </span>
              <span class="px-2.5 py-1 rounded-lg text-[10px] font-bold bg-indigo-500/20 text-indigo-400 border border-indigo-500/30">
                📚 {{ sub.assignment.subject?.nama_mapel }}
              </span>
            </div>
            <h3 class="font-bold text-slate-900 truncate">{{ sub.assignment.judul }}</h3>
            <div class="flex items-center gap-4 mt-2 text-[10px] text-slate-500">
              <span>👨‍🏫 {{ sub.assignment.teacher?.nama_guru }}</span>
              <span>📅 Deadline: {{ formatDateTime(sub.assignment.deadline) }}</span>
              <span>📤 Dikumpul: {{ formatDateTime(sub.submitted_at) }}</span>
            </div>
          </div>

          <div class="flex items-center gap-2 flex-shrink-0">
            <div v-if="sub.status === 'DINILAI'" class="flex items-center gap-2 px-3 py-1.5 rounded-lg"
                 :class="sub.nilai >= 75 ? 'bg-green-500/20 text-green-400 border border-green-500/30' : 'bg-rose-500/20 text-rose-400 border border-rose-500/30'">
              <span class="font-bold text-lg">{{ sub.nilai }}</span>
              <span class="text-xs text-slate-500">/100</span>
            </div>
            <Link :href="`/siswa/tugas/${sub.assignment.id_tugas}`"
                         class="px-3 py-1.5 bg-slate-100 hover:bg-slate-100 text-slate-700 hover:text-slate-900 text-xs font-bold rounded-lg border border-slate-200 transition-colors">
              Detail
            </Link>
          </div>
        </div>

        <!-- File info -->
        <div class="mt-3 pt-3 border-t border-slate-200 flex items-center gap-3 text-xs text-slate-600">
          <span>{{ sub.file_icon }} {{ sub.file_name }} ({{ formatFileSize(sub.file_size) }})</span>
          <span v-if="sub.feedback" class="line-clamp-1 max-w-[300px]">💬 {{ sub.feedback }}</span>
        </div>
      </div>
    </div>

    <!-- Pagination (simple) -->
    <div v-if="filteredSubmissions.length > 20" class="text-center text-xs text-slate-500">
      Menampilkan 20 terbaru dari {{ filteredSubmissions.length }} total.
    </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
  submissions: Array,
});

const filterMapel = ref('');
const filterStatus = ref('');
const searchQuery = ref('');

const page = usePage();

// Extract unique mapel from submissions
const mapelList = computed(() => {
  const seen = new Set();
  return props.submissions
    .filter(s => s.assignment?.subject?.id_mapel)
    .filter(s => {
      if (seen.has(s.assignment.subject.id_mapel)) return false;
      seen.add(s.assignment.subject.id_mapel);
      return true;
    })
    .map(s => s.assignment.subject);
});

const filteredSubmissions = computed(() => {
  let list = props.submissions;

  if (filterMapel.value) {
    list = list.filter(s => s.assignment.id_mapel == filterMapel.value);
  }

  if (filterStatus.value) {
    list = list.filter(s => s.status === filterStatus.value);
  }

  if (searchQuery.value) {
    const q = searchQuery.value.toLowerCase();
    list = list.filter(s =>
      s.assignment.judul.toLowerCase().includes(q) ||
      s.file_name.toLowerCase().includes(q)
    );
  }

  // Sort by submitted_at desc, limit 20 for performance
  return list
    .sort((a, b) => new Date(b.submitted_at) - new Date(a.submitted_at))
    .slice(0, 20);
});

const applyFilter = () => {
  // Reactive via computed
};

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