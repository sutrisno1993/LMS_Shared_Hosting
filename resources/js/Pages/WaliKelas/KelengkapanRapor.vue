<template>
  <Head title="Kelengkapan &amp; Cetak Rapor Resmi" />

  <AppLayout
    title="Kelengkapan &amp; Cetak KHS / Rapor Resmi"
    :subtitle="kelas ? `${kelas.nama_resmi_rapor || kelas.nama_kelas} • Tahun Ajaran ${academicYear} (${semester})` : 'Belum ada kelas aktif'"
  >
    <template #topbar-actions>
      <div class="flex flex-wrap items-center gap-2">
        <a
          v-if="kelas"
          :href="printClassUrl"
          target="_blank"
          class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold shadow-sm"
        >
          <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
            <path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2" />
            <rect x="6" y="14" width="12" height="8" />
          </svg>
          {{ activePeriode === 'STS' ? 'Cetak KHS (STS) 1 Kelas' : 'Cetak Rapor Akhir 1 Kelas' }}
        </a>
      </div>
    </template>

    <div class="space-y-5">
      <!-- Filter & Mode Bar -->
      <div class="rounded-2xl border border-slate-200 p-4 flex flex-wrap items-center justify-between gap-4" style="background: var(--card)">
        <div class="flex flex-wrap items-center gap-3">
          <div v-if="isAdmin && classes.length">
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Pilih Kelas</label>
            <select
              v-model="selectedKelas"
              @change="reloadPage"
              class="bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2 text-xs font-bold text-slate-900 outline-none focus:border-indigo-500"
            >
              <option v-for="c in classes" :key="c.id_kelas" :value="c.id_kelas">
                {{ c.nama_kelas }}{{ c.nama_resmi_rapor ? ` (${c.nama_resmi_rapor})` : '' }}
              </option>
            </select>
          </div>

          <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Jenis Dokumen Rapor</label>
            <div class="inline-flex rounded-xl bg-slate-100 border border-slate-200 p-1 gap-1">
              <button
                type="button"
                @click="switchPeriode('STS')"
                class="px-3.5 py-1.5 rounded-lg text-xs font-bold transition-all cursor-pointer"
                :class="activePeriode === 'STS' ? 'bg-indigo-600 text-white shadow' : 'text-slate-600 hover:text-slate-900'"
              >
                Rapor Bayangan (KHS STS)
              </button>
              <button
                type="button"
                @click="switchPeriode('SAS')"
                class="px-3.5 py-1.5 rounded-lg text-xs font-bold transition-all cursor-pointer"
                :class="activePeriode === 'SAS' ? 'bg-indigo-600 text-white shadow' : 'text-slate-600 hover:text-slate-900'"
              >
                Rapor Akhir Semester (SAS)
              </button>
            </div>
          </div>
        </div>

        <input
          v-model="searchQuery"
          type="text"
          placeholder="Cari nama atau NIS siswa..."
          class="bg-[#ffffff] border border-slate-200 rounded-xl px-3.5 py-2 text-xs text-slate-900 outline-none focus:border-indigo-500 w-64"
        />
      </div>

      <div v-if="!kelas" class="rounded-2xl border border-slate-200 p-10 text-center text-slate-500 text-sm" style="background: var(--card)">
        Anda belum ditugaskan sebagai Wali Kelas atau belum ada kelas aktif.
      </div>

      <!-- Tabel Siswa -->
      <div v-else class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
        <div class="overflow-x-auto">
          <table class="w-full text-left border-collapse tabular-nums">
            <thead>
              <tr class="border-b border-slate-200 bg-slate-100 text-[10px] font-bold uppercase text-slate-600">
                <th class="px-4 py-3 text-center w-10">No</th>
                <th class="px-4 py-3">Siswa</th>
                <th class="px-3 py-3 text-center">Peringkat</th>
                <th class="px-3 py-3 text-center">Kehadiran (S / I / A)</th>
                <th v-if="activePeriode === 'STS'" class="px-4 py-3">Kepribadian &amp; Catatan</th>
                <th v-else class="px-4 py-3">Ekstrakurikuler &amp; Prestasi</th>
                <th class="px-4 py-3 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="filteredStudents.length === 0">
                <td colspan="6" class="px-5 py-10 text-center text-xs text-slate-500">Tidak ada data siswa.</td>
              </tr>
              <tr v-for="(st, idx) in filteredStudents" :key="st.id_siswa" class="border-b border-slate-200 hover:bg-slate-100/60">
                <td class="px-4 py-3 text-xs text-slate-500 text-center">{{ idx + 1 }}</td>
                <td class="px-4 py-3">
                  <div class="text-xs font-bold text-slate-900">{{ st.nama_siswa }}</div>
                  <div class="text-[11px] text-slate-500">{{ st.nis }}</div>
                </td>
                <td class="px-3 py-3 text-center text-xs font-bold text-indigo-600">
                  {{ st.peringkat ? `#${st.peringkat}` : '-' }}
                </td>
                <td class="px-3 py-3 text-center text-xs">
                  <span class="font-semibold text-slate-800">
                    {{ st.absensi.sakit }} / {{ st.absensi.izin }} / {{ st.absensi.alpa }}
                  </span>
                  <div
                    v-if="st.sakit_override !== null || st.izin_override !== null || st.alpa_override !== null"
                    class="text-[10px] text-amber-600 font-semibold"
                  >
                    Koreksi Manual
                  </div>
                </td>
                <td v-if="activePeriode === 'STS'" class="px-4 py-3 text-xs">
                  <div class="font-semibold text-slate-800">
                    Kelakuan: {{ st.kelakuan }} • Kerajinan: {{ st.kerajinan }} • Kerapihan: {{ st.kerapihan }}
                  </div>
                  <div class="text-[11px] text-slate-500 truncate max-w-xs">
                    {{ st.catatan_walas || 'Belum ada catatan wali kelas' }}
                  </div>
                </td>
                <td v-else class="px-4 py-3 text-xs">
                  <div v-if="st.ekstrakurikuler && st.ekstrakurikuler.length" class="font-semibold text-slate-800">
                    {{ st.ekstrakurikuler.map(e => e.nama).join(', ') }}
                  </div>
                  <div v-else class="text-slate-400 italic">Belum ada ekskul</div>
                  <div v-if="st.prestasi_catatan" class="text-[11px] text-emerald-700 truncate max-w-xs">
                    {{ st.prestasi_catatan }}
                  </div>
                </td>
                <td class="px-4 py-3 text-right">
                  <div class="inline-flex items-center gap-2">
                    <button
                      type="button"
                      @click="openEditModal(st)"
                      class="px-3 py-1.5 rounded-lg border border-slate-300 bg-[#ffffff] hover:bg-slate-100 text-xs font-semibold text-slate-800 cursor-pointer"
                    >
                      Edit Data
                    </button>
                    <a
                      :href="printStudentUrl(st.id_siswa)"
                      target="_blank"
                      class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold"
                    >
                      Cetak PDF
                    </a>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- MODAL EDIT KELENGKAPAN & CAPAIAN KOMPETENSI (ADMIN) -->
    <div v-if="editModal.open" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4">
      <div class="bg-[#ffffff] border border-slate-200 rounded-2xl w-full max-w-3xl max-h-[92vh] flex flex-col shadow-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 bg-slate-100 flex items-center justify-between">
          <div>
            <h3 class="text-sm font-bold text-slate-900">
              {{ editModal.student?.nama_siswa }} ({{ activePeriode === 'STS' ? 'Kelengkapan KHS STS' : 'Kelengkapan Rapor Akhir' }})
            </h3>
            <p class="text-[11px] text-slate-500">NIS: {{ editModal.student?.nis }}</p>
          </div>
          <button type="button" @click="editModal.open = false" class="text-slate-500 hover:text-slate-900 font-bold cursor-pointer">×</button>
        </div>

        <div class="p-5 space-y-5 overflow-y-auto">
          <form @submit.prevent="submitWalasNote" class="space-y-4">
            <div v-if="activePeriode === 'STS'" class="grid grid-cols-1 sm:grid-cols-3 gap-3">
              <div>
                <label class="block text-[11px] font-bold uppercase text-slate-600 mb-1">Kelakuan</label>
                <select v-model="noteForm.kelakuan" class="w-full bg-[#f8fafc] border border-slate-200 rounded-lg px-3 py-2 text-xs text-slate-900 font-semibold">
                  <option value="A">A (Baik Sekali)</option>
                  <option value="B">B (Baik)</option>
                  <option value="C">C (Cukup)</option>
                </select>
              </div>
              <div>
                <label class="block text-[11px] font-bold uppercase text-slate-600 mb-1">Kerajinan</label>
                <select v-model="noteForm.kerajinan" class="w-full bg-[#f8fafc] border border-slate-200 rounded-lg px-3 py-2 text-xs text-slate-900 font-semibold">
                  <option value="A">A (Baik Sekali)</option>
                  <option value="B">B (Baik)</option>
                  <option value="C">C (Cukup)</option>
                </select>
              </div>
              <div>
                <label class="block text-[11px] font-bold uppercase text-slate-600 mb-1">Kerapihan</label>
                <select v-model="noteForm.kerapihan" class="w-full bg-[#f8fafc] border border-slate-200 rounded-lg px-3 py-2 text-xs text-slate-900 font-semibold">
                  <option value="A">A (Baik Sekali)</option>
                  <option value="B">B (Baik)</option>
                  <option value="C">C (Cukup)</option>
                </select>
              </div>
              <div class="sm:col-span-3">
                <label class="block text-[11px] font-bold uppercase text-slate-600 mb-1">Catatan Untuk Perhatian Orang Tua / Wali</label>
                <textarea v-model="noteForm.catatan_walas" rows="2" placeholder="Tingkatkan konsistensi belajar dan kedisiplinan kehadiran..." class="w-full bg-[#f8fafc] border border-slate-200 rounded-lg px-3 py-2 text-xs text-slate-900"></textarea>
              </div>
            </div>

            <div v-else class="space-y-3">
              <div class="flex items-center justify-between">
                <label class="text-[11px] font-bold uppercase text-slate-600">Kegiatan Ekstrakurikuler</label>
                <button type="button" @click="addEkskulRow" class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-[11px] font-bold cursor-pointer">
                  + Tambah Ekskul
                </button>
              </div>

              <div v-if="noteForm.ekstrakurikuler.length === 0" class="text-xs text-slate-500 italic bg-slate-100 rounded-lg px-3 py-2 border border-slate-200">
                Belum ada kegiatan ekstrakurikuler (otomatis tercetak tanda "-" di Rapor).
              </div>

              <div v-for="(eks, eIdx) in noteForm.ekstrakurikuler" :key="eIdx" class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-start bg-slate-100 p-2.5 rounded-xl border border-slate-200">
                <div class="sm:col-span-4">
                  <input v-model="eks.nama" type="text" placeholder="Nama kegiatan (mis. Pramuka)" class="w-full bg-[#ffffff] border border-slate-200 rounded-lg px-2.5 py-1.5 text-xs text-slate-900" />
                </div>
                <div class="sm:col-span-7">
                  <input v-model="eks.keterangan" type="text" placeholder="Keterangan capaian kegiatan..." class="w-full bg-[#ffffff] border border-slate-200 rounded-lg px-2.5 py-1.5 text-xs text-slate-900" />
                </div>
                <div class="sm:col-span-1 text-right">
                  <button type="button" @click="noteForm.ekstrakurikuler.splice(eIdx, 1)" class="px-2 py-1.5 rounded-lg bg-rose-500/10 text-rose-600 text-xs font-bold cursor-pointer">×</button>
                </div>
              </div>

              <div>
                <label class="block text-[11px] font-bold uppercase text-slate-600 mb-1">Catatan Prestasi Tambahan (Opsional — Peringkat kelas otomatis tampil)</label>
                <input v-model="noteForm.prestasi_catatan" type="text" placeholder="Contoh: Juara 2 LKS Web Technology Kab. Bekasi" class="w-full bg-[#f8fafc] border border-slate-200 rounded-lg px-3 py-2 text-xs text-slate-900" />
              </div>
            </div>

            <!-- Override Manual Absensi SI-Absen -->
            <div class="rounded-xl border border-slate-200 bg-slate-100 p-3 space-y-2">
              <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                <span class="font-bold text-slate-800">Kehadiran Harian (Auto SI-Absen + Koreksi Manual Opsional)</span>
                <span class="text-[11px] text-slate-600 tabular-nums">
                  Data SI-Absen: S={{ editModal.student?.absensi?.raw_sakit ?? 0 }},
                  I={{ editModal.student?.absensi?.raw_izin ?? 0 }},
                  A={{ editModal.student?.absensi?.raw_alpa ?? 0 }}
                </span>
              </div>
              <div class="grid grid-cols-3 gap-2.5">
                <div>
                  <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Koreksi Sakit</label>
                  <input v-model="noteForm.sakit_override" type="number" min="0" max="200" placeholder="Auto" class="w-full bg-[#ffffff] border border-slate-200 rounded-lg px-2.5 py-1.5 text-xs text-slate-900 font-mono" />
                </div>
                <div>
                  <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Koreksi Izin</label>
                  <input v-model="noteForm.izin_override" type="number" min="0" max="200" placeholder="Auto" class="w-full bg-[#ffffff] border border-slate-200 rounded-lg px-2.5 py-1.5 text-xs text-slate-900 font-mono" />
                </div>
                <div>
                  <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Koreksi Alpa</label>
                  <input v-model="noteForm.alpa_override" type="number" min="0" max="200" placeholder="Auto" class="w-full bg-[#ffffff] border border-slate-200 rounded-lg px-2.5 py-1.5 text-xs text-slate-900 font-mono" />
                </div>
              </div>
            </div>

            <div class="flex justify-end gap-2">
              <button type="submit" :disabled="noteForm.processing" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold cursor-pointer">
                {{ noteForm.processing ? 'Menyimpan...' : 'Simpan Data Kelengkapan' }}
              </button>
            </div>
          </form>

          <!-- Editor Narasi Capaian Kompetensi Khusus Admin pada Rapor Akhir -->
          <div v-if="isAdmin && activePeriode === 'SAS' && editModal.student?.capaian_items?.length" class="pt-4 border-t border-slate-200 space-y-3">
            <h4 class="text-xs font-bold uppercase text-indigo-700">Edit Narasi Capaian Kompetensi (Khusus Admin)</h4>
            <div v-for="item in editModal.student.capaian_items" :key="item.id_class_subject" class="p-3 rounded-xl border border-slate-200 bg-slate-50 space-y-2">
              <div class="flex items-center justify-between gap-2 text-xs">
                <span class="font-bold text-slate-900">{{ item.nama_mapel }}</span>
                <span class="font-mono font-bold text-indigo-600">Nilai Akhir: {{ item.nilai_akhir ?? '-' }}</span>
              </div>
              <textarea v-model="item.capaian_kompetensi" rows="3" class="w-full bg-[#ffffff] border border-slate-200 rounded-lg px-3 py-2 text-xs text-slate-900"></textarea>
              <div class="flex justify-end">
                <button
                  type="button"
                  @click="saveAdminCapaian(item)"
                  class="px-3 py-1 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white text-[11px] font-bold cursor-pointer"
                >
                  Simpan Narasi Mapel Ini
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
  isAdmin: Boolean,
  classes: { type: Array, default: () => [] },
  selectedKelasId: Number,
  kelas: Object,
  periode: { type: String, default: 'STS' },
  academicYear: String,
  semester: String,
  students: { type: Array, default: () => [] },
});

const selectedKelas = ref(props.selectedKelasId || '');
const activePeriode = ref(props.periode || 'STS');
const searchQuery = ref('');

const reloadPage = () => {
  const base = props.isAdmin ? '/admin/rapor/kelengkapan' : '/walikelas/rapor-kelengkapan';
  router.get(base, {
    id_kelas: props.isAdmin ? (selectedKelas.value || undefined) : undefined,
    periode: activePeriode.value,
  }, { preserveState: false });
};

const switchPeriode = (p) => {
  activePeriode.value = p;
  reloadPage();
};

const printClassUrl = computed(() => {
  if (!props.kelas) return '#';
  if (props.isAdmin) {
    return activePeriode.value === 'STS'
      ? `/admin/rapor/cetak-khs?id_kelas=${props.kelas.id_kelas}`
      : `/admin/rapor/cetak-akhir?id_kelas=${props.kelas.id_kelas}`;
  }
  return activePeriode.value === 'STS' ? '/walikelas/rapor/cetak-khs' : '/walikelas/rapor/cetak-akhir';
});

const printStudentUrl = (idSiswa) => {
  if (props.isAdmin) {
    return activePeriode.value === 'STS'
      ? `/admin/rapor/cetak-khs?id_kelas=${props.kelas.id_kelas}&id_siswa=${idSiswa}`
      : `/admin/rapor/cetak-akhir?id_kelas=${props.kelas.id_kelas}&id_siswa=${idSiswa}`;
  }
  return activePeriode.value === 'STS'
    ? `/walikelas/rapor/cetak-khs/${idSiswa}`
    : `/walikelas/rapor/cetak-akhir/${idSiswa}`;
};

const filteredStudents = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return props.students || [];
  return (props.students || []).filter(s =>
    (s.nama_siswa || '').toLowerCase().includes(q)
    || (s.nis || '').toLowerCase().includes(q)
  );
});

const editModal = reactive({ open: false, student: null });
const noteForm = useForm({
  id_siswa: null,
  periode: 'STS',
  kelakuan: 'B',
  kerajinan: 'B',
  kerapihan: 'B',
  catatan_walas: '',
  prestasi_catatan: '',
  ekstrakurikuler: [],
  sakit_override: '',
  izin_override: '',
  alpa_override: '',
});

const openEditModal = (st) => {
  editModal.student = st;
  noteForm.id_siswa = st.id_siswa;
  noteForm.periode = activePeriode.value;
  noteForm.kelakuan = st.kelakuan || 'B';
  noteForm.kerajinan = st.kerajinan || 'B';
  noteForm.kerapihan = st.kerapihan || 'B';
  noteForm.catatan_walas = st.catatan_walas || '';
  noteForm.prestasi_catatan = st.prestasi_catatan || '';
  noteForm.ekstrakurikuler = (st.ekstrakurikuler || []).map(e => ({ ...e }));
  noteForm.sakit_override = st.sakit_override ?? '';
  noteForm.izin_override = st.izin_override ?? '';
  noteForm.alpa_override = st.alpa_override ?? '';
  editModal.open = true;
};

const addEkskulRow = () => {
  noteForm.ekstrakurikuler.push({ nama: '', keterangan: '' });
};

const submitWalasNote = () => {
  const endpoint = props.isAdmin ? '/admin/rapor/kelengkapan/walas-note' : '/walikelas/rapor-kelengkapan';
  noteForm.transform((data) => ({
    ...data,
    sakit_override: data.sakit_override === '' ? null : Number(data.sakit_override),
    izin_override: data.izin_override === '' ? null : Number(data.izin_override),
    alpa_override: data.alpa_override === '' ? null : Number(data.alpa_override),
  })).post(endpoint, {
    preserveScroll: true,
    onSuccess: () => { editModal.open = false; },
  });
};

const saveAdminCapaian = (item) => {
  router.post('/admin/rapor/kelengkapan/capaian', {
    id_siswa: editModal.student.id_siswa,
    id_class_subject: item.id_class_subject,
    nilai_akhir: item.nilai_akhir,
    deskripsi_capaian: item.capaian_kompetensi,
  }, { preserveScroll: true });
};
</script>
