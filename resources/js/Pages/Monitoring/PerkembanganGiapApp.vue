<template>
  <Head :title="pageTitle" />

  <AppLayout
    :title="pageTitle"
    :subtitle="pageSubtitle"
  >
    <div class="space-y-6 max-w-7xl">
      <!-- Empty state jika guru bukan wali kelas -->
      <div v-if="mode === 'walikelas' && !kelas" class="rounded-2xl border border-amber-500/30 bg-amber-500/10 p-6 text-center">
        <div class="text-lg font-bold text-amber-500">Anda Belum Ditugaskan Sebagai Wali Kelas</div>
        <p class="text-xs text-slate-600 mt-1">Hubungi Admin Kurikulum untuk menautkan kelas perwalian Anda.</p>
      </div>

      <template v-else>
        <!-- KPI Cards -->
        <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
          <div class="rounded-2xl border border-slate-200 bg-[#f1f5f9] p-4">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Siswa Terpantau</div>
            <div class="text-2xl font-extrabold text-slate-900 mt-1 tabular-nums">{{ summary.total_siswa }}</div>
            <div class="text-[11px] text-slate-500 mt-1 tabular-nums">{{ summary.siswa_aktif_giap }} sudah berlatih</div>
          </div>
          <div class="rounded-2xl border border-slate-200 bg-[#f1f5f9] p-4">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Sesi GiapApp</div>
            <div class="text-2xl font-extrabold text-indigo-600 mt-1 tabular-nums">{{ summary.total_sesi }}</div>
            <div class="text-[11px] text-slate-500 mt-1 tabular-nums">{{ summary.total_lulus }} sesi lulus</div>
          </div>
          <div class="rounded-2xl border border-slate-200 bg-[#f1f5f9] p-4">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Tingkat Kelulusan</div>
            <div class="text-2xl font-extrabold text-emerald-600 mt-1 tabular-nums">
              {{ summary.total_sesi > 0 ? Math.round((summary.total_lulus / summary.total_sesi) * 100) : 0 }}%
            </div>
            <div class="text-[11px] text-slate-500 mt-1">Pembukaan level otomatis</div>
          </div>
          <div class="rounded-2xl border border-slate-200 bg-[#f1f5f9] p-4">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Rata-Rata Skor</div>
            <div class="text-2xl font-extrabold text-slate-900 mt-1 tabular-nums">{{ summary.rata_skor }}</div>
            <div class="text-[11px] text-slate-500 mt-1">Skala 0 – 100</div>
          </div>
          <div class="rounded-2xl border border-slate-200 bg-[#f1f5f9] p-4 col-span-2 lg:col-span-1">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Pelanggaran Fokus</div>
            <div class="text-2xl font-extrabold mt-1 tabular-nums" :class="summary.total_pelanggaran > 0 ? 'text-amber-600' : 'text-emerald-600'">
              {{ summary.total_pelanggaran }}x
            </div>
            <div class="text-[11px] text-slate-500 mt-1">Catatan anti-curang</div>
          </div>
        </div>

        <!-- Filter & Export Bar -->
        <div class="rounded-2xl border border-slate-200 bg-[#f1f5f9] p-4 flex flex-wrap items-center justify-between gap-3">
          <div class="flex flex-wrap items-center gap-2.5">
            <select v-if="mode === 'admin'" v-model="filterForm.shift" @change="applyFilters" class="bg-[#ffffff] border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900 outline-none">
              <option value="">Semua Shift</option>
              <option value="PAGI">Shift Pagi</option>
              <option value="SIANG">Shift Siang</option>
            </select>

            <select v-if="mode === 'admin'" v-model="filterForm.id_kelas" @change="applyFilters" class="bg-[#ffffff] border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900 outline-none">
              <option value="">Semua Kelas</option>
              <option v-for="cls in classes" :key="cls.id_kelas" :value="String(cls.id_kelas)">
                {{ cls.nama_kelas }} ({{ cls.shift_operasional || 'PAGI' }})
              </option>
            </select>

            <input
              v-model="filterForm.search"
              @keyup.enter="applyFilters"
              type="text"
              placeholder="Cari nama atau NIS siswa..."
              class="bg-[#ffffff] border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900 outline-none w-56"
            />
            <button @click="applyFilters" class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold cursor-pointer">
              Filter
            </button>
          </div>

          <a :href="exportUrl" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold inline-flex items-center gap-1.5">
            <NavIcon name="download" :size="14" /> Export Rekap CSV
          </a>
        </div>

        <!-- Tabel Progres 5 Kategori per Siswa -->
        <div class="rounded-2xl border border-slate-200 bg-[#f1f5f9] overflow-hidden">
          <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between bg-slate-100">
            <h3 class="font-bold text-sm text-slate-900">Peta Level 5 Kategori Siswa ({{ students.length }} siswa)</h3>
            <span class="text-[11px] text-slate-500">Klik "Rincian" untuk melihat riwayat Sprint & AKM siswa</span>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
              <thead>
                <tr class="bg-black/15 border-b border-slate-200 text-[10px] font-bold text-slate-600 uppercase tracking-wider">
                  <th class="px-4 py-3">Siswa & Kelas</th>
                  <th v-for="cat in categories" :key="cat.slug" class="px-3 py-3 text-center">{{ cat.nama }}</th>
                  <th class="px-3 py-3 text-center">Sesi / Lulus</th>
                  <th class="px-3 py-3 text-center">Rata Skor</th>
                  <th class="px-3 py-3 text-center">Anti-Curang</th>
                  <th class="px-4 py-3 text-center">Aksi</th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="students.length === 0">
                  <td colspan="10" class="px-4 py-8 text-center text-xs text-slate-500">Tidak ada data siswa yang sesuai filter.</td>
                </tr>
                <tr v-for="st in students" :key="st.id_siswa" class="border-b border-slate-200 hover:bg-slate-100/70 transition-colors">
                  <td class="px-4 py-3">
                    <div class="text-sm font-semibold text-slate-900">{{ st.nama }}</div>
                    <div class="text-[11px] text-slate-500">
                      {{ st.nis }} • {{ st.nama_kelas }}
                      <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] font-bold" :class="st.shift === 'SIANG' ? 'bg-indigo-500/15 text-indigo-600' : 'bg-sky-500/15 text-sky-700'">
                        {{ st.shift }}
                      </span>
                    </div>
                  </td>
                  <td v-for="cat in categories" :key="cat.slug" class="px-3 py-3 text-center tabular-nums">
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-bold"
                      :class="(st.levels[cat.slug]?.highest_passed_level || 0) > 0 ? 'bg-emerald-500/15 text-emerald-700' : 'bg-slate-200 text-slate-700'">
                      L{{ st.levels[cat.slug]?.current_level || 1 }}
                    </span>
                    <div class="text-[10px] text-slate-500 mt-0.5">
                      {{ st.levels[cat.slug]?.total_lulus || 0 }}/{{ st.levels[cat.slug]?.total_sesi || 0 }}
                    </div>
                  </td>
                  <td class="px-3 py-3 text-center text-xs font-semibold text-slate-800 tabular-nums">
                    {{ st.total_lulus }} / {{ st.total_sesi }}
                  </td>
                  <td class="px-3 py-3 text-center text-sm font-bold text-slate-900 tabular-nums">
                    {{ st.rata_skor !== null ? st.rata_skor : '-' }}
                  </td>
                  <td class="px-3 py-3 text-center tabular-nums">
                    <span v-if="st.total_pelanggaran === 0" class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-500/15 text-emerald-700">Bersih</span>
                    <span v-else class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-500/20 text-amber-700">{{ st.total_pelanggaran }}x</span>
                  </td>
                  <td class="px-4 py-3 text-center">
                    <button @click="selectedStudent = st" class="px-2.5 py-1 rounded-lg bg-indigo-500/15 hover:bg-indigo-500/25 text-indigo-700 text-xs font-semibold cursor-pointer">
                      Rincian
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Aktivitas Sesi Terbaru yang Masuk dari GiapApp -->
        <div class="rounded-2xl border border-slate-200 bg-[#f1f5f9] overflow-hidden">
          <div class="px-5 py-3.5 border-b border-slate-200 bg-slate-100">
            <h3 class="font-bold text-sm text-slate-900">Riwayat Sesi Terbaru dari GiapApp</h3>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
              <thead>
                <tr class="bg-black/15 border-b border-slate-200 text-[10px] font-bold text-slate-600 uppercase tracking-wider">
                  <th class="px-4 py-3">Tanggal</th>
                  <th class="px-4 py-3">Siswa & Kelas</th>
                  <th class="px-4 py-3">Kategori & Level</th>
                  <th class="px-4 py-3">Babak 1 Sprint</th>
                  <th class="px-4 py-3 text-center">Skor</th>
                  <th class="px-4 py-3 text-center">Anti-Curang</th>
                  <th class="px-4 py-3 text-center">Status</th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="recentSessions.length === 0">
                  <td colspan="7" class="px-4 py-8 text-center text-xs text-slate-500">Belum ada hasil latihan yang tersinkron dari GiapApp.</td>
                </tr>
                <tr v-for="s in recentSessions" :key="s.id" class="border-b border-slate-200 hover:bg-slate-100/70">
                  <td class="px-4 py-3 text-xs text-slate-600 tabular-nums">{{ s.tanggal }}</td>
                  <td class="px-4 py-3">
                    <div class="text-xs font-semibold text-slate-900">{{ s.nama_siswa }}</div>
                    <div class="text-[10px] text-slate-500">{{ s.nis }} • {{ s.nama_kelas }} ({{ s.shift }})</div>
                  </td>
                  <td class="px-4 py-3 text-xs font-semibold text-slate-800">{{ s.kategori_nama }} • L{{ s.level_angka }}</td>
                  <td class="px-4 py-3 text-xs text-slate-600 tabular-nums">
                    <span v-if="s.sprint_summary" class="inline-flex items-center gap-1">
                      <NavIcon name="bolt" :size="13" class="text-amber-500" />
                      {{ s.sprint_summary.jumlah_benar }}/{{ s.sprint_summary.jumlah_soal }}
                      ({{ ((s.sprint_summary.rata_respon_ms || 0) / 1000).toFixed(1) }} dtk/soal)
                    </span>
                    <span v-else class="text-slate-400">-</span>
                  </td>
                  <td class="px-4 py-3 text-center text-xs font-bold text-slate-900 tabular-nums">
                    {{ s.skor }} <span class="text-[10px] font-normal text-slate-500">({{ s.jumlah_benar }}/{{ s.jumlah_soal }})</span>
                  </td>
                  <td class="px-4 py-3 text-center tabular-nums">
                    <span v-if="s.pelanggaran_count === 0" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-500/15 text-emerald-700">
                      <NavIcon name="check" :size="11" /> Bersih
                    </span>
                    <span v-else class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-red-500/15 text-red-700">
                      <NavIcon name="alert" :size="11" /> {{ s.pelanggaran_count }}x
                    </span>
                  </td>
                  <td class="px-4 py-3 text-center">
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                      :class="s.status === 'LULUS' ? 'bg-emerald-500/15 text-emerald-700' : 'bg-red-500/15 text-red-700'">
                      {{ s.status }}
                    </span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </template>

      <!-- Modal Rincian Individu Siswa -->
      <div v-if="selectedStudent" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4" @click.self="selectedStudent = null">
        <div class="bg-[#ffffff] border border-slate-200 rounded-2xl max-w-2xl w-full max-h-[85vh] overflow-y-auto p-6 space-y-4">
          <div class="flex items-start justify-between gap-3 border-b border-slate-200 pb-3">
            <div>
              <h3 class="text-base font-bold text-slate-900">{{ selectedStudent.nama }}</h3>
              <p class="text-xs text-slate-500">NIS: {{ selectedStudent.nis }} • {{ selectedStudent.nama_kelas }} • Shift {{ selectedStudent.shift }}</p>
            </div>
            <button @click="selectedStudent = null" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-bold cursor-pointer inline-flex items-center gap-1">
              <NavIcon name="x" :size="13" /> Tutup
            </button>
          </div>

          <div class="grid grid-cols-2 sm:grid-cols-5 gap-2">
            <div v-for="cat in categories" :key="cat.slug" class="p-2.5 rounded-xl border border-slate-200 bg-slate-50 text-center tabular-nums">
              <div class="text-[10px] font-bold text-slate-500 uppercase">{{ cat.nama }}</div>
              <div class="text-base font-extrabold text-indigo-600 mt-0.5">Level {{ selectedStudent.levels[cat.slug]?.current_level || 1 }}</div>
              <div class="text-[10px] text-slate-500">Lulus {{ selectedStudent.levels[cat.slug]?.total_lulus || 0 }}x</div>
            </div>
          </div>

          <div>
            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">Riwayat Sesi Terakhir</h4>
            <div v-if="selectedStudent.riwayat.length === 0" class="text-xs text-slate-500 py-4 text-center">Belum ada sesi tercatat.</div>
            <div v-else class="space-y-2">
              <div v-for="r in selectedStudent.riwayat" :key="r.id" class="p-3 rounded-xl border border-slate-200 bg-slate-50 flex items-center justify-between gap-2 text-xs">
                <div>
                  <div class="font-bold text-slate-900">{{ r.kategori_nama }} • Level {{ r.level_angka }}</div>
                  <div class="text-[11px] text-slate-500 tabular-nums flex flex-wrap items-center gap-1">
                    <span>{{ r.tanggal }} • Benar {{ r.jumlah_benar }}/{{ r.jumlah_soal }}</span>
                    <span v-if="r.sprint_summary" class="inline-flex items-center gap-1">
                      • <NavIcon name="bolt" :size="12" class="text-amber-500" /> Sprint {{ r.sprint_summary.jumlah_benar }}/{{ r.sprint_summary.jumlah_soal }} (Streak {{ r.sprint_summary.streak_tertinggi }})
                    </span>
                  </div>
                </div>
                <div class="text-right tabular-nums">
                  <div class="font-extrabold text-slate-900">{{ r.skor }}</div>
                  <span class="px-2 py-0.5 rounded-full text-[10px] font-bold" :class="r.status === 'LULUS' ? 'bg-emerald-500/15 text-emerald-700' : 'bg-red-500/15 text-red-700'">
                    {{ r.status }}
                  </span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { computed, reactive, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import NavIcon from '@/Components/NavIcon.vue';

const props = defineProps({
  mode: { type: String, default: 'admin' },
  kelas: { type: Object, default: null },
  classes: { type: Array, default: () => [] },
  categories: { type: Array, default: () => [] },
  filters: { type: Object, default: () => ({ shift: '', id_kelas: '', search: '' }) },
  summary: { type: Object, default: () => ({}) },
  students: { type: Array, default: () => [] },
  recentSessions: { type: Array, default: () => [] },
});

const filterForm = reactive({
  shift: props.filters.shift || '',
  id_kelas: props.filters.id_kelas || '',
  search: props.filters.search || '',
});

const selectedStudent = ref(null);

const pageTitle = computed(() =>
  props.mode === 'walikelas'
    ? `Perkembangan GiapApp — ${props.kelas?.nama_kelas || 'Wali Kelas'}`
    : 'Laporan Perkembangan GiapApp (Sekolah)'
);

const pageSubtitle = computed(() =>
  props.mode === 'walikelas'
    ? 'Pantau progres level 5 kategori, kecepatan Sprint Numerasi, dan kepatuhan fokus siswa di kelas perwalian'
    : 'Monitoring perkembangan latihan harian GiapApp lintas shift dan kelas hasil sinkronisasi otomatis'
);

const basePath = computed(() =>
  props.mode === 'walikelas' ? '/walikelas/perkembangan-giapapp' : '/admin/perkembangan-giapapp'
);

const exportUrl = computed(() => {
  const qs = new URLSearchParams();
  if (filterForm.shift) qs.set('shift', filterForm.shift);
  if (filterForm.id_kelas) qs.set('id_kelas', filterForm.id_kelas);
  if (filterForm.search) qs.set('search', filterForm.search);
  const str = qs.toString();
  return `${basePath.value}/export${str ? `?${str}` : ''}`;
});

function applyFilters() {
  router.get(basePath.value, {
    ...(props.mode === 'admin' && filterForm.shift ? { shift: filterForm.shift } : {}),
    ...(props.mode === 'admin' && filterForm.id_kelas ? { id_kelas: filterForm.id_kelas } : {}),
    ...(filterForm.search ? { search: filterForm.search } : {}),
  }, { preserveState: true, replace: true });
}
</script>
