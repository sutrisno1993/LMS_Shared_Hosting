<template>
  <div class="space-y-5">
    <!-- Header -->
    <div>
      <h2 class="text-lg font-bold text-slate-900">📋 Tugas Saya</h2>
      <p class="text-xs text-slate-500">Kelola pengumpulan tugas harian & project</p>
    </div>

    <!-- Filter Mapel -->
    <div class="flex items-center gap-3 flex-wrap">
      <select v-model="localSelectedMapel" @change="onFilterChange"
              class="bg-black/50 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900 outline-none focus:border-indigo-500 min-w-[200px]">
        <option value="">Semua Mata Pelajaran</option>
        <option v-for="m in mapelList" :key="m.id_mapel" :value="m.id_mapel">
          {{ m.nama_mapel }}
        </option>
      </select>

      <div class="flex gap-2 ml-auto">
        <button @click="activeTab = 'aktif'" :class="tabClass('aktif')" class="px-3 py-1.5 rounded-lg text-xs font-bold transition-colors">
          📝 Aktif ({{ countAktif }})
        </button>
        <button @click="activeTab = 'selesai'" :class="tabClass('selesai')" class="px-3 py-1.5 rounded-lg text-xs font-bold transition-colors">
          ✅ Selesai ({{ countSelesai }})
        </button>
        <button @click="activeTab = 'dinilai'" :class="tabClass('dinilai')" class="px-3 py-1.5 rounded-lg text-xs font-bold transition-colors">
          📊 Dinilai ({{ countDinilai }})
        </button>
        <Link :href="`/siswa/tugas/riwayat`" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-100 text-slate-700 hover:text-slate-900 text-xs font-bold rounded-lg border border-slate-200 transition-colors">
          📜 Riwayat
        </Link>
      </div>
    </div>

    <!-- Assignments List -->
    <div v-if="filteredAssignments.length === 0" class="text-center py-10 text-slate-500 bg-slate-100 rounded-2xl border border-slate-200">
      <div class="text-4xl mb-2">📭</div>
      <div>Tidak ada tugas {{ activeTab === 'aktif' ? 'aktif' : activeTab === 'selesai' ? 'selesai' : 'dinilai' }} untuk saat ini.</div>
    </div>

    <div v-else class="space-y-3">
      <div v-for="a in filteredAssignments" :key="a.id_tugas"
           class="rounded-2xl border border-slate-200 p-4 transition-all hover:border-indigo-500/30"
           style="background: var(--card)">
        <div class="flex items-start justify-between gap-4">
          <div class="flex-1 min-w-0">
            <div class="flex items-center gap-3 flex-wrap mb-2">
              <span class="px-2.5 py-1 rounded-lg text-[10px] font-bold"
                    :class="a.tipe === 'PROJECT' ? 'bg-amber-500/20 text-amber-400 border border-amber-500/30' : 'bg-sky-500/20 text-sky-400 border border-sky-500/30'">
                {{ a.tipe }}
              </span>
              <span v-if="a.my_submission" class="px-2.5 py-1 rounded-lg text-[10px] font-bold"
                    :class="[
                          a.my_submission.status === 'TERKIRIM' && 'bg-amber-500/20 text-amber-400 border border-amber-500/30',
                          a.my_submission.status === 'DINILAI' && 'bg-green-500/20 text-green-400 border border-green-500/30',
                          a.my_submission.status === 'DITOLAK' && 'bg-rose-500/20 text-rose-400 border border-rose-500/30',
                        ]">
                {{ a.my_submission.status }}
              </span>
              <span v-else class="px-2.5 py-1 rounded-lg text-[10px] font-bold bg-red-500/20 text-red-400 border border-red-500/30">
                BELUM KUMPUL
              </span>
              <span v-if="a.is_overdue" class="px-2.5 py-1 rounded-lg text-[10px] font-bold bg-rose-500/20 text-rose-400 border border-rose-500/30 animate-pulse">
                ⏰ LEWAT DEADLINE
              </span>
              <span v-else-if="a.time_remaining" class="text-xs text-slate-600">
                ⏳ {{ a.time_remaining }}
              </span>
            </div>
            <h3 class="font-bold text-slate-900 truncate">{{ a.judul }}</h3>
            <p v-if="a.deskripsi" class="text-xs text-slate-500 mt-1 line-clamp-2">{{ a.deskripsi }}</p>
            <div class="flex items-center gap-4 mt-2 text-[10px] text-slate-500">
              <span>📚 {{ a.subject?.nama_mapel }}</span>
              <span>👨‍🏫 {{ a.teacher?.nama_guru }}</span>
              <span>📅 Deadline: {{ formatDateTime(a.deadline) }}</span>
              <span>📁 Max: {{ a.max_file_mb }}MB</span>
            </div>
          </div>

          <div class="flex items-center gap-2 flex-shrink-0">
            <Link :href="`/siswa/tugas/${a.id_tugas}`"
                         class="px-3 py-1.5 text-xs font-bold rounded-lg transition-colors"
                         :class="a.my_submission ? 'bg-green-500/20 text-green-400 hover:bg-green-500/30 border border-green-500/20' : 'bg-indigo-500/20 text-indigo-400 hover:bg-indigo-500/30 border border-indigo-500/20'">
              {{ a.my_submission ? '📄 Lihat' : (a.can_submit ? '📤 Kumpulkan' : '👁️ Detail') }}
            </Link>
          </div>
        </div>

        <!-- Quick preview if submitted -->
        <div v-if="a.my_submission" class="mt-3 pt-3 border-t border-slate-200 flex items-center gap-3 text-xs">
          <span class="flex items-center gap-1">
            {{ a.my_submission.file_icon }} {{ a.my_submission.file_name }}
          </span>
          <span class="text-slate-500">•</span>
          <span>Dikumpul: {{ formatDateTime(a.my_submission.submitted_at) }}</span>
          <span v-if="a.my_submission.nilai !== null" class="flex items-center gap-1" :class="a.my_submission.nilai >= 75 ? 'text-green-400' : 'text-red-400'">
            📊 Nilai: {{ a.my_submission.nilai }}/100
          </span>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';

const props = defineProps({
  assignments: Array,
  mapelList: Array,
  selectedMapel: [String, Number],
});

const activeTab = ref('aktif');
const localSelectedMapel = ref(props.selectedMapel || '');

const page = usePage();

const onFilterChange = () => {
  router.get('/siswa/tugas', {
    id_mapel: localSelectedMapel.value || null,
  }, { preserveState: true, preserveScroll: true });
};

const filteredAssignments = computed(() => {
  let list = props.assignments;

  if (localSelectedMapel.value) {
    list = list.filter(a => a.id_mapel == localSelectedMapel.value);
  }

  if (activeTab.value === 'aktif') {
    list = list.filter(a => !a.my_submission || a.my_submission.status === 'TERKIRIM');
  } else if (activeTab.value === 'selesai') {
    list = list.filter(a => a.my_submission && a.my_submission.status === 'DINILAI');
  } else if (activeTab.value === 'dinilai') {
    list = list.filter(a => a.my_submission && a.my_submission.status === 'DINILAI');
  }

  // Sort: overdue first, then by deadline
  return list.sort((a, b) => {
    if (a.is_overdue && !b.is_overdue) return -1;
    if (!a.is_overdue && b.is_overdue) return 1;
    return new Date(a.deadline) - new Date(b.deadline);
  });
});

const countAktif = computed(() => props.assignments.filter(a => !a.my_submission || a.my_submission.status === 'TERKIRIM').length);
const countSelesai = computed(() => props.assignments.filter(a => a.my_submission && a.my_submission.status === 'DINILAI').length);
const countDinilai = computed(() => props.assignments.filter(a => a.my_submission && a.my_submission.status === 'DINILAI').length);

const tabClass = (tab) => [
  activeTab.value === tab
    ? 'bg-indigo-500/20 text-indigo-400 border border-indigo-500/30'
    : 'bg-slate-100 text-slate-600 hover:text-slate-900 hover:bg-slate-100 border border-slate-200',
];

const formatDateTime = (dt) => {
  if (!dt) return '-';
  const d = new Date(dt);
  return d.toLocaleDateString('id-ID', { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' }) + ' ' + d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
};

watch(() => props.selectedMapel, (val) => {
  localSelectedMapel.value = val || '';
});
</script>