<template>
  <Head title="Monitoring Pembelajaran & Nilai CP–TP" />

  <AppLayout
    title="Monitoring Pembelajaran & Nilai"
    :subtitle="dashboard.scope_mode === 'WALIKELAS'
      ? 'Pantau progres pengumpulan, penilaian guru, dan capaian TP kelas perwalian Anda (Baca-Saja)'
      : 'Pantau kelengkapan perangkat CP–TP, progres penilaian guru, dan capaian kompetensi sesuai cakupan kewenangan (Baca-Saja)'"
  >
    <div class="space-y-6">
      <!-- FILTER & METADATA BAR -->
      <div class="rounded-2xl border border-slate-200 p-4 sm:p-5 space-y-4" style="background: var(--card)">
        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
          <div class="flex flex-wrap items-center gap-2">
            <span class="px-2.5 py-1 rounded-full font-extrabold bg-indigo-500/15 text-indigo-500 border border-indigo-500/30">
              👁️ MODE MONITORING BACA-SAJA
            </span>
            <span class="text-slate-500">
              Kebijakan: <strong>{{ dashboard.policy_version }}</strong> • Diperbarui: <strong>{{ dashboard.generated_at }}</strong>
            </span>
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <button
              type="button"
              @click="refreshData"
              class="px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-100 border border-slate-200 text-slate-700 hover:text-slate-900 cursor-pointer"
            >
              🔄 Segarkan Data
            </button>
            <a
              :href="computedExportHref"
              class="px-3.5 py-1.5 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-500 text-white shadow-sm"
            >
              📥 Ekspor CSV/Excel Sesuai Filter
            </a>
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
          <div>
            <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Tahun Ajaran</label>
            <input v-model="flt.academic_year" @change="applyFilters" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900" />
          </div>

          <div>
            <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Semester</label>
            <select v-model="flt.semester" @change="applyFilters" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900">
              <option value="GANJIL">Semester Ganjil</option>
              <option value="GENAP">Semester Genap</option>
            </select>
          </div>

          <div>
            <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Kelas</label>
            <select
              v-model="flt.id_kelas"
              :disabled="dashboard.scope_mode === 'WALIKELAS'"
              @change="applyFilters"
              class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900 disabled:opacity-70"
            >
              <option v-if="dashboard.scope_mode !== 'WALIKELAS'" value="">Semua Kelas Cakupan</option>
              <option v-for="c in dashboard.allowed_classes" :key="c.id_kelas" :value="c.id_kelas">
                {{ c.nama_kelas }}
              </option>
            </select>
          </div>

          <div>
            <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Mata Pelajaran</label>
            <select v-model="flt.id_mapel" @change="applyFilters" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900">
              <option value="">Semua Mapel</option>
              <option v-for="s in subjects" :key="s.id_mapel" :value="s.id_mapel">{{ s.nama_mapel }}</option>
            </select>
          </div>

          <div>
            <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Guru Pengampu</label>
            <select v-model="flt.id_guru" @change="applyFilters" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900">
              <option value="">Semua Guru</option>
              <option v-for="g in teachers" :key="g.id_guru" :value="g.id_guru">{{ g.nama_guru }}</option>
            </select>
          </div>

          <div>
            <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Status Kelengkapan</label>
            <select v-model="flt.status_kelengkapan" @change="applyFilters" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900">
              <option value="">Semua Status</option>
              <option value="BELUM_ISI_PERANGKAT">Belum Isi Perangkat Sama Sekali (0 CP)</option>
              <option value="MENUNGGU_NILAI">Ada Tugas Menunggu Dinilai</option>
              <option value="BELUM_LENGKAP">Perangkat / Penilaian Belum Lengkap</option>
              <option value="LENGKAP">Lengkap &amp; Ternilai</option>
            </select>
          </div>
        </div>
      </div>

      <!-- =========================================================================
           3 PANEL UTAMA YANG DIPISAHKAN (TIDAK DIGABUNG JADI 1 PERSENTASE)
           ========================================================================= -->
      <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <!-- PANEL 1: AKTIVITAS PENGUMPULAN SISWA -->
        <div class="rounded-2xl border border-slate-200 p-5 space-y-3" style="background: var(--card)">
          <div class="flex items-center justify-between">
            <h3 class="text-xs font-extrabold text-sky-600 uppercase tracking-wider">1. Aktivitas Pengumpulan Siswa</h3>
            <span class="text-lg">📤</span>
          </div>

          <div v-if="dashboard.panel_aktivitas.pasangan_wajib_total === 0" class="py-3">
            <div class="text-lg font-extrabold text-slate-600">Belum ada tugas</div>
            <div class="text-xs text-slate-500">Belum ada tugas wajib yang dipublikasikan pada cakupan ini.</div>
          </div>
          <div v-else class="space-y-1">
            <div class="text-2xl font-black text-slate-900">
              {{ dashboard.panel_aktivitas.persentase_kumpul }}%
              <span class="text-xs font-semibold text-slate-500">
                ({{ dashboard.panel_aktivitas.sudah_dikumpulkan }} / {{ dashboard.panel_aktivitas.pasangan_wajib_total }} pasangan siswa–tugas)
              </span>
            </div>
          </div>

          <div class="grid grid-cols-3 gap-2 pt-2 border-t border-slate-200 text-center text-xs">
            <div class="p-2 rounded-xl bg-slate-100">
              <div class="font-black text-slate-800">{{ dashboard.panel_aktivitas.belum_dikumpulkan }}</div>
              <div class="text-[10px] text-slate-500">Belum Kumpul</div>
            </div>
            <div class="p-2 rounded-xl bg-amber-500/10">
              <div class="font-black text-amber-500">{{ dashboard.panel_aktivitas.terlambat }}</div>
              <div class="text-[10px] text-slate-500">Terlambat</div>
            </div>
            <div class="p-2 rounded-xl bg-indigo-500/10">
              <div class="font-black text-indigo-500">{{ dashboard.panel_aktivitas.perlu_perbaikan }}</div>
              <div class="text-[10px] text-slate-500">Perlu Revisi</div>
            </div>
          </div>
        </div>

        <!-- PANEL 2: PROGRES PENILAIAN GURU & KELENGKAPAN PERANGKAT -->
        <div class="rounded-2xl border border-slate-200 p-5 space-y-3" style="background: var(--card)">
          <div class="flex items-center justify-between">
            <h3 class="text-xs font-extrabold text-indigo-500 uppercase tracking-wider">2. Progres Penilaian Guru</h3>
            <span class="text-lg">📝</span>
          </div>

          <div v-if="dashboard.panel_penilaian.pasangan_sumatif_total === 0" class="py-3">
            <div class="text-lg font-extrabold text-slate-600">Belum ada tugas</div>
            <div class="text-xs text-slate-500">
              Perangkat: {{ dashboard.panel_penilaian.jumlah_cp }} CP • {{ dashboard.panel_penilaian.jumlah_tp }} TP (Target {{ dashboard.panel_penilaian.target_slot_sumatif }} slot)
            </div>
          </div>
          <div v-else class="space-y-1">
            <div class="text-2xl font-black text-slate-900">
              {{ dashboard.panel_penilaian.persentase_dinilai }}%
              <span class="text-xs font-semibold text-slate-500">
                ({{ dashboard.panel_penilaian.pasangan_sumatif_dinilai }} / {{ dashboard.panel_penilaian.pasangan_sumatif_total }} dinilai)
              </span>
            </div>
          </div>

          <div class="grid grid-cols-3 gap-2 pt-2 border-t border-slate-200 text-center text-xs">
            <div class="p-2 rounded-xl bg-slate-100">
              <div class="font-black text-slate-800">{{ dashboard.panel_penilaian.slot_sumatif_dipublikasikan }}/{{ dashboard.panel_penilaian.target_slot_sumatif }}</div>
              <div class="text-[10px] text-slate-500">Slot Publikasi</div>
            </div>
            <div class="p-2 rounded-xl bg-amber-500/10">
              <div class="font-black text-amber-500">{{ dashboard.panel_penilaian.menunggu_penilaian }}</div>
              <div class="text-[10px] text-slate-500">Menunggu Nilai</div>
            </div>
            <div class="p-2 rounded-xl bg-slate-100">
              <div class="font-black text-slate-700">{{ dashboard.panel_penilaian.perangkat_belum_lengkap }}</div>
              <div class="text-[10px] text-slate-500">TP Belum Lengkap</div>
            </div>
          </div>
        </div>

        <!-- PANEL 3: CAPAIAN KOMPETENSI (KKTP) -->
        <div class="rounded-2xl border border-slate-200 p-5 space-y-3" style="background: var(--card)">
          <div class="flex items-center justify-between">
            <h3 class="text-xs font-extrabold text-emerald-500 uppercase tracking-wider">3. Capaian Kompetensi (TP)</h3>
            <span class="text-lg">🎯</span>
          </div>

          <div class="py-1">
            <div class="text-2xl font-black text-emerald-500">
              {{ dashboard.panel_kompetensi.tercapai }}
              <span class="text-xs font-semibold text-slate-500">
                dari {{ dashboard.panel_kompetensi.pasangan_siswa_tp_total }} pasangan siswa–TP memenuhi KKTP
              </span>
            </div>
          </div>

          <div class="grid grid-cols-3 gap-2 pt-2 border-t border-slate-200 text-center text-xs">
            <div class="p-2 rounded-xl bg-amber-500/10">
              <div class="font-black text-amber-500">{{ dashboard.panel_kompetensi.perlu_penguatan }}</div>
              <div class="text-[10px] text-slate-500">Perlu Penguatan</div>
            </div>
            <div class="p-2 rounded-xl bg-slate-100">
              <div class="font-black text-slate-700">{{ dashboard.panel_kompetensi.belum_cukup_bukti }}</div>
              <div class="text-[10px] text-slate-500">Belum Cukup Bukti</div>
            </div>
            <div class="p-2 rounded-xl bg-purple-500/10">
              <div class="font-black text-purple-500">{{ dashboard.panel_kompetensi.sudah_remedial }}</div>
              <div class="text-[10px] text-slate-500">Tindak Remedial</div>
            </div>
          </div>
        </div>
      </div>

      <!-- =========================================================================
           DRILL-DOWN DETAIL SISWA x TP x TUGAS (BILA BARIS DIPILIH)
           ========================================================================= -->
      <div v-if="dashboard.drilldown" class="rounded-2xl border-2 border-indigo-500/40 overflow-hidden shadow-md" style="background: var(--card)">
        <div class="p-5 border-b border-slate-200 bg-indigo-500/5 flex flex-wrap items-center justify-between gap-3">
          <div>
            <div class="text-xs font-extrabold text-indigo-500 uppercase">Detail Telusur Siswa × TP × Tugas (Baca-Saja)</div>
            <h3 class="text-base font-extrabold text-slate-900">
              {{ dashboard.drilldown.nama_kelas }} — {{ dashboard.drilldown.nama_mapel }}
              <span class="text-xs font-normal text-slate-500">(Guru: {{ dashboard.drilldown.nama_guru }} • KKM {{ dashboard.drilldown.kkm }})</span>
            </h3>
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="closeDrilldown" class="px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-100 border border-slate-200 text-slate-700 cursor-pointer">
              ✕ Tutup Detail
            </button>
          </div>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-left border-collapse text-xs">
            <thead>
              <tr class="bg-slate-100 border-b border-slate-200">
                <th class="px-4 py-3 font-bold text-slate-600 uppercase w-10">No</th>
                <th class="px-4 py-3 font-bold text-slate-600 uppercase min-w-[190px]">Siswa</th>
                <th class="px-4 py-3 font-bold text-slate-600 uppercase text-center">Kumpul Wajib</th>
                <th v-for="tp in dashboard.drilldown.tps" :key="tp.id_tp" class="px-4 py-3 font-bold text-slate-600 uppercase text-center min-w-[155px]">
                  <div class="font-mono text-indigo-500">{{ tp.kode_tp }}</div>
                  <div class="text-[10px] font-normal text-slate-500">Publikasi {{ tp.published_sumatif_count }}/{{ tp.template_target_sumatif }}</div>
                </th>
                <th class="px-4 py-3 font-bold text-slate-600 uppercase text-center bg-indigo-500/5 min-w-[130px]">Rata-Rata Mapel</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
              <tr v-for="(st, idx) in dashboard.drilldown.students" :key="st.id_siswa" class="hover:bg-slate-100 align-top">
                <td class="px-4 py-3 text-slate-500">{{ idx + 1 }}</td>
                <td class="px-4 py-3">
                  <div class="font-bold text-slate-900">{{ st.nama_siswa }}</div>
                  <div class="text-[10px] font-mono text-slate-500">{{ st.nis }}</div>
                  <div v-if="st.mandatory_late > 0" class="text-[10px] text-amber-500 font-semibold">⏰ {{ st.mandatory_late }} terlambat</div>
                  <div v-if="st.mandatory_needs_revision > 0" class="text-[10px] text-indigo-500 font-semibold">🔄 {{ st.mandatory_needs_revision }} perlu perbaikan</div>
                </td>
                <td class="px-4 py-3 text-center font-mono font-bold text-slate-800">
                  {{ st.mandatory_total > 0 ? `${st.mandatory_submitted}/${st.mandatory_total}` : 'Belum ada tugas' }}
                </td>
                <td v-for="tpRow in st.tps" :key="tpRow.id_tp" class="px-3 py-3 text-center space-y-1">
                  <div v-if="tpRow.nilai === null" class="text-[11px] text-slate-500 italic">{{ tpRow.label_kelengkapan }}</div>
                  <div v-else>
                    <span class="text-sm font-black" :class="tpRow.kompetensi_status === 'TERCAPAI' ? 'text-emerald-500' : 'text-amber-500'">
                      {{ tpRow.nilai }}
                    </span>
                    <span class="ml-1 px-1.5 py-0.2 rounded text-[9px] font-bold" :class="tpRow.is_final ? 'bg-emerald-500/15 text-emerald-500' : 'bg-amber-500/15 text-amber-500'">
                      {{ tpRow.label_kelengkapan }}
                    </span>
                  </div>
                  <!-- Rincian tiap slot tugas di bawah TP -->
                  <div v-if="tpRow.evidences?.length" class="space-y-0.5 text-[10px] text-left bg-slate-100 p-1.5 rounded-lg">
                    <div v-for="ev in tpRow.evidences" :key="ev.id_tugas" class="flex items-center justify-between gap-1">
                      <span class="truncate text-slate-700">{{ ev.urutan_tp ? `#${ev.urutan_tp}` : '•' }} {{ ev.judul }}</span>
                      <span class="font-mono font-bold shrink-0" :class="ev.nilai !== null ? 'text-slate-900' : (ev.submitted ? 'text-indigo-500' : 'text-slate-400')">
                        {{ ev.nilai !== null ? ev.nilai : (ev.submitted ? 'Kumpul' : '-') }}
                      </span>
                    </div>
                  </div>
                </td>
                <td class="px-4 py-3 text-center bg-indigo-500/5">
                  <div v-if="st.rata_tp === null" class="text-[11px] text-slate-500 italic">{{ st.label_status_mapel }}</div>
                  <div v-else>
                    <div class="text-base font-black text-indigo-500">{{ st.rata_tp }}</div>
                    <span class="px-2 py-0.5 rounded text-[9px] font-bold" :class="st.is_mapel_final ? 'bg-emerald-500/15 text-emerald-500' : 'bg-amber-500/15 text-amber-500'">
                      {{ st.label_status_mapel }}
                    </span>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- =========================================================================
           TABEL RINGKASAN KELAS x MATA PELAJARAN x GURU
           ========================================================================= -->
      <div class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
        <div class="p-5 border-b border-slate-200">
          <h3 class="text-sm font-extrabold text-slate-900">📋 Rekap Kelengkapan Perangkat, Aktivitas &amp; Penilaian per Kelas–Mapel</h3>
          <p class="text-xs text-slate-500">Klik <strong>Telusuri Siswa × TP</strong> pada baris mana pun untuk memeriksa detail setiap siswa tanpa mengubah nilai guru.</p>
        </div>

        <div v-if="!dashboard.rows?.length" class="p-10 text-center text-sm text-slate-500">
          Tidak ada data alokasi kelas–mata pelajaran yang sesuai dengan filter saat ini.
        </div>

        <div v-else class="overflow-x-auto">
          <table class="w-full text-left border-collapse text-xs">
            <thead>
              <tr class="bg-slate-100 border-b border-slate-200">
                <th class="px-4 py-3 font-bold text-slate-600 uppercase">Kelas &amp; Mapel</th>
                <th class="px-4 py-3 font-bold text-slate-600 uppercase">Guru Pengampu</th>
                <th class="px-4 py-3 font-bold text-slate-600 uppercase text-center">Perangkat CP–TP</th>
                <th class="px-4 py-3 font-bold text-slate-600 uppercase text-center">Aktivitas Kumpul</th>
                <th class="px-4 py-3 font-bold text-slate-600 uppercase text-center">Progres Penilaian</th>
                <th class="px-4 py-3 font-bold text-slate-600 uppercase text-center">Rata-Rata &amp; Status</th>
                <th class="px-4 py-3 font-bold text-slate-600 uppercase text-center">Capaian TP</th>
                <th class="px-4 py-3 font-bold text-slate-600 uppercase text-right">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
              <tr v-for="row in dashboard.rows" :key="row.key" class="hover:bg-slate-100">
                <td class="px-4 py-3">
                  <div class="font-bold text-slate-900">{{ row.nama_kelas }} — {{ row.nama_mapel }}</div>
                  <div class="text-[11px] text-slate-500">{{ row.jumlah_siswa }} Siswa</div>
                </td>
                <td class="px-4 py-3 text-slate-700 font-medium">{{ row.nama_guru }}</td>
                <td class="px-4 py-3 text-center">
                  <div class="font-bold text-slate-900">{{ row.jumlah_cp }} CP • {{ row.jumlah_tp }} TP</div>
                  <div class="text-[10px]" :class="row.incomplete_tp_count > 0 ? 'text-amber-500 font-semibold' : 'text-slate-500'">
                    Slot Sumatif: {{ row.published_sumatif_slots }}/{{ row.target_slot_sumatif }}
                  </div>
                </td>
                <td class="px-4 py-3 text-center">
                  <div v-if="!row.aktivitas.has_tasks" class="text-slate-500 italic">Belum ada tugas</div>
                  <div v-else>
                    <div class="font-bold text-slate-900">{{ row.aktivitas.persen }}% <span class="font-mono text-[10px] text-slate-500">({{ row.aktivitas.submitted }}/{{ row.aktivitas.total_pairs }})</span></div>
                    <div v-if="row.aktivitas.perlu_perbaikan > 0" class="text-[10px] text-indigo-500">{{ row.aktivitas.perlu_perbaikan }} perlu revisi</div>
                  </div>
                </td>
                <td class="px-4 py-3 text-center">
                  <div v-if="!row.penilaian.has_sumatif" class="text-slate-500 italic">Belum ada tugas</div>
                  <div v-else>
                    <div class="font-bold text-slate-900">{{ row.penilaian.persen }}% <span class="font-mono text-[10px] text-slate-500">({{ row.penilaian.graded }}/{{ row.penilaian.total_pairs }})</span></div>
                    <div v-if="row.penilaian.menunggu_penilaian > 0" class="text-[10px] text-amber-500 font-semibold">{{ row.penilaian.menunggu_penilaian }} menunggu nilai</div>
                  </div>
                </td>
                <td class="px-4 py-3 text-center">
                  <div v-if="row.penilaian.rata_kelas === null" class="text-slate-500 italic">{{ row.penilaian.status_rata }}</div>
                  <div v-else>
                    <span class="text-sm font-black text-indigo-500">{{ row.penilaian.rata_kelas }}</span>
                    <span class="block text-[10px] font-bold" :class="row.penilaian.status_rata === 'Final' ? 'text-emerald-500' : 'text-amber-500'">
                      {{ row.penilaian.status_rata }}
                    </span>
                  </div>
                </td>
                <td class="px-4 py-3 text-center text-[11px]">
                  <span class="text-emerald-500 font-bold">{{ row.kompetensi.tercapai }} Tercapai</span> •
                  <span class="text-amber-500 font-bold">{{ row.kompetensi.perlu_penguatan }} Penguatan</span>
                </td>
                <td class="px-4 py-3 text-right">
                  <button
                    type="button"
                    @click="openDrilldown(row)"
                    class="px-3 py-1.5 rounded-xl text-xs font-bold bg-indigo-600 hover:bg-indigo-500 text-white cursor-pointer"
                  >
                    🔍 Telusuri
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { reactive, computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
  dashboard: { type: Object, required: true },
  filters: { type: Object, default: () => ({}) },
  subjects: { type: Array, default: () => [] },
  teachers: { type: Array, default: () => [] },
  baseUrl: { type: String, required: true },
  exportUrl: { type: String, required: true },
});


const flt = reactive({
  academic_year: props.filters.academic_year || props.dashboard.academic_year,
  semester: props.filters.semester || props.dashboard.semester,
  id_kelas: props.filters.id_kelas || '',
  id_mapel: props.filters.id_mapel || '',
  id_guru: props.filters.id_guru || '',
  status_kelengkapan: props.filters.status_kelengkapan || '',
  drill_kelas: props.filters.drill_kelas || '',
  drill_mapel: props.filters.drill_mapel || '',
});

const cleanQuery = () => {
  const q = {};
  Object.entries(flt).forEach(([k, v]) => {
    if (v !== '' && v !== null && v !== undefined) q[k] = v;
  });
  return q;
};

const computedExportHref = computed(() => {
  const params = new URLSearchParams(cleanQuery()).toString();
  return params ? `${props.exportUrl}?${params}` : props.exportUrl;
});

const applyFilters = () => {
  flt.drill_kelas = '';
  flt.drill_mapel = '';
  router.get(props.baseUrl, cleanQuery(), { preserveState: true, preserveScroll: true });
};

const refreshData = () => {
  router.get(props.baseUrl, cleanQuery(), { preserveState: true, preserveScroll: true });
};

const openDrilldown = (row) => {
  flt.drill_kelas = row.id_kelas;
  flt.drill_mapel = row.id_mapel;
  router.get(props.baseUrl, cleanQuery(), { preserveState: true, preserveScroll: true });
};

const closeDrilldown = () => {
  flt.drill_kelas = '';
  flt.drill_mapel = '';
  router.get(props.baseUrl, cleanQuery(), { preserveState: true, preserveScroll: true });
};

</script>
