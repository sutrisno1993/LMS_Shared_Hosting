<template>
  <div class="space-y-5">
    <!-- Header -->
    <div>
      <h2 class="text-lg font-bold text-slate-900">📋 Rekap Tugas Kelas {{ kelas.nama_kelas }}</h2>
      <p class="text-xs text-slate-500">Monitor pengumpulan tugas semua mapel di kelas perwalian</p>
    </div>

    <!-- Summary Cards Per Mapel -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
      <div v-for="sum in summaryPerMapel" :key="sum.id_mapel"
           class="rounded-2xl border border-slate-200 p-4 transition-all hover:border-indigo-500/30"
           style="background: var(--card)">
        <div class="flex items-start justify-between">
          <div>
            <div class="font-bold text-slate-900">{{ sum.nama_mapel }}</div>
            <div class="text-xs text-slate-500">Guru: {{ sum.guru || '-' }}</div>
          </div>
          <span class="px-2 py-1 rounded-lg text-[10px] font-bold bg-indigo-500/20 text-indigo-400 border border-indigo-500/30">
            {{ sum.total_tugas }} Tugas
          </span>
        </div>
        <div class="grid grid-cols-2 gap-3 mt-4 text-center">
          <div class="p-2 rounded-xl bg-slate-100">
            <div class="font-bold text-lg text-emerald-400">{{ sum.persentase_kumpul }}%</div>
            <div class="text-[10px] text-slate-500">Kumpul</div>
          </div>
          <div class="p-2 rounded-xl bg-slate-100">
            <div class="font-bold text-lg" :class="sum.rata_rata_nilai >= 75 ? 'text-green-400' : sum.rata_rata_nilai !== null && sum.rata_rata_nilai !== undefined ? 'text-red-400' : 'text-slate-500'">
              {{ sum.rata_rata_nilai ?? '-' }}
            </div>
            <div class="text-[10px] text-slate-500">Avg Nilai</div>
          </div>
        </div>
        <div class="mt-3 text-xs text-slate-600">
          {{ sum.total_pengumpulan }}/{{ sum.total_tugas * sum.total_siswa }} pengumpulan
        </div>
      </div>
    </div>

    <!-- Filters -->
    <div class="flex items-center gap-3 flex-wrap">
      <select v-model="filterMapel" @change="onFilterChange"
              class="bg-black/50 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900 outline-none focus:border-indigo-500 min-w-[200px]">
        <option value="">Semua Mata Pelajaran</option>
        <option v-for="m in mapelList" :key="m.id_mapel" :value="m.id_mapel">
          {{ m.nama_mapel }}
        </option>
      </select>

      <select v-model="filterStatus" @change="onFilterChange"
              class="bg-black/50 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900 outline-none focus:border-indigo-500 min-w-[150px]">
        <option value="">Semua Status</option>
        <option value="AKTIF">✅ Aktif</option>
        <option value="SELESAI">✅ Selesai</option>
        <option value="DITUTUP">🔒 Ditutup</option>
      </select>
    </div>

    <!-- Assignments Table -->
    <div class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
      <div class="overflow-x-auto">
        <table class="w-full">
          <thead>
            <tr class="text-left text-[10px] font-bold text-slate-500 uppercase tracking-wider bg-slate-100">
              <th class="px-4 py-3">Tugas</th>
              <th class="px-4 py-3">Mapel</th>
              <th class="px-4 py-3">Guru</th>
              <th class="px-4 py-3">Deadline</th>
              <th class="px-4 py-3">Status</th>
              <th class="px-4 py-3">Kumpul</th>
              <th class="px-4 py-3">Avg Nilai</th>
              <th class="px-4 py-3">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="a in assignments" :key="a.id_tugas" class="border-t border-slate-200 hover:bg-slate-100 transition-colors">
              <td class="px-4 py-3">
                <div class="font-semibold text-slate-900 truncate max-w-[200px]">{{ a.judul }}</div>
                <div class="text-[10px] text-slate-500">{{ a.tipe }} • {{ a.max_file_mb }}MB</div>
              </td>
              <td class="px-4 py-3 text-sm">
                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-500/20 text-indigo-400">{{ a.subject?.nama_mapel }}</span>
              </td>
              <td class="px-4 py-3 text-sm text-slate-700">{{ a.guru_nama || '-' }}</td>
              <td class="px-4 py-3 text-xs text-slate-600">{{ formatDateTime(a.deadline) }}</td>
              <td class="px-4 py-3">
                <span class="px-2 py-1 rounded text-[10px] font-bold"
                      :class="[
                            a.status === 'AKTIF' && 'bg-green-500/20 text-green-400',
                            a.status === 'DRAFT' && 'bg-slate-500/20 text-slate-600',
                            a.status === 'SELESAI' && 'bg-blue-500/20 text-blue-400',
                            a.status === 'DITUTUP' && 'bg-red-500/20 text-red-400',
                      ]">
                  {{ a.status }}
                </span>
              </td>
              <td class="px-4 py-3">
                <div v-if="a.submission_stats" class="flex items-center gap-1">
                  <span class="font-bold" :class="a.submission_stats.persentase_kumpul === 100 ? 'text-green-400' : a.submission_stats.persentase_kumpul > 50 ? 'text-amber-400' : 'text-red-400'">
                    {{ a.submission_stats.persentase_kumpul }}%
                  </span>
                  <span class="text-[10px] text-slate-500">({{ a.submission_stats.sudah_kumpul }}/{{ a.submission_stats.total_siswa }})</span>
                </div>
                <span v-else class="text-slate-500 text-xs">-</span>
              </td>
              <td class="px-4 py-3">
                <span v-if="a.submission_stats?.rata_rata_nilai !== null && a.submission_stats?.rata_rata_nilai !== undefined" :class="a.submission_stats.rata_rata_nilai >= 75 ? 'text-green-400' : 'text-red-400'" class="font-bold">
                  {{ a.submission_stats.rata_rata_nilai }}
                </span>
                <span v-else class="text-slate-500 text-xs">-</span>
              </td>
              <td class="px-4 py-3">
                <Link :href="`/walikelas/tugas/${a.id_tugas}`"
                             class="px-3 py-1.5 bg-indigo-500/20 hover:bg-indigo-500/30 text-indigo-400 text-xs font-bold rounded-lg border border-indigo-500/20 transition-colors flex items-center gap-1">
                  👁️ Detail
                </Link>
                <a :href="`/walikelas/tugas/${a.id_tugas}/export`"
                   class="px-3 py-1.5 bg-green-500/20 hover:bg-green-500/30 text-green-400 text-xs font-bold rounded-lg border border-green-500/20 transition-colors flex items-center gap-1">
                  📥 CSV
                </a>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="assignments.length === 0" class="text-center py-10 text-slate-500">
        Tidak ada tugas untuk filter ini.
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';

const props = defineProps({
  kelas: Object,
  assignments: Array,
  summaryPerMapel: Array,
  mapelList: Array,
  filters: Object,
});

const filterMapel = ref(props.filters?.id_mapel || '');
const filterStatus = ref(props.filters?.status || '');

const page = usePage();

const onFilterChange = () => {
  router.get('/walikelas/tugas', {
    id_mapel: filterMapel.value || null,
    status: filterStatus.value || null,
  }, { preserveState: true, preserveScroll: true });
};

watch(() => props.filters, (val) => {
  filterMapel.value = val?.id_mapel || '';
  filterStatus.value = val?.status || '';
});
</script>