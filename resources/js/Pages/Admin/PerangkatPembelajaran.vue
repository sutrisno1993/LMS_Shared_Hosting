<template>
  <Head title="Input Perangkat Pembelajaran Global" />

  <AppLayout
    title="Input Perangkat Pembelajaran (Admin)"
    subtitle="Susun atau impor CP Umum Fase, Elemen/CP, dan TP global untuk seluruh mata pelajaran (aktif kapan saja bagi Admin)"
  >
    <div class="space-y-6">
      <!-- Filter Mapel & Periode -->
      <div class="rounded-2xl border border-slate-200 p-5" style="background: var(--card)">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
          <div class="lg:col-span-2">
            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Mata Pelajaran</label>
            <select v-model="ctx.id_mapel" @change="reloadContext" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 font-semibold outline-none focus:border-indigo-500">
              <option v-for="s in subjects" :key="s.id_mapel" :value="s.id_mapel">
                {{ s.tingkat ? `[${s.tingkat}] ` : '' }}{{ s.nama_mapel }} ({{ s.kategori_mapel }})
              </option>
            </select>
          </div>
          <div>
            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Tahun Ajaran</label>
            <input v-model="ctx.academic_year" @change="reloadContext" type="text" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500" />
          </div>
          <div>
            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Semester</label>
            <select v-model="ctx.semester" @change="reloadContext" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500">
              <option value="GANJIL">Semester Ganjil</option>
              <option value="GENAP">Semester Genap</option>
            </select>
          </div>
        </div>

        <div class="mt-4 pt-4 border-t border-slate-200 flex flex-wrap items-center justify-between gap-3">
          <div class="text-xs text-slate-600">
            Status akses guru saat ini:
            <span
              class="ml-1 px-2 py-0.5 rounded-full text-[10px] font-black border"
              :class="allowGlobalCpTpEdit ? 'bg-emerald-500/15 text-emerald-500 border-emerald-500/30' : 'bg-amber-500/15 text-amber-500 border-amber-500/30'"
            >
              {{ allowGlobalCpTpEdit ? '🔓 Dibuka untuk Guru' : '🔒 Terkunci bagi Guru (Admin tetap bisa edit)' }}
            </span>
          </div>

          <div v-if="selectedMapelId" class="flex flex-wrap gap-2">
            <button type="button" @click="downloadTemplateExcel" class="px-3.5 py-2 rounded-xl text-xs font-bold bg-slate-100 border border-slate-200 text-slate-700 hover:bg-slate-200 cursor-pointer">
              📄 Download Format Excel
            </button>
            <label class="px-3.5 py-2 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-500 text-white cursor-pointer inline-flex items-center gap-1.5">
              <span>📥 Import Excel CP–TP</span>
              <input type="file" accept=".xlsx,.xls,.csv" class="hidden" @change="handleImportCpTp" />
            </label>
            <button type="button" @click="openCpModal()" class="px-4 py-2 rounded-xl text-xs font-bold bg-indigo-600 hover:bg-indigo-500 text-white cursor-pointer">
              + Tambah Elemen
            </button>
          </div>
        </div>

        <!-- Langkah 1: Rumusan CP Umum Fase -->
        <div v-if="selectedMapelId" class="mt-4 rounded-xl border border-slate-200 bg-slate-100 p-3.5">
          <div class="flex items-center justify-between gap-2 mb-1.5">
            <div class="flex items-center gap-2">
              <span class="text-[11px] font-black uppercase tracking-wider text-indigo-400">1️⃣ Capaian Pembelajaran (CP) Umum Fase</span>
              <span
                class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                :class="cpFaseText ? 'bg-emerald-500/15 text-emerald-500' : 'bg-amber-500/15 text-amber-500'"
              >
                {{ cpFaseText ? '✓ CP Terisi' : 'Langkah 1: Isi CP dulu' }}
              </span>
            </div>
            <button type="button" @click="saveCpFase" class="px-3 py-1 rounded-lg text-[11px] font-bold bg-indigo-600 text-white hover:bg-indigo-500 cursor-pointer">
              Simpan CP
            </button>
          </div>
          <textarea
            v-model="cpFaseText"
            rows="2"
            placeholder="Tuliskan rumusan CP Umum Fase mata pelajaran ini, lalu tambahkan Elemen-elemen di bawah..."
            class="w-full bg-slate-100 border border-slate-200 rounded-lg px-3 py-2 text-xs text-slate-900"
          ></textarea>
        </div>
      </div>

      <!-- Langkah 2: Daftar Elemen & Langkah 3: TP -->
      <div v-if="cps.length === 0" class="rounded-2xl border border-dashed border-slate-200 p-10 text-center space-y-3" style="background: var(--card)">
        <div class="text-4xl">🧭</div>
        <h3 class="text-base font-bold text-slate-900">Belum Ada Elemen pada CP Mapel Ini</h3>
        <p class="text-xs text-slate-600 max-w-lg mx-auto">
          Setelah mengisi <strong>CP Umum Fase</strong> di atas, tambahkan <strong>Elemen</strong> lalu isi <strong>TP (Tujuan Pembelajaran)</strong> di dalamnya.
        </p>
        <button v-if="selectedMapelId" type="button" @click="openCpModal()" class="px-5 py-2.5 rounded-xl text-xs font-bold bg-indigo-600 hover:bg-indigo-500 text-white cursor-pointer">
          + Tambah Elemen Pertama
        </button>
      </div>

      <div v-for="cp in cps" :key="cp.id_cp" class="rounded-2xl border border-slate-200 overflow-hidden shadow-sm" style="background: var(--card)">
        <div class="p-5 border-b border-slate-200 bg-slate-100 flex flex-col sm:flex-row sm:items-start justify-between gap-4">
          <div class="space-y-1.5">
            <div class="flex flex-wrap items-center gap-2">
              <span class="px-2.5 py-0.5 rounded-lg text-xs font-black bg-indigo-600 text-white font-mono">{{ cp.kode_cp }}</span>
              <span v-if="cp.fase" class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-indigo-500/15 text-indigo-400 border border-indigo-500/25">Fase {{ cp.fase }}</span>
            </div>
            <h3 class="text-base font-bold text-slate-900">{{ cp.elemen || cp.judul_cp }}</h3>
            <p class="text-xs text-slate-600 leading-relaxed whitespace-pre-line">{{ cp.deskripsi_cp }}</p>
          </div>

          <div class="flex flex-wrap items-center gap-2 shrink-0">
            <button type="button" @click="openTpModal(cp)" class="px-3 py-1.5 rounded-lg text-xs font-bold bg-emerald-600 hover:bg-emerald-500 text-white cursor-pointer">
              🎯 + Tambah TP
            </button>
            <button type="button" @click="openCpModal(cp)" class="px-2.5 py-1.5 rounded-lg text-xs font-bold bg-slate-100 border border-slate-200 text-slate-700 cursor-pointer">
              ✏️
            </button>
            <button type="button" @click="deleteCp(cp)" class="px-2.5 py-1.5 rounded-lg text-xs font-bold bg-rose-500/10 border border-rose-500/20 text-rose-400 cursor-pointer">
              🗑️
            </button>
          </div>
        </div>

        <div class="p-5 space-y-3">
          <div v-if="cp.tps.length === 0" class="text-xs text-slate-500 italic">
            Belum ada Tujuan Pembelajaran (TP) pada CP ini.
          </div>
          <div v-for="tp in cp.tps" :key="tp.id_tp" class="rounded-xl border border-slate-200 p-4 flex flex-col sm:flex-row sm:items-start justify-between gap-3 bg-slate-100/60">
            <div class="space-y-1">
              <div class="flex flex-wrap items-center gap-2">
                <span class="px-2 py-0.5 rounded-md text-[11px] font-black bg-emerald-600 text-white font-mono">{{ tp.kode_tp }}</span>
                <span v-if="tp.batas_kktp !== null" class="text-[11px] font-bold text-slate-600">KKTP: {{ tp.batas_kktp }}</span>
                <span class="text-[11px] text-slate-500">Target Sumatif: {{ tp.target_penilaian_sumatif }} kegiatan</span>
              </div>
              <p class="text-xs text-slate-800 whitespace-pre-line">{{ tp.deskripsi_tp }}</p>
            </div>
            <div class="flex items-center gap-2 shrink-0">
              <button type="button" @click="openTpModal(cp, tp)" class="px-2.5 py-1.5 rounded-lg text-xs font-bold bg-slate-100 border border-slate-200 text-slate-700 cursor-pointer">✏️</button>
              <button type="button" @click="deleteTp(tp)" class="px-2.5 py-1.5 rounded-lg text-xs font-bold bg-rose-500/10 border border-rose-500/20 text-rose-400 cursor-pointer">🗑️</button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Modal Elemen -->
    <div v-if="cpModal.open" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
      <form @submit.prevent="submitCp" class="w-full max-w-xl rounded-2xl border border-slate-200 overflow-hidden shadow-2xl" style="background: var(--card)">
        <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
          <h3 class="font-bold text-slate-900 text-sm">{{ cpModal.id_cp ? 'Edit Elemen Pembelajaran' : 'Tambah Elemen (di bawah CP)' }}</h3>
          <button type="button" @click="cpModal.open = false" class="text-slate-500 hover:text-slate-900 font-bold cursor-pointer">✕</button>
        </div>
        <div class="p-5 space-y-3.5 max-h-[75vh] overflow-y-auto">
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Kode Elemen *</label>
              <input v-model="cpForm.kode_cp" required placeholder="EL-1" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900" />
            </div>
            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Fase (Opsional)</label>
              <input v-model="cpForm.fase" placeholder="E / F" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900" />
            </div>
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Nama Elemen *</label>
            <input v-model="cpForm.elemen" required placeholder="Contoh: Jaringan Komputer / Proses Bisnis" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900" />
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Uraian Capaian Elemen *</label>
            <textarea v-model="cpForm.deskripsi_cp" required rows="4" placeholder="Salin uraian capaian elemen sesuai SK BSKAP..." class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900"></textarea>
          </div>
        </div>
        <div class="px-5 py-3.5 border-t border-slate-200 flex justify-end gap-2 bg-slate-100">
          <button type="button" @click="cpModal.open = false" class="px-4 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-600 cursor-pointer">Batal</button>
          <button type="submit" :disabled="cpForm.processing" class="px-4 py-2 rounded-xl text-xs font-bold bg-indigo-600 text-white cursor-pointer">Simpan Elemen</button>
        </div>
      </form>
    </div>

    <!-- Modal TP -->
    <div v-if="tpModal.open" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
      <form @submit.prevent="submitTp" class="w-full max-w-xl rounded-2xl border border-slate-200 overflow-hidden shadow-2xl" style="background: var(--card)">
        <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
          <h3 class="font-bold text-slate-900 text-sm">{{ tpModal.id_tp ? 'Edit Tujuan Pembelajaran (TP)' : 'Tambah Tujuan Pembelajaran (TP)' }}</h3>
          <button type="button" @click="tpModal.open = false" class="text-slate-500 hover:text-slate-900 font-bold cursor-pointer">✕</button>
        </div>
        <div class="p-5 space-y-3.5 max-h-[75vh] overflow-y-auto">
          <div class="grid grid-cols-3 gap-3">
            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Kode TP *</label>
              <input v-model="tpForm.kode_tp" required placeholder="TP-1.1" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900" />
            </div>
            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">KKTP (Opsional)</label>
              <input v-model.number="tpForm.batas_kktp" type="number" min="0" max="100" placeholder="75" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900" />
            </div>
            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Target Sumatif *</label>
              <input v-model.number="tpForm.target_penilaian_sumatif" type="number" min="1" max="15" required class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900" />
            </div>
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Deskripsi TP *</label>
            <textarea v-model="tpForm.deskripsi_tp" required rows="3" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900"></textarea>
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Kriteria Ketercapaian (Opsional)</label>
            <textarea v-model="tpForm.kriteria_ketercapaian" rows="2" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900"></textarea>
          </div>
        </div>
        <div class="px-5 py-3.5 border-t border-slate-200 flex justify-end gap-2 bg-slate-100">
          <button type="button" @click="tpModal.open = false" class="px-4 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-600 cursor-pointer">Batal</button>
          <button type="submit" :disabled="tpForm.processing" class="px-4 py-2 rounded-xl text-xs font-bold bg-emerald-600 text-white cursor-pointer">Simpan TP</button>
        </div>
      </form>
    </div>
  </AppLayout>
</template>

<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref, reactive, computed } from 'vue';
import * as XLSX from 'xlsx';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
  subjects: { type: Array, default: () => [] },
  selectedMapelId: Number,
  academicYear: String,
  semester: String,
  cps: { type: Array, default: () => [] },
  allowGlobalCpTpEdit: { type: Boolean, default: false },
});

const ctx = reactive({
  id_mapel: props.selectedMapelId || '',
  academic_year: props.academicYear || '2026/2027',
  semester: props.semester || 'GANJIL',
});

const activeSubjectObj = computed(() => props.subjects.find((s) => s.id_mapel == ctx.id_mapel) || null);
const cpFaseText = ref(activeSubjectObj.value?.cp_fase_umum || '');

const reloadContext = () => {
  router.get('/admin/perangkat-pembelajaran', {
    id_mapel: ctx.id_mapel,
    academic_year: ctx.academic_year,
    semester: ctx.semester,
  }, { preserveState: false });
};

const saveCpFase = () => {
  router.post('/admin/perangkat-pembelajaran/cp-fase', {
    id_mapel: ctx.id_mapel,
    cp_fase_umum: cpFaseText.value,
  }, { preserveScroll: true });
};

const downloadTemplateExcel = () => {
  const aoa = [
    ['Kode Elemen', 'Fase', 'Nama Elemen', 'Uraian Capaian Elemen', 'Kode TP', 'Deskripsi TP', 'KKTP', 'Jumlah Tugas'],
    [
      'EL-1',
      'E',
      'Proses Bisnis Bidang TJKT',
      'Peserta didik mampu memahami proses bisnis pada bidang teknik jaringan komputer dan telekomunikasi.',
      'TP-1.1',
      'Menjelaskan tahapan proses bisnis di bidang TJKT.',
      75,
      2,
    ],
    [
      '',
      '',
      '',
      '',
      'TP-1.2',
      'Menganalisis peluang usaha di bidang TJKT.',
      75,
      1,
    ],
    [
      'EL-2',
      'E',
      'Perkembangan Teknologi TJKT',
      'Peserta didik mampu memahami perkembangan teknologi pada perangkat teknik jaringan komputer dan telekomunikasi.',
      'TP-2.1',
      'Mengidentifikasi perkembangan teknologi jaringan 3G/4G/5G dan fiber optik.',
      75,
      2,
    ],
  ];
  const ws = XLSX.utils.aoa_to_sheet(aoa);
  // Merge sel vertikal untuk EL-1 (baris 2 & 3 -> index 1..2) pada kolom A-D (0..3)
  ws['!merges'] = [
    { s: { r: 1, c: 0 }, e: { r: 2, c: 0 } },
    { s: { r: 1, c: 1 }, e: { r: 2, c: 1 } },
    { s: { r: 1, c: 2 }, e: { r: 2, c: 2 } },
    { s: { r: 1, c: 3 }, e: { r: 2, c: 3 } },
  ];
  ws['!cols'] = [
    { wch: 14 },
    { wch: 8 },
    { wch: 30 },
    { wch: 50 },
    { wch: 12 },
    { wch: 45 },
    { wch: 8 },
    { wch: 14 },
  ];
  ws['!rows'] = [{ hpt: 24 }, { hpt: 32 }, { hpt: 28 }, { hpt: 36 }];
  const wb = XLSX.utils.book_new();
  XLSX.utils.book_append_sheet(wb, ws, 'Format_Elemen_TP');
  XLSX.writeFile(wb, 'Format_Import_Elemen_TP.xlsx');
};

const handleImportCpTp = (event) => {
  const file = event.target.files?.[0];
  if (!file) return;
  const reader = new FileReader();
  reader.onload = (e) => {
    const wb = XLSX.read(e.target.result, { type: 'array' });
    const ws = wb.Sheets[wb.SheetNames[0]];

    // Isi otomatis sel hasil merge (cell gabungan) agar semua baris TP di bawahnya terbaca
    if (Array.isArray(ws['!merges'])) {
      for (const merge of ws['!merges']) {
        const masterAddr = XLSX.utils.encode_cell(merge.s);
        const masterCell = ws[masterAddr];
        if (!masterCell) continue;
        for (let R = merge.s.r; R <= merge.e.r; ++R) {
          for (let C = merge.s.c; C <= merge.e.c; ++C) {
            const addr = XLSX.utils.encode_cell({ r: R, c: C });
            if (!ws[addr]) ws[addr] = { ...masterCell };
          }
        }
      }
    }

    const rawRows = XLSX.utils.sheet_to_json(ws, { defval: '' });
    let lastKode = '';
    let lastFase = '';
    let lastElemen = '';
    let lastDesc = '';

    const rows = rawRows.map((r) => {
      const rawKode = String(r.kode_cp || r['Kode Elemen'] || r['Kode CP'] || '').trim();
      const rawFase = String(r.fase || r.Fase || '').trim();
      const rawElemen = String(r.elemen || r['Nama Elemen'] || r.Elemen || '').trim();
      const rawDesc = String(r.deskripsi_cp || r['Uraian Capaian Elemen'] || r['Deskripsi CP'] || '').trim();

      if (rawKode) lastKode = rawKode;
      if (rawFase) lastFase = rawFase;
      if (rawElemen) lastElemen = rawElemen;
      if (rawDesc) lastDesc = rawDesc;

      const kode_cp = rawKode || lastKode || 'EL-1';
      const elemen = rawElemen || lastElemen;
      const judul_cp = String(r.judul_cp || r['Judul CP'] || elemen || 'Elemen Pembelajaran').trim();
      const deskripsi_cp = rawDesc || lastDesc || judul_cp;

      return {
        elemen,
        fase: rawFase || lastFase,
        kode_cp,
        judul_cp,
        deskripsi_cp,
        kode_tp: String(r.kode_tp || r['Kode TP'] || '').trim(),
        deskripsi_tp: String(r.deskripsi_tp || r['Deskripsi TP'] || '').trim(),
        batas_kktp: r.batas_kktp || r.KKTP ? Number(r.batas_kktp || r.KKTP) : null,
        target_penilaian_sumatif: Number(r.target_penilaian_sumatif || r['Jumlah Tugas'] || 1),
      };
    }).filter((r) => r.kode_cp && (r.elemen || r.kode_tp));

    if (!rows.length) return;
    router.post('/admin/perangkat-pembelajaran/import-cp-tp', {
      id_mapel: ctx.id_mapel,
      academic_year: ctx.academic_year,
      semester: ctx.semester,
      rows,
    }, { preserveScroll: true });
  };
  reader.readAsArrayBuffer(file);
  event.target.value = '';
};

const cpModal = reactive({ open: false, id_cp: null });
const cpForm = useForm({
  id_mapel: '',
  academic_year: '',
  semester: '',
  fase: '',
  elemen: '',
  kode_cp: '',
  judul_cp: '',
  deskripsi_cp: '',
});

const openCpModal = (cp = null) => {
  cpModal.id_cp = cp?.id_cp || null;
  cpForm.id_mapel = ctx.id_mapel;
  cpForm.academic_year = ctx.academic_year;
  cpForm.semester = ctx.semester;
  cpForm.fase = cp?.fase || '';
  cpForm.elemen = cp?.elemen || cp?.judul_cp || '';
  cpForm.kode_cp = cp?.kode_cp || `EL-${props.cps.length + 1}`;
  cpForm.judul_cp = cp?.judul_cp || '';
  cpForm.deskripsi_cp = cp?.deskripsi_cp || '';
  cpModal.open = true;
};

const submitCp = () => {
  if (cpModal.id_cp) {
    cpForm.put(`/admin/perangkat-pembelajaran/cp/${cpModal.id_cp}`, {
      preserveScroll: true,
      onSuccess: () => { cpModal.open = false; },
    });
  } else {
    cpForm.post('/admin/perangkat-pembelajaran/cp', {
      preserveScroll: true,
      onSuccess: () => { cpModal.open = false; },
    });
  }
};

const deleteCp = (cp) => {
  if (!confirm(`Hapus ${cp.kode_cp} (${cp.judul_cp})?`)) return;
  router.delete(`/admin/perangkat-pembelajaran/cp/${cp.id_cp}`, { preserveScroll: true });
};

const tpModal = reactive({ open: false, id_cp: null, id_tp: null });
const tpForm = useForm({
  kode_tp: '',
  deskripsi_tp: '',
  kriteria_ketercapaian: '',
  batas_kktp: null,
  target_penilaian_sumatif: 1,
});

const openTpModal = (cp, tp = null) => {
  tpModal.id_cp = cp.id_cp;
  tpModal.id_tp = tp?.id_tp || null;
  tpForm.kode_tp = tp?.kode_tp || `TP-${cp.tps.length + 1}`;
  tpForm.deskripsi_tp = tp?.deskripsi_tp || '';
  tpForm.kriteria_ketercapaian = tp?.kriteria_ketercapaian || '';
  tpForm.batas_kktp = tp?.batas_kktp ?? null;
  tpForm.target_penilaian_sumatif = tp?.target_penilaian_sumatif || 1;
  tpModal.open = true;
};

const submitTp = () => {
  if (tpModal.id_tp) {
    tpForm.put(`/admin/perangkat-pembelajaran/tp/${tpModal.id_tp}`, {
      preserveScroll: true,
      onSuccess: () => { tpModal.open = false; },
    });
  } else {
    tpForm.post(`/admin/perangkat-pembelajaran/cp/${tpModal.id_cp}/tp`, {
      preserveScroll: true,
      onSuccess: () => { tpModal.open = false; },
    });
  }
};

const deleteTp = (tp) => {
  if (!confirm(`Hapus ${tp.kode_tp}?`)) return;
  router.delete(`/admin/perangkat-pembelajaran/tp/${tp.id_tp}`, { preserveScroll: true });
};
</script>
